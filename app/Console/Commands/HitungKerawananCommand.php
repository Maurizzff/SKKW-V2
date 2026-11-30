<?php

namespace App\Console\Commands;

use App\Exceptions\KerawananException;
use App\Models\FloodFactor;
use App\Services\FloodVulnerabilityService;
use Illuminate\Console\Command;

class HitungKerawananCommand extends Command
{
    protected $signature = 'skkw:hitung-kerawanan';

    protected $description = 'Hitung bobot AHP dari faktor aktif, indeks & kelas kerawanan banjir 12 desa, lalu simpan hasilnya';

    public function handle(FloodVulnerabilityService $service): int
    {
        try {
            $hasil = $service->hitungDanSimpan();
        } catch (KerawananException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $nama = FloodFactor::pluck('nama', 'kode');
        $f = fn (float $v, int $d = 3) => number_format($v, $d, ',', '.');

        $this->info("Hasil AHP #{$hasil->id} tersimpan.");
        $this->line('Bobot: '.collect($hasil->bobot)->map(fn ($w, $k) => "{$k} = ".$f($w))->implode(', '));
        $this->line('λmax = '.$f($hasil->lambda_max, 4).' | CI = '.$f($hasil->ci, 4).' | CR = '.$f($hasil->cr, 4)
            .(count($hasil->faktor) <= 2 ? ' (matriks 2×2 selalu konsisten, CR = 0)' : ''));

        $this->table(
            ['Desa', 'Indeks', 'Kelas', 'Faktor dominan'],
            $hasil->scores->sortByDesc('indeks')->map(fn ($s) => [
                $s->region->name, $f($s->indeks), ucfirst($s->kelas), $nama[$s->faktor_dominan] ?? $s->faktor_dominan,
            ])->values()->all(),
        );

        return self::SUCCESS;
    }
}
