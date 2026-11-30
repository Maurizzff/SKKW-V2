<?php

/*
|--------------------------------------------------------------------------
| Analisis Pemetaan Kerawanan Banjir (AHP + Weighted Overlay)
|--------------------------------------------------------------------------
| Data geografis diolah di luar aplikasi (DEMNAS + jaringan sungai OSM, script
| database/data/gis/ahp_gis.py). Aplikasi membaca rata-rata skor per desa dari
| zonal_desa.csv lalu menghitung bobot AHP, indeks, dan kelas kerawanan.
*/

return [

    // Folder sumber data GIS (jangan ubah isi file di dalamnya; ganti file lalu jalankan skkw:import-gis)
    'gis_dir' => env('KERAWANAN_GIS_DIR', database_path('data/gis')),

    'file' => [
        'csv' => 'zonal_desa.csv',
        'ambang' => 'ambang_kelas.json',
        'overlay_png' => 'kerawanan_banjir.png',
        'overlay_bounds' => 'kerawanan_banjir_bounds.json',
    ],

    // Folder tujuan di disk 'public' (storage/app/public/gis → URL /storage/gis/...)
    'storage_dir' => 'gis',

    // Kelas kerawanan dari indeks 1–5: indeks <= rendah_maks Rendah; <= sedang_maks Sedang; selebihnya Tinggi
    'kelas' => [
        'rendah_maks' => 2.33,
        'sedang_maks' => 3.66,
    ],

    // Matriks dengan CR >= nilai ini ditolak (Saaty)
    'cr_maks' => 0.10,

    // Random Index Saaty per ukuran matriks n
    'ri' => [1 => 0.0, 2 => 0.0, 3 => 0.58, 4 => 0.90, 5 => 1.12],

    'sumber_data' => 'DEMNAS (BIG) dan jaringan sungai OpenStreetMap, diolah dengan proyeksi UTM 49S (EPSG:32749), resolusi 8 m.',
];
