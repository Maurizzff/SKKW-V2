<?php

namespace Database\Seeders;

use App\Models\CommunityReport;
use App\Models\Incident;
use App\Models\Landmark;
use App\Models\Region;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Services\AnalitikService;
use App\Services\WilayahService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Batas & titik tengah desa diambil dari batas administratif OpenStreetMap
     * (database/data/ngemplak_boundaries.json, lihat WilayahService).
     * Data kependudukan dari Disdukcapil Kabupaten Boyolali.
     */
    protected array $regionData = [
        ['name' => 'Ngargorejo', 'pria' => 1928, 'wanita' => 1966, 'total' => 3894, 'issue' => 'Bencana'],
        ['name' => 'Sobokerto',  'pria' => 3841, 'wanita' => 3839, 'total' => 7680, 'issue' => 'Bencana'],
        ['name' => 'Ngesrep',    'pria' => 3517, 'wanita' => 3519, 'total' => 7036, 'issue' => 'Ketertiban'],
        ['name' => 'Gagaksipat', 'pria' => 5146, 'wanita' => 5152, 'total' => 10298, 'issue' => 'Kriminalitas'],
        ['name' => 'Donohudan',  'pria' => 4033, 'wanita' => 4008, 'total' => 8041, 'issue' => 'Ketertiban'],
        ['name' => 'Sawahan',    'pria' => 5988, 'wanita' => 6048, 'total' => 12036, 'issue' => 'Kriminalitas'],
        ['name' => 'Pandeyan',   'pria' => 4494, 'wanita' => 4351, 'total' => 8845, 'issue' => 'Kebakaran'],
        ['name' => 'Kismoyoso',  'pria' => 5066, 'wanita' => 4894, 'total' => 9960, 'issue' => 'Laporan'],
        ['name' => 'Dibal',      'pria' => 3572, 'wanita' => 3598, 'total' => 7170, 'issue' => 'Laporan'],
        ['name' => 'Sindon',     'pria' => 2845, 'wanita' => 2945, 'total' => 5790, 'issue' => 'Aman'],
        ['name' => 'Manggung',   'pria' => 3889, 'wanita' => 3782, 'total' => 7671, 'issue' => 'Aman'],
        ['name' => 'Giriroto',   'pria' => 3528, 'wanita' => 3406, 'total' => 6934, 'issue' => 'Bencana'],
    ];

    public function run(): void
    {
        // ---------------- Regions (12 desa resmi Kecamatan Ngemplak, Boyolali) ----------------
        $batasDesa = app(WilayahService::class)->desa();
        foreach ($this->regionData as $d) {
            $batas = $batasDesa[$d['name']];
            Region::create([
                'name' => $d['name'],
                'slug' => Str::slug($d['name']),
                'latitude' => $batas['centroid'][0],
                'longitude' => $batas['centroid'][1],
                'address' => "Desa {$d['name']}, Kecamatan Ngemplak, Kabupaten Boyolali, Jawa Tengah 57375",
                'boundary' => $batas['rings'][0],
                'area_km2' => $batas['area_km2'],
                'population_male' => $d['pria'],
                'population_female' => $d['wanita'],
                'population_total' => $d['total'],
                'population_year' => 2024,
                'population_source' => 'Disdukcapil Kabupaten Boyolali',
                'dominant_issue' => $d['issue'],
            ]);
        }

        $byName = fn (string $n) => Region::where('name', $n)->first();
        $ngargorejo = $byName('Ngargorejo'); $sobokerto = $byName('Sobokerto'); $ngesrep = $byName('Ngesrep');
        $gagaksipat = $byName('Gagaksipat'); $donohudan = $byName('Donohudan'); $sawahan = $byName('Sawahan');
        $pandeyan = $byName('Pandeyan'); $kismoyoso = $byName('Kismoyoso'); $dibal = $byName('Dibal');
        $sindon = $byName('Sindon'); $manggung = $byName('Manggung'); $giriroto = $byName('Giriroto');

        // ---------------- Landmarks (fasilitas umum & objek nyata Kec. Ngemplak) ----------------
        $landmarks = [
            ['name' => 'Bandara Internasional Adi Soemarmo', 'category' => 'bandara', 'region' => $ngesrep, 'lat' => -7.5162, 'lng' => 110.7569, 'desc' => 'Bandara internasional, berbatasan dengan Desa Ngesrep & Gagaksipat.'],
            ['name' => 'Waduk Cengklik', 'category' => 'waduk', 'region' => $ngargorejo, 'lat' => -7.4990, 'lng' => 110.7345, 'desc' => 'Waduk seluas ±300 ha, terletak di antara Desa Ngargorejo dan Sobokerto.'],
            ['name' => 'Waduk Cengklik Park', 'category' => 'wisata', 'region' => $sobokerto, 'lat' => -7.5010, 'lng' => 110.7365, 'desc' => 'Kawasan wisata air di tepi Waduk Cengklik.'],
            ['name' => 'Sungai Pepe', 'category' => 'sungai', 'region' => $ngesrep, 'lat' => -7.5200, 'lng' => 110.7620, 'desc' => 'Sungai yang membatasi Desa Ngesrep, Gagaksipat, Donohudan, dan Sawahan di sisi selatan.'],
            ['name' => 'Kali Pepe Land', 'category' => 'wisata', 'region' => $gagaksipat, 'lat' => -7.5285, 'lng' => 110.7605, 'desc' => 'Wisata air di Dukuh Gejigan, Desa Gagaksipat, di tepi Sungai Pepe.'],
            ['name' => 'Asrama Haji Donohudan', 'category' => 'kantor_pemerintahan', 'region' => $donohudan, 'lat' => -7.5065, 'lng' => 110.7710, 'desc' => 'Asrama pemberangkatan haji untuk Jawa Tengah & DIY.'],
            ['name' => 'Kantor Kecamatan Ngemplak', 'category' => 'kantor_pemerintahan', 'region' => $ngesrep, 'lat' => -7.5190, 'lng' => 110.7590, 'desc' => 'Pusat pemerintahan Kecamatan Ngemplak.'],
            ['name' => 'Puskesmas Ngemplak', 'category' => 'puskesmas', 'region' => $gagaksipat, 'lat' => -7.5300, 'lng' => 110.7560, 'desc' => 'Fasilitas kesehatan tingkat kecamatan.'],
            ['name' => 'Polsek Ngemplak', 'category' => 'pos_polisi', 'region' => $sawahan, 'lat' => -7.5247625, 'lng' => 110.7964531, 'desc' => 'Kantor kepolisian sektor Ngemplak, Jl. Raya Ngemplak, Jetis, Sawahan (Plus Code FQGW+3HW).'],
            ['name' => 'SMP Negeri 1 Ngemplak', 'category' => 'sekolah', 'region' => $ngesrep, 'lat' => -7.5145, 'lng' => 110.7545, 'desc' => 'SMP Negeri di Dukuh Mangu, Desa Ngesrep.'],
            ['name' => 'SMP Negeri 2 Ngemplak', 'category' => 'sekolah', 'region' => $donohudan, 'lat' => -7.5030, 'lng' => 110.7670, 'desc' => 'SMP Negeri di Dukuh Mranggen, Desa Donohudan.'],
            ['name' => 'Gerbang Tol Bandara Adi Soemarmo', 'category' => 'infrastruktur', 'region' => $ngesrep, 'lat' => -7.5140, 'lng' => 110.7600, 'desc' => 'Gerbang Tol Trans-Jawa ruas Solo-Ngawi.'],
            ['name' => 'Gerbang Tol Ngemplak', 'category' => 'infrastruktur', 'region' => $sawahan, 'lat' => -7.5210, 'lng' => 110.7790, 'desc' => 'Gerbang Tol Trans-Jawa ruas Solo-Ngawi.'],
        ];

        foreach ($landmarks as $l) {
            Landmark::create([
                'name' => $l['name'], 'category' => $l['category'],
                'region_id' => $l['region']?->id, 'latitude' => $l['lat'], 'longitude' => $l['lng'],
                'description' => $l['desc'],
            ]);
        }

        // ---------------- Users ----------------
        User::create(['name' => 'Admin Kecamatan Ngemplak', 'email' => 'kecamatan@skkw-ngemplak.go.id', 'password' => Hash::make('password'), 'role' => 'admin_kecamatan', 'jabatan' => 'Operator Utama Kecamatan']);
        User::create(['name' => 'Admin Polsek Ngemplak', 'email' => 'polsek@skkw-ngemplak.go.id', 'password' => Hash::make('password'), 'role' => 'admin_polsek', 'jabatan' => 'Operator Polsek Ngemplak', 'region_id' => $ngesrep->id]);
        User::create(['name' => 'Admin Damkar Boyolali', 'email' => 'damkar@skkw-ngemplak.go.id', 'password' => Hash::make('password'), 'role' => 'admin_damkar', 'jabatan' => 'Operator Damkar Sektor Ngemplak', 'region_id' => $gagaksipat->id]);

        // ---------------- Incidents (data historis 45 hari agar grafik tren representatif) ----------------
        $regions = [$ngargorejo, $sobokerto, $ngesrep, $gagaksipat, $donohudan, $sawahan, $pandeyan, $kismoyoso, $dibal, $sindon, $manggung, $giriroto];
        // bobot kejadian lebih tinggi di desa dekat bandara/jalan utama (Gagaksipat, Sawahan, Ngesrep) — merefleksikan pola kepadatan aktivitas nyata
        $weightedRegions = [
            $gagaksipat, $gagaksipat, $gagaksipat,
            $sawahan, $sawahan, $sawahan,
            $ngesrep, $ngesrep,
            $donohudan, $pandeyan, $kismoyoso,
            $ngargorejo, $sobokerto, $dibal, $sindon, $manggung, $giriroto,
        ];
        $categories = ['Kriminalitas', 'Kebakaran', 'Ketertiban', 'Laporan Masyarakat', 'Bencana'];

        foreach (range(1, 140) as $i) {
            $region = $weightedRegions[array_rand($weightedRegions)];
            Incident::create([
                'region_id' => $region->id,
                'category' => $categories[array_rand($categories)],
                'location_text' => "Lokasi acak {$i}, Desa {$region->name}",
                'status' => collect(['proses', 'selesai'])->random(),
                'severity' => collect(['rendah', 'sedang', 'tinggi'])->random(),
                'occurred_at' => now()->subDays(rand(0, 45))->subHours(rand(0, 23)),
                'source' => 'manual',
            ]);
        }

        // beberapa kejadian "hari ini" untuk demo timeline dashboard
        $today = [
            ['region' => $gagaksipat, 'category' => 'Kriminalitas', 'loc' => 'Jl. Adisumarmo, dekat Kali Pepe Land', 'sev' => 'tinggi', 'time' => now()->setTime(8, 0)],
            ['region' => $sawahan, 'category' => 'Kebakaran', 'loc' => 'Dukuh Krajan, Desa Sawahan', 'sev' => 'tinggi', 'time' => now()->setTime(9, 15)],
            ['region' => $ngesrep, 'category' => 'Kriminalitas', 'loc' => 'Parkir area Bandara Adi Soemarmo', 'sev' => 'sedang', 'time' => now()->setTime(11, 20)],
            ['region' => $ngargorejo, 'category' => 'Bencana', 'loc' => 'Sekitar Waduk Cengklik', 'sev' => 'sedang', 'time' => now()->setTime(15, 30)],
        ];
        foreach ($today as $t) {
            Incident::create([
                'region_id' => $t['region']->id, 'category' => $t['category'], 'location_text' => $t['loc'],
                'status' => 'proses', 'severity' => $t['sev'], 'occurred_at' => $t['time'], 'source' => 'manual',
            ]);
        }

        // ---------------- Community Reports ----------------
        // Koordinat disimulasikan sebagai "dikirim dari Aplikasi Masyarakat"
        // (source = community_app) dengan offset kecil dari centroid desa,
        // supaya titik di peta GIS merepresentasikan lokasi pelapor asli.
        $analitik = app(AnalitikService::class);
        $reports = [
            ['region' => $gagaksipat, 'title' => 'Lampu Jalan Mati Dekat Kali Pepe Land', 'body' => 'Lampu penerangan jalan menuju Kali Pepe Land mati total sejak 3 hari, warga khawatir rawan kriminalitas malam hari.', 'category' => 'Infrastruktur', 'reporter' => 'Andi Wijaya'],
            ['region' => $sawahan, 'title' => 'Tumpukan Sampah Liar Dekat Pasar', 'body' => 'Sampah menumpuk di pinggir jalan dekat pasar Desa Sawahan, bau menyengat dan mengganggu warga.', 'category' => 'Lingkungan', 'reporter' => 'Rina Kartika'],
            ['region' => $ngesrep, 'title' => 'Kemacetan Area Bandara Jam Sibuk', 'body' => 'Kemacetan parah setiap sore di sekitar akses Bandara Adi Soemarmo, perlu pengaturan lalu lintas tambahan.', 'category' => 'Ketertiban', 'reporter' => 'Joko Prasetyo'],
            ['region' => $ngargorejo, 'title' => 'Jalan Rusak Menuju Waduk Cengklik', 'body' => 'Jalan menuju kawasan wisata Waduk Cengklik banyak berlubang, membahayakan pengendara terutama saat hujan.', 'category' => 'Infrastruktur', 'reporter' => 'Sri Wahyuni'],
            ['region' => $donohudan, 'title' => 'Parkir Liar Area Asrama Haji', 'body' => 'Saat musim haji, parkir liar di sekitar Asrama Haji Donohudan mengganggu akses warga sekitar.', 'category' => 'Ketertiban', 'reporter' => 'Bambang Sutrisno'],
            ['region' => $sawahan, 'title' => 'Dugaan Pencurian Motor di Dukuh Krajan', 'body' => 'Warga melaporkan kecurigaan pencurian motor di area parkir dukuh Krajan tadi malam.', 'category' => 'Kriminalitas', 'reporter' => 'Warga RT 03'],
            ['region' => $gagaksipat, 'title' => 'Tawuran Remaja Dekat Terminal', 'body' => 'Terjadi keributan antar remaja di dekat area terminal bayangan, meresahkan warga sekitar.', 'category' => 'Kriminalitas', 'reporter' => 'Warga Gagaksipat'],
        ];
        foreach (range(1, 4) as $i) {
            $reports[] = ['region' => $gagaksipat, 'title' => "Laporan Lampu Jalan Tambahan #{$i}", 'body' => 'Lampu jalan padam lagi di titik lain, warga resah karena gelap gulita.', 'category' => 'Infrastruktur', 'reporter' => 'Warga '.$i];
        }
        foreach ($reports as $rep) {
            $sentiment = $analitik->classifySentiment($rep['body']);
            $latOffset = (mt_rand(-30, 30) / 10000); // offset kecil ~300m agar tidak persis di centroid
            $lngOffset = (mt_rand(-30, 30) / 10000);
            CommunityReport::create([
                'region_id' => $rep['region']->id, 'title' => $rep['title'], 'body' => $rep['body'],
                'reporter_name' => $rep['reporter'], 'category' => $rep['category'],
                'sentiment' => $sentiment, 'priority' => $analitik->priorityFromSentiment($sentiment, $rep['category']),
                'latitude' => $rep['region']->latitude + $latOffset,
                'longitude' => $rep['region']->longitude + $lngOffset,
                'address' => "Sekitar Desa {$rep['region']->name}, Kec. Ngemplak, Boyolali",
                'source' => 'community_app',
            ]);
        }

        // ---------------- Survey Responses ----------------
        $comments = [
            ['name' => 'Siti Aminah', 'region' => $gagaksipat, 'comment' => 'Petugas ramah dan sistem stabil, pelayanan cepat.', 'channel' => 'mobile'],
            ['name' => 'Budi Santoso', 'region' => $sawahan, 'comment' => 'Antrean di kios pelayanan cukup lama, kurang efisien.', 'channel' => 'kiosk'],
            ['name' => 'Dewi Lestari', 'region' => $ngesrep, 'comment' => 'Layanan terpadu, aman dan responsif.', 'channel' => 'mobile'],
            ['name' => 'Agus Salim', 'region' => $donohudan, 'comment' => 'Respon malam hari agak lambat.', 'channel' => 'phone'],
        ];
        foreach (range(1, 40) as $i) {
            $c = collect($comments)->random();
            $sentiment = $analitik->classifySentiment($c['comment']);
            SurveyResponse::create([
                'region_id' => $c['region']->id, 'respondent_name' => $c['name'].' '.$i, 'channel' => $c['channel'],
                'score_keamanan' => rand(70, 95), 'score_respon' => rand(60, 90),
                'score_petugas' => rand(70, 95), 'score_transparansi' => rand(65, 90),
                'comment' => $c['comment'], 'sentiment' => $sentiment,
            ]);
        }

        // ---------------- Risk Index terkini per desa ----------------
        $analitik->refreshAll();

        // ---------------- Kerawanan banjir (data GIS asli di database/data/gis) ----------------
        $this->call(FloodFactorSeeder::class);
        if (Artisan::call('skkw:import-gis') !== 0) {
            throw new \RuntimeException('skkw:import-gis gagal: '.trim(Artisan::output()));
        }
        $this->command?->getOutput()->write(Artisan::output());

        if (Artisan::call('skkw:hitung-kerawanan') !== 0) {
            throw new \RuntimeException('skkw:hitung-kerawanan gagal: '.trim(Artisan::output()));
        }
        $this->command?->getOutput()->write(Artisan::output());
    }
}
