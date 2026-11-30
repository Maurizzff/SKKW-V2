<?php

namespace App\Http\Controllers;

use App\Exceptions\KerawananException;
use App\Models\AhpComparison;
use App\Models\FloodFactor;
use App\Models\Region;
use App\Services\FloodVulnerabilityService;
use App\Services\RoleScopeService;
use App\Services\WilayahService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Analisis Pemetaan Kerawanan Banjir (AHP + Weighted Overlay) — panel admin.
 * Semua admin bisa melihat; hanya admin_kecamatan yang bisa mengubah faktor / matriks.
 */
class KerawananBanjirController extends Controller
{
    /** Pilihan skala Saaty untuk sel atas matriks (label => nilai). */
    public const SAATY = ['9' => 9, '8' => 8, '7' => 7, '6' => 6, '5' => 5, '4' => 4, '3' => 3, '2' => 2, '1' => 1,
        '1/2' => 1 / 2, '1/3' => 1 / 3, '1/4' => 1 / 4, '1/5' => 1 / 5, '1/6' => 1 / 6, '1/7' => 1 / 7, '1/8' => 1 / 8, '1/9' => 1 / 9];

    public function __construct(
        protected FloodVulnerabilityService $kerawanan,
        protected RoleScopeService $roleScope,
    ) {}

    /**
     * Halaman publik-ramah: hanya ringkasan, peta, dan daftar desa per tingkat kerawanan.
     * Rincian perhitungan (matriks AHP, bobot, CR, pengaturan faktor, riwayat) tidak ditampilkan;
     * perhitungan tetap berjalan di backend (artisan skkw:hitung-kerawanan / endpoint hitung & faktor).
     */
    public function index(WilayahService $wilayah)
    {
        return view('kerawanan.index', [
            'laporan' => $this->kerawanan->laporan(),
            'regions' => Region::orderBy('name')->get(['id', 'name', 'boundary']),
            'kecamatan' => ['boundary' => $wilayah->kecamatanRings(), 'bounds' => $wilayah->bounds()],
            'namaFaktor' => FloodFactor::pluck('nama', 'kode'),
        ]);
    }

    /** POST — simpan nilai sel atas matriks (bila konsisten) lalu hitung ulang. */
    public function hitung(Request $request)
    {
        $this->pastikanKecamatan($request);

        $aktif = FloodFactor::urut()->where('aktif', true)->pluck('kode')->all();
        $input = $request->input('perbandingan', []);
        $atas = [];
        $errors = [];
        for ($i = 0; $i < count($aktif); $i++) {
            for ($j = $i + 1; $j < count($aktif); $j++) {
                $key = "{$aktif[$i]}|{$aktif[$j]}";
                $label = (string) ($input[$key] ?? '');
                if (! array_key_exists($label, self::SAATY)) {
                    $errors["perbandingan.{$key}"] = "Pilih nilai skala Saaty untuk {$aktif[$i]} : {$aktif[$j]}.";
                    continue;
                }
                $atas[$key] = self::SAATY[$label];
            }
        }
        if ($errors) return back()->withErrors($errors)->withInput();

        try {
            $ahp = $this->kerawanan->hitungAhp($this->kerawanan->susunMatriks($aktif, $atas));
            if (! $ahp['konsisten']) {
                return back()->withInput()->with('error', sprintf(
                    'Matriks tidak konsisten: CR = %s ≥ 0,10. Nilai perbandingan TIDAK disimpan; periksa kembali.',
                    number_format($ahp['cr'], 4, ',', '.'),
                ));
            }

            $hasil = DB::transaction(function () use ($atas, $request) {
                $id = FloodFactor::pluck('id', 'kode');
                foreach ($atas as $key => $nilai) {
                    [$a, $b] = explode('|', $key);
                    AhpComparison::where('faktor_a_id', $id[$b])->where('faktor_b_id', $id[$a])->delete();
                    AhpComparison::updateOrCreate(['faktor_a_id' => $id[$a], 'faktor_b_id' => $id[$b]], ['nilai' => $nilai]);
                }

                return $this->kerawanan->hitungDanSimpan($request->user());
            });
        } catch (KerawananException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('kerawanan.index')->with('success', "Perhitungan #{$hasil->id} selesai: matriks konsisten (CR = "
            .number_format($hasil->cr, 4, ',', '.').'), indeks & kelas 12 desa diperbarui.');
    }

    /** PATCH — ubah faktor aktif lalu langsung hitung ulang; dibatalkan seluruhnya bila perhitungan gagal. */
    public function faktor(Request $request)
    {
        $this->pastikanKecamatan($request);

        $semua = FloodFactor::urut()->get();
        $dipilih = array_values(array_intersect($semua->pluck('kode')->all(), (array) $request->input('aktif', [])));

        if (! $dipilih) {
            return back()->with('error', 'Pilih minimal satu faktor aktif.');
        }
        $kosong = $semua->whereIn('kode', $dipilih)->reject->dataLengkap();
        if ($kosong->isNotEmpty()) {
            return back()->with('error', 'Faktor '.$kosong->pluck('nama')->implode(', ').' tidak dapat diaktifkan karena datanya masih kosong.');
        }

        try {
            $hasil = DB::transaction(function () use ($semua, $dipilih, $request) {
                foreach ($semua as $f) $f->update(['aktif' => in_array($f->kode, $dipilih, true)]);

                return $this->kerawanan->hitungDanSimpan($request->user());
            });
        } catch (KerawananException $e) {
            return back()->with('error', 'Perubahan faktor dibatalkan: '.$e->getMessage());
        }

        return redirect()->route('kerawanan.index')->with('success', 'Faktor aktif: '.$semua->whereIn('kode', $dipilih)->pluck('nama')->implode(', ')
            ." — perhitungan #{$hasil->id} selesai.");
    }

    /** GET — tabel 12 desa hasil terbaru sebagai CSV. */
    public function export()
    {
        $laporan = $this->kerawanan->laporan();
        abort_unless($laporan, 404, 'Analisis kerawanan banjir belum dihitung.');

        $faktor = $laporan['factors'];
        $nama = 'kerawanan_banjir_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($laporan, $faktor) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            fputcsv($out, array_merge(
                ['peringkat', 'desa', 'jarak_sungai_m', 'elevasi_m', 'lereng_persen'],
                $faktor->map(fn ($f) => 'skor_'.$f['code'])->all(),
                $faktor->map(fn ($f) => 'bobot_x_skor_'.$f['code'])->all(),
                ['indeks', 'kelas', 'faktor_dominan'],
            ), escape: '\\');
            foreach ($laporan['regions'] as $i => $r) {
                fputcsv($out, array_merge(
                    [$i + 1, $r['name'], $r['raw']['jarak_sungai_m'], $r['raw']['elevasi_m'], $r['raw']['lereng_persen']],
                    $faktor->map(fn ($f) => $r['scores'][$f['code']])->all(),
                    $faktor->map(fn ($f) => $r['contributions'][$f['code']])->all(),
                    [round($r['index'], 4), $r['class'], $r['dominant_factor']],
                ), escape: '\\');
            }
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function pastikanKecamatan(Request $request): void
    {
        abort_unless($this->roleScope->isKecamatan($request->user()), 403, 'Hanya Admin Kecamatan yang dapat mengubah konfigurasi analisis.');
    }
}
