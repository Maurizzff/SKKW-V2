<?php

namespace Tests\Feature;

use App\Models\AhpComparison;
use App\Models\AhpResult;
use App\Models\FloodFactor;
use App\Models\Region;
use App\Models\RegionFloodData;
use App\Models\RegionFloodScore;
use Database\Seeders\FloodFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Unit\FloodVulnerabilityServiceTest as Acuan;

class HitungKerawananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kerawanan.gis_dir' => base_path('tests/fixtures/gis')]);
        Storage::fake('public');

        foreach (ImportGisTest::DESA as $i => $nama) {
            Region::create(['name' => $nama, 'slug' => Str::slug($nama), 'latitude' => -7.5 - $i / 1000, 'longitude' => 110.75]);
        }
        $this->seed(FloodFactorSeeder::class);
        $this->artisan('skkw:import-gis')->assertSuccessful();
    }

    protected function skor(AhpResult $r): array
    {
        return $r->scores()->with('region')->get()->mapWithKeys(fn ($s) => [$s->region->name => $s])->all();
    }

    protected function cocokkan(AhpResult $r, array $acuan): void
    {
        $skor = $this->skor($r);
        $this->assertCount(12, $skor);
        foreach ($acuan as $desa => [$indeks, $kelas]) {
            $this->assertEqualsWithDelta($indeks, $skor[$desa]->indeks, Acuan::TOL, "Indeks {$desa}");
            $this->assertSame($kelas, $skor[$desa]->kelas, "Kelas {$desa}");
        }
    }

    public function test_hitung_default_2_faktor_dan_simpan_semua_langkah(): void
    {
        $this->artisan('skkw:hitung-kerawanan')
            ->expectsOutputToContain('Bobot: jarak = 0,667, elevasi = 0,333')
            ->expectsOutputToContain('CR = 0,0000 (matriks 2×2 selalu konsisten, CR = 0)')
            ->assertSuccessful();

        $r = AhpResult::sole();
        $this->assertSame(['jarak', 'elevasi'], $r->faktor);
        $this->assertEquals([[1, 2], [0.5, 1]], $r->matriks);
        $this->assertEqualsWithDelta([[2 / 3, 2 / 3], [1 / 3, 1 / 3]], $r->matriks_normal, 1e-9);
        $this->assertEqualsWithDelta(['jarak' => 0.6667, 'elevasi' => 0.3333], $r->bobot, 0.0001);
        $this->assertEqualsWithDelta(2.0, $r->lambda_max, 1e-9);
        $this->assertSame(0.0, $r->ci);
        $this->assertSame(0.0, $r->cr);

        $this->cocokkan($r, Acuan::HASIL_2);

        $g = $this->skor($r)['Gagaksipat'];
        $this->assertSame(['jarak' => 3.8403, 'elevasi' => 4.1314], $g->skor);
        $this->assertEqualsWithDelta(['jarak' => 2.5602, 'elevasi' => 1.3771], $g->kontribusi, 0.0001);
        $this->assertSame('jarak', $g->faktor_dominan);
        $this->assertSame('elevasi', $this->skor($r)['Pandeyan']->faktor_dominan);
    }

    public function test_hitung_3_faktor_setelah_lereng_diaktifkan(): void
    {
        FloodFactor::where('kode', 'lereng')->update(['aktif' => true]);

        $this->artisan('skkw:hitung-kerawanan')->assertSuccessful();

        $r = AhpResult::sole();
        $this->assertSame(['jarak', 'elevasi', 'lereng'], $r->faktor);
        $this->assertEqualsWithDelta(['jarak' => 0.539, 'elevasi' => 0.297, 'lereng' => 0.164], $r->bobot, Acuan::TOL);
        $this->assertEqualsWithDelta(3.0092, $r->lambda_max, 0.0001);
        $this->assertEqualsWithDelta(0.0046, $r->ci, 0.0001);
        $this->assertEqualsWithDelta(0.0079, $r->cr, 0.0001);
        $this->cocokkan($r, Acuan::HASIL_3);
    }

    public function test_hitung_ulang_menyimpan_riwayat(): void
    {
        $this->artisan('skkw:hitung-kerawanan')->assertSuccessful();
        FloodFactor::where('kode', 'lereng')->update(['aktif' => true]);
        $this->artisan('skkw:hitung-kerawanan')->assertSuccessful();

        $this->assertSame(2, AhpResult::count());
        $this->assertSame(24, RegionFloodScore::count());
        $this->assertSame(['jarak', 'elevasi', 'lereng'], app(\App\Services\FloodVulnerabilityService::class)->hasilTerbaru()->faktor);
    }

    public function test_matriks_tidak_konsisten_ditolak_tanpa_menyimpan(): void
    {
        FloodFactor::where('kode', 'lereng')->update(['aktif' => true]);
        $id = FloodFactor::pluck('id', 'kode');
        AhpComparison::where('faktor_a_id', $id['jarak'])->where('faktor_b_id', $id['elevasi'])->update(['nilai' => 9]);
        AhpComparison::where('faktor_a_id', $id['elevasi'])->where('faktor_b_id', $id['lereng'])->update(['nilai' => 9]);
        AhpComparison::where('faktor_a_id', $id['jarak'])->where('faktor_b_id', $id['lereng'])->update(['nilai' => 1 / 9]);

        $this->artisan('skkw:hitung-kerawanan')
            ->expectsOutputToContain('Matriks tidak konsisten: CR = ')
            ->assertFailed();

        $this->assertSame(0, AhpResult::count());
        $this->assertSame(0, RegionFloodScore::count());
    }

    public function test_faktor_lahan_tanpa_data_ditolak(): void
    {
        FloodFactor::where('kode', 'lahan')->update(['aktif' => true]);

        $this->artisan('skkw:hitung-kerawanan')
            ->expectsOutputToContain('Faktor aktif tanpa data lengkap: Tutupan lahan')
            ->assertFailed();

        $this->assertSame(0, AhpResult::count());
    }

    public function test_tanpa_faktor_aktif_ditolak(): void
    {
        FloodFactor::query()->update(['aktif' => false]);

        $this->artisan('skkw:hitung-kerawanan')->expectsOutputToContain('Belum ada faktor aktif')->assertFailed();
    }

    public function test_data_belum_diimpor_ditolak(): void
    {
        RegionFloodData::query()->delete();

        $this->artisan('skkw:hitung-kerawanan')->expectsOutputToContain('skkw:import-gis')->assertFailed();
    }
}
