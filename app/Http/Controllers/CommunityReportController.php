<?php

namespace App\Http\Controllers;

use App\Models\CommunityReport;
use App\Rules\DalamKecamatanNgemplak;
use App\Services\AnalitikService;
use App\Services\RoleScopeService;
use Illuminate\Http\Request;

class CommunityReportController extends Controller
{
    public function __construct(protected AnalitikService $analitik, protected RoleScopeService $roleScope) {}

    public function index(Request $request)
    {
        $categories = $this->roleScope->allowedCategories($request->user());

        $reports = CommunityReport::with('region')->where('status', '!=', 'resolved')
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->latest()->get();

        $baseStats = CommunityReport::when($categories, fn ($q) => $q->whereIn('category', $categories));
        $stats = [
            'diproses' => (clone $baseStats)->where('status', '!=', 'resolved')->count(), // belum selesai (baru masuk / diteruskan)
            'selesai' => (clone $baseStats)->where('status', 'resolved')->count(),
        ];

        return view('laporan.index', compact('reports', 'stats'));
    }

    public function show(Request $request, CommunityReport $communityReport)
    {
        // role instansi hanya boleh membuka laporan dari kategori yang menjadi wewenangnya
        $categories = $this->roleScope->allowedCategories($request->user());
        abort_if($categories && ! in_array($communityReport->category, $categories), 403);

        $communityReport->load('region', 'user');

        return view('laporan.show', ['report' => $communityReport]);
    }

    /** Dipakai admin untuk input manual (selain via API publik dari aplikasi masyarakat). */
    public function store(Request $request)
    {
        $data = $request->validate([
            'region_id' => 'required|exists:regions,id', 'title' => 'required|string',
            'body' => 'required|string', 'reporter_name' => 'nullable|string', 'category' => 'nullable|string',
            'latitude' => ['nullable', 'numeric', new DalamKecamatanNgemplak], 'longitude' => 'nullable|numeric',
        ]);
        $sentiment = $this->analitik->classifySentiment($data['body']);
        CommunityReport::create($data + [
            'sentiment' => $sentiment, 'priority' => $this->analitik->priorityFromSentiment($sentiment, $data['category'] ?? ''),
            'source' => 'web_admin',
        ]);
        return back()->with('success', 'Laporan masyarakat diterima.');
    }

    public function assign(Request $request, CommunityReport $communityReport)
    {
        // laporan hanya bisa diteruskan ke Polsek atau Damkar
        $data = $request->validate(['assigned_to' => 'required|in:Polsek,Damkar']);
        $communityReport->update(['assigned_to' => $data['assigned_to'], 'status' => 'assigned']);
        return back()->with('success', "Laporan diteruskan ke {$data['assigned_to']}.");
    }

    public function resolve(CommunityReport $communityReport)
    {
        $communityReport->update(['status' => 'resolved']);
        return back()->with('success', 'Laporan ditandai selesai.');
    }
}
