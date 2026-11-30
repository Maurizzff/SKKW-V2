<?php

use App\Models\Region;
use App\Services\WilayahService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Ganti poligon perkiraan (persegi ~700m) dan titik tengah desa dengan batas administratif
     * asli dari OpenStreetMap (database/data/ngemplak_boundaries.json). Sebagian titik tengah lama
     * bahkan berada di luar Kecamatan Ngemplak.
     */
    public function up(): void
    {
        foreach (app(WilayahService::class)->desa() as $name => $desa) {
            Region::where('name', $name)->update([
                'boundary' => json_encode($desa['rings'][0]),
                'latitude' => $desa['centroid'][0],
                'longitude' => $desa['centroid'][1],
                'area_km2' => $desa['area_km2'],
            ]);
        }
    }

    public function down(): void
    {
        // data perkiraan lama tidak disimpan; batas OSM tetap dipakai
    }
};
