<?php

namespace App\Http\Controllers;

use App\Models\SurveyResponse;
use App\Services\AnalitikService;
use Illuminate\Http\Request;

class SurveyController extends Controller
{
    public function __construct(protected AnalitikService $analitik) {}

    public function index()
    {
        $responses = SurveyResponse::with('region')->latest()->get();

        $cumulative = round($responses->avg(fn ($r) => $r->overall_score), 1);
        $aspects = [
            'Keamanan Wilayah' => round($responses->avg('score_keamanan'), 1),
            'Kecepatan Respon' => round($responses->avg('score_respon'), 1),
            'Kualitas Layanan Petugas' => round($responses->avg('score_petugas'), 1),
            'Transparansi Informasi' => round($responses->avg('score_transparansi'), 1),
        ];
        $sentimentCounts = [
            'Positif' => $responses->where('sentiment', 'Positif')->count(),
            'Netral' => $responses->where('sentiment', 'Netral')->count(),
            'Negatif' => $responses->where('sentiment', 'Negatif')->count(),
        ];
        $channelCounts = $responses->groupBy('channel')->map->count();
        $recent = $responses->take(5);

        return view('survei.index', compact('responses', 'cumulative', 'aspects', 'sentimentCounts', 'channelCounts', 'recent'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'region_id' => 'required|exists:regions,id', 'respondent_name' => 'required|string',
            'channel' => 'required|in:mobile,kiosk,phone',
            'score_keamanan' => 'required|integer|min:0|max:100', 'score_respon' => 'required|integer|min:0|max:100',
            'score_petugas' => 'required|integer|min:0|max:100', 'score_transparansi' => 'required|integer|min:0|max:100',
            'comment' => 'nullable|string',
        ]);
        $data['sentiment'] = $data['comment'] ? $this->analitik->classifySentiment($data['comment']) : 'Netral';
        SurveyResponse::create($data);
        return back()->with('success', 'Terima kasih atas partisipasi survei kepuasan.');
    }
}
