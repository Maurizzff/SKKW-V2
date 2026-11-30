<?php

namespace Tests\Feature;

use App\Models\Landmark;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Peta Wilayah hanya menampilkan fasilitas terkait banjir & kriminalitas, dengan ikon favicon instansi. */
class PetaFasilitasTest extends TestCase
{
    use RefreshDatabase;

    public function test_hanya_kategori_terpilih_yang_tampil_dengan_ikon_favicon(): void
    {
        foreach (['bandara', 'waduk', 'sungai', 'puskesmas', 'pos_polisi', 'wisata', 'sekolah', 'kantor_pemerintahan', 'infrastruktur'] as $i => $kategori) {
            Landmark::create(['name' => "Tempat {$kategori}", 'category' => $kategori, 'latitude' => -7.51 - $i / 1000, 'longitude' => 110.76]);
        }
        $admin = User::factory()->create(['role' => 'admin_kecamatan']);

        $kategori = collect($this->actingAs($admin)->getJson('/api/peta/landmarks')->assertOk()->json())->pluck('category')->sort()->values()->all();
        $this->assertSame(['bandara', 'pos_polisi', 'puskesmas', 'sungai', 'waduk'], $kategori);

        $this->actingAs($admin)->get('/peta-wilayah')->assertOk()
            ->assertSee('images/fasilitas/pos_polisi.png')
            ->assertSee('Pos Polisi')
            ->assertDontSee('Kantor Pemerintahan')
            ->assertDontSee('Sekolah</div>', false);

        foreach (array_keys(Landmark::KATEGORI_PETA) as $k) {
            $this->assertFileExists(public_path("images/fasilitas/{$k}.png"));
        }
    }
}
