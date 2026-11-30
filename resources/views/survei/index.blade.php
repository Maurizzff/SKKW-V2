@extends('layouts.app')
@section('title', 'Survei Kepuasan')
@section('page-title', 'Indeks Kepuasan Masyarakat (IKM)')
@section('page-subtitle', 'Kecamatan Ngemplak, Kabupaten Boyolali')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="bg-white border rounded-xl p-6">
        <div class="text-xs text-slate-400 mb-1">SKOR KUMULATIF</div>
        <div class="text-4xl font-bold text-blue-600">{{ $cumulative }}<span class="text-lg text-slate-400">/100</span></div>
        <div class="text-sm text-slate-500 mt-1">{{ $cumulative >= 80 ? 'Sangat Baik' : ($cumulative >= 60 ? 'Baik' : 'Perlu Perbaikan') }}</div>
    </div>
    <div class="bg-white border rounded-xl p-6">
        <div class="text-xs text-slate-400 mb-2">DISTRIBUSI SENTIMEN</div>
        <div class="flex justify-between text-sm"><span>Positif</span><b class="text-green-600">{{ $sentimentCounts['Positif'] }}</b></div>
        <div class="flex justify-between text-sm"><span>Netral</span><b class="text-slate-500">{{ $sentimentCounts['Netral'] }}</b></div>
        <div class="flex justify-between text-sm"><span>Negatif</span><b class="text-red-600">{{ $sentimentCounts['Negatif'] }}</b></div>
    </div>
    <div class="bg-white border rounded-xl p-6">
        <div class="text-xs text-slate-400 mb-2">DISTRIBUSI RESPONDEN</div>
        @foreach ($channelCounts as $ch => $count)
            <div class="flex justify-between text-sm"><span>{{ ucfirst($ch) }}</span><b>{{ $count }}</b></div>
        @endforeach
        <div class="text-xs text-slate-400 mt-2">Total: {{ $responses->count() }} responden</div>
    </div>
</div>

<div class="bg-white border rounded-xl p-6 mb-6">
    <h3 class="font-semibold mb-4">Kinerja Berdasarkan Aspek</h3>
    @foreach ($aspects as $label => $score)
        <div class="mb-3">
            <div class="flex justify-between text-sm mb-1"><span>{{ $label }}</span><b>{{ $score }}</b></div>
            <div class="w-full bg-slate-100 rounded h-2"><div class="bg-blue-600 h-2 rounded" style="width:{{ $score }}%"></div></div>
        </div>
    @endforeach
</div>

<div class="bg-white border rounded-xl p-6">
    <h3 class="font-semibold mb-4">Ulasan Terbaru</h3>
    @foreach ($recent as $r)
        <div class="flex items-start justify-between border-b py-3 last:border-0">
            <div>
                <div class="font-medium text-sm">{{ $r->respondent_name }}</div>
                <div class="text-xs text-slate-400">{{ $r->region->name }} · {{ $r->created_at->diffForHumans() }}</div>
                <p class="text-sm text-slate-600 mt-1">{{ $r->comment }}</p>
            </div>
            <span class="text-xs font-medium {{ $r->sentiment == 'Positif' ? 'text-green-600' : ($r->sentiment == 'Negatif' ? 'text-red-600' : 'text-slate-400') }}">{{ $r->sentiment }}</span>
        </div>
    @endforeach
</div>
@endsection
