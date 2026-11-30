<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SKKW - Masuk</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-skkw.png') }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Segoe UI', ui-sans-serif, system-ui, sans-serif;
        }
    </style>
</head>

<body class="min-h-screen bg-gradient-to-br from-slate-950 via-slate-900 to-blue-900 text-slate-800 flex items-center justify-center p-4 sm:p-8">

    <div class="w-full max-w-4xl bg-white rounded-2xl shadow-2xl shadow-black/40 overflow-hidden grid md:grid-cols-2">

        {{-- Panel kiri: sambutan --}}
        <div class="relative hidden md:flex flex-col justify-center px-10 py-14 bg-gradient-to-br from-blue-600 to-blue-800 text-white overflow-hidden">
            {{-- Ornamen lingkaran --}}
            <div class="absolute -top-24 -right-24 w-72 h-72 rounded-full bg-blue-500/40"></div>
            <div class="absolute -bottom-20 -left-20 w-64 h-64 rounded-full bg-gradient-to-br from-blue-500 to-blue-700 shadow-2xl"></div>
            <div class="absolute bottom-10 right-8 w-36 h-36 rounded-full bg-gradient-to-br from-blue-400 to-blue-700 shadow-xl shadow-blue-950/50"></div>

            <div class="relative">
                <div class="flex items-center gap-3 mb-10">
                    <img src="{{ asset('images/logo-skkw.png') }}" alt="Logo SKKW" class="w-12 h-12 shrink-0">
                    <div>
                        <div class="font-bold leading-tight">SKKW</div>
                        <div class="text-xs text-blue-100 leading-tight">Kec. Ngemplak, Boyolali</div>
                    </div>
                </div>

                <h1 class="text-4xl font-extrabold tracking-wide">SELAMAT DATANG</h1>
                <h2 class="mt-2 text-lg font-semibold tracking-wide text-blue-100">DI SISTEM KEAMANAN &amp; KESELAMATAN WILAYAH</h2>
                <p class="mt-5 text-sm leading-relaxed text-blue-100/90 max-w-sm">
                    Pantau kejadian, laporan masyarakat, dan peringatan dini di wilayah Kecamatan Ngemplak,
                    Kabupaten Boyolali dalam satu dasbor terpadu.
                </p>
            </div>
        </div>

        {{-- Panel kanan: form login --}}
        <div class="relative px-8 sm:px-12 py-12 overflow-hidden">
            <div class="absolute -bottom-16 -right-16 w-40 h-40 rounded-full bg-gradient-to-br from-blue-500 to-blue-700"></div>

            <div class="relative">
                {{-- Logo untuk layar kecil --}}
                <div class="flex md:hidden items-center gap-3 mb-8">
                    <img src="{{ asset('images/logo-skkw.png') }}" alt="Logo SKKW" class="w-10 h-10 shrink-0">
                    <div>
                        <div class="font-bold leading-tight text-slate-900">SKKW</div>
                        <div class="text-xs text-slate-500 leading-tight">Kec. Ngemplak, Boyolali</div>
                    </div>
                </div>

                <h2 class="text-3xl font-bold text-slate-900">Masuk</h2>
                <p class="mt-1 text-sm text-slate-500">Silakan masuk menggunakan akun yang telah terdaftar.</p>

                @if (session('status'))
                <div class="mt-5 bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-2 rounded-lg">{{ session('status') }}</div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-7 space-y-4">
                    @csrf

                    {{-- Email --}}
                    <div>
                        <label for="email" class="sr-only">Email</label>
                        <div class="flex items-center gap-3 bg-slate-100 rounded-lg px-4 border border-transparent focus-within:border-blue-500 focus-within:bg-white transition">
                            <svg class="w-5 h-5 text-slate-500 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                            </svg>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                                placeholder="Email"
                                class="w-full bg-transparent py-3 text-sm placeholder-slate-400 border-0 outline-none focus:ring-0">
                        </div>
                        @foreach ($errors->get('email') as $message)
                        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                        @endforeach
                    </div>

                    {{-- Password --}}
                    <div>
                        <label for="password" class="sr-only">Password</label>
                        <div class="flex items-center gap-3 bg-slate-100 rounded-lg px-4 border border-transparent focus-within:border-blue-500 focus-within:bg-white transition">
                            <svg class="w-5 h-5 text-slate-500 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                            </svg>
                            <input id="password" type="password" name="password" required autocomplete="current-password"
                                placeholder="Password"
                                class="w-full bg-transparent py-3 text-sm placeholder-slate-400 border-0 outline-none focus:ring-0">
                            <button type="button" id="toggle-password" aria-label="Lihat password" title="Lihat password" class="text-slate-500 hover:text-blue-600 shrink-0 transition">
                                {{-- Ikon mata (password tersembunyi) --}}
                                <svg id="icon-eye" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                {{-- Ikon mata dicoret (password terlihat) --}}
                                <svg id="icon-eye-off" class="w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                            </button>
                        </div>
                        @foreach ($errors->get('password') as $message)
                        <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p>
                        @endforeach
                    </div>

                    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg py-3 shadow-md shadow-blue-600/30 transition">
                        Masuk
                    </button>
                </form>

                <p class="mt-10 text-center text-xs text-slate-400">
                    &copy; {{ date('Y') }} Kecamatan Ngemplak, Kabupaten Boyolali
                </p>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('toggle-password').addEventListener('click', function () {
            const input = document.getElementById('password');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            document.getElementById('icon-eye').classList.toggle('hidden', show);
            document.getElementById('icon-eye-off').classList.toggle('hidden', !show);
            const label = show ? 'Sembunyikan password' : 'Lihat password';
            this.setAttribute('aria-label', label);
            this.setAttribute('title', label);
        });
    </script>
</body>

</html>
