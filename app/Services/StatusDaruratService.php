<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\Region;
use Carbon\Carbon;

/**
 * Status DARURAT & kasus aktif per desa — dipakai peta admin (PetaWilayahController) dan peta publik
 * (PublicApiController) agar keduanya menandai desa yang sama.
 *
 * Hanya kasus yang TITIKNYA TAMPIL DI PETA yang dihitung, dan desanya ditentukan dari lokasi titik itu
 * (bukan dari pilihan desa pelapor). Dengan begitu warna area selalu sejalan dengan titik yang terlihat:
 * laporan tanpa koordinat, atau yang GPS-nya di luar Kecamatan Ngemplak, tidak mewarnai desa mana pun.
 */
class StatusDaruratService
{
    /** Jendela waktu kejadian darurat yang membuat area desa ditandai merah di peta. */
    public const DARURAT_JAM = 24;

    protected ?array $regionIds = null;

    public function __construct(protected WilayahService $wilayah) {}

    /**
     * Desa berstatus DARURAT: punya kejadian keparahan tinggi (mis. laporan warga prioritas tinggi)
     * yang belum selesai, dalam DARURAT_JAM terakhir.
     *
     * @param  array<int, string>|null  $categories  null = semua kategori (peta publik)
     * @return array<int, array{kejadian: int}> region_id => jumlah
     */
    public function daruratPerDesa(?array $categories = null): array
    {
        $since = now()->subHours(self::DARURAT_JAM);

        return $this->desaKejadianAktif($categories, $since, hanyaKeparahanTinggi: true)
            ->countBy()
            ->map(fn ($n) => ['kejadian' => (int) $n])
            ->all();
    }

    /**
     * Jumlah kasus yang BELUM selesai per desa (kejadian 30 hari terakhir).
     *
     * @param  array<int, string>|null  $categories
     * @return array<int, int> region_id => jumlah
     */
    public function kasusAktifPerDesa(?array $categories = null): array
    {
        return $this->desaKejadianAktif($categories, now()->subDays(30))
            ->countBy()->all();
    }

    /** region_id tiap kejadian aktif yang punya titik di peta (satu elemen per kejadian). */
    protected function desaKejadianAktif(?array $categories, Carbon $since, bool $hanyaKeparahanTinggi = false)
    {
        return Incident::with('communityReport')
            ->where('status', '!=', 'selesai')->where('occurred_at', '>=', $since)
            ->when($hanyaKeparahanTinggi, fn ($q) => $q->where('severity', 'tinggi'))
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->get()
            ->map(function (Incident $i) {
                $report = $i->communityReport;

                // laporan beralamat manual tampil di titik tengah desa yang dipilih pelapor
                if ($report?->alamat_manual) return $i->region_id;

                // titik laporan warga = GPS pelapor; kejadian lain = koordinat kejadian
                $lat = $report ? $report->latitude : $i->latitude;
                $lng = $report ? $report->longitude : $i->longitude;

                return $this->regionIdAt($lat, $lng);
            })
            ->filter()->values();
    }

    /** Desa tempat titik berada, atau null bila tanpa koordinat / di luar Kecamatan Ngemplak. */
    protected function regionIdAt($lat, $lng): ?int
    {
        if (! is_numeric($lat) || ! is_numeric($lng) || (float) $lat == 0.0) return null;

        $desa = $this->wilayah->desaAt((float) $lat, (float) $lng);
        $this->regionIds ??= Region::pluck('id', 'name')->all();

        return $desa ? ($this->regionIds[$desa] ?? null) : null;
    }
}
