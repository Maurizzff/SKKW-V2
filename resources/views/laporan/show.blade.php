@extends('layouts.app')
@section('title', 'Detail Laporan')
@section('page-title', 'Detail Laporan Masyarakat')
@section('page-subtitle', $report->tracking_code ?? 'Laporan #'.$report->id)

@php
    $statusLabel = ['pending' => 'Belum Diproses', 'assigned' => 'Diteruskan', 'resolved' => 'Selesai'][$report->status] ?? ucfirst($report->status);
    $statusClass = ['pending' => 'bg-yellow-100 text-yellow-700', 'assigned' => 'bg-blue-100 text-blue-700', 'resolved' => 'bg-green-100 text-green-700'][$report->status] ?? 'bg-slate-100 text-slate-600';
    $priorityClass = $report->priority == 'high' ? 'bg-red-100 text-red-700' : ($report->priority == 'medium' ? 'bg-yellow-100 text-yellow-700' : 'bg-slate-100 text-slate-600');
@endphp

@section('content')
<a href="{{ route('laporan.index') }}" class="inline-block text-sm text-slate-500 hover:text-slate-800 mb-4">← Kembali ke daftar laporan</a>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-4">
        <div class="bg-white border rounded-xl p-5">
            <div class="flex items-start justify-between gap-3 mb-2">
                <h3 class="text-lg font-semibold">{{ $report->title }}</h3>
                <div class="flex gap-2 shrink-0">
                    <span class="px-2 py-0.5 rounded text-xs font-bold {{ $statusClass }}">{{ $statusLabel }}</span>
                    <span class="px-2 py-0.5 rounded text-xs font-bold {{ $priorityClass }}">{{ strtoupper($report->priority_label) }}</span>
                </div>
            </div>
            <p class="text-xs text-slate-400 mb-4">
                {{ $report->region->name ?? '-' }} · {{ $report->created_at->translatedFormat('d M Y, H:i') }} ({{ $report->created_at->diffForHumans() }})
            </p>
            <p class="text-sm text-slate-700 whitespace-pre-line">{{ $report->body }}</p>
        </div>

        <div class="bg-white border rounded-xl p-5">
            <h4 class="font-semibold mb-3">Foto Bukti Laporan</h4>
            @if (count($report->photo_urls))
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach ($report->photo_urls as $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-lg border bg-slate-50">
                            <img src="{{ $url }}" alt="Foto bukti {{ $loop->iteration }}" loading="lazy" class="w-full h-full object-cover hover:scale-105 transition">
                        </a>
                    @endforeach
                </div>
                <p class="text-xs text-slate-400 mt-2">Klik foto untuk melihat ukuran penuh.</p>
            @else
                <div class="border-2 border-dashed rounded-lg p-8 text-center text-slate-400 text-sm">
                    Belum ada foto bukti dari pelapor.
                </div>
            @endif
        </div>
    </div>

    <div class="space-y-4">
        <div class="bg-white border rounded-xl p-5 text-sm">
            <h4 class="font-semibold mb-3">Informasi Laporan</h4>
            <dl class="space-y-2">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kode Lacak</dt><dd class="font-mono">{{ $report->tracking_code ?? '-' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Pelapor</dt><dd>{{ $report->reporter_name ?: ($report->user->name ?? 'Anonim') }}</dd></div>
                @if ($report->user?->phone)
                    <div class="flex justify-between gap-3"><dt class="text-slate-400">No. HP</dt><dd>{{ $report->user->phone }}</dd></div>
                @endif
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kategori</dt><dd>{{ $report->category ?? '-' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Sumber</dt><dd>{{ $report->source == 'community_app' ? 'Aplikasi Masyarakat' : 'Input Admin' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Diteruskan ke</dt><dd>{{ $report->assigned_to ?? '-' }}</dd></div>
            </dl>
        </div>

        <div class="bg-white border rounded-xl p-5 text-sm">
            <h4 class="font-semibold mb-3">Lokasi</h4>
            @if ($report->alamat_manual)
                <div class="mb-2 px-2 py-1.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-xs">
                    Alamat diisi manual — pelapor berada di luar wilayah Ngemplak saat melapor, lokasi belum terverifikasi GPS.
                </div>
            @endif
            @if ($report->address)
                <p class="text-slate-600 mb-2">{{ $report->address }}</p>
            @endif
            @if ($report->latitude && $report->longitude)
                <p class="text-xs text-slate-400 font-mono mb-2">{{ $report->latitude }}, {{ $report->longitude }}</p>
                <a href="https://www.google.com/maps?q={{ $report->latitude }},{{ $report->longitude }}" target="_blank" rel="noopener"
                   class="text-blue-600 hover:underline text-xs">Buka di Google Maps ↗</a>
            @elseif (! $report->address)
                <p class="text-slate-400 text-xs">Lokasi tidak dicantumkan.</p>
            @endif
        </div>

        @if ($report->status != 'resolved')
        <div class="bg-white border rounded-xl p-5 space-y-3">
            <h4 class="font-semibold text-sm">Tindak Lanjut</h4>
            <form method="POST" action="{{ route('laporan.assign', $report) }}" class="flex gap-2">
                @csrf @method('PATCH')
                <select name="assigned_to" class="border rounded-lg text-xs px-2 py-1.5 flex-1">
                    @foreach (['Polsek' => 'Polsek', 'Damkar' => 'Damkar'] as $value => $label)
                        <option value="{{ $value }}" @selected($report->assigned_to == $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn-aksi btn-aksi-primary">Teruskan</button>
            </form>
            <form method="POST" action="{{ route('laporan.resolve', $report) }}" onsubmit="return confirm('Tandai laporan ini sebagai selesai?')">@csrf @method('PATCH')
                <button class="btn-aksi btn-aksi-success w-full">Tandai Selesai</button>
            </form>
        </div>
        @endif
    </div>
</div>
@endsection
