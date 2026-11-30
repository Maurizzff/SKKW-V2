<?php

namespace App\Services;

use App\Models\Region;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Integrasi cuaca (BMKG / OpenWeatherMap) untuk konteks GIS & faktor risiko bencana.
 * Provider dipilih lewat .env: WEATHER_PROVIDER=bmkg | openweather
 * Catatan: Google tidak menyediakan REST API cuaca publik resmi untuk developer,
 * sehingga OpenWeatherMap dipakai sebagai pembanding/uji coba (berbasis lat/long).
 */
class WeatherService
{
    protected string $provider;

    public function __construct()
    {
        $this->provider = config('services.weather.provider', 'openweather');
    }

    public function forRegion(Region $region): ?array
    {
        $cacheKey = "weather:{$region->id}:{$this->provider}";

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($region) {
            $result = $this->provider === 'bmkg' ? $this->fetchFromBmkg($region) : $this->fetchFromOpenWeather($region);

            if ($result) {
                $region->update([
                    'weather_temp_c' => $result['temp_c'],
                    'weather_condition' => $result['condition'],
                    'weather_rain_mm' => $result['rain_mm'],
                    'weather_updated_at' => now(),
                ]);
            }
            return $result;
        });
    }

    public function forAllRegions(): array
    {
        return Region::all()->mapWithKeys(fn (Region $r) => [$r->id => $this->forRegion($r)])->toArray();
    }

    protected function fetchFromOpenWeather(Region $region): ?array
    {
        $apiKey = config('services.weather.openweather_key');
        if (! $apiKey) { Log::warning('OPENWEATHER_API_KEY belum diset'); return null; }

        try {
            $response = Http::timeout(8)->get('https://api.openweathermap.org/data/2.5/weather', [
                'lat' => $region->latitude, 'lon' => $region->longitude,
                'appid' => $apiKey, 'units' => 'metric', 'lang' => 'id',
            ]);
            if (! $response->successful()) return null;
            $data = $response->json();

            return [
                'provider' => 'openweather',
                'temp_c' => $data['main']['temp'] ?? null,
                'condition' => $data['weather'][0]['description'] ?? null,
                'rain_mm' => $data['rain']['1h'] ?? 0,
                'humidity' => $data['main']['humidity'] ?? null,
                'wind_speed' => $data['wind']['speed'] ?? null,
            ];
        } catch (\Throwable $e) { Log::error('OpenWeather fetch failed: '.$e->getMessage()); return null; }
    }

    protected function fetchFromBmkg(Region $region): ?array
    {
        $areaCode = config("services.weather.bmkg_area_codes.{$region->slug}");
        if (! $areaCode) { Log::warning("Kode wilayah BMKG untuk {$region->name} belum diset"); return null; }

        try {
            $response = Http::timeout(8)->get('https://api.bmkg.go.id/publik/prakiraan-cuaca', ['adm4' => $areaCode]);
            if (! $response->successful()) return null;
            $latest = data_get($response->json(), 'data.0.cuaca.0.0');
            if (! $latest) return null;

            return [
                'provider' => 'bmkg',
                'temp_c' => $latest['t'] ?? null,
                'condition' => $latest['weather_desc'] ?? null,
                'rain_mm' => $latest['tp'] ?? 0,
                'humidity' => $latest['hu'] ?? null,
                'wind_speed' => $latest['ws'] ?? null,
            ];
        } catch (\Throwable $e) { Log::error('BMKG fetch failed: '.$e->getMessage()); return null; }
    }

    public function weatherRiskFactor(Region $region): int
    {
        $w = $this->forRegion($region);
        if (! $w) return 0;
        $risk = 0;
        if (($w['rain_mm'] ?? 0) >= 20) $risk += 15;
        elseif (($w['rain_mm'] ?? 0) >= 5) $risk += 5;
        if (($w['wind_speed'] ?? 0) >= 10) $risk += 10;
        return min($risk, 25);
    }
}
