@extends('layouts.app')
@section('title', 'Laporan Masyarakat')
@section('page-title', 'Moderasi Laporan Masuk')
@section('page-subtitle', 'Kelola dan tindak lanjuti laporan dari masyarakat')

@section('content')
<div class="grid grid-cols-2 gap-4 mb-6">
    <div class="bg-white border rounded-xl p-5">
        <div class="text-xs text-slate-400">DIPROSES</div>
        <div class="text-2xl font-bold">{{ $stats['diproses'] }} <span class="text-sm font-normal text-slate-500">laporan</span></div>
    </div>
    <div class="bg-white border rounded-xl p-5">
        <div class="text-xs text-slate-400">SELESAI</div>
        <div class="text-2xl font-bold">{{ $stats['selesai'] }} <span class="text-sm font-normal text-slate-500">laporan</span></div>
    </div>
</div>

<div>
    <div class="space-y-4">
        @forelse ($reports as $r)
        <div class="bg-white border rounded-xl p-5">
            <div class="flex items-center justify-between mb-2">
                <h4 class="font-semibold"><a href="{{ route('laporan.show', $r) }}" class="hover:text-blue-600">{{ $r->title }}</a></h4>
                <span class="px-2 py-0.5 rounded text-xs font-bold
                    {{ $r->priority == 'high' ? 'bg-red-100 text-red-700' : ($r->priority == 'medium' ? 'bg-yellow-100 text-yellow-700' : 'bg-slate-100 text-slate-600') }}">
                    {{ strtoupper($r->priority_label) }}
                </span>
            </div>
            <p class="text-xs text-slate-400 mb-2">{{ $r->region->name }} · {{ $r->reporter_name }} · {{ $r->created_at->diffForHumans() }}</p>
            <p class="text-sm text-slate-600 mb-3">{{ $r->body }}</p>
            <div class="flex gap-2 mb-3 text-xs">
                <span class="bg-slate-100 rounded px-2 py-1">{{ $r->category }}</span>
                @if ($r->alamat_manual)
                <span class="bg-amber-100 text-amber-800 rounded px-2 py-1">Alamat Manual</span>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('laporan.show', $r) }}" class="btn-aksi btn-aksi-outline">Detail</a>
                <form method="POST" action="{{ route('laporan.resolve', $r) }}" onsubmit="return confirm('Tandai laporan ini sebagai selesai?')">@csrf @method('PATCH')
                    <button class="btn-aksi btn-aksi-success">Tandai Selesai</button>
                </form>
            </div>
        </div>
        @empty
        <div class="bg-white border rounded-xl p-10 text-center text-slate-400">Belum ada laporan masuk.</div>
        @endforelse
    </div>

</div>
@endsection