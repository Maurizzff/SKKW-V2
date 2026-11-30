<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SKKW - @yield('title', 'Dashboard')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-skkw.png') }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <style>
        body {
            font-family: 'Segoe UI', ui-sans-serif, system-ui, sans-serif;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: .7rem;
            padding: .6rem 1rem;
            border-radius: .5rem;
            color: #cbd5e1;
            font-size: .85rem;
        }

        .nav-link:hover {
            background: #1e293b;
            color: #fff;
        }

        .nav-link.active {
            background: #2563eb;
            color: #fff;
            font-weight: 600;
        }

        /* Tombol aksi laporan — dipakai seragam di semua halaman (Detail, Tandai Selesai, Terima, dst.) */
        .btn-aksi {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .25rem;
            padding: .375rem .75rem;
            border: 1px solid transparent;
            border-radius: .5rem;
            font-size: .75rem;
            line-height: 1rem;
            font-weight: 600;
            white-space: nowrap;
            cursor: pointer;
            transition: background-color .15s, border-color .15s, color .15s;
        }

        .btn-aksi-outline { border-color: #2563eb; color: #2563eb; background: #fff; }
        .btn-aksi-outline:hover { background: #eff6ff; }
        .btn-aksi-primary { background: #2563eb; color: #fff; }
        .btn-aksi-primary:hover { background: #1d4ed8; }
        .btn-aksi-success { background: #16a34a; color: #fff; }
        .btn-aksi-success:hover { background: #15803d; }
        .btn-aksi-danger { border-color: #dc2626; color: #dc2626; background: #fff; }
        .btn-aksi-danger:hover { background: #fef2f2; }
    </style>
</head>

<body class="bg-slate-50 text-slate-800 overflow-hidden">
    <div class="flex h-screen">
        <aside class="w-64 h-screen bg-slate-950 text-white flex flex-col shrink-0 overflow-y-auto">
            <div class="flex items-center gap-3 px-5 py-5">
                <img src="{{ asset('images/logo-skkw.png') }}" alt="Logo SKKW" class="w-10 h-10 shrink-0">
                <div>
                    <div class="font-bold leading-tight">SKKW</div>
                    <div class="text-xs text-slate-400 leading-tight">Kec. Ngemplak, Boyolali</div>
                </div>
            </div>
            @php
            $roleLabels = ['admin_kecamatan' => 'Admin Kecamatan', 'admin_polsek' => 'Admin Polsek', 'admin_damkar' => 'Admin Damkar'];
            $myRole = auth()->user()->role ?? 'admin_kecamatan';
            @endphp
            <div class="mx-3 mb-2 px-3 py-2 rounded-lg bg-blue-600/20 border border-blue-500/30 text-xs">
                <div class="text-blue-300">Login sebagai</div>
                <div class="font-semibold text-white">{{ $roleLabels[$myRole] ?? ucfirst($myRole) }}</div>
            </div>
            <nav class="flex-1 px-3 space-y-0.5 mt-1 overflow-y-auto">
                @php
                $nav = [
                ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => ''],
                ['route' => 'peta.index', 'label' => 'Peta Wilayah', 'icon' => ''],
                ['route' => 'kejadian.index', 'label' => 'Data Kejadian', 'icon' => ''],
                ['route' => 'laporan.index', 'label' => 'Laporan Masyarakat', 'icon' => ''],
                ['route' => 'survei.index', 'label' => 'Survei Kepuasan', 'icon' => ''],
                ['route' => 'kerawanan.index', 'label' => 'Peta Rawan Banjir', 'icon' => ''],
                ];
                @endphp
                @foreach ($nav as $item)
                <a href="{{ route($item['route']) }}" class="nav-link {{ request()->routeIs($item['route'], explode('.', $item['route'])[0].'.*') ? 'active' : '' }} {{ !empty($item['highlight']) ? 'text-red-300' : '' }}">
                    <span>{{ $item['icon'] }}</span> {{ $item['label'] }}
                </a>
                @endforeach
            </nav>
            <div class="p-3 space-y-2 border-t border-slate-800">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-lg py-2">Logout</button>
                </form>
            </div>
        </aside>

        <div class="flex-1 flex flex-col min-w-0 h-screen">
            <header class="bg-white border-b px-8 py-4 flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold text-slate-900">@yield('page-title', 'Dashboard')</h1>
                    <p class="text-xs text-slate-500">@yield('page-subtitle', 'Sistem Keamanan & Keselamatan Wilayah Kecamatan Ngemplak, Kabupaten Boyolali')</p>
                </div>
                <div class="flex items-center gap-4">
                    <div class="text-right">
                        <div class="text-sm font-semibold">{{ auth()->user()->name ?? 'Admin Kecamatan' }}</div>
                        <div class="text-xs text-slate-400">{{ auth()->user()->jabatan ?? 'Operator Utama' }}</div>
                    </div>
                    <div class="w-9 h-9 rounded-full bg-slate-300"></div>
                </div>
            </header>

            @if (session('success'))
            <div class="mx-8 mt-4 bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-2 rounded-lg">{{ session('success') }}</div>
            @endif
            @if (session('error'))
            <div class="mx-8 mt-4 bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-2 rounded-lg">{{ session('error') }}</div>
            @endif
            @if (session('warning'))
            <div class="mx-8 mt-4 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm px-4 py-3 rounded-lg">
                <p class="font-medium mb-1">{{ session('warning') }}</p>
                <ul class="list-disc pl-5">
                    @foreach (session('import_errors', []) as $msg) <li>{{ $msg }}</li> @endforeach
                </ul>
            </div>
            @endif

            <main class="flex-1 p-8 overflow-y-auto">
                @yield('content')
            </main>

            <footer class="text-center text-xs text-slate-400 py-6 border-t">
                &copy; {{ date('Y') }} Kecamatan Ngemplak, Kabupaten Boyolali — Sistem Keamanan & Keselamatan Wilayah
            </footer>
        </div>
    </div>
    @yield('scripts')
</body>

</html>