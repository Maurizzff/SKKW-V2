<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * RoleScopeService
 * ----------------
 * Satu website, tiga role admin (admin_kecamatan, admin_polsek, admin_damkar).
 * Ketiganya login ke sistem yang SAMA dan bisa mengakses SEMUA modul, tapi
 * data yang tampil difilter sesuai fungsi masing-masing instansi:
 *
 *  - admin_kecamatan : melihat SEMUA data (pusat koordinasi)
 *  - admin_polsek     : Kriminalitas & Ketertiban
 *  - admin_damkar     : Kebakaran & Bencana
 */
class RoleScopeService
{
    public const ROLE_KECAMATAN = 'admin_kecamatan';
    public const ROLE_POLSEK = 'admin_polsek';
    public const ROLE_DAMKAR = 'admin_damkar';

    protected array $categoryMap = [
        self::ROLE_POLSEK => ['Kriminalitas', 'Ketertiban'],
        self::ROLE_DAMKAR => ['Kebakaran', 'Bencana'],
    ];

    /** Kategori kejadian/laporan yang boleh dilihat role ini. Null = semua (admin_kecamatan). */
    public function allowedCategories(User $user): ?array
    {
        return $this->categoryMap[$user->role] ?? null; // null untuk admin_kecamatan atau role tak dikenal -> tampilkan semua
    }

    /** Terapkan filter kategori ke query Eloquent apa pun yang punya kolom `category`. */
    public function scopeByCategory(Builder $query, User $user): Builder
    {
        $categories = $this->allowedCategories($user);
        return $categories ? $query->whereIn('category', $categories) : $query;
    }

    public function label(string $role): string
    {
        return match ($role) {
            self::ROLE_KECAMATAN => 'Admin Kecamatan',
            self::ROLE_POLSEK => 'Admin Polsek',
            self::ROLE_DAMKAR => 'Admin Damkar',
            default => ucfirst($role),
        };
    }

    public function isKecamatan(User $user): bool
    {
        return $user->role === self::ROLE_KECAMATAN;
    }
}
