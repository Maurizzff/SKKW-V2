<?php

return [
    /*
    | Tolak laporan dari aplikasi masyarakat bila koordinat pelapor berada di luar
    | batas Kecamatan Ngemplak, Boyolali (lihat App\Services\WilayahService).
    | Set WILAYAH_VALIDASI_LOKASI=false HANYA untuk pengujian dari luar wilayah.
    */
    'validasi_lokasi' => env('WILAYAH_VALIDASI_LOKASI', true),
];
