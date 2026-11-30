<?php

namespace App\Http\Controllers;

use App\Models\Incident; // model data kejadian (tabel incidents)
use App\Models\Region; // model wilayah/desa (tabel regions)
use App\Services\AnalitikService; // analitik: Risk Index, data grafik
use App\Services\FloodVulnerabilityService; // hasil analisis kerawanan banjir (AHP)
use App\Services\RoleScopeService; // pembatasan data sesuai role user
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    // Dependency injection: Laravel otomatis menyediakan AnalitikService & RoleScopeService
    public function __construct(protected AnalitikService $analitik, protected RoleScopeService $roleScope) {}

    // Halaman utama dashboard (route: GET /dashboard)
    public function index(Request $request, FloodVulnerabilityService $kerawanan)
    {
        $user = $request->user(); // user yang sedang login
        $categories = $this->roleScope->allowedCategories($user); // null = admin_kecamatan (semua)

        $safety = $this->analitik->calculateSafetyIndex(); // skor keamanan keseluruhan (Risk Index)
        $regions = Region::orderByDesc('risk_score')->get(); // semua wilayah, risiko tertinggi di atas

        // Timeline kejadian hari ini, beserta data wilayahnya (eager load 'region' agar tidak N+1 query)
        $timeline = Incident::with('region')->whereDate('occurred_at', now()->toDateString())
            ->when($categories, fn ($q) => $q->whereIn('category', $categories)) // filter kategori jika role dibatasi
            ->orderBy('occurred_at')->get(); // urut dari kejadian paling awal

        // Kirim data ke view resources/views/dashboard/index.blade.php
        // "+ $this->charts(...)" menggabungkan array data grafik ke array ini
        return view('dashboard.index', [
            'safety' => $safety, 'regions' => $regions,
            'timeline' => $timeline,
            'flood' => $this->floodSummary($kerawanan), // kartu jumlah desa per kelas kerawanan banjir
        ] + $this->charts($categories));
    }

    /** Jumlah desa per kelas kerawanan banjir dari hasil AHP terbaru (null bila belum dihitung). */
    protected function floodSummary(FloodVulnerabilityService $kerawanan): ?array
    {
        $hasil = $kerawanan->hasilTerbaru();
        if (! $hasil) return null;

        $scores = $hasil->scores()->with('region:id,name')->orderByDesc('indeks')->get();

        return [
            'jumlah' => array_merge(['tinggi' => 0, 'sedang' => 0, 'rendah' => 0], $scores->countBy('kelas')->all()),
            'tinggi' => $scores->where('kelas', 'tinggi')->pluck('region.name')->all(),
            'waktu' => $hasil->created_at,
        ];
    }

    /** GET /dashboard/chart-data — dipanggil berkala oleh dashboard agar laporan baru langsung tampil di grafik. */
    // Endpoint JSON (route: GET /dashboard/chart-data) untuk refresh grafik secara berkala tanpa reload halaman
    public function chartData(Request $request)
    {
        return response()->json($this->charts($this->roleScope->allowedCategories($request->user()))); // kirim data grafik sebagai JSON
    }

    /** Data grafik dashboard (laporan masyarakat sudah otomatis tercatat sebagai kejadian). */
    // Helper: kumpulkan 3 data grafik. Dipakai index() dan chartData()
    protected function charts(?array $categories): array
    {
        $anchor = $this->analitik->chartAnchorDate($categories); // tanggal acuan grafik (hari data terakhir), dipakai semua grafik

        return [
            'trend' => $this->analitik->incidentTrend(14, $categories, $anchor), // tren jumlah kejadian 14 hari
            'byCategory' => $this->analitik->incidentByCategory($categories, $anchor, 7), // jumlah kejadian per kategori, 7 hari
            'byRegion' => $this->analitik->incidentByRegion($categories, $anchor, 7), // jumlah kejadian per wilayah, 7 hari
        ];
    }
}
