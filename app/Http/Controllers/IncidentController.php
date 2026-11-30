<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Services\RoleScopeService;
use Illuminate\Http\Request;

/**
 * Data Kejadian bersifat arsip: kejadian masuk otomatis dari laporan masyarakat
 * (lihat CommunityReport::booted()), admin hanya menindaklanjuti — tidak menambah atau menghapus.
 */
class IncidentController extends Controller
{
    public function __construct(protected RoleScopeService $roleScope) {}

    public function index(Request $request)
    {
        $categories = $this->roleScope->allowedCategories($request->user());

        $query = Incident::with('region')->latest('occurred_at')->latest('id')
            ->when($categories, fn ($q) => $q->whereIn('category', $categories));

        if ($request->filled('kategori') && $request->kategori !== 'Semua Kategori') $query->where('category', $request->kategori);
        if ($request->filled('desa') && $request->desa !== 'Semua Desa') $query->whereHas('region', fn ($q) => $q->where('name', $request->desa));
        if ($request->filled('dari') && $request->filled('sampai')) $query->whereBetween('occurred_at', [$request->dari, $request->sampai]);

        $incidents = $query->paginate(8)->withQueryString();

        $baseStats = Incident::when($categories, fn ($q) => $q->whereIn('category', $categories));
        $stats = [
            'total' => (clone $baseStats)->count(),
            'aktif' => (clone $baseStats)->where('status', 'proses')->count(),
            'selesai' => (clone $baseStats)->where('status', 'selesai')->count(),
        ];
        $stats['resolution_rate'] = $stats['total'] > 0 ? round(($stats['selesai'] / $stats['total']) * 100) : 0;

        return view('kejadian.index', [
            'incidents' => $incidents, 'stats' => $stats, 'latestId' => (clone $baseStats)->max('id'),
        ]);
    }

    public function show(Request $request, Incident $incident)
    {
        // role instansi hanya boleh membuka kejadian dari kategori yang menjadi wewenangnya
        $categories = $this->roleScope->allowedCategories($request->user());
        abort_if($categories && ! in_array($incident->category, $categories), 403);

        $incident->load('region', 'handler', 'communityReport.user');

        return view('kejadian.show', ['incident' => $incident, 'report' => $incident->communityReport]);
    }

    /** GET /data-kejadian/terbaru — dipanggil berkala oleh halaman daftar untuk mendeteksi kejadian baru. */
    public function latest(Request $request)
    {
        $categories = $this->roleScope->allowedCategories($request->user());

        return response()->json([
            'latest_id' => Incident::when($categories, fn ($q) => $q->whereIn('category', $categories))->max('id'),
        ]);
    }

    public function update(Request $request, Incident $incident)
    {
        $incident->update($request->validate(['status' => 'required|in:proses,selesai']) + ['resolved_at' => $request->status === 'selesai' ? now() : null]);

        // kejadian dari laporan warga: ikut tandai laporannya selesai agar warga melihat status terbaru
        if ($incident->status === 'selesai' && $incident->communityReport && $incident->communityReport->status !== 'resolved') {
            $incident->communityReport->update(['status' => 'resolved']);
        }

        return back()->with('success', 'Status kejadian diperbarui.');
    }
}
