@extends('layouts.app')
@section('title', 'Detail Kejadian')
@section('page-title', 'Detail Kejadian')
@section('page-subtitle', $incident->code)

@php
    $statusClass = $incident->status == 'selesai' ? 'bg-green-100 text-green-700' : 'bg-orange-100 text-orange-700';
    $severityClass = ['tinggi' => 'bg-red-100 text-red-700', 'sedang' => 'bg-yellow-100 text-yellow-700'][$incident->severity] ?? 'bg-slate-100 text-slate-600';
    $sourceLabel = ['laporan_masyarakat' => 'Laporan Masyarakat', 'manual' => 'Input Admin'][$incident->source] ?? ucfirst(str_replace('_', ' ', $incident->source));
@endphp

@section('content')
<a href="{{ route('kejadian.index') }}" class="inline-block text-sm text-slate-500 hover:text-slate-800 mb-4">← Kembali ke data kejadian</a>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-4">
        <div class="bg-white border rounded-xl p-5">
            <div class="flex items-start justify-between gap-3 mb-2">
                <h3 class="text-lg font-semibold">{{ $report->title ?? $incident->category.' — '.($incident->region->name ?? '-') }}</h3>
                <div class="flex gap-2 shrink-0">
                    <span class="px-2 py-0.5 rounded text-xs font-bold {{ $statusClass }}">{{ strtoupper($incident->status) }}</span>
                    <span class="px-2 py-0.5 rounded text-xs font-bold {{ $severityClass }}">{{ strtoupper($incident->severity) }}</span>
                </div>
            </div>
            <p class="text-xs text-slate-400 mb-4">
                {{ $incident->region->name ?? '-' }} · {{ $incident->occurred_at->translatedFormat('d M Y, H:i') }} ({{ $incident->occurred_at->diffForHumans() }})
            </p>
            <p class="text-sm text-slate-700 whitespace-pre-line">{{ $report->body ?? ($incident->description ?: 'Tidak ada deskripsi.') }}</p>
        </div>

        @if ($report)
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
        @endif
    </div>

    <div class="space-y-4">
        <div class="bg-white border rounded-xl p-5 text-sm">
            <h4 class="font-semibold mb-3">Informasi Kejadian</h4>
            <dl class="space-y-2">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kode</dt><dd class="font-mono">{{ $incident->code }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kategori</dt><dd>{{ $incident->category }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Desa</dt><dd>{{ $incident->region->name ?? '-' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Sumber</dt><dd>{{ $sourceLabel }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Ditangani oleh</dt><dd>{{ $incident->handler->name ?? '-' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Selesai pada</dt><dd>{{ $incident->resolved_at?->translatedFormat('d M Y, H:i') ?? '-' }}</dd></div>
            </dl>
        </div>

        @if ($report)
        <div class="bg-white border rounded-xl p-5 text-sm">
            <h4 class="font-semibold mb-3">Laporan Warga</h4>
            <dl class="space-y-2">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kode Lacak</dt><dd class="font-mono">{{ $report->tracking_code ?? '-' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Pelapor</dt><dd>{{ $report->reporter_name ?: ($report->user->name ?? 'Anonim') }}</dd></div>
                @if ($report->user?->phone)
                    <div class="flex justify-between gap-3"><dt class="text-slate-400">No. HP</dt><dd>{{ $report->user->phone }}</dd></div>
                @endif
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Asal</dt><dd>{{ $report->source == 'community_app' ? 'Aplikasi Masyarakat' : 'Input Admin' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Diteruskan ke</dt><dd>{{ $report->assigned_to ?? '-' }}</dd></div>
            </dl>
            <a href="{{ route('laporan.show', $report) }}" class="btn-aksi btn-aksi-outline w-full mt-4">Buka Laporan Masyarakat</a>
        </div>
        @endif

        <div class="bg-white border rounded-xl p-5 text-sm">
            <h4 class="font-semibold mb-3">Lokasi</h4>
            @if ($report?->alamat_manual)
                <div class="mb-2 px-2 py-1.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-xs">
                    Alamat diisi manual oleh pelapor dari luar wilayah — belum terverifikasi GPS.
                </div>
            @endif
            <p class="text-slate-600 mb-2">{{ $incident->address ?: $incident->location_text }}</p>
            @if ($incident->latitude && $incident->longitude)
                <p class="text-xs text-slate-400 font-mono mb-2">{{ $incident->latitude }}, {{ $incident->longitude }}</p>
                <a href="https://www.google.com/maps?q={{ $incident->latitude }},{{ $incident->longitude }}" target="_blank" rel="noopener"
                   class="text-blue-600 hover:underline text-xs">Buka di Google Maps ↗</a>
            @endif
        </div>

        @if ($incident->status != 'selesai')
        <form method="POST" action="{{ route('kejadian.update', $incident) }}" onsubmit="return confirm('Tandai kejadian ini sebagai selesai?')">
            @csrf @method('PATCH')
            <input type="hidden" name="status" value="selesai">
            <button class="btn-aksi btn-aksi-success w-full">Tandai Selesai</button>
        </form>
        @endif
    </div>
</div>
@endsection
