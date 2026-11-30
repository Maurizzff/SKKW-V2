<?php

namespace Tests\Feature;

use App\Models\AhpComparison;
use App\Models\AhpResult;
use App\Models\FloodFactor;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\FloodFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Unit\FloodVulnerabilityServiceTest as Acuan;

class KerawananBanjirWebTest extends TestCase
{
    use RefreshDatabase;

    protected User $kecamatan;
    protected User $polsek;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kerawanan.gis_dir' => base_path('tests/fixtures/gis')]);
        Storage::fake('public');

        foreach (ImportGisTest::DESA as $i => $nama) {
            Region::create(['name' => $nama, 'slug' => Str::slug($nama), 'latitude' => -7.5 - $i / 1000, 'longitude' => 110.75,
                'boundary' => [[-7.5, 110.75], [-7.51, 110.76], [-7.5, 110.77]]]);
        }
        $this->seed(FloodFactorSeeder::class);
        $this->kecamatan = User::factory()->create(['role' => 'admin_kecamatan']);
        $this->polsek = User::factory()->create(['role' => 'admin_polsek']);
    }

    protected function siapkan(): void
    {
        $this->artisan('skkw:import-gis')->assertSuccessful();
        $this->artisan('skkw:hitung-kerawanan')->assertSuccessful();
    }

    public function test_halaman_sebelum_dihitung_menampilkan_petunjuk(): void
    {
        $this->actingAs($this->kecamatan)->get('/kerawanan-banjir')->assertOk()
            ->assertSee('belum dihitung')
            ->assertSee('php artisan skkw:import-gis');
    }

    public function test_halaman_menampilkan_ringkasan_peta_dan_daftar_desa_tanpa_rincian_perhitungan(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->get('/kerawanan-banjir')->assertOk()
            ->assertDontSee('Apa isi halaman ini?')
            ->assertSee('Kerawanan Tinggi')
            ->assertSee('Gagaksipat')
            ->assertSee('flood-map')
            ->assertSee('toggle-raster')
            ->assertSee('\/storage\/gis\/kerawanan_banjir.png', false) // URL raster di data JS (@json meng-escape "/")
            ->assertSee('DEMNAS (BIG)')
            // rincian perhitungan hanya di backend
            ->assertDontSee('Matriks Perbandingan Berpasangan')
            ->assertDontSee('Hasil Perhitungan AHP')
            ->assertDontSee('KONSISTEN')
            ->assertDontSee('Hitung Ulang')
            ->assertDontSee('Pengaturan Faktor')
            ->assertDontSee('Riwayat Perhitungan')
            ->assertDontSee('3,937');
    }

    public function test_menu_dan_dashboard(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->get('/dashboard')->assertOk()
            ->assertSee('Peta Rawan Banjir')
            ->assertSee('Kerawanan Banjir (AHP)')
            ->assertSee('Gagaksipat, Sawahan');
    }

    public function test_smart_recommendation_sudah_dihapus(): void
    {
        $this->actingAs($this->kecamatan)->get('/smart-recommendation')->assertNotFound();
        $this->actingAs($this->kecamatan)->get('/dashboard')->assertOk()->assertDontSee('Smart Recommendation');
    }

    public function test_ekspor_csv(): void
    {
        $this->siapkan();

        $csv = $this->actingAs($this->kecamatan)->get('/kerawanan-banjir/export')->assertOk()->streamedContent();
        $baris = array_map('str_getcsv', array_filter(explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv)))));

        $this->assertSame(['peringkat', 'desa', 'jarak_sungai_m', 'elevasi_m', 'lereng_persen', 'skor_jarak', 'skor_elevasi',
            'bobot_x_skor_jarak', 'bobot_x_skor_elevasi', 'indeks', 'kelas', 'faktor_dominan'], $baris[0]);
        $this->assertCount(13, $baris);
        $this->assertSame('Gagaksipat', $baris[1][1]);
        $this->assertEqualsWithDelta(3.937, (float) $baris[1][9], Acuan::TOL);
        $this->assertSame('Sobokerto', $baris[12][1]);
    }

    public function test_hitung_ulang_dengan_matriks_baru(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->post('/kerawanan-banjir/hitung', ['perbandingan' => ['jarak|elevasi' => '3']])
            ->assertRedirect(route('kerawanan.index'))->assertSessionHas('success');

        $this->assertSame(2, AhpResult::count());
        $this->assertEqualsWithDelta(['jarak' => 0.75, 'elevasi' => 0.25], AhpResult::latest('id')->first()->bobot, 1e-9);
        $this->assertSame($this->kecamatan->id, AhpResult::latest('id')->first()->created_by);
    }

    public function test_matriks_tidak_konsisten_ditolak_dan_tidak_disimpan(): void
    {
        FloodFactor::where('kode', 'lereng')->update(['aktif' => true]);
        $this->siapkan();
        $sebelum = AhpComparison::pluck('nilai', 'id')->all();

        $this->actingAs($this->kecamatan)->from('/kerawanan-banjir')->post('/kerawanan-banjir/hitung', ['perbandingan' => [
            'jarak|elevasi' => '9', 'elevasi|lereng' => '9', 'jarak|lereng' => '1/9',
        ]])->assertRedirect('/kerawanan-banjir')->assertSessionHas('error', fn ($m) => str_contains($m, 'Matriks tidak konsisten'));

        $this->assertSame(1, AhpResult::count());
        $this->assertSame($sebelum, AhpComparison::pluck('nilai', 'id')->all());
    }

    public function test_nilai_bukan_skala_saaty_ditolak(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->post('/kerawanan-banjir/hitung', ['perbandingan' => ['jarak|elevasi' => '12']])
            ->assertSessionHasErrors('perbandingan.jarak|elevasi');
        $this->assertSame(1, AhpResult::count());
    }

    public function test_aktifkan_lereng_langsung_menghitung_3_faktor(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->patch('/kerawanan-banjir/faktor', ['aktif' => ['jarak', 'elevasi', 'lereng']])
            ->assertRedirect(route('kerawanan.index'))->assertSessionHas('success');

        $hasil = AhpResult::latest('id')->first();
        $this->assertSame(['jarak', 'elevasi', 'lereng'], $hasil->faktor);
        $this->assertEqualsWithDelta(0.0079, $hasil->cr, 0.0001);
    }

    public function test_lahan_tanpa_data_tidak_bisa_diaktifkan(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->patch('/kerawanan-banjir/faktor', ['aktif' => ['jarak', 'elevasi', 'lahan']])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Tutupan lahan tidak dapat diaktifkan'));

        $this->assertFalse(FloodFactor::where('kode', 'lahan')->value('aktif'));
        $this->assertSame(1, AhpResult::count());
    }

    public function test_minimal_satu_faktor_aktif(): void
    {
        $this->siapkan();

        $this->actingAs($this->kecamatan)->patch('/kerawanan-banjir/faktor', ['aktif' => []])->assertSessionHas('error');
        $this->assertSame(2, FloodFactor::where('aktif', true)->count());
    }

    public function test_polsek_hanya_bisa_melihat(): void
    {
        $this->siapkan();

        $this->actingAs($this->polsek)->get('/kerawanan-banjir')->assertOk()->assertSee('Gagaksipat');
        $this->actingAs($this->polsek)->post('/kerawanan-banjir/hitung', ['perbandingan' => ['jarak|elevasi' => '3']])->assertForbidden();
        $this->actingAs($this->polsek)->patch('/kerawanan-banjir/faktor', ['aktif' => ['jarak']])->assertForbidden();
        $this->assertSame(1, AhpResult::count());
    }
}
