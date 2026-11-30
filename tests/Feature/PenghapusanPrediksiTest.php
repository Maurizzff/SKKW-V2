<?php

namespace Tests\Feature;

use App\Models\CommunityReport;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Tahap 1 revisi: fitur Prediksi & Early Warning dihapus, fitur lain tetap jalan. */
class PenghapusanPrediksiTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin_kecamatan']);
    }

    protected function region(): Region
    {
        return Region::create(['name' => 'Desa Uji', 'slug' => 'desa-uji', 'latitude' => -7.52, 'longitude' => 110.76]);
    }

    public function test_tabel_prediksi_dan_early_warning_sudah_dihapus(): void
    {
        $this->assertFalse(Schema::hasTable('ai_predictions'));
        $this->assertFalse(Schema::hasTable('early_warnings'));
        $this->assertFalse(Schema::hasTable('ai_recommendations'));
    }

    public function test_tidak_ada_lagi_penamaan_ai_di_database(): void
    {
        $this->assertFalse(Schema::hasTable('ai_reports'));
        $this->assertFalse(Schema::hasTable('program_reports'));
        $this->assertFalse(Schema::hasColumn('community_reports', 'ai_confidence'));
    }

    public function test_route_prediksi_dan_early_warning_tidak_ada(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/analisis-prediksi-ai')->assertNotFound();
        $this->actingAs($admin)->get('/early-warning')->assertNotFound();
        $this->actingAs($admin)->get('/evaluasi-program')->assertNotFound();
        $this->actingAs($admin)->get('/manajemen-data')->assertNotFound();
    }

    public function test_halaman_admin_lain_tetap_bisa_dibuka(): void
    {
        $this->region();
        $admin = $this->admin();

        foreach (['/dashboard', '/dashboard/chart-data', '/survei-kepuasan', '/laporan-masyarakat', '/data-kejadian'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)->get('/dashboard')->assertDontSee('Early Warning')->assertDontSee('Prediksi');
    }

    public function test_laporan_warga_memperbarui_risk_index_desa(): void
    {
        $region = $this->region();

        CommunityReport::create([
            'region_id' => $region->id, 'title' => 'Pencurian motor', 'body' => 'Motor hilang di parkiran',
            'reporter_name' => 'Uji', 'category' => 'Kriminalitas', 'sentiment' => 'Negatif', 'priority' => 'high',
        ]);

        $region->refresh();
        $this->assertGreaterThan(0, $region->risk_score);
        $this->assertContains($region->risk_status, ['aman', 'sedang', 'tinggi', 'kritis']);
    }

    public function test_api_peta_publik_tetap_mengirim_risk_score(): void
    {
        $this->region();

        $this->getJson('/api/public/peta')->assertOk()
            ->assertJsonStructure(['regions' => [['id', 'name', 'risk_score', 'risk_status']], 'landmarks', 'kecamatan']);
    }
}
