<?php

namespace Database\Seeders;

use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun warga untuk DEMO aplikasi mobile.
 * Jalankan: php artisan db:seed --class=MasyarakatDemoSeeder
 * Aman dijalankan berulang (updateOrCreate berdasarkan email).
 */
class MasyarakatDemoSeeder extends Seeder
{
    public function run(): void
    {
        $akun = [
            ['name' => 'Rina Kusumawati', 'email' => 'rina@warga.skkw.id', 'phone' => '081234560001', 'desa' => 'Sobokerto'],
            ['name' => 'Budi Hartono',    'email' => 'budi@warga.skkw.id', 'phone' => '081234560002', 'desa' => 'Donohudan'],
            ['name' => 'Sri Wahyuni',     'email' => 'sri@warga.skkw.id',  'phone' => '081234560003', 'desa' => 'Ngargorejo'],
        ];

        foreach ($akun as $a) {
            User::updateOrCreate(
                ['email' => $a['email']],
                [
                    'name' => $a['name'],
                    'phone' => $a['phone'],
                    'password' => 'warga12345', // otomatis di-hash oleh cast 'hashed' di model User
                    'role' => 'masyarakat',
                    'jabatan' => 'Warga',
                    'region_id' => Region::where('name', $a['desa'])->value('id'),
                ]
            );
        }
    }
}
