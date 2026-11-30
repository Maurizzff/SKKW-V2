<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CommunityReport;
use App\Models\Region;
use App\Models\SurveyResponse;
use App\Rules\DalamKecamatanNgemplak;
use App\Services\AnalitikService;
use App\Services\FloodVulnerabilityService;
use App\Services\StatusDaruratService;
use App\Services\WilayahService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * PublicApiController
 * --------------------
 * Endpoint PUBLIK (tanpa login) yang disiapkan agar Aplikasi Masyarakat
 * (dibangun terpisah nanti — web/mobile) tinggal langsung memanggil API
 * ini tanpa perlu mengubah struktur backend admin sama sekali.
 *
 * Untuk saat ini (tahap Admin Kecamatan dulu), endpoint ini sudah bisa
 * dites dengan Postman/curl memakai data dummy — itulah cara laporan
 * "dari masyarakat" masuk ke sistem tanpa aplikasi masyarakat perlu
 * sudah jadi. Lihat routes/api.php untuk daftar lengkap & contoh di README.
 *
 * Semua endpoint dibatasi rate-limit (throttle) di routes/api.php untuk
 * mencegah penyalahgunaan karena sifatnya publik/tanpa autentikasi.
 */
class PublicApiController extends Controller
{
    public function __construct(protected AnalitikService $analitik, protected WilayahService $wilayah) {}

    /** GET /api/public/peta — data wilayah + landmark untuk peta GIS publik (read-only, aman ditampilkan ke warga) */
    public function peta(StatusDaruratService $status, FloodVulnerabilityService $kerawanan)
    {
        $regions = Region::all(['id', 'name', 'latitude', 'longitude', 'boundary', 'risk_score', 'risk_status', 'dominant_issue']);
        $landmarks = \App\Models\Landmark::all(['name', 'category', 'latitude', 'longitude', 'description']);

        // Hanya jumlah per desa (kejadian darurat 24 jam terakhir); tanpa koordinat atau data pelapor
        $darurat = $status->daruratPerDesa();
        // Kerawanan banjir (analisis spasial AHP, data geografis) — null bila belum dihitung
        $flood = $kerawanan->floodPerDesa();
        $regions->each(function ($r) use ($darurat, $flood) {
            $r->darurat = $darurat[$r->id] ?? null;
            $f = $flood[$r->id] ?? null;
            $r->flood = $f ? array_diff_key($f, ['contributions' => true]) : null;
        });

        return response()->json([
            'regions' => $regions, 'landmarks' => $landmarks,
            // batas Kecamatan Ngemplak ([lat, lng]) — aplikasi bisa memakainya untuk membatasi peta & mengecek lokasi sebelum kirim
            'kecamatan' => ['boundary' => $this->wilayah->kecamatanRings(), 'bounds' => $this->wilayah->bounds()],
            // raster kerawanan banjir (PNG transparan, bounds format Leaflet [[lat_s, lng_w], [lat_n, lng_e]]) — null bila belum ada
            'flood_overlay' => $kerawanan->overlay(),
        ], 200, [], JSON_PRESERVE_ZERO_FRACTION); // 2.0 tetap 2.0 (bukan 2) agar aman di-parse sebagai double di Flutter
    }

    /** GET /api/public/kerawanan-banjir — hasil analisis AHP terbaru: faktor, bobot, matriks, konsistensi, tabel desa. */
    public function kerawananBanjir(FloodVulnerabilityService $kerawanan)
    {
        $laporan = $kerawanan->laporan();

        return response()->json($laporan
            ? ['available' => true] + $laporan
            : ['available' => false, 'message' => 'Analisis kerawanan banjir belum dihitung.', 'regions' => [], 'flood_overlay' => $kerawanan->overlay()], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Aturan koordinat pelapor: wajib & harus di dalam Kecamatan Ngemplak (kecuali validasi dimatikan di .env). */
    protected function lokasiRules(?string $outsideMessage = null): array
    {
        $required = config('wilayah.validasi_lokasi') ? 'required' : 'nullable';

        return [
            'latitude' => [$required, 'numeric', 'between:-90,90', new DalamKecamatanNgemplak($outsideMessage)],
            'longitude' => [$required, 'numeric', 'between:-180,180'],
        ];
    }

    protected function lokasiMessages(): array
    {
        return [
            'latitude.required' => 'Lokasi GPS wajib diaktifkan agar laporan dapat diverifikasi berada di Kecamatan Ngemplak.',
            'longitude.required' => 'Lokasi GPS wajib diaktifkan agar laporan dapat diverifikasi berada di Kecamatan Ngemplak.',
        ];
    }

    /** Desa ditentukan dari koordinat pelapor bila tersedia (lebih akurat daripada pilihan manual). */
    protected function regionIdFromLocation(array $data): ?int
    {
        if (! isset($data['latitude'], $data['longitude'])) return null;

        $desa = $this->wilayah->desaAt((float) $data['latitude'], (float) $data['longitude']);

        return $desa ? Region::where('name', $desa)->value('id') : null;
    }

    /** GET /api/public/laporan — feed laporan masyarakat publik (tanpa data sensitif) */
    public function laporanPublik()
    {
        $reports = CommunityReport::with('region:id,name')
            ->latest()->take(50)
            ->get(['id', 'region_id', 'title', 'category', 'status', 'created_at']);

        return response()->json(['data' => $reports]);
    }

    /**
     * POST /api/public/laporan — warga submit laporan dari aplikasi masyarakat.
     *
     * Aplikasi menanyakan dulu "Apakah Anda berada di wilayah Ngemplak?" dan mengirim jawabannya
     * sebagai `di_wilayah_ngemplak` (true/false, default true bila tidak dikirim):
     *  - true  : latitude & longitude wajib dan harus di dalam Kecamatan Ngemplak; desa ditentukan dari GPS.
     *  - false : pelapor di luar wilayah → wajib `address` (alamat lengkap lokasi kejadian) + `region_id`
     *            (desa lokasi kejadian). GPS pelapor tidak dipakai sebagai lokasi kejadian.
     */
    public function storeLaporan(Request $request)
    {
        // diterima sebagai true/false, 1/0, atau ya/tidak (form multipart mengirimnya sebagai teks)
        $jawaban = strtolower(trim((string) $request->input('di_wilayah_ngemplak')));
        if ($jawaban === '') $jawaban = 'ya'; // tidak dikirim (aplikasi versi lama) = dianggap di dalam wilayah
        $pilihan = ['1' => true, 'true' => true, 'ya' => true, 'yes' => true, '0' => false, 'false' => false, 'tidak' => false, 'no' => false];
        if (! array_key_exists($jawaban, $pilihan)) {
            throw ValidationException::withMessages(['di_wilayah_ngemplak' => 'Jawab "Ya" atau "Tidak" untuk pertanyaan "Apakah Anda berada di wilayah Ngemplak?".']);
        }
        $alamatManual = ! $pilihan[$jawaban];

        $lokasiRules = $alamatManual
            ? [
                'region_id' => 'required|exists:regions,id',
                'address' => 'required|string|min:10|max:255',
            ]
            : [
                'region_id' => 'nullable|exists:regions,id',
                'address' => 'nullable|string|max:255',
            ] + $this->lokasiRules('Lokasi Anda berada di luar wilayah Kecamatan Ngemplak, Boyolali. Jika Anda sedang di luar wilayah, pilih "Tidak" pada pertanyaan "Apakah Anda berada di wilayah Ngemplak?" lalu isi alamat lokasi kejadian secara manual.');

        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string|max:2000',
            'reporter_name' => 'nullable|string|max:100',
            'category' => 'required|string',
            // foto bukti opsional, dikirim sebagai multipart/form-data: photos[]=@file1.jpg&photos[]=@file2.jpg
            'photos' => 'nullable|array|max:5',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:4096',
        ] + $lokasiRules, $this->lokasiMessages() + [
            'region_id.required' => 'Pilih desa lokasi kejadian di Kecamatan Ngemplak.',
            'address.required' => 'Isi alamat lengkap lokasi kejadian di Kecamatan Ngemplak.',
            'address.min' => 'Alamat lokasi kejadian terlalu singkat, mohon tulis lebih lengkap (dukuh/RT/RW/patokan).',
        ]);

        $data['alamat_manual'] = $alamatManual;
        $data['region_id'] = ($alamatManual ? null : $this->regionIdFromLocation($data)) ?? $data['region_id'] ?? null;
        if (! $data['region_id']) {
            throw ValidationException::withMessages(['region_id' => 'Pilih desa lokasi kejadian.']);
        }

        $data['photos'] = collect($request->file('photos', []))
            ->map(fn ($file) => $file->store('laporan', 'public'))
            ->all() ?: null;

        $sentiment = $this->analitik->classifySentiment($data['body']);

        $report = CommunityReport::create($data + [
            'sentiment' => $sentiment,
            'priority' => $this->analitik->priorityFromSentiment($sentiment, $data['category']),
            'source' => 'community_app',
        ]);

        return response()->json([
            'message' => 'Laporan berhasil dikirim. Simpan kode pelacakan untuk cek status.',
            'tracking_code' => $report->tracking_code,
        ], 201);
    }

    /** GET /api/public/laporan/lacak/{kode} — warga cek status laporannya tanpa login */
    public function lacakLaporan(string $kode)
    {
        $report = CommunityReport::where('tracking_code', $kode)->first(['title', 'status', 'category', 'created_at']);
        return $report ? response()->json(['data' => $report]) : response()->json(['message' => 'Kode pelacakan tidak ditemukan.'], 404);
    }

    /** POST /api/public/survei — warga isi survei kepuasan dari aplikasi masyarakat */
    public function storeSurvei(Request $request)
    {
        $data = $request->validate([
            'region_id' => 'required|exists:regions,id',
            'respondent_name' => 'required|string|max:100',
            'score_keamanan' => 'required|integer|min:0|max:100',
            'score_respon' => 'required|integer|min:0|max:100',
            'score_petugas' => 'required|integer|min:0|max:100',
            'score_transparansi' => 'required|integer|min:0|max:100',
            'comment' => 'nullable|string|max:1000',
        ]);

        $data['channel'] = 'mobile';
        $data['sentiment'] = $data['comment'] ?? null ? $this->analitik->classifySentiment($data['comment']) : 'Netral';

        SurveyResponse::create($data);

        return response()->json(['message' => 'Terima kasih atas partisipasi Anda.'], 201);
    }
}
