<?php

namespace App\Services;

/**
 * WilayahService
 * --------------
 * Batas administratif Kecamatan Ngemplak, Kabupaten Boyolali beserta 12 desanya,
 * diambil dari OpenStreetMap (relation 9678191, lisensi ODbL) dan disimpan di
 * database/data/ngemplak_boundaries.json. Dipakai untuk:
 *  - membatasi tampilan peta GIS hanya pada wilayah kecamatan, dan
 *  - menolak laporan yang lokasinya di luar Kecamatan Ngemplak.
 *
 * Semua koordinat berformat [lat, lng].
 */
class WilayahService
{
    protected static ?array $data = null;

    protected function data(): array
    {
        return static::$data ??= json_decode(file_get_contents(database_path('data/ngemplak_boundaries.json')), true);
    }

    /** Poligon batas kecamatan (array ring, ring pertama = batas utama). */
    public function kecamatanRings(): array
    {
        return $this->data()['kecamatan']['rings'];
    }

    /** Data batas tiap desa: ['Sawahan' => ['rings' => ..., 'centroid' => [lat, lng], 'area_km2' => ...], ...] */
    public function desa(): array
    {
        return $this->data()['desa'];
    }

    /** [[minLat, minLng], [maxLat, maxLng]] — dipakai untuk fitBounds/maxBounds peta. */
    public function bounds(): array
    {
        $points = array_merge(...$this->kecamatanRings());
        $lats = array_column($points, 0);
        $lngs = array_column($points, 1);

        return [[min($lats), min($lngs)], [max($lats), max($lngs)]];
    }

    public function inKecamatan(float $lat, float $lng): bool
    {
        return $this->inRings($lat, $lng, $this->kecamatanRings());
    }

    /** Nama desa tempat titik berada, atau null bila di luar Kecamatan Ngemplak. */
    public function desaAt(float $lat, float $lng): ?string
    {
        foreach ($this->desa() as $name => $desa) {
            if ($this->inRings($lat, $lng, $desa['rings'])) return $name;
        }

        return null;
    }

    protected function inRings(float $lat, float $lng, array $rings): bool
    {
        foreach ($rings as $ring) {
            if ($this->inRing($lat, $lng, $ring)) return true;
        }

        return false;
    }

    /** Ray casting point-in-polygon. */
    protected function inRing(float $lat, float $lng, array $ring): bool
    {
        $inside = false;
        for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
            [$yi, $xi] = $ring[$i];
            [$yj, $xj] = $ring[$j];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
