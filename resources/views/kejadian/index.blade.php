@extends('layouts.app')
@section('title', 'Data Kejadian')
@section('page-title', 'Data Kejadian Keamanan')
@section('page-subtitle', 'Log manajemen dan monitoring insiden di Kecamatan Ngemplak, Boyolali')

@section('content')
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="bg-white border rounded-xl p-4"><div class="text-xs text-gray-500">Total Kejadian</div><div class="text-2xl font-bold">{{ $stats['total'] }}</div></div>
    <div class="bg-white border rounded-xl p-4"><div class="text-xs text-gray-500">Kasus Aktif</div><div class="text-2xl font-bold text-red-600">{{ $stats['aktif'] }}</div></div>
    <div class="bg-white border rounded-xl p-4"><div class="text-xs text-gray-500">Tingkat Penyelesaian</div><div class="text-2xl font-bold text-green-600">{{ $stats['resolution_rate'] }}%</div></div>
</div>

<div class="flex items-center justify-between gap-3 mb-3">
    <p class="text-xs text-slate-500">Laporan masyarakat otomatis tercatat di sini. Daftar diperbarui secara berkala.</p>
    <span id="new-incident-badge" class="hidden px-2 py-0.5 rounded bg-blue-100 text-blue-700 text-xs font-medium">Kejadian baru masuk — memuat ulang…</span>
</div>

<div class="bg-white border rounded-xl overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-500">
            <tr><th class="p-3">Kode</th><th class="p-3">Waktu</th><th class="p-3">Kategori</th><th class="p-3">Lokasi</th><th class="p-3">Status</th><th class="p-3">Aksi</th></tr>
        </thead>
        <tbody>
        @forelse ($incidents as $i)
            <tr class="border-t">
                <td class="p-3 font-medium">
                    {{ $i->code }}
                    @if ($i->community_report_id)
                    <div class="mt-0.5"><span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-medium">Laporan Warga</span></div>
                    @endif
                </td>
                <td class="p-3 text-slate-500">{{ $i->occurred_at->format('d/m/Y H:i') }}</td>
                <td class="p-3">{{ $i->category }}</td>
                <td class="p-3">{{ $i->location_text }}<div class="text-xs text-slate-400">{{ $i->region->name }}</div></td>
                <td class="p-3">
                    <span class="px-2 py-0.5 rounded text-xs {{ $i->status == 'selesai' ? 'bg-green-100 text-green-700' : 'bg-orange-100 text-orange-700' }}">{{ ucfirst($i->status) }}</span>
                </td>
                <td class="p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('kejadian.show', $i) }}" class="btn-aksi btn-aksi-outline">Detail</a>
                        @if ($i->status != 'selesai')
                        <form method="POST" action="{{ route('kejadian.update', $i) }}" onsubmit="return confirm('Tandai kejadian {{ $i->code }} sebagai selesai?')">@csrf @method('PATCH')<input type="hidden" name="status" value="selesai">
                            <button class="btn-aksi btn-aksi-success">Tandai Selesai</button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-6 text-center text-slate-400">Belum ada data kejadian.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="p-4 border-t">{{ $incidents->links() }}</div>
</div>
@endsection

@section('scripts')
<script>
    // Cek berkala apakah ada kejadian baru (mis. laporan dari aplikasi masyarakat), lalu muat ulang daftar
    const knownLatestId = @json($latestId);

    async function checkNewIncidents() {
        if (document.hidden) return;
        try {
            const res = await fetch(@json(route('kejadian.latest')), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const { latest_id } = await res.json();
            if (latest_id && latest_id !== knownLatestId) {
                document.getElementById('new-incident-badge').classList.remove('hidden');
                setTimeout(() => location.reload(), 800);
            }
        } catch (e) {
            // abaikan gangguan jaringan sesaat; dicoba lagi pada interval berikutnya
        }
    }

    setInterval(checkNewIncidents, 15000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) checkNewIncidents(); });
</script>
@endsection
