<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PublicApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Publik untuk Aplikasi Masyarakat (dibangun terpisah nanti)
|--------------------------------------------------------------------------
| Endpoint-endpoint ini SENGAJA tidak memerlukan login (guest), karena
| akan dipanggil langsung oleh Aplikasi Masyarakat. Dibatasi rate-limit
| agar tidak disalahgunakan karena sifatnya publik.
|
| Cara tes sekarang (sebelum Aplikasi Masyarakat jadi), pakai curl/Postman:
|
|   curl -X POST http://localhost:8000/api/public/laporan \
|     -H "Content-Type: application/json" \
|     -d '{"region_id":1,"title":"Lampu jalan mati","body":"Sudah 3 hari mati, warga khawatir kriminalitas","category":"Infrastruktur","reporter_name":"Budi","latitude":-7.531,"longitude":110.758}'
|
|   # dengan foto bukti (maks. 5 foto, jpg/png/webp, masing-masing <= 4 MB):
|   curl -X POST http://localhost:8000/api/public/laporan \
|     -H "Accept: application/json" \
|     -F region_id=1 -F title="Jalan berlubang" -F body="Lubang besar di depan balai desa" \
|     -F category=Infrastruktur -F "photos[]=@foto1.jpg" -F "photos[]=@foto2.jpg"
*/

Route::prefix('public')->middleware('throttle:30,1')->group(function () {
    Route::get('/peta', [PublicApiController::class, 'peta']);
    Route::get('/kerawanan-banjir', [PublicApiController::class, 'kerawananBanjir']);
    Route::get('/laporan', [PublicApiController::class, 'laporanPublik']);
    Route::post('/laporan', [PublicApiController::class, 'storeLaporan'])->middleware('throttle:10,1');
    Route::get('/laporan/lacak/{kode}', [PublicApiController::class, 'lacakLaporan']);
    Route::post('/survei', [PublicApiController::class, 'storeSurvei'])->middleware('throttle:10,1');
});

/*
|--------------------------------------------------------------------------
| API v1 — Aplikasi Masyarakat dengan login (token Sanctum)
|--------------------------------------------------------------------------
| Akun demo dibuat lewat: php artisan db:seed --class=MasyarakatDemoSeeder
|
|   curl -X POST http://localhost:8000/api/v1/login \
|     -H "Accept: application/json" -H "Content-Type: application/json" \
|     -d '{"login":"081234560001","password":"warga12345"}'
*/

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');

    Route::middleware(['auth:sanctum', 'role:masyarakat'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});
