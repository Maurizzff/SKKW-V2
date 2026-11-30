@extends('layouts.app')
@section('title', 'Peta Wilayah')
@section('page-title', 'GIS Kecamatan Ngemplak, Boyolali')
@section('page-subtitle', 'Real-time Public Safety Monitoring')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-6">
    <div class="bg-white border rounded-xl p-4">
        <div class="text-xs text-gray-500 mb-1">TOTAL KEJADIAN (24J)</div>
        <div class="text-2xl font-bold" id="stat-total">{{ $stats['total_24h'] }}</div>
    </div>
    <div class="bg-white border rounded-xl p-4">
        <div class="text-xs text-gray-500 mb-1">LAPORAN WARGA BELUM SELESAI</div>
        <div class="text-2xl font-bold">{{ $stats['laporan_aktif'] }} <span class="text-sm font-normal">laporan</span></div>
    </div>
    <div class="bg-white border rounded-xl p-4">
        <div class="text-xs text-gray-500 mb-1">LAPORAN WARGA SELESAI</div>
        <div class="text-2xl font-bold">{{ $stats['laporan_selesai'] }} <span class="text-sm font-normal">laporan</span></div>
    </div>
    <div class="bg-white border rounded-xl p-4">
        <div>
            <div class="text-xs text-gray-500 mb-1">Status Live</div>
            <div class="text-xs flex items-center gap-1.5">
                <span id="live-dot" class="w-2 h-2 rounded-full bg-green-500 inline-block animate-pulse"></span>
                <span id="live-text" class="text-green-600 font-medium">Terhubung — update tiap 20 detik</span>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
    <div class="space-y-4">
        <div class="bg-white border rounded-xl p-4">
            <h4 class="font-semibold text-sm mb-3">Tingkat Risiko</h4>
            <div class="text-sm space-y-2">
                <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full inline-block animate-pulse" style="background:#ff1a1a"></span> Kritis / Darurat</div>
                <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full inline-block animate-pulse" style="background:#ff6a00"></span> Tinggi</div>
                <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full inline-block" style="background:#ffd000"></span> Sedang</div>
                <div class="flex items-center gap-2"><span class="w-3 h-3 rounded-full inline-block" style="background:#22c55e"></span> Aman</div>
            </div>
        </div>
        <div class="bg-white border rounded-xl p-4">
            <h4 class="font-semibold text-sm mb-3">Fasilitas Umum</h4>
            <div class="text-xs space-y-1.5 text-slate-600">
                @foreach (array_intersect_key(\App\Models\Landmark::KATEGORI_PETA, $landmarks->pluck('category')->flip()->all()) as $kategori => $label)
                <div class="flex items-center gap-2"><img src="{{ asset("images/fasilitas/{$kategori}.png") }}" alt="" class="w-4 h-4 object-contain"> {{ $label }}</div>
                @endforeach
            </div>
        </div>
        <form method="GET" class="bg-white border rounded-xl p-4">
            <label class="text-xs text-gray-500">Jenis Kejadian</label>
            <select name="jenis" class="w-full border rounded-lg p-2 text-sm mt-1 mb-3">
                <option value="">Semua Kejadian</option>
                <option value="Bencana" @selected(request('jenis') === 'Bencana')>Bencana</option>
                <option value="Kriminalitas" @selected(request('jenis') === 'Kriminalitas')>Kriminalitas</option>
            </select>
            <button class="w-full bg-blue-600 text-white rounded-lg py-2 text-sm font-medium">Terapkan Filter</button>
        </form>

        <div id="address-panel" class="bg-white border rounded-xl p-4 hidden">
            <h4 class="font-semibold text-sm mb-2">Lokasi Terpilih</h4>
            <div id="address-loading" class="text-xs text-gray-400 hidden">Mencari alamat...</div>
            <div id="address-content" class="text-sm text-gray-700 space-y-1"></div>
        </div>
    </div>

    <div class="lg:col-span-3 bg-white border rounded-xl overflow-hidden relative">
        <div id="gis-map" style="height:650px;"></div>
        <div class="absolute bottom-3 left-3 bg-white/95 backdrop-blur px-3 py-1.5 rounded-lg text-xs text-gray-600 shadow z-[1000]">
            Klik titik mana pun di peta untuk melihat alamat lengkapnya
        </div>
    </div>
</div>

<div class="mt-4 bg-slate-50 border rounded-xl p-4 text-xs text-slate-600">
    Batas Kecamatan Ngemplak dan 12 desa bersumber dari data administratif <b>OpenStreetMap</b> (© OpenStreetMap contributors, ODbL).
    Laporan dari aplikasi masyarakat yang lokasinya di luar batas kecamatan otomatis ditolak.
</div>
@endsection

@section('scripts')
<style>
    @keyframes pulse {

        0%,
        100% {
            transform: scale(1);
            opacity: 1;
        }

        50% {
            transform: scale(1.2);
            opacity: .7;
        }
    }

    /* label nama desa di tengah poligon, terbaca di atas citra satelit */
    .leaflet-tooltip.desa-label {
        background: transparent;
        border: 0;
        box-shadow: none;
        color: #fff;
        font-weight: 700;
        font-size: 11px;
        letter-spacing: .02em;
        text-shadow: 0 0 3px #000, 0 0 6px rgba(0, 0, 0, .8);
    }

    .leaflet-tooltip.desa-label::before {
        display: none;
    }

    /* area kritis/tinggi berkedip agar langsung terlihat */
    .risk-pulse {
        animation: riskPulse 1.4s ease-in-out infinite;
    }

    @keyframes riskPulse {

        0%,
        100% {
            fill-opacity: .65;
            stroke-opacity: 1;
        }

        50% {
            fill-opacity: .3;
            stroke-opacity: .55;
        }
    }
</style>
<script>
    // ---------------- Peta dikunci hanya pada wilayah Kecamatan Ngemplak ----------------
    const kecamatan = @json($kecamatan);
    const kecamatanBounds = L.latLngBounds(kecamatan.bounds);

    const map = L.map('gis-map', {
        maxBounds: kecamatanBounds.pad(0.12), // tidak bisa digeser jauh keluar kecamatan
        maxBoundsViscosity: 1.0,
    });
    map.fitBounds(kecamatanBounds, {
        padding: [10, 10]
    });
    map.setMinZoom(map.getZoom()); // tidak bisa zoom-out melebihi satu kecamatan

    const baseLayers = {
        'Satelit': L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Citra &copy; Esri, Maxar, Earthstar Geographics',
            maxZoom: 19,
        }),
        'Peta Jalan': L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19,
        }),
    };
    baseLayers['Satelit'].addTo(map);
    L.control.layers(baseLayers, null, {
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

    // Ray casting point-in-polygon ([lat, lng]) untuk menandai klik di luar wilayah
    function inKecamatan(lat, lng) {
        return kecamatan.boundary.some(ring => {
            let inside = false;
            for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
                const [yi, xi] = ring[i], [yj, xj] = ring[j];
                if ((yi > lat) !== (yj > lat) && lng < (xj - xi) * (lat - yi) / (yj - yi) + xi) inside = !inside;
            }
            return inside;
        });
    }

    // Tombol buka lokasi di Google Maps via Google Maps URLs (gratis, tanpa API key).
    // Di HP, link ini otomatis membuka aplikasi Google Maps.
    // `!text-*` diperlukan karena Leaflet mewarnai semua <a> di dalam popup.
    function googleMapsLinks(lat, lng, {
        viewLabel = 'Lihat di Google Maps',
        directions = true
    } = {}) {
        lat = Number(lat);
        lng = Number(lng);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return '';

        const q = encodeURIComponent(`${lat.toFixed(6)},${lng.toFixed(6)}`);
        const btn = 'inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-medium no-underline';
        return `<div class="mt-2 flex flex-wrap gap-1.5">
            <a href="https://www.google.com/maps/search/?api=1&query=${q}" target="_blank" rel="noopener noreferrer"
               class="${btn} bg-blue-600 hover:bg-blue-700 !text-white">${viewLabel}</a>
            ${directions ? `<a href="https://www.google.com/maps/dir/?api=1&destination=${q}" target="_blank" rel="noopener noreferrer"
               class="${btn} border border-blue-600 hover:bg-blue-50 !text-blue-600">Petunjuk Arah</a>` : ''}
        </div>`;
    }

    const colors = {
        kritis: '#ff1a1a',
        tinggi: '#ff6a00',
        sedang: '#ffd000',
        aman: '#22c55e'
    };

    // Area bahaya/peringatan dibuat mencolok: isi lebih pekat, garis tepi tebal, kritis & tinggi berkedip
    const riskStyles = {
        kritis: {
            fillOpacity: 0.6,
            weight: 4,
            dashArray: null,
            pulse: true
        },
        tinggi: {
            fillOpacity: 0.5,
            weight: 3.5,
            dashArray: null,
            pulse: true
        },
        sedang: {
            fillOpacity: 0.4,
            weight: 3,
            dashArray: null,
            pulse: false
        },
        aman: {
            fillOpacity: 0.15,
            weight: 1.5,
            dashArray: '4 3',
            pulse: false
        },
    };

    // darurat = {kejadian} bila desa punya kejadian darurat aktif (24 jam) → selalu merah berkedip.
    // Desa tanpa kasus aktif (semua sudah ditangani) tidak diberi warna peringatan walau Risk Index-nya tinggi.
    function mapStatus(p) {
        if (p.darurat) return 'kritis';
        return p.kasus_aktif > 0 ? p.risk_status : 'aman';
    }

    function applyRiskStyle(poly, p) {
        const status = mapStatus(p);
        const color = colors[status] || '#2563eb';
        const s = riskStyles[status] || riskStyles.aman;
        poly.setStyle({
            color: s.pulse || status === 'sedang' ? color : '#ffffff',
            fillColor: color,
            fillOpacity: s.fillOpacity,
            weight: s.weight,
            dashArray: s.dashArray,
        });
        poly.getElement()?.classList.toggle('risk-pulse', s.pulse);
        if (s.pulse) poly.bringToFront();
    }

    function regionLabel(p) {
        return p.darurat ? `DARURAT<br>${p.name}` : p.name;
    }

    function daruratText(d) {
        if (!d) return '';
        const parts = [];
        if (d.kejadian) parts.push(`${d.kejadian} kejadian darurat`);
        return `<div class="mt-1 mb-1 px-2 py-1 rounded bg-red-600 text-white text-xs font-bold">DARURAT — ${parts.join(' & ')} (24 jam terakhir)</div>`;
    }

    // Titik di luar Kecamatan Ngemplak tidak digambar
    function insideArea(lat, lng) {
        lat = Number(lat);
        lng = Number(lng);
        return Number.isFinite(lat) && Number.isFinite(lng) && lat !== 0 && inKecamatan(lat, lng);
    }
    const polygonLayer = L.layerGroup().addTo(map);
    const incidentLayer = L.layerGroup().addTo(map);
    const landmarkLayer = L.layerGroup().addTo(map);
    const wargaLayer = L.layerGroup().addTo(map);
    const clickMarkerLayer = L.layerGroup().addTo(map);

    let regionPolygons = {};

    // Penanda fasilitas = favicon situs resmi instansi terkait (disimpan di public/images/fasilitas/{kategori}.png)
    const landmarkIconUrl = kategori => `{{ asset('images/fasilitas') }}/${kategori}.png`;

    function renderRegions(features) {
        polygonLayer.clearLayers();
        regionPolygons = {};

        features.forEach(f => {
            const [lng, lat] = f.geometry.coordinates;
            const p = f.properties;

            if (p.boundary && p.boundary.length) {
                const poly = L.polygon(p.boundary, {
                    bubblingMouseEvents: false // agar klik poligon tidak dianggap klik area kosong peta
                }).addTo(polygonLayer);
                applyRiskStyle(poly, p);
                poly.bindTooltip(regionLabel(p), {
                    permanent: true,
                    direction: 'center',
                    className: 'desa-label'
                });
                const center = poly.getBounds().getCenter();
                poly.bindPopup(popupRegion(p, center.lat, center.lng));
                poly.on('click', () => showAddressPanel(lat, lng, p.name));
                poly.regionProps = p;
                regionPolygons[p.id] = poly;
            }

        });
    }

    function popupRegion(p, lat, lng) {
        return `<b>${p.name}</b><br>
                ${daruratText(p.darurat)}
                Kasus aktif: <b>${p.kasus_aktif ?? 0}</b>${p.kasus_aktif ? '' : ' <span class="text-green-700">— semua sudah ditangani</span>'}<br>
                Risk Index: <b>${p.risk_status?.toUpperCase()}</b> (skor ${p.risk_score})<br>
                Isu dominan: ${p.dominant_issue ?? '-'}<br>
                Penduduk: ${p.population_total ? p.population_total.toLocaleString('id-ID') + ' jiwa' : '-'}<br>
                <button onclick="window.__lookupAddress(${p.id})" class="text-blue-600 text-xs mt-1">Lihat alamat wilayah ini</button>
                ${googleMapsLinks(lat, lng)}`;
    }

    fetch("{{ route('peta.geojson') }}").then(r => r.json()).then(geo => renderRegions(geo.features));

    // Landmark / fasilitas umum
    fetch("{{ route('peta.landmarks') }}").then(r => r.json()).then(items => {
        items.forEach(l => {
            if (!insideArea(l.latitude, l.longitude)) return;
            L.marker([l.latitude, l.longitude], {
                    icon: L.divIcon({
                        className: '',
                        iconSize: [30, 30],
                        iconAnchor: [15, 15],
                        html: `<div style="width:30px;height:30px;border-radius:50%;background:#fff;border:2px solid #1e3a8a;box-shadow:0 1px 4px rgba(0,0,0,.4);display:flex;align-items:center;justify-content:center"><img src="${landmarkIconUrl(l.category)}" alt="" style="width:20px;height:20px;object-fit:contain"></div>`
                    })
                })
                .addTo(landmarkLayer)
                .bindPopup(`<b>${l.name}</b><br><span class="text-xs">${l.description ?? ''}</span>${googleMapsLinks(l.latitude, l.longitude)}`);
        });
    });

    // Titik per id, agar bisa dihapus otomatis begitu kejadian/laporan selesai ditangani
    const markers = {
        incidents: new Map(),
        reports: new Map()
    };

    function removeResolved(selesai = {}) {
        const layers = {
            incidents: incidentLayer,
            reports: wargaLayer
        };
        Object.entries(layers).forEach(([key, layer]) => {
            (selesai[key] || []).forEach(id => {
                const marker = markers[key].get(id);
                if (!marker) return;
                layer.removeLayer(marker);
                markers[key].delete(id);
            });
        });
    }

    function renderIncident(i) {
        if (markers.incidents.has(i.id) || !insideArea(i.latitude, i.longitude)) return;
        const marker = L.marker([i.latitude, i.longitude]).addTo(incidentLayer);
        markers.incidents.set(i.id, marker);
        marker.bindPopup(`<b>${i.category}</b> ${i.code ?? ''}<br>${i.location_text}<br>Status: ${i.status}<br>${i.address ? i.address : ''}${googleMapsLinks(i.latitude, i.longitude)}`);
        marker.on('click', () => showAddressPanel(i.latitude, i.longitude, i.location_text));
    }
    @json($incidents).forEach(renderIncident);

    // Laporan warga — DITAMPILKAN DI LOKASI ASLI PELAPOR (dari koordinat yang
    // dikirim lewat POST /api/public/laporan, bukan titik input manual admin)
    // Laporan prioritas tinggi = merah besar berkedip; alamat manual (tanpa GPS) = titik tengah desa, garis putus-putus
    function renderWargaReport(r) {
        if (markers.reports.has(r.id) || !insideArea(r.latitude, r.longitude)) return;

        const urgent = r.priority === 'high';
        const size = urgent ? 18 : 12;
        const bg = urgent ? '#ff1a1a' : '#2563eb';
        const border = r.perkiraan ? '2px dashed #0f172a' : '2px solid white';
        const icon = L.divIcon({
            className: '',
            iconSize: [size, size],
            html: `<div style="background:${bg};width:${size}px;height:${size}px;border-radius:50%;border:${border};box-shadow:0 0 ${urgent ? 10 : 3}px ${urgent ? '#ff1a1a' : 'rgba(0,0,0,.4)'};${urgent ? 'animation:pulse 1s infinite' : ''}"></div>`
        });
        const marker = L.marker([r.latitude, r.longitude], {
            icon,
            zIndexOffset: urgent ? 1000 : 0
        }).addTo(wargaLayer);
        markers.reports.set(r.id, marker);
        marker.bindPopup(`<b>Laporan Warga</b> ${urgent ? '<span class="px-1.5 py-0.5 rounded bg-red-600 text-white text-[10px] font-bold">PRIORITAS TINGGI</span>' : ''}<br>
            ${r.title}<br>Kategori: ${r.category ?? '-'} · Desa ${r.region ?? '-'}<br>Status: ${r.status}<br>
            ${r.perkiraan ? `<div class="text-xs text-amber-700 mt-1">Alamat manual (titik = perkiraan tengah desa):<br>${r.address ?? '-'}</div>` : ''}
            <span class="text-xs text-gray-400">${r.created_at ?? ''}</span><br>
            <a href="${r.detail_url}" class="text-xs font-medium">Lihat detail laporan →</a>
            ${r.perkiraan ? '' : googleMapsLinks(r.latitude, r.longitude)}`);
    }
    fetch("{{ route('peta.community-reports') }}").then(r => r.json()).then(items => items.forEach(renderWargaReport));

    function showAddressPanel(lat, lon, label = null) {
        const panel = document.getElementById('address-panel');
        const loading = document.getElementById('address-loading');
        const content = document.getElementById('address-content');
        panel.classList.remove('hidden');
        loading.classList.remove('hidden');
        content.innerHTML = '';

        fetch(`{{ route('peta.alamat') }}?lat=${lat}&lon=${lon}`).then(r => r.json()).then(res => {
            loading.classList.add('hidden');
            if (res.data) {
                content.innerHTML = `${label ? `<div class="font-medium">${label}</div>` : ''}
                    <div class="text-gray-600">${res.data.formatted_address ?? '-'}</div>
                    <div class="text-xs text-gray-400 mt-1">Lat: ${Number(lat).toFixed(5)}, Lon: ${Number(lon).toFixed(5)}</div>
                    ${googleMapsLinks(lat, lon)}`;
            } else {
                content.innerHTML = `<div class="text-red-500 text-xs">${res.error ?? 'Alamat tidak ditemukan.'}</div>`;
            }
        }).catch(() => {
            loading.classList.add('hidden');
            content.innerHTML = `<div class="text-red-500 text-xs">Gagal memuat alamat.</div>`;
        });

        clickMarkerLayer.clearLayers();
        L.marker([lat, lon], {
            opacity: 0.8
        }).addTo(clickMarkerLayer);
    }

    // Klik area kosong peta → popup kecil berisi koordinat + tombol Google Maps
    map.on('click', (e) => {
        const {
            lat,
            lng
        } = e.latlng;
        if (!inKecamatan(lat, lng)) {
            L.popup().setLatLng(e.latlng)
                .setContent('<div class="text-xs text-slate-500">Di luar wilayah Kecamatan Ngemplak</div>')
                .openOn(map);
            return;
        }
        L.popup()
            .setLatLng(e.latlng)
            .setContent(`<div class="text-xs text-gray-500">Titik yang dipilih</div>
                <div class="font-mono text-sm">${lat.toFixed(6)}, ${lng.toFixed(6)}</div>
                ${googleMapsLinks(lat, lng, { viewLabel: 'Buka di Google Maps', directions: false })}`)
            .openOn(map);
        showAddressPanel(lat, lng);
    });
    window.__lookupAddress = function(regionId) {
        const poly = regionPolygons[regionId];
        if (poly) {
            const c = poly.getBounds().getCenter();
            showAddressPanel(c.lat, c.lng);
        }
    };

    // pakai jam server agar laporan yang masuk tepat setelah halaman dibuka tidak terlewat
    let lastSync = @json(now()->toIso8601String());

    function pollRealtime() {
        fetch(`{{ route('peta.realtime') }}?since=${encodeURIComponent(lastSync)}`).then(r => r.json()).then(res => {
            lastSync = res.server_time;
            res.new_incidents.forEach(i => renderIncident(i));
            (res.new_reports || []).forEach(r => renderWargaReport(r));
            removeResolved(res.selesai);
            const added = res.new_incidents.length + (res.new_reports || []).length;
            if (added > 0) {
                document.getElementById('stat-total').textContent = parseInt(document.getElementById('stat-total').textContent) + added;
            }
            res.regions.forEach(r => {
                const poly = regionPolygons[r.id];
                if (!poly) return;
                Object.assign(poly.regionProps, {
                    risk_status: r.risk_status,
                    risk_score: r.risk_score,
                    darurat: r.darurat,
                    kasus_aktif: r.kasus_aktif
                });
                applyRiskStyle(poly, poly.regionProps);
                poly.setTooltipContent(regionLabel(poly.regionProps));
                const c = poly.getBounds().getCenter();
                poly.setPopupContent(popupRegion(poly.regionProps, c.lat, c.lng));
            });
            document.getElementById('live-text').textContent = 'Terhubung — update terakhir ' + new Date().toLocaleTimeString('id-ID');
        }).catch(() => {
            document.getElementById('live-dot').classList.replace('bg-green-500', 'bg-red-500');
            document.getElementById('live-text').textContent = 'Koneksi realtime terputus, mencoba lagi...';
            document.getElementById('live-text').classList.replace('text-green-600', 'text-red-600');
        });
    }
    setInterval(pollRealtime, 20000);

</script>
@endsection