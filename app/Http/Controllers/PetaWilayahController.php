<?php

namespace App\Http\Controllers;

use App\Models\CommunityReport;
use App\Models\Incident;
use App\Models\Landmark;
use App\Models\Region;
use App\Services\GeocodeService;
use App\Services\RoleScopeService;
use App\Services\StatusDaruratService;
use App\Services\WeatherService;
use App\Services\WilayahService;
use Illuminate\Http\Request;

class PetaWilayahController extends Controller
{
    public function __construct(
        protected WeatherService $weather,
        protected GeocodeService $geocode,
        protected RoleScopeService $roleScope,
        protected WilayahService $wilayah,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $categories = $this->roleScope->allowedCategories($user);

        $regions = Region::all();
        $landmarks = Landmark::whereIn('category', array_keys(Landmark::KATEGORI_PETA))->get();

        $incidents24h = Incident::with('region')->where('occurred_at', '>=', now()->subDay())
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            // filter jenis: kosong = semua kejadian, atau 'Bencana' / 'Kriminalitas'
            ->when(in_array($request->jenis, ['Bencana', 'Kriminalitas'], true), fn ($q) => $q->where('category', $request->jenis))
            ->get();
        // kejadian dari laporan warga sudah tampil sebagai titik laporan warga, jangan digambar dua kali;
        // kejadian yang sudah selesai ditangani tidak ditampilkan
        $incidents = $incidents24h->whereNull('community_report_id')->where('status', '!=', 'selesai')->values();

        $stats = [
            'total_24h' => $incidents24h->count(),
            // laporan warga yang belum selesai ditangani (sesuai kategori role)
            'laporan_aktif' => CommunityReport::where('status', '!=', 'resolved')
                ->when($categories, fn ($q) => $q->whereIn('category', $categories))->count(),
            // laporan warga yang sudah selesai ditangani (sesuai kategori role)
            'laporan_selesai' => CommunityReport::where('status', 'resolved')
                ->when($categories, fn ($q) => $q->whereIn('category', $categories))->count(),
        ];

        $kecamatan = ['boundary' => $this->wilayah->kecamatanRings(), 'bounds' => $this->wilayah->bounds()];

        return view('peta.index', compact('regions', 'landmarks', 'incidents', 'stats', 'kecamatan'));
    }

    public function geoJson(Request $request)
    {
        $categories = $this->roleScope->allowedCategories($request->user());
        $darurat = $this->daruratPerDesa($categories);
        $kasusAktif = $this->kasusAktifPerDesa($categories);

        $regions = Region::all()->map(fn ($r) => [
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [$r->longitude, $r->latitude]],
            'properties' => [
                'id' => $r->id, 'name' => $r->name, 'risk_score' => $r->risk_score,
                'risk_status' => $r->risk_status, 'dominant_issue' => $r->dominant_issue,
                'address' => $r->address, 'population_total' => $r->population_total, 'boundary' => $r->boundary,
                'darurat' => $darurat[$r->id] ?? null,
                'kasus_aktif' => (int) ($kasusAktif[$r->id] ?? 0),
            ],
        ]);
        return response()->json(['type' => 'FeatureCollection', 'features' => $regions]);
    }

    /** Jendela waktu kejadian darurat yang membuat area desa ditandai merah di peta. */
    protected const DARURAT_JAM = StatusDaruratService::DARURAT_JAM;

    /**
     * Jumlah kasus yang BELUM selesai per desa (kejadian 30 hari terakhir = jendela Risk Index).
     * Desa tanpa kasus aktif tidak diberi warna peringatan di peta walau risk score statistiknya masih tinggi,
     * karena semua kejadiannya sudah ditangani.
     *
     * @return array<int, int> region_id => jumlah
     */
    protected function kasusAktifPerDesa(?array $categories): array
    {
        return app(StatusDaruratService::class)->kasusAktifPerDesa($categories);
    }

    /**
     * Desa berstatus DARURAT: punya kejadian keparahan tinggi (mis. laporan warga prioritas tinggi)
     * yang belum selesai, dalam DARURAT_JAM terakhir. Terpisah dari risk score
     * statistik agar satu kejadian darurat langsung terlihat di peta.
     *
     * @return array<int, array{kejadian: int}> region_id => jumlah
     */
    protected function daruratPerDesa(?array $categories): array
    {
        return app(StatusDaruratService::class)->daruratPerDesa($categories);
    }

    public function landmarksJson()
    {
        return response()->json(Landmark::whereIn('category', array_keys(Landmark::KATEGORI_PETA))
            ->get(['id', 'name', 'category', 'latitude', 'longitude', 'description']));
    }

    /**
     * Titik laporan warga BERDASARKAN LOKASI ASLI PELAPOR (bukan hanya
     * data kejadian input admin) — inilah yang membuat peta GIS
     * "terhubung dengan aplikasi masyarakat" begitu koordinat dikirim
     * lewat POST /api/public/laporan.
     */
    public function communityReportsJson(Request $request)
    {
        $categories = $this->roleScope->allowedCategories($request->user());

        $reports = CommunityReport::with('region')->where('status', '!=', 'resolved') // yang sudah selesai tidak ditampilkan
            ->where(fn ($q) => $q->whereNotNull('latitude')->orWhere('alamat_manual', true))
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->latest()->take(100)->get();

        return response()->json($reports->map(fn (CommunityReport $r) => $this->reportPoint($r))->values());
    }

    /**
     * Titik laporan warga untuk peta. Laporan beralamat manual (pelapor di luar wilayah, tanpa GPS)
     * ditempatkan di titik tengah desa yang dipilih dan ditandai `perkiraan`.
     */
    protected function reportPoint(CommunityReport $r): array
    {
        $perkiraan = ! $r->latitude || ! $r->longitude;

        return [
            'id' => $r->id, 'title' => $r->title, 'category' => $r->category, 'status' => $r->status,
            'priority' => $r->priority, 'priority_label' => $r->priority_label,
            'latitude' => $perkiraan ? $r->region?->latitude : $r->latitude,
            'longitude' => $perkiraan ? $r->region?->longitude : $r->longitude,
            'perkiraan' => $perkiraan, 'alamat_manual' => $r->alamat_manual,
            'address' => $r->address, 'region' => $r->region?->name,
            'created_at' => $r->created_at?->translatedFormat('d M Y H:i'),
            'detail_url' => route('laporan.show', $r),
        ];
    }

    public function realtime(Request $request)
    {
        $categories = $this->roleScope->allowedCategories($request->user());
        $since = $request->filled('since') ? \Carbon\Carbon::parse($request->since) : now()->subMinutes(5);

        $incidents = Incident::with('region')->where('created_at', '>=', $since)->whereNull('community_report_id')
            ->where('status', '!=', 'selesai')
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->orderByDesc('created_at')->get()
            ->map(fn (Incident $i) => [
                'id' => $i->id, 'code' => $i->code, 'category' => $i->category,
                'location_text' => $i->location_text, 'address' => $i->address,
                'latitude' => $i->latitude, 'longitude' => $i->longitude,
                'status' => $i->status, 'severity' => $i->severity,
                'region' => $i->region->name ?? null, 'occurred_at' => optional($i->occurred_at)->toIso8601String(),
            ]);

        // laporan warga baru dari aplikasi masyarakat (tercatat juga sebagai kejadian)
        $newReports = CommunityReport::with('region')->where('created_at', '>=', $since)
            ->where('status', '!=', 'resolved')
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->latest()->get()
            ->map(fn (CommunityReport $r) => $this->reportPoint($r))
            ->filter(fn ($p) => $p['latitude'] && $p['longitude'])->values();

        // yang selesai/ditangani sejak sinkron terakhir → titiknya dihapus dari peta
        $selesai = [
            'reports' => CommunityReport::where('status', 'resolved')->where('updated_at', '>=', $since)->pluck('id'),
            'incidents' => Incident::where('status', 'selesai')->where('updated_at', '>=', $since)->pluck('id'),
        ];

        $darurat = $this->daruratPerDesa($categories);
        $kasusAktif = $this->kasusAktifPerDesa($categories);
        $regions = Region::all(['id', 'name', 'risk_score', 'risk_status'])
            ->map(fn ($r) => $r->toArray() + ['darurat' => $darurat[$r->id] ?? null, 'kasus_aktif' => (int) ($kasusAktif[$r->id] ?? 0)]);

        return response()->json([
            'server_time' => now()->toIso8601String(), 'new_incidents' => $incidents,
            'new_reports' => $newReports, 'selesai' => $selesai, 'regions' => $regions,
        ]);
    }

    public function alamat(Request $request)
    {
        $request->validate(['lat' => 'required|numeric', 'lon' => 'required|numeric']);
        $result = $this->geocode->reverse((float) $request->lat, (float) $request->lon);
        return $result ? response()->json(['data' => $result]) : response()->json(['error' => 'Alamat tidak ditemukan.'], 404);
    }
}
