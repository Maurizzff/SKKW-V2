<?php

namespace App\Console\Commands;

use App\Services\GisImportService;
use Illuminate\Console\Command;
use RuntimeException;

class ImportGisCommand extends Command
{
    protected $signature = 'skkw:import-gis {--dir= : Folder data GIS (default: config kerawanan.gis_dir = database/data/gis)}';

    protected $description = 'Import zonal_desa.csv ke region_flood_data dan salin raster kerawanan banjir ke storage publik (aman dijalankan ulang)';

    public function handle(GisImportService $importer): int
    {
        try {
            $hasil = $importer->import($this->option('dir'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Data GIS {$hasil['desa']} desa berhasil diimpor ke region_flood_data.");
        if ($hasil['faktor_kosong']) {
            $this->warn('Faktor tanpa data (tidak dapat diaktifkan): '.implode(', ', $hasil['faktor_kosong']).'.');
        }
        $this->line($hasil['overlay'] ? 'Overlay raster disalin ke storage/app/public/'.config('kerawanan.storage_dir').'/.' : '');
        foreach ($hasil['pesan'] as $p) {
            $this->warn($p);
        }

        return self::SUCCESS;
    }
}
