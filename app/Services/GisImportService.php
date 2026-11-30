<?php

namespace App\Services;

use App\Models\FloodFactor;
use App\Models\Region;
use App\Models\RegionFloodData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Import hasil olahan GIS (zonal_desa.csv + raster overlay) ke database & storage publik.
 *
 * Semua isi CSV divalidasi lebih dulu; bila ada satu masalah, TIDAK ada data yang ditulis.
 * Idempoten: menjalankan ulang dengan file yang sama menghasilkan isi tabel yang sama.
 */
class GisImportService
{
    /**
     * @return array{desa: int, faktor_kosong: array<int, string>, overlay: bool, pesan: array<int, string>}
     *
     * @throws RuntimeException pesan siap ditampilkan ke admin
     */
    public function import(?string $dir = null): array
    {
        $dir = rtrim($dir ?? config('kerawanan.gis_dir'), '/\\');
        $csvPath = $dir.DIRECTORY_SEPARATOR.config('kerawanan.file.csv');

        if (! is_file($csvPath)) {
            throw new RuntimeException("File {$csvPath} tidak ditemukan.");
        }

        $factors = FloodFactor::urut()->get();
        if ($factors->isEmpty()) {
            throw new RuntimeException('Tabel flood_factors masih kosong. Jalankan dulu: php artisan db:seed --class=FloodFactorSeeder');
        }

        [$header, $rows] = $this->bacaCsv($csvPath);
        $data = $this->validasi($header, $rows, $factors);

        $now = now();
        $sumber = config('kerawanan.file.csv');
        DB::transaction(function () use ($data, $now, $sumber) {
            foreach ($data as $regionId => $d) {
                RegionFloodData::updateOrCreate(['region_id' => $regionId], $d + ['sumber_file' => $sumber, 'imported_at' => $now]);
            }
        });

        $faktorKosong = $factors->filter(fn ($f) => collect($data)->contains(fn ($d) => $d['skor'][$f->kode] === null))
            ->pluck('kode')->values()->all();

        $pesan = [];
        $overlay = $this->salinOverlay($dir, $pesan);

        return ['desa' => count($data), 'faktor_kosong' => $faktorKosong, 'overlay' => $overlay, 'pesan' => $pesan];
    }

    /** Nama desa dibandingkan tanpa membedakan huruf besar/kecil dan spasi. */
    public static function normalisasiNama(string $nama): string
    {
        return preg_replace('/\s+/u', '', mb_strtolower(trim($nama)));
    }

    protected function bacaCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        $header = fgetcsv($fh, escape: '\\');
        if (! $header) {
            fclose($fh);
            throw new RuntimeException("File {$path} kosong.");
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);

        $rows = [];
        $line = 1;
        while (($r = fgetcsv($fh, escape: '\\')) !== false) {
            $line++;
            if ($r === [null] || implode('', array_map('trim', $r)) === '') continue; // baris kosong
            if (count($r) !== count($header)) {
                fclose($fh);
                throw new RuntimeException("Baris {$line}: jumlah kolom ".count($r).', seharusnya '.count($header).'.');
            }
            $rows[$line] = array_combine($header, array_map('trim', $r));
        }
        fclose($fh);

        return [$header, $rows];
    }

    /** @return array<int, array{skor: array, nilai_mentah: array}> region_id => data */
    protected function validasi(array $header, array $rows, $factors): array
    {
        if (! in_array('nama_desa', $header, true)) {
            throw new RuntimeException('Kolom nama_desa tidak ada di CSV.');
        }

        $wajib = $factors->where('aktif', true)->map->kolomSkor()->reject(fn ($k) => in_array($k, $header, true));
        if ($wajib->isNotEmpty()) {
            throw new RuntimeException('Kolom skor faktor aktif tidak ada di CSV: '.$wajib->implode(', ').'.');
        }

        $regions = Region::all(['id', 'name'])->keyBy(fn ($r) => self::normalisasiNama($r->name));
        $kolomMentah = array_values(array_filter($header, fn ($h) => str_starts_with($h, 'mean_') && ! str_starts_with($h, 'mean_skor_')));

        $hasil = [];
        $tidakCocok = [];
        $duplikat = [];
        $errors = [];

        foreach ($rows as $line => $row) {
            $nama = $row['nama_desa'];
            $region = $regions[self::normalisasiNama($nama)] ?? null;
            if (! $region) {
                $tidakCocok[] = $nama;
                continue;
            }
            if (isset($hasil[$region->id])) {
                $duplikat[] = $nama;
                continue;
            }

            $skor = [];
            foreach ($factors as $f) {
                $v = $row[$f->kolomSkor()] ?? '';
                if ($v === '') {
                    $skor[$f->kode] = null;
                } elseif (! is_numeric($v) || (float) $v < 1 || (float) $v > 5) {
                    $errors[] = "Baris {$line} ({$nama}): {$f->kolomSkor()} = \"{$v}\" bukan angka 1–5.";
                } else {
                    $skor[$f->kode] = (float) $v;
                }
            }

            $mentah = [];
            foreach ($kolomMentah as $k) {
                $v = $row[$k];
                if ($v !== '' && ! is_numeric($v)) {
                    $errors[] = "Baris {$line} ({$nama}): {$k} = \"{$v}\" bukan angka.";
                }
                $mentah[substr($k, 5)] = $v === '' ? null : (float) $v; // mean_jarak_sungai_m → jarak_sungai_m
            }

            $hasil[$region->id] = ['skor' => $skor, 'nilai_mentah' => $mentah];
        }

        if ($tidakCocok) {
            $errors[] = 'Nama desa di CSV tidak cocok dengan tabel regions: '.implode(', ', $tidakCocok).'.';
        }
        if ($duplikat) {
            $errors[] = 'Desa muncul lebih dari sekali di CSV: '.implode(', ', array_unique($duplikat)).'.';
        }
        $kurang = $regions->reject(fn ($r) => isset($hasil[$r->id]))->pluck('name');
        if ($kurang->isNotEmpty()) {
            $errors[] = 'CSV hanya memuat '.count($hasil).' dari '.$regions->count().' desa. Desa yang belum ada: '.$kurang->implode(', ').'.';
        }

        if ($errors) {
            throw new RuntimeException("Import dibatalkan, tidak ada data yang disimpan:\n- ".implode("\n- ", $errors));
        }

        return $hasil;
    }

    /** Salin PNG + bounds ke disk publik. Bila PNG tidak ada, overlay lama dihapus agar tidak menampilkan raster yang tidak sesuai. */
    protected function salinOverlay(string $dir, array &$pesan): bool
    {
        $disk = Storage::disk('public');
        $tujuan = config('kerawanan.storage_dir');
        $png = config('kerawanan.file.overlay_png');
        $bounds = config('kerawanan.file.overlay_bounds');
        $srcPng = $dir.DIRECTORY_SEPARATOR.$png;
        $srcBounds = $dir.DIRECTORY_SEPARATOR.$bounds;

        $masalah = null;
        if (! is_file($srcPng)) {
            $masalah = "{$png} tidak ditemukan";
        } elseif (file_get_contents($srcPng, length: 8) !== "\x89PNG\r\n\x1a\n") {
            $masalah = "{$png} bukan file PNG";
        } elseif (! is_file($srcBounds)) {
            $masalah = "{$bounds} tidak ditemukan";
        } elseif (! self::boundsValid(json_decode(file_get_contents($srcBounds), true)['bounds'] ?? null)) {
            $masalah = "{$bounds} tidak berisi bounds [[lat_s, lng_w], [lat_n, lng_e]] yang valid";
        }

        if ($masalah) {
            $disk->delete(["{$tujuan}/{$png}", "{$tujuan}/{$bounds}"]);
            $pesan[] = "Overlay raster dilewati: {$masalah}. Peta tetap jalan tanpa lapisan raster.";

            return false;
        }

        $disk->put("{$tujuan}/{$png}", file_get_contents($srcPng));
        $disk->put("{$tujuan}/{$bounds}", file_get_contents($srcBounds));

        if (! file_exists(public_path('storage'))) {
            $pesan[] = 'Link public/storage belum ada. Jalankan: php artisan storage:link';
        }

        return true;
    }

    public static function boundsValid($b): bool
    {
        if (! is_array($b) || count($b) !== 2 || ! is_array($b[0] ?? null) || ! is_array($b[1] ?? null)) return false;
        [[$s, $w], [$n, $e]] = [array_values($b[0]), array_values($b[1])];
        foreach ([$s, $w, $n, $e] as $v) if (! is_numeric($v)) return false;

        return $s >= -90 && $n <= 90 && $s < $n && $w >= -180 && $e <= 180 && $w < $e;
    }
}
