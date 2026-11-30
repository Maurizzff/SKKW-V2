@extends('layouts.app')
@section('title', 'Dashboard')
@section('page-title', 'Dashboard Keamanan Publik')
@section('page-subtitle', 'Sistem Keamanan & Keselamatan Wilayah Kecamatan Ngemplak, Kabupaten Boyolali')

@section('content')

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white border rounded-xl p-6">
        <h3 class="text-sm font-semibold text-slate-500 mb-2">Regional Safety Risk Index</h3>
        <div class="flex items-center gap-4">
            <div class="text-4xl font-bold {{ $safety['index'] >= 65 ? 'text-red-600' : ($safety['index'] >= 40 ? 'text-yellow-500' : 'text-green-600') }}">{{ $safety['index'] }}</div>
            <div class="text-sm font-semibold">{{ $safety['status'] }}</div>
        </div>
        <div class="grid grid-cols-2 gap-2 mt-4 text-xs text-slate-500">
            <div>Kriminalitas <b class="text-slate-800">{{ $safety['breakdown']['kriminalitas'] }}%</b></div>
            <div>Kebakaran <b class="text-slate-800">{{ $safety['breakdown']['kebakaran'] }}%</b></div>
            <div>Pengaduan <b class="text-slate-800">{{ $safety['breakdown']['pengaduan'] }}%</b></div>
            <div>Kepuasan <b class="text-slate-800">{{ $safety['breakdown']['kepuasan'] }}%</b></div>
        </div>
    </div>

    <div class="bg-white border rounded-xl p-6">
        <h3 class="text-sm font-semibold text-slate-500 mb-3">Kerawanan Banjir (AHP)</h3>
        @if ($flood)
        <div class="grid grid-cols-3 gap-2 text-center mb-3">
            <div class="rounded-lg py-2 bg-red-50"><div class="text-2xl font-bold text-red-700">{{ $flood['jumlah']['tinggi'] }}</div><div class="text-xs text-slate-500">Tinggi</div></div>
            <div class="rounded-lg py-2 bg-yellow-50"><div class="text-2xl font-bold text-yellow-700">{{ $flood['jumlah']['sedang'] }}</div><div class="text-xs text-slate-500">Sedang</div></div>
            <div class="rounded-lg py-2 bg-green-50"><div class="text-2xl font-bold text-green-700">{{ $flood['jumlah']['rendah'] }}</div><div class="text-xs text-slate-500">Rendah</div></div>
        </div>
        <p class="text-xs text-slate-500 mb-2">Kelas Tinggi: <b class="text-slate-700">{{ implode(', ', $flood['tinggi']) ?: '–' }}</b></p>
        <p class="text-xs text-slate-400 mb-2">Dari data geografis (elevasi & jarak ke sungai), bukan prediksi.</p>
        @else
        <p class="text-sm text-slate-400 mb-2">Analisis kerawanan banjir belum dihitung.</p>
        @endif
        <a href="{{ route('kerawanan.index') }}" class="text-blue-600 text-xs font-medium">Lihat analisis →</a>
    </div>
</div>

<!-- ============ DASHBOARD ANALITIK (grafik) ============ -->
<div class="bg-white border rounded-xl p-6 mb-6">
    <h3 class="font-semibold mb-3">Tren Kejadian 14 Hari Terakhir</h3>
    <div class="relative h-72">
        <canvas id="chartTrend"></canvas>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white border rounded-xl p-6">
        <h3 class="font-semibold mb-3">Perbandingan Jenis Kejadian (7 Hari)</h3>
        <canvas id="chartCategory" height="200"></canvas>
    </div>
    <div class="bg-white border rounded-xl p-6">
        <h3 class="font-semibold mb-3">Distribusi Kejadian per Desa (7 Hari)</h3>
        <canvas id="chartRegion" height="200"></canvas>
    </div>
</div>

<div class="bg-white border rounded-xl p-6 mb-6">
    <h3 class="font-semibold mb-4">Statistik Wilayah Paling Rawan</h3>
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-slate-400 border-b">
                <th class="pb-2">Desa</th>
                <th class="pb-2">Risk Score</th>
                <th class="pb-2">Status</th>
                <th class="pb-2">Isu Dominan</th>
                <th class="pb-2">Penduduk</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($regions->take(6) as $r)
            <tr class="border-b last:border-0">
                <td class="py-2 font-medium">{{ $r->name }}</td>
                <td class="py-2">{{ $r->risk_score }}</td>
                <td class="py-2"><span class="px-2 py-0.5 rounded text-xs font-medium
                    {{ $r->risk_status == 'kritis' ? 'bg-red-100 text-red-700' : ($r->risk_status == 'tinggi' ? 'bg-orange-100 text-orange-700' : ($r->risk_status == 'sedang' ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700')) }}">
                        {{ strtoupper($r->risk_status) }}</span></td>
                <td class="py-2">{{ $r->dominant_issue ?? '-' }}</td>
                <td class="py-2">{{ number_format($r->population_total ?? 0) }} jiwa</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="bg-white border rounded-xl p-6">
    <h3 class="font-semibold mb-4">Timeline Kejadian Hari Ini</h3>
    @forelse ($timeline as $t)
    <div class="flex gap-4 pb-4 mb-4 border-b last:border-0">
        <div class="text-xs text-slate-400 w-14 shrink-0">{{ $t->occurred_at->format('H:i') }}</div>
        <div>
            <div class="font-medium text-sm">{{ $t->category }} — {{ $t->region->name }}</div>
            <div class="text-xs text-slate-500">{{ $t->location_text }}</div>
        </div>
    </div>
    @empty
    <p class="text-sm text-slate-400">Belum ada kejadian hari ini.</p>
    @endforelse
</div>

@endsection

@section('scripts')
<script>
    // warna tetap per kategori, agar tidak berubah saat urutan batang bergeser setelah data diperbarui
    const categoryColors = {
        'Kriminalitas': '#dc2626',
        'Kebakaran': '#ea580c',
        'Bencana': '#7c3aed',
        'Ketertiban': '#2563eb',
        'Laporan Masyarakat': '#16a34a',
        'Infrastruktur': '#0891b2',
        'Lingkungan': '#65a30d',
    };
    const colorsFor = (labels) => labels.map(l => categoryColors[l] ?? '#64748b');

    const c1 = document.getElementById('chartTrend');
    const chartTrend = new Chart(c1, {
        type: 'line',
        data: {
            labels: @json($trend['labels']),
            datasets: [{
                label: 'Jumlah Kejadian',
                data: @json($trend['data']),
                borderColor: '#2563eb',
                backgroundColor: 'rgba(37,99,235,.1)',
                tension: .3,
                fill: true
            }]
        },
        options: {
            maintainAspectRatio: false, // tinggi mengikuti kotak h-72 karena grafik selebar halaman
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });

    const c3 = document.getElementById('chartCategory');
    const chartCategory = new Chart(c3, {
        type: 'bar',
        data: {
            labels: @json($byCategory['labels']),
            datasets: [{
                label: 'Jumlah Kejadian',
                data: @json($byCategory['data']),
                backgroundColor: colorsFor(@json($byCategory['labels'])),
                maxBarThickness: 60
            }]
        },
        options: {
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    }
                }
            }
        }
    });

    const c4 = document.getElementById('chartRegion');
    const chartRegion = new Chart(c4, {
        type: 'bar',
        data: {
            labels: @json($byRegion['labels']),
            datasets: [{
                label: 'Jumlah Kejadian',
                data: @json($byRegion['data']),
                backgroundColor: '#2563eb'
            }]
        },
        options: {
            indexAxis: 'y',
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    }
                }
            }
        }
    });

    // Perbarui grafik secara berkala agar laporan baru (mis. dari aplikasi masyarakat) langsung terlihat
    function applyChartData(chart, payload, withCategoryColors = false) {
        chart.data.labels = payload.labels;
        chart.data.datasets[0].data = payload.data;
        if (withCategoryColors) chart.data.datasets[0].backgroundColor = colorsFor(payload.labels);
        chart.update('none');
    }

    async function refreshCharts() {
        if (document.hidden) return;
        try {
            const res = await fetch(@json(route('dashboard.chart-data')), {
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const d = await res.json();
            applyChartData(chartTrend, d.trend);
            applyChartData(chartCategory, d.byCategory, true);
            applyChartData(chartRegion, d.byRegion);
        } catch (e) {
            // abaikan gangguan jaringan sesaat; dicoba lagi pada interval berikutnya
        }
    }

    setInterval(refreshCharts, 15000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshCharts(); });
</script>
@endsection