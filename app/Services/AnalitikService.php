<?php

namespace App\Services;

use App\Models\CommunityReport;
use App\Models\Incident;
use App\Models\Region;
use App\Models\SurveyResponse;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * AnalitikService
 * ---------------
 * Analitik keamanan wilayah SKKW Kecamatan Ngemplak, Kabupaten Boyolali.
 * Semua perhitungan berbasis aturan & statistik deskriptif atas data yang SUDAH terjadi
 * (weighted scoring, lexicon-based sentiment, pengelompokan laporan, deteksi lonjakan) —
 * transparan & bisa ditelusuri. Tidak ada prediksi/peramalan di kelas ini.
 */
class AnalitikService
{
    protected array $weights = [
        'kriminalitas' => 0.35,
        'kebakaran' => 0.20,
        'pengaduan' => 0.25,
        'ketidakpuasan' => 0.20,
    ];

    // ==================================================================
    // 1. REGIONAL SAFETY RISK INDEX (Weighted Scoring / MCDA)
    // ==================================================================
    public function calculateSafetyIndex(?Region $region = null): array
    {
        $incidentQuery = Incident::query()
            ->when($region, fn ($q) => $q->where('region_id', $region->id))
            ->where('occurred_at', '>=', now()->subDays(30));

        $total = max($incidentQuery->count(), 1);

        $kriminalitas = (clone $incidentQuery)->where('category', 'Kriminalitas')->count();
        $kebakaran = (clone $incidentQuery)->whereIn('category', ['Kebakaran', 'Bencana'])->count();
        $pengaduan = CommunityReport::query()
            ->when($region, fn ($q) => $q->where('region_id', $region->id))
            ->where('created_at', '>=', now()->subDays(30))->count();

        $avgSatisfaction = SurveyResponse::query()
            ->when($region, fn ($q) => $q->where('region_id', $region->id))
            ->selectRaw('AVG((score_keamanan+score_respon+score_petugas+score_transparansi)/4) as avg_score')
            ->value('avg_score') ?? 70;

        $pKriminalitas = round(($kriminalitas / $total) * 100);
        $pKebakaran = round(($kebakaran / $total) * 100);
        $pPengaduan = min(round(($pengaduan / max($total, 1)) * 100), 100);
        $pKetidakpuasan = round(100 - $avgSatisfaction);

        $index = (int) round(
            $pKriminalitas * $this->weights['kriminalitas'] +
            $pKebakaran * $this->weights['kebakaran'] +
            $pPengaduan * $this->weights['pengaduan'] +
            $pKetidakpuasan * $this->weights['ketidakpuasan']
        );
        $index = min(max($index, 0), 100);

        return [
            'index' => $index,
            'status' => $this->scoreToStatus($index),
            'breakdown' => [
                'kriminalitas' => $pKriminalitas,
                'kebakaran' => $pKebakaran,
                'pengaduan' => $pPengaduan,
                'kepuasan' => round($avgSatisfaction),
            ],
        ];
    }

    public function scoreToStatus(int $score): string
    {
        return match (true) {
            $score >= 85 => 'KRITIS',
            $score >= 65 => 'TINGGI',
            $score >= 40 => 'SEDANG',
            default => 'AMAN',
        };
    }

    /**
     * Simpan Risk Index TERKINI (30 hari terakhir) ke kolom regions.risk_score / risk_status.
     * Kolom ini dibaca peta admin, dashboard, dan aplikasi mobile (/api/public/peta, /api/v1/me).
     */
    public function refreshRiskIndex(?Region $region = null): void
    {
        $regions = $region ? collect([$region]) : Region::all();

        foreach ($regions as $r) {
            $safety = $this->calculateSafetyIndex($r);
            $r->update([
                'risk_score' => $safety['index'],
                'risk_status' => strtolower($safety['status']),
            ]);
        }
    }

    /** Hitung ulang Risk Index semua desa (dipanggil setelah data baru masuk). */
    public function refreshAll(): void
    {
        $this->refreshRiskIndex();
    }

    /** Kategori kejadian TERBANYAK 30 hari terakhir di desa (data historis, bukan prediksi). */
    public function dominantCategory(Region $region): ?array
    {
        $row = Incident::where('region_id', $region->id)
            ->where('occurred_at', '>=', now()->subDays(30))
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')->orderByDesc('total')->first();

        return $row ? ['category' => $row->category, 'total' => (int) $row->total] : null;
    }

    // ==================================================================
    // 2. SENTIMENT ANALYSIS (Lexicon-Based, Bahasa Indonesia)
    // ==================================================================
    public function classifySentiment(string $text): string
    {
        $text = mb_strtolower($text);
        $negative = ['bahaya', 'roboh', 'rusak', 'mati', 'macet', 'lambat', 'antrean', 'kecewa', 'buruk', 'tidak puas', 'khawatir', 'gelap', 'sampah', 'bau', 'darurat', 'segera', 'banjir', 'longsor'];
        $positive = ['cepat', 'ramah', 'aman', 'baik', 'puas', 'responsif', 'efisien', 'terpuji', 'terima kasih', 'mantap', 'stabil'];

        $score = 0;
        foreach ($negative as $w) if (str_contains($text, $w)) $score--;
        foreach ($positive as $w) if (str_contains($text, $w)) $score++;

        return match (true) {
            $score > 0 => 'Positif',
            $score < 0 => 'Negatif',
            default => 'Netral',
        };
    }

    public function priorityFromSentiment(string $sentiment, string $category = ''): string
    {
        $urgentCategories = ['Kelistrikan', 'Keamanan', 'Kriminalitas', 'Bencana'];
        if ($sentiment === 'Negatif' && in_array($category, $urgentCategories)) return 'high';
        if ($sentiment === 'Negatif') return 'medium';
        return 'low';
    }

    // ==================================================================
    // 3. PENGELOMPOKAN LAPORAN & DETEKSI LONJAKAN
    // ==================================================================
    public function clusterCommunityReports(int $hours = 72): Collection
    {
        return CommunityReport::query()->where('created_at', '>=', now()->subHours($hours))->get()
            ->groupBy('category')
            ->filter(fn ($group) => $group->count() >= 3)
            ->map(fn ($group, $category) => [
                'category' => $category,
                'total_laporan' => $group->count(),
                'wilayah' => $group->pluck('region.name')->unique()->values(),
                'match_score' => min(60 + ($group->count() * 8), 99),
            ])->values();
    }

    public function detectAnomalies(): Collection
    {
        $categories = CommunityReport::query()->distinct()->pluck('category')->filter();
        return $categories->map(function ($category) {
            $thisWeek = CommunityReport::where('category', $category)->where('created_at', '>=', now()->subDays(7))->count();
            $lastWeek = CommunityReport::where('category', $category)->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])->count();
            $increase = $lastWeek > 0 ? round((($thisWeek - $lastWeek) / $lastWeek) * 100) : ($thisWeek > 0 ? 100 : 0);
            return ['category' => $category, 'kenaikan_persen' => $increase, 'is_anomaly' => $increase >= 30];
        })->filter(fn ($a) => $a['is_anomaly'])->values();
    }

    public function sentimentDistribution24h(): array
    {
        $reports = CommunityReport::where('created_at', '>=', now()->subDay())->get();
        $total = max($reports->count(), 1);
        return [
            'negatif' => round(($reports->where('sentiment', 'Negatif')->count() / $total) * 100),
            'netral' => round(($reports->where('sentiment', 'Netral')->count() / $total) * 100),
            'positif' => round(($reports->where('sentiment', 'Positif')->count() / $total) * 100),
        ];
    }

    // ==================================================================
    // 5. DATA UNTUK DASHBOARD ANALITIK (grafik tren, distribusi, dll)
    // ==================================================================
    /**
     * Tanggal acuan akhir grafik: hari ini, atau tanggal kejadian terakhir yang tercatat
     * bila data historis berhenti sebelum hari ini (agar grafik tidak kosong / menyesatkan).
     */
    public function chartAnchorDate(?array $categories = null): Carbon
    {
        $latest = Incident::where('occurred_at', '<=', now())
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->max('occurred_at');

        return ($latest ? Carbon::parse($latest) : now())->endOfDay();
    }

    protected function periodLabel(Carbon $start, Carbon $end): string
    {
        return $start->format('d/m/Y').' – '.$end->format('d/m/Y');
    }

    public function incidentTrend(int $days = 14, ?array $categories = null, ?Carbon $end = null): array
    {
        $end = ($end ?? $this->chartAnchorDate($categories))->copy()->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();
        $range = collect(range(0, $days - 1))->map(fn ($i) => $start->copy()->addDays($i)->toDateString());

        $counts = Incident::whereBetween('occurred_at', [$start, $end])
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->selectRaw('DATE(occurred_at) as d, COUNT(*) as total')
            ->groupBy('d')->pluck('total', 'd');

        return [
            'labels' => $range->map(fn ($d) => Carbon::parse($d)->format('d/m'))->toArray(),
            'data' => $range->map(fn ($d) => (int) ($counts[$d] ?? 0))->toArray(),
            'period' => $this->periodLabel($start, $end),
        ];
    }

    public function incidentByCategory(?array $categories = null, ?Carbon $end = null, int $days = 30): array
    {
        $end = ($end ?? $this->chartAnchorDate($categories))->copy()->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();

        $data = Incident::whereBetween('occurred_at', [$start, $end])
            ->when($categories, fn ($q) => $q->whereIn('category', $categories))
            ->selectRaw('category, COUNT(*) as total')->groupBy('category')
            ->orderByDesc('total')->pluck('total', 'category');

        return [
            'labels' => $data->keys()->toArray(),
            'data' => $data->values()->map(fn ($v) => (int) $v)->toArray(),
            'period' => $this->periodLabel($start, $end),
        ];
    }

    public function incidentByRegion(?array $categories = null, ?Carbon $end = null, int $days = 30): array
    {
        $end = ($end ?? $this->chartAnchorDate($categories))->copy()->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();

        $data = Region::withCount(['incidents' => function ($q) use ($categories, $start, $end) {
                $q->whereBetween('occurred_at', [$start, $end]);
                if ($categories) $q->whereIn('category', $categories);
            }])
            ->orderByDesc('incidents_count')->get();

        return [
            'labels' => $data->pluck('name')->toArray(),
            'data' => $data->pluck('incidents_count')->toArray(),
            'period' => $this->periodLabel($start, $end),
        ];
    }

}
