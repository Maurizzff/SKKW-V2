<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi akses berdasarkan kolom users.role.
 * Pemakaian di route: ->middleware('role:admin_kecamatan,admin_polsek,admin_damkar')
 *                     ->middleware('role:masyarakat')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user && in_array($user->role, $roles, true)) {
            return $next($request);
        }

        // Permintaan dari aplikasi mobile / API -> balas JSON
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => 'Akses ditolak untuk akun ini.'], 403);
        }

        // Permintaan dari website -> keluarkan sesi dan kembali ke halaman login
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->withErrors(['email' => 'Akun ini tidak memiliki akses ke panel admin.']);
    }
}
