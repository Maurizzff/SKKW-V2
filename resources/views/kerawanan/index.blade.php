@extends('layouts.app')
@section('title', 'Analisis Kerawanan Banjir')
@section('page-title', 'Peta Kerawanan Banjir')
@section('page-subtitle', 'Desa mana saja yang secara geografis lebih mudah tergenang banjir di Kecamatan Ngemplak')

@php
$warna = ['rendah' => '#2EA043', 'sedang' => '#F0BE28', 'tinggi' => '#D73027'];
$badge = ['rendah' => 'bg-green-100 text-green-800', 'sedang' => 'bg-yellow-100 text-yellow-800', 'tinggi' => 'bg-red-100 text-red-700'];
$judul = ['tinggi' => 'Kerawanan Tinggi', 'sedang' => 'Kerawanan Sedang', 'rendah' => 'Kerawanan Rendah'];
$arti = [
'tinggi' => 'Wilayah umumnya dekat sungai dan/atau berada di dataran rendah, sehingga air lebih mudah menggenang. Perlu kewaspadaan lebih saat hujan deras.',
'sedang' => 'Sebagian wilayah cukup dekat sungai atau cukup rendah. Genangan mungkin terjadi saat hujan lebat berkepanjangan.',
'rendah' => 'Wilayah relatif jauh dari sungai dan/atau berada di tempat yang lebih tinggi, sehingga lebih jarang tergenang.',
];
$bulat = fn ($v) => is_null($v) ? null : number_format((float) $v, 0, ',', '.');
@endphp

@section('content')

@if (! $laporan)
<div class="bg-white border rounded-xl p-10 text-center">
    <p class="font-semibold mb-2">Analisis kerawanan banjir belum dihitung.</p>
    <p class="text-sm text-slate-500 mb-4">Peta akan tampil setelah data GIS diimpor dan dihitung oleh admin sistem, dari terminal di folder project:</p>
    <pre class="inline-block text-left bg-slate-900 text-slate-100 text-xs rounded-lg px-4 py-3">php artisan skkw:import-gis
php artisan skkw:hitung-kerawanan</pre>
</div>
@else

@php
$perKelas = collect($laporan['regions'])->groupBy('class');
@endphp

{{-- ================= RINGKASAN ================= --}}
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    @foreach ($judul as $k => $label)
    <div class="bg-white border rounded-xl p-4" style="border-left: 6px solid {{ $warna[$k] }}">
        <div class="text-sm text-slate-500">{{ $label }}</div>
        <div class="text-3xl font-bold">{{ $laporan['summary'][$k] }} <span class="text-base font-normal text-slate-500">desa</span></div>
    </div>
    @endforeach
</div>

{{-- ================= PETA ================= --}}
<div class="bg-white border rounded-xl overflow-hidden mb-6">
    <div class="p-5 border-b flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="font-semibold">Peta Kerawanan Banjir per Desa</h3>
            <p class="text-xs text-slate-500">Klik salah satu desa untuk melihat penjelasannya.</p>
        </div>
        @if ($laporan['flood_overlay'])
        <label class="text-sm flex items-center gap-2">
            <input type="checkbox" id="toggle-raster">
            Tampilkan sebaran detail
        </label>
        @endif
    </div>
    <div id="flood-map" class="h-[480px]"></div>
</div>

{{-- ================= DAFTAR DESA PER TINGKAT ================= --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    @foreach ($judul as $k => $label)
    <div class="bg-white border rounded-xl p-5">
        <div class="flex items-center gap-2 mb-2">
            <span style="width:14px;height:14px;background:{{ $warna[$k] }};display:inline-block;border-radius:3px"></span>
            <h3 class="font-semibold">{{ $label }}</h3>
        </div>
        <p class="text-xs text-slate-500 mb-4">{{ $arti[$k] }}</p>
        @forelse ($perKelas->get($k, collect()) as $d)
        <div class="border-t py-2 text-sm">
            <div class="font-medium">{{ $d['name'] }}</div>
            <div class="text-xs text-slate-500">
                @if (! is_null($d['raw']['jarak_sungai_m'])) ± {{ $bulat($d['raw']['jarak_sungai_m']) }} m dari sungai @endif
                @if (! is_null($d['raw']['elevasi_m'])) · ketinggian ± {{ $bulat($d['raw']['elevasi_m']) }} m @endif
            </div>
        </div>
        @empty
        <p class="text-sm text-slate-400 border-t pt-2">Tidak ada desa.</p>
        @endforelse
    </div>
    @endforeach
</div>

<p class="text-xs text-slate-400 mb-6">
    Diperbarui {{ \Carbon\Carbon::parse($laporan['calculated_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.
    Sumber data: {{ config('kerawanan.sumber_data') }}
    Analisis tidak memakai data kejadian maupun laporan warga.
</p>

@endif

@endsection

@section('scripts')
@if ($laporan)
<script>
    const warna = @json($warna);
    const judul = @json($judul);
    const namaFaktor = @json($namaFaktor);
    const flood = @json(collect($laporan['regions'])->keyBy('id'));
    const desa = @json($regions);
    const kecamatan = @json($kecamatan);
    const overlay = @json($laporan['flood_overlay']);
    const bulat = v => v === null || v === undefined ? null : Math.round(Number(v)).toLocaleString('id-ID');

    // Peta dikunci hanya pada wilayah Kecamatan Ngemplak (sama seperti halaman Peta Wilayah)
    const kecamatanBounds = L.latLngBounds(kecamatan.bounds);
    const map = L.map('flood-map', {
        maxBounds: kecamatanBounds.pad(0.12), // tidak bisa digeser jauh keluar kecamatan
        maxBoundsViscosity: 1.0,
    });
    map.fitBounds(kecamatanBounds, {
        padding: [10, 10]
    });
    map.setMinZoom(map.getZoom()); // tidak bisa zoom-out melebihi satu kecamatan

    const base = {
        'Satelit': L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Citra &copy; Esri, Maxar, Earthstar Geographics',
            maxZoom: 19
        }),
        'Peta Jalan': L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }),
    };
    base['Satelit'].addTo(map);
    L.control.layers(base, null, {
        position: 'topright'
    }).addTo(map);

    // Area di luar kecamatan dipudarkan: poligon seluas dunia dengan "lubang" berbentuk Kecamatan Ngemplak
    const world = [
        [-90, -180],
        [-90, 180],
        [90, 180],
        [90, -180]
    ];
    L.polygon([world, ...kecamatan.boundary], {
        stroke: false,
        fillColor: '#f8fafc',
        fillOpacity: 0.82,
        interactive: false,
    }).addTo(map);
    L.polygon(kecamatan.boundary, {
        color: '#0f172a',
        weight: 3.5,
        fill: false,
        interactive: false,
    }).addTo(map);

    const polygons = [];
    if (overlay) {
        const raster = L.imageOverlay(overlay.url, overlay.bounds, {
            opacity: 0.75,
            interactive: false
        });
        document.getElementById('toggle-raster').addEventListener('change', e => {
            e.target.checked ? raster.addTo(map) : map.removeLayer(raster);
            polygons.forEach(p => p.setStyle({
                fillOpacity: e.target.checked ? 0 : 0.55
            }));
        });
    }

    desa.forEach(d => {
        const f = flood[d.id];
        if (!f || !d.boundary || !d.boundary.length) return;
        const poly = L.polygon(d.boundary, {
            color: '#1f2937',
            weight: 1.5,
            fillColor: warna[f.class],
            fillOpacity: 0.55
        }).addTo(map);
        const jarak = bulat(f.raw.jarak_sungai_m),
            elevasi = bulat(f.raw.elevasi_m);
        poly.bindPopup(`
            <div class="text-sm" style="min-width:220px">
                <div class="font-bold text-base">${d.name}</div>
                <div class="mb-2"><b style="color:${warna[f.class]}">${judul[f.class]}</b></div>
                ${jarak !== null ? `<div>Jarak rata-rata ke sungai: <b>± ${jarak} m</b></div>` : ''}
                ${elevasi !== null ? `<div>Ketinggian rata-rata: <b>± ${elevasi} m</b></div>` : ''}
                <div class="mt-2 text-xs text-slate-500">Paling berpengaruh: ${namaFaktor[f.dominant_factor] ?? f.dominant_factor}</div>
            </div>`);
        poly.bindTooltip(d.name, {
            sticky: true
        });
        polygons.push(poly);
    });

    const legend = L.control({
        position: 'bottomright'
    });
    legend.onAdd = () => {
        const div = L.DomUtil.create('div', 'bg-white rounded-lg shadow px-3 py-2 text-xs');
        div.innerHTML = '<b>Kerawanan banjir</b><br>' + ['tinggi', 'sedang', 'rendah']
            .map(k => `<div class="flex items-center gap-2 mt-1"><span style="width:14px;height:14px;background:${warna[k]};display:inline-block;border-radius:3px"></span>${judul[k].replace('Kerawanan ', '')}</div>`).join('');
        return div;
    };
    legend.addTo(map);
</script>
@endif
@endsection