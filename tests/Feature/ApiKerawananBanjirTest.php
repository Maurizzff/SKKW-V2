<?php

namespace Tests\Feature;

use App\Models\FloodFactor;
use App\Models\Region;
use Database\Seeders\FloodFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Unit\FloodVulnerabilityServiceTest as Acuan;

/** Kontrak API untuk aplikasi mobile (docs/API_KERAWANAN_BANJIR.md). */
class ApiKerawananBanjirTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['kerawanan.gis_dir' => base_path('tests/fixtures/gis')]);
        Storage::fake('public');

        foreach (ImportGisTest::DESA as $i => $nama) {
            Region::create(['name' => $nama, 'slug' => Str::slug($nama), 'latitude' => -7.5 - $i / 1000, 'longitude' => 110.75,
                'boundary' => [[-7.5, 110.75], [-7.51, 110.76], [-7.5, 110.77]], 'risk_score' => 40, 'risk_status' => 'sedang', 'dominant_issue' => 'Aman']);
        }
        $this->seed(FloodFactorSeeder::class);
    }

    protected function siapkan(): void
    {
        $this->artisan('skkw:import-gis')->assertSuccessful();
        $this->artisan('skkw:hitung-kerawanan')->assertSuccessful();
    }

    protected function desa(array $regions, string $nama): array
    {
        return collect($regions)->firstWhere('name', $nama);
    }

    public function test_peta_menambah_flood_per_desa_dan_overlay_tanpa_menghapus_field_lama(): void
    {
        $this->siapkan();

        $res = $this->getJson('/api/public/peta')->assertOk()
            ->assertJsonStructure([
                'regions' => [['id', 'name', 'latitude', 'longitude', 'boundary', 'risk_score', 'risk_status', 'dominant_issue', 'darurat',
                    'flood' => ['index', 'class', 'dominant_factor', 'scores' => ['jarak', 'elevasi'], 'raw' => ['jarak_sungai_m', 'elevasi_m', 'lereng_persen']]]],
                'landmarks', 'kecamatan' => ['boundary', 'bounds'],
                'flood_overlay' => ['url', 'bounds'],
            ]);

        $regions = $res->json('regions');
        $this->assertCount(12, $regions);
        foreach (Acuan::HASIL_2 as $nama => [$indeks, $kelas]) {
            $f = $this->desa($regions, $nama)['flood'];
            $this->assertEqualsWithDelta($indeks, $f['index'], Acuan::TOL, $nama);
            $this->assertSame($kelas, $f['class'], $nama);
        }

        $g = $this->desa($regions, 'Gagaksipat');
        $this->assertSame('jarak', $g['flood']['dominant_factor']);
        $this->assertEquals(['jarak' => 3.8403, 'elevasi' => 4.1314], $g['flood']['scores']);
        $this->assertEquals(['jarak_sungai_m' => 226.5, 'elevasi_m' => 116.35, 'lereng_persen' => 4.77], $g['flood']['raw']);
        $this->assertSame(40, $g['risk_score']);
        $this->assertSame('sedang', $g['risk_status']);
        $this->assertArrayNotHasKey('contributions', $g['flood']);

        $overlay = $res->json('flood_overlay');
        $this->assertStringEndsWith('/storage/gis/kerawanan_banjir.png', $overlay['url']);
        $this->assertEquals([[-7.543646, 110.701572], [-7.472331, 110.824923]], $overlay['bounds']);
    }

    public function test_peta_sebelum_analisis_flood_null(): void
    {
        $res = $this->getJson('/api/public/peta')->assertOk();

        $this->assertNull($res->json('flood_overlay'));
        $this->assertNull($res->json('regions.0.flood'));
        $this->assertArrayHasKey('flood', $res->json('regions.0'));
    }

    public function test_kerawanan_banjir_default_2_faktor(): void
    {
        $this->siapkan();

        $res = $this->getJson('/api/public/kerawanan-banjir')->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('method', 'AHP + Weighted Overlay')
            ->assertJsonPath('factors.0.code', 'jarak')
            ->assertJsonPath('factors.0.unit', 'm')
            ->assertJsonPath('factors.0.classes.0', ['min' => null, 'max' => 100.0, 'score' => 5])
            ->assertJsonPath('factors.1.code', 'elevasi')
            ->assertJsonPath('matrix', [[1.0, 2.0], [0.5, 1.0]])
            ->assertJsonPath('normalized_matrix', [[0.6667, 0.6667], [0.3333, 0.3333]])
            ->assertJsonPath('lambda_max', 2.0)
            ->assertJsonPath('ci', 0.0)
            ->assertJsonPath('cr', 0.0)
            ->assertJsonPath('consistent', true)
            ->assertJsonPath('class_thresholds', ['rendah_max' => 2.33, 'sedang_max' => 3.66])
            ->assertJsonPath('summary', ['rendah' => 3, 'sedang' => 7, 'tinggi' => 2])
            ->assertJsonPath('overlay_matches_result', true)
            ->assertJsonStructure(['calculated_at', 'ahp_result_id', 'cr_note', 'data_source', 'flood_overlay' => ['url', 'bounds'],
                'regions' => [['id', 'name', 'index', 'class', 'dominant_factor', 'scores', 'contributions', 'raw']]]);

        $this->assertEqualsWithDelta(0.6667, $res->json('factors.0.weight'), 0.0001);
        $this->assertEqualsWithDelta(0.3333, $res->json('factors.1.weight'), 0.0001);
        $this->assertNotNull($res->json('cr_note'));
        $this->assertStringContainsString('"lambda_max":2.0', $res->getContent()); // angka bulat tetap bertipe desimal

        // urut indeks tertinggi → terendah, sama persis dengan ringkasan.txt
        $this->assertSame(array_keys(Acuan::HASIL_2), array_column($res->json('regions'), 'name'));
        $this->assertEqualsWithDelta(3.937, $res->json('regions.0.index'), Acuan::TOL);
        $this->assertEqualsWithDelta(2.5602, $res->json('regions.0.contributions.jarak'), 0.0001);
    }

    public function test_kerawanan_banjir_3_faktor(): void
    {
        FloodFactor::where('kode', 'lereng')->update(['aktif' => true]);
        $this->siapkan();

        $res = $this->getJson('/api/public/kerawanan-banjir')->assertOk()
            ->assertJsonPath('ri', 0.58)
            ->assertJsonPath('cr_note', null)
            ->assertJsonPath('overlay_matches_result', false)
            ->assertJsonPath('summary', ['rendah' => 2, 'sedang' => 8, 'tinggi' => 2]);

        $this->assertSame(['jarak', 'elevasi', 'lereng'], array_column($res->json('factors'), 'code'));
        $this->assertEqualsWithDelta(3.0092, $res->json('lambda_max'), 0.0001);
        $this->assertEqualsWithDelta(0.0046, $res->json('ci'), 0.0001);
        $this->assertEqualsWithDelta(0.0079, $res->json('cr'), 0.0001);
        $this->assertSame(array_keys(Acuan::HASIL_3), array_column($res->json('regions'), 'name'));

        // peta ikut memakai hasil terbaru (3 faktor)
        $g = $this->desa($this->getJson('/api/public/peta')->json('regions'), 'Kismoyoso');
        $this->assertSame('sedang', $g['flood']['class']);
        $this->assertArrayHasKey('lereng', $g['flood']['scores']);
    }

    public function test_kerawanan_banjir_sebelum_dihitung(): void
    {
        $this->getJson('/api/public/kerawanan-banjir')->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('regions', [])
            ->assertJsonPath('flood_overlay', null);
    }
}
