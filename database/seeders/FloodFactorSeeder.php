<?php

namespace Database\Seeders;

use App\Models\AhpComparison;
use App\Models\FloodFactor;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Faktor kerawanan banjir, ambang kelas skor (dari ambang_kelas.json), dan matriks AHP default.
 * Aman dijalankan ulang: status aktif & nilai perbandingan yang sudah diubah admin tidak ditimpa;
 * ambang kelas selalu disamakan dengan ambang_kelas.json.
 */
class FloodFactorSeeder extends Seeder
{
    /** kolom_mentah = kunci di ambang_kelas.json dan akhiran kolom nilai mentah di CSV (mean_<kolom_mentah>). */
    public const FAKTOR = [
        ['kode' => 'jarak', 'nama' => 'Jarak ke sungai', 'satuan' => 'm', 'kolom_mentah' => 'jarak_sungai_m', 'urutan' => 1, 'aktif' => true],
        ['kode' => 'elevasi', 'nama' => 'Elevasi', 'satuan' => 'm', 'kolom_mentah' => 'elevasi_m', 'urutan' => 2, 'aktif' => true],
        ['kode' => 'lereng', 'nama' => 'Kemiringan lereng', 'satuan' => '%', 'kolom_mentah' => 'lereng_persen', 'urutan' => 3, 'aktif' => false],
        ['kode' => 'lahan', 'nama' => 'Tutupan lahan', 'satuan' => null, 'kolom_mentah' => null, 'urutan' => 4, 'aktif' => false,
            'keterangan' => 'Belum ada data; faktor tidak dapat diaktifkan selama kolom mean_skor_lahan kosong.'],
    ];

    /** [faktor A, faktor B, nilai A terhadap B] — skala Saaty. */
    public const PERBANDINGAN = [
        ['jarak', 'elevasi', 2],
        ['jarak', 'lereng', 3],
        ['elevasi', 'lereng', 2],
        ['jarak', 'lahan', 4],
        ['elevasi', 'lahan', 3],
        ['lereng', 'lahan', 2],
    ];

    public function run(): void
    {
        $path = rtrim(config('kerawanan.gis_dir'), '/\\').DIRECTORY_SEPARATOR.config('kerawanan.file.ambang');
        if (! is_file($path)) {
            throw new RuntimeException("File ambang kelas tidak ditemukan: {$path}");
        }
        $ambang = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        $factors = [];
        foreach (self::FAKTOR as $f) {
            $def = $ambang[$f['kolom_mentah'] ?? ''] ?? null;

            $factor = FloodFactor::firstOrCreate(['kode' => $f['kode']], $f);
            $factor->update([
                'nama' => $f['nama'], 'satuan' => $f['satuan'], 'kolom_mentah' => $f['kolom_mentah'], 'urutan' => $f['urutan'],
                'keterangan' => $def ? ($def['metode'] ?? $def['aturan'] ?? 'x < b1 → 5; b1 ≤ x < b2 → 4; b2 ≤ x < b3 → 3; b3 ≤ x < b4 → 2; x ≥ b4 → 1')
                    : ($f['keterangan'] ?? null),
            ]);

            $factor->classes()->delete();
            if ($def) {
                foreach ($this->kelas($def['batas'], $def['skor']) as $k) {
                    $factor->classes()->create($k);
                }
            }

            $factors[$f['kode']] = $factor;
        }

        foreach (self::PERBANDINGAN as [$a, $b, $nilai]) {
            AhpComparison::firstOrCreate(
                ['faktor_a_id' => $factors[$a]->id, 'faktor_b_id' => $factors[$b]->id],
                ['nilai' => $nilai],
            );
        }
    }

    /**
     * batas [b1..b4] + skor [s0..s4] → 5 kelas:
     * x < b1 → s0; b1 ≤ x < b2 → s1; …; x ≥ b4 → s4.
     */
    protected function kelas(array $batas, array $skor): array
    {
        if (count($skor) !== count($batas) + 1) {
            throw new RuntimeException('Jumlah skor harus = jumlah batas + 1 di ambang_kelas.json');
        }

        $out = [];
        foreach ($skor as $i => $s) {
            $out[] = [
                'batas_bawah' => $i === 0 ? null : (float) $batas[$i - 1],
                'batas_atas' => $i === count($batas) ? null : (float) $batas[$i],
                'skor' => (int) $s,
            ];
        }

        return $out;
    }
}
