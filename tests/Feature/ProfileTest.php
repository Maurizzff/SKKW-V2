<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman profil bawaan Breeze tidak dipasang di panel admin SKKW
 * (akun dikelola lewat seeder); ganti password tetap tersedia lewat PUT /password.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_not_exposed(): void
    {
        $user = User::factory()->create(['role' => 'admin_kecamatan']);

        $this->actingAs($user)->get('/profile')->assertNotFound();
        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertNotFound();

        $this->assertNotNull($user->fresh());
    }
}
