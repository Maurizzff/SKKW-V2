<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Fitur SOS Darurat dihapus: halaman admin, data peta, endpoint publik, dan tabel. */
class PenghapusanSosTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_sos_reports_sudah_dihapus(): void
    {
        $this->assertFalse(Schema::hasTable('sos_reports'));
    }

    public function test_endpoint_dan_halaman_sos_tidak_ada(): void
    {
        $this->postJson('/api/public/sos', ['category' => 'kriminal'])->assertNotFound();

        $admin = User::factory()->create(['role' => 'admin_kecamatan']);
        $this->actingAs($admin)->get('/sos-darurat')->assertNotFound();
        $this->actingAs($admin)->get('/api/peta/sos')->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('SOS Darurat');
        $this->actingAs($admin)->getJson('/api/peta/realtime')->assertOk()->assertJsonMissingPath('new_sos')->assertJsonMissingPath('selesai.sos');
    }

    public function test_peta_publik_tanpa_field_sos(): void
    {
        $this->getJson('/api/public/peta')->assertOk();
        $this->assertStringNotContainsString('"sos"', $this->getJson('/api/public/peta')->getContent());
    }
}
