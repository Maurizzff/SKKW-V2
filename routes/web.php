<?php

use App\Http\Controllers\CommunityReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GeocodeController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\KerawananBanjirController;
use App\Http\Controllers\PetaWilayahController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

// Hanya akun admin yang boleh masuk panel web (akun masyarakat ditolak)
Route::middleware(['auth', 'verified', 'role:admin_kecamatan,admin_polsek,admin_damkar'])->group(function () {

    Route::get('/', fn () => redirect()->route('dashboard'));

    // 1. Dashboard Utama (Risk Index + Decision Support + Analitik)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/chart-data', [DashboardController::class, 'chartData'])->name('dashboard.chart-data');

    // 2. Peta Wilayah (GIS Interactive Map, real-time, landmark, cuaca, laporan warga)
    Route::get('/peta-wilayah', [PetaWilayahController::class, 'index'])->name('peta.index');
    Route::get('/api/peta/geojson', [PetaWilayahController::class, 'geoJson'])->name('peta.geojson');
    Route::get('/api/peta/landmarks', [PetaWilayahController::class, 'landmarksJson'])->name('peta.landmarks');
    Route::get('/api/peta/laporan-warga', [PetaWilayahController::class, 'communityReportsJson'])->name('peta.community-reports');
    Route::get('/api/peta/realtime', [PetaWilayahController::class, 'realtime'])->name('peta.realtime');
    Route::get('/api/peta/alamat', [PetaWilayahController::class, 'alamat'])->name('peta.alamat');
    Route::get('/api/cuaca', [WeatherController::class, 'all'])->name('cuaca.all');
    Route::get('/api/cuaca/{region}', [WeatherController::class, 'show'])->name('cuaca.show');
    Route::get('/api/geocode', [GeocodeController::class, 'reverse'])->name('geocode.reverse');

    // 3. Data Kejadian (Log Management)
    Route::get('/data-kejadian', [IncidentController::class, 'index'])->name('kejadian.index');
    Route::get('/data-kejadian/terbaru', [IncidentController::class, 'latest'])->name('kejadian.latest');
    Route::get('/data-kejadian/{incident}', [IncidentController::class, 'show'])->name('kejadian.show');
    Route::patch('/data-kejadian/{incident}', [IncidentController::class, 'update'])->name('kejadian.update');

    // 4. Laporan Masyarakat (moderasi + analisis sentimen)
    Route::get('/laporan-masyarakat', [CommunityReportController::class, 'index'])->name('laporan.index');
    Route::post('/laporan-masyarakat', [CommunityReportController::class, 'store'])->name('laporan.store');
    Route::get('/laporan-masyarakat/{communityReport}', [CommunityReportController::class, 'show'])->name('laporan.show');
    Route::patch('/laporan-masyarakat/{communityReport}/assign', [CommunityReportController::class, 'assign'])->name('laporan.assign');
    Route::patch('/laporan-masyarakat/{communityReport}/resolve', [CommunityReportController::class, 'resolve'])->name('laporan.resolve');

    // 5. Survei Kepuasan
    Route::get('/survei-kepuasan', [SurveyController::class, 'index'])->name('survei.index');
    Route::post('/survei-kepuasan', [SurveyController::class, 'store'])->name('survei.store');

    // 6. Analisis Pemetaan Kerawanan Banjir (AHP + Weighted Overlay, data geografis)
    Route::get('/kerawanan-banjir', [KerawananBanjirController::class, 'index'])->name('kerawanan.index');
    Route::get('/kerawanan-banjir/export', [KerawananBanjirController::class, 'export'])->name('kerawanan.export');
    Route::post('/kerawanan-banjir/hitung', [KerawananBanjirController::class, 'hitung'])->name('kerawanan.hitung');
    Route::patch('/kerawanan-banjir/faktor', [KerawananBanjirController::class, 'faktor'])->name('kerawanan.faktor');
});
