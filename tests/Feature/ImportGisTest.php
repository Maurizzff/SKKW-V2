<?php

namespace Tests\Feature;

use App\Models\AhpComparison;
use App\Models\FloodFactor;
use App\Models\Region;
use App\Models\RegionFloodData;
use App\Services\GisImportService;
use Database\Seeders\FloodFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportGisTest extends TestCase
{
    use RefreshDatabase;

    public const DESA = ['Ngargorejo', 'Sobokerto', 'Ngesrep', 'Gagaksipat', 'Donohudan', 'Sawahan',
        'Pandeyan', 'Kismoyoso', 'Dibal', 'Sindon', 'Manggung', 'Giriroto'];

    protected string $fixture;
    protected array $tmpDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = base_path('tests/fixtures/gis');
        config(['kerawanan.gis_dir' => $this->fixture]);
        Storage::fake('public');

        foreach (self::DESA as $i => $nama) {
            Region::create(['name' => $nama, 'slug' => Str::slug($nama), 'latitude' => -7.5 - $i / 1000, 'longitude' => 110.75]);
        }
        $this->seed(FloodFactorSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $d) File::deleteDirectory($d);
        parent::tearDown();
    }

    /** Folder sementara berisi salinan fixture; $csv mengubah isi zonal_desa.csv; $files = file yang ikut disalin. */
    protected function tmpDir(?callable $csv = null, array $files = ['zonal_desa.csv', 'kerawanan_banjir.png', 'kerawanan_banjir_bounds.json']): string
    {
        $dir = storage_path('framework/testing/gis_'.Str::random(8));
        File::ensureDirectoryExists($dir);
        $this->tmpDirs[] = $dir;

        foreach ($files as $f) {
            File::copy("{$this->fixture}/{$f}", "{$dir}/{$f}");
        }
        if ($csv && in_array('zonal_desa.csv', $files, true)) {
            File::put("{$dir}/zonal_desa.csv", $csv(File::get("{$dir}/zonal_desa.csv")));
        }

        return $dir;
    }

    protected function data(string $desa): RegionFloodData
    {
        return RegionFloodData::whereHas('region', fn ($q) => $q->where('name', $desa))->firstOrFail();
    }

    public function test_seeder_mengisi_faktor_kelas_dan_matriks_default(): void
    {
        $f = FloodFactor::urut()->get()->keyBy('kode');

        $this->assertSame(['jarak', 'elevasi', 'lereng', 'lahan'], $f->keys()->all());
        $this->assertTrue($f['jarak']->aktif);
        $this->assertTrue($f['elevasi']->aktif);
        $this->assertFalse($f['lereng']->aktif);
        $this->assertFalse($f['lahan']->aktif);

        $jarak = $f['jarak']->classes->map(fn ($k) => [$k->batas_bawah, $k->batas_atas, $k->skor])->all();
        $this->assertEquals([[null, 100, 5], [100, 250, 4], [250, 500, 3], [500, 1000, 2], [1000, null, 1]], $jarak);

        $elevasi = $f['elevasi']->classes->pluck('batas_atas')->all();
        $this->assertEquals([113.3, 125.3, 139.5, 156.7, null], $elevasi);
        $this->assertStringContainsString('Jenks', $f['elevasi']->keterangan);
        $this->assertEquals([2, 5, 8, 15, null], $f['lereng']->classes->pluck('batas_atas')->all());
        $this->assertCount(0, $f['lahan']->classes);

        $this->assertSame(6, AhpComparison::count());
        $this->assertEquals(2, AhpComparison::where('faktor_a_id', $f['jarak']->id)->where('faktor_b_id', $f['elevasi']->id)->value('nilai'));
    }

    public function test_seeder_ulang_tidak_menimpa_pengaturan_admin(): void
    {
        $lereng = FloodFactor::where('kode', 'lereng')->first();
        $lereng->update(['aktif' => true]);
        AhpComparison::query()->first()->update(['nilai' => 5]);

        $this->seed(FloodFactorSeeder::class);

        $this->assertTrue($lereng->fresh()->aktif);
        $this->assertEquals(5, AhpComparison::query()->first()->nilai);
        $this->assertSame(4, FloodFactor::count());
        $this->assertSame(5, $lereng->classes()->count());
    }

    public function test_import_csv_asli_lengkap(): void
    {
        $this->artisan('skkw:import-gis')
            ->expectsOutputToContain('12 desa')
            ->expectsOutputToContain('lahan')
            ->assertSuccessful();

        $this->assertSame(12, RegionFloodData::count());

        $g = $this->data('Gagaksipat');
        $this->assertEquals(['jarak' => 3.8403, 'elevasi' => 4.1314, 'lereng' => 3.737, 'lahan' => null], $g->skor);
        $this->assertEquals(['jarak_sungai_m' => 226.5, 'elevasi_m' => 116.35, 'lereng_persen' => 4.77], $g->nilai_mentah);
        $this->assertSame('zonal_desa.csv', $g->sumber_file);
        $this->assertEquals(1.0, $this->data('Giriroto')->skor['jarak']);

        Storage::disk('public')->assertExists(['gis/kerawanan_banjir.png', 'gis/kerawanan_banjir_bounds.json']);
        $this->assertSame(File::get("{$this->fixture}/kerawanan_banjir.png"), Storage::disk('public')->get('gis/kerawanan_banjir.png'));
        $bounds = json_decode(Storage::disk('public')->get('gis/kerawanan_banjir_bounds.json'), true);
        $this->assertEquals([[-7.543646, 110.701572], [-7.472331, 110.824923]], $bounds['bounds']);

        $this->assertFalse(FloodFactor::where('kode', 'lahan')->first()->dataLengkap());
        $this->assertTrue(FloodFactor::where('kode', 'lereng')->first()->dataLengkap());
    }

    public function test_import_idempoten(): void
    {
        $this->artisan('skkw:import-gis')->assertSuccessful();
        $sebelum = RegionFloodData::orderBy('region_id')->get(['region_id', 'skor', 'nilai_mentah'])->toArray();

        $this->artisan('skkw:import-gis')->assertSuccessful();

        $this->assertSame(12, RegionFloodData::count());
        $this->assertEquals($sebelum, RegionFloodData::orderBy('region_id')->get(['region_id', 'skor', 'nilai_mentah'])->toArray());
    }

    public function test_nama_desa_dicocokkan_tanpa_huruf_besar_kecil_dan_spasi(): void
    {
        $dir = $this->tmpDir(fn ($csv) => str_replace(['Ngargorejo,', 'Gagaksipat,'], ['NGARGOREJO,', ' Gagak Sipat ,'], $csv));

        $this->artisan('skkw:import-gis', ['--dir' => $dir])->assertSuccessful();

        $this->assertSame(12, RegionFloodData::count());
        $this->assertEquals(3.8403, $this->data('Gagaksipat')->skor['jarak']);
    }

    public function test_desa_tidak_cocok_menggagalkan_import(): void
    {
        $dir = $this->tmpDir(fn ($csv) => str_replace('Sawahan,', 'Sawahann,', $csv));

        $this->artisan('skkw:import-gis', ['--dir' => $dir])
            ->expectsOutputToContain('tidak cocok dengan tabel regions: Sawahann')
            ->assertFailed();
        $this->assertSame(0, RegionFloodData::count());

        try {
            app(GisImportService::class)->import($dir);
            $this->fail('Import seharusnya gagal.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak ada data yang disimpan', $e->getMessage());
            $this->assertStringContainsString('tidak cocok dengan tabel regions: Sawahann.', $e->getMessage());
            $this->assertStringContainsString('Desa yang belum ada: Sawahan.', $e->getMessage());
        }
    }

    public function test_desa_kurang_dari_12_menggagalkan_import(): void
    {
        $dir = $this->tmpDir(fn ($csv) => preg_replace('/^Giriroto,.*\R/m', '', $csv));

        $this->artisan('skkw:import-gis', ['--dir' => $dir])
            ->expectsOutputToContain('CSV hanya memuat 11 dari 12 desa. Desa yang belum ada: Giriroto')
            ->assertFailed();

        $this->assertSame(0, RegionFloodData::count());
    }

    public function test_skor_bukan_angka_menggagalkan_import(): void
    {
        $dir = $this->tmpDir(fn ($csv) => str_replace('Dibal,2.0825,', 'Dibal,abc,', $csv));

        $this->artisan('skkw:import-gis', ['--dir' => $dir])
            ->expectsOutputToContain('(Dibal): mean_skor_jarak = "abc" bukan angka 1–5')
            ->assertFailed();

        $this->assertSame(0, RegionFloodData::count());
    }

    public function test_file_csv_hilang(): void
    {
        $dir = $this->tmpDir(files: []);

        $this->artisan('skkw:import-gis', ['--dir' => $dir])
            ->expectsOutputToContain('zonal_desa.csv tidak ditemukan')
            ->assertFailed();

        $this->assertSame(0, RegionFloodData::count());
    }

    public function test_png_hilang_tetap_import_data_tanpa_overlay(): void
    {
        $this->artisan('skkw:import-gis')->assertSuccessful(); // overlay lama ada
        $dir = $this->tmpDir(files: ['zonal_desa.csv', 'kerawanan_banjir_bounds.json']);

        $this->artisan('skkw:import-gis', ['--dir' => $dir])
            ->expectsOutputToContain('Overlay raster dilewati: kerawanan_banjir.png tidak ditemukan')
            ->assertSuccessful();

        $this->assertSame(12, RegionFloodData::count());
        Storage::disk('public')->assertMissing(['gis/kerawanan_banjir.png', 'gis/kerawanan_banjir_bounds.json']);
    }
}
