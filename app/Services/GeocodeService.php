<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Reverse-geocoding (klik peta -> alamat) via Nominatim/OpenStreetMap, gratis tanpa API key. */
class GeocodeService
{
    public function reverse(float $lat, float $lon): ?array
    {
        $cacheKey = 'geocode:'.round($lat, 5).':'.round($lon, 5);

        return Cache::remember($cacheKey, now()->addDays(7), function () use ($lat, $lon) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'SKKW-Ngemplak-Capstone/1.0 (contact: admin@skkw-ngemplak.go.id)',
                ])->timeout(8)->get('https://nominatim.openstreetmap.org/reverse', [
                    'lat' => $lat, 'lon' => $lon, 'format' => 'json', 'addressdetails' => 1, 'accept-language' => 'id',
                ]);
                if (! $response->successful()) return null;
                $data = $response->json();

                return [
                    'formatted_address' => $data['display_name'] ?? null,
                    'desa' => $data['address']['village'] ?? $data['address']['suburb'] ?? null,
                    'kecamatan' => $data['address']['suburb'] ?? $data['address']['county'] ?? null,
                    'jalan' => $data['address']['road'] ?? null,
                    'raw' => $data['address'] ?? [],
                ];
            } catch (\Throwable $e) { Log::error('Reverse geocode failed: '.$e->getMessage()); return null; }
        });
    }
}
