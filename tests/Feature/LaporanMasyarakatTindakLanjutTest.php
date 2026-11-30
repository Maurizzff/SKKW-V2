<?php

namespace Tests\Feature;

use App\Models\CommunityReport;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Laporan masyarakat: tanpa tampilan sentimen, dan hanya bisa diteruskan ke Polsek / Damkar. */
class LaporanMasyarakatTindakLanjutTest extends TestCase
{
    use RefreshDatabase;

    protected function laporan(): CommunityReport
    {
        $region = Region::create(['name' => 'Sawahan', 'slug' => 'sawahan', 'latitude' => -7.52, 'longitude' => 110.78]);

        return CommunityReport::create([
            'region_id' => $region->id, 'title' => 'Pencurian motor', 'body' => 'Motor hilang di depan rumah',
            'category' => 'Kriminalitas', 'reporter_name' => 'Budi', 'sentiment' => 'Negatif', 'priority' => 'high',
        ]);
    }

    public function test_daftar_dan_detail_tanpa_sentimen_dan_tanpa_dinas_lain(): void
    {
        $r = $this->laporan();
        $admin = User::factory()->create(['role' => 'admin_kecamatan']);

        $this->actingAs($admin)->get('/laporan-masyarakat')->assertOk()
            ->assertSee('Pencurian motor')->assertSee('Detail')->assertSee('Tandai Selesai')
            ->assertDontSee('Sentimen')->assertDontSee('Sentiment Analysis')->assertDontSee('Teruskan');

        $this->actingAs($admin)->get("/laporan-masyarakat/{$r->id}")->assertOk()
            ->assertSee('Polsek')->assertSee('Damkar')
            ->assertDontSee('Sentimen')->assertDontSee('PLN')->assertDontSee('DLH')->assertDontSee('Dinas PU');
    }

    public function test_hanya_bisa_diteruskan_ke_polsek_atau_damkar(): void
    {
        $r = $this->laporan();
        $admin = User::factory()->create(['role' => 'admin_kecamatan']);

        $this->actingAs($admin)->patch("/laporan-masyarakat/{$r->id}/assign", ['assigned_to' => 'PLN'])->assertSessionHasErrors('assigned_to');
        $this->assertSame('pending', $r->fresh()->status);

        $this->actingAs($admin)->patch("/laporan-masyarakat/{$r->id}/assign", ['assigned_to' => 'Damkar'])->assertSessionHas('success');
        $this->assertSame(['Damkar', 'assigned'], [$r->fresh()->assigned_to, $r->fresh()->status]);
    }
}
