# Dokumentasi Alur & Penjelasan Kode — SKKW Ngemplak

**SKKW** (Sistem Keamanan & Keselamatan Wilayah) adalah aplikasi web Laravel 11 untuk memantau dan menganalisis kejadian keamanan di 12 desa Kecamatan Ngemplak, Kabupaten Boyolali. Website ini adalah **panel admin** (Kecamatan, Polsek, Damkar) sekaligus **server/backend** untuk aplikasi mobile Flutter milik masyarakat.

Dokumen ini berisi:

1. Riwayat pengerjaan bersama Claude Code (apa yang diminta, apa yang diubah)
2. Teknologi dan arsitektur
3. Alur utama sistem (dari laporan warga sampai tampil di peta)
4. Penjelasan kode per lapisan: database, routes, middleware, services, models, controllers, API, tampilan
5. Cara menjalankan dan catatan untuk presentasi

---

## 1. Riwayat Pengerjaan dengan Claude Code

Diambil dari riwayat sesi Claude Code di folder project ini (3–16 Oktober 2026). Kerangka awal sistem (modul dashboard, AI service, dsb.) sudah ada sebelum sesi-sesi ini; sesi di bawah adalah penambahan, perbaikan, dan tanya-jawab.

### Sesi 1 — 3 Okt 2026: Detail laporan warga + foto bukti

| Permintaan | Hasil di kode |
|---|---|
| Tambah fitur melihat **detail laporan warga**, termasuk **foto bukti** | Route `GET /laporan-masyarakat/{communityReport}` → `CommunityReportController@show`, view baru `resources/views/laporan/show.blade.php` |
| Aplikasi warga belum bisa kirim foto, "boleh tambahkan juga" | Migration `2026_10_03_000000_add_photos_to_community_reports` (kolom `photos` JSON), API `POST /api/public/laporan` menerima `photos[]` (maks. 5, jpg/png/webp, ≤4 MB), accessor `CommunityReport::photo_urls` |

### Sesi 2 — 4–5 Okt 2026: Chart akurat & penjelasan untuk dosen

| Permintaan | Hasil |
|---|---|
| Perbaiki chart agar sesuai data historis | `AiService::chartAnchorDate()` — grafik berakhir di tanggal kejadian terakhir yang tercatat (bukan selalu "hari ini") agar tidak kosong; `riskTrend()` dihitung ulang dari data historis dengan jendela bergulir 30 hari |
| Penjelasan seluruh kode untuk dipresentasikan ke dosen | Dokumen "Dokumentasi Teknis SKKW Ngemplak" (Claude Docs) |
| Fokus penjelasan `app/Http/Controllers` | Penjelasan per controller (lihat bagian 8 dokumen ini) |
| Metode forecasting apa? Alur operasinya? | Moving-average trend extrapolation + frequency-based classifier (lihat bagian 7.1) |
| Apa itu XAI, kenapa disebut transparan? | Explainable AI: setiap skor bisa ditelusuri rumusnya dan rekomendasi punya kolom `reasoning` (lihat bagian 7.1) |

### Sesi 3–5 — 4–5 Okt 2026: Tanya-jawab GIS

| Pertanyaan | Jawaban singkat |
|---|---|
| Di file mana kode proses fitur? | Controller (`app/Http/Controllers`) + `app/Services/AiService.php` |
| Bagaimana titik laporan warga muncul di peta? | Warga kirim lat/long lewat API → disimpan di `community_reports` → endpoint `/api/peta/laporan-warga` mengirim JSON → JavaScript **Leaflet** membuat `L.marker([lat, lng])` |
| Kenapa Leaflet bisa? Untuk apa OpenStreetMap? | Leaflet = library JavaScript penggambar peta interaktif (marker, poligon, zoom). OpenStreetMap = penyedia gambar peta dasar (tile) gratis dan sumber data batas wilayah |
| Tombol "Petunjuk arah / Lihat di Google Maps" pakai apa? | Bukan API berbayar — hanya **URL Google Maps** yang dirakit dari koordinat: `https://www.google.com/maps/dir/?api=1&destination=LAT,LNG` |

### Sesi 6 — 8 Okt 2026: Halaman login baru

- Halaman login bawaan Breeze diganti desain sendiri (2 kolom, gradasi biru sesuai palet dashboard) di `resources/views/auth/login.blade.php`. Hanya tampilan; logika login tetap milik Breeze.

### Sesi 7 — 8–9 Okt 2026: Revisi besar (UI, realtime, GIS)

| # | Permintaan | Perubahan kode |
|---|---|---|
| 1 | Login: "LIHAT" → ikon mata, hapus "Lupa Password?" & "Ingat saya", tambah kata "di" | `auth/login.blade.php` (tombol `#toggle-password` dengan SVG mata) |
| 2 | Ganti logo web | `public/images/logo-skkw.png`, dipakai di login & layout |
| 3 | Menu Dashboard di sidebar tidak biru saat aktif | Penanda menu aktif di `layouts/app.blade.php` |
| 4 | Pie chart → bar chart, 30 hari → 7 hari | `dashboard/index.blade.php` (`type: 'bar'`), `DashboardController::charts()` memakai `days = 7` |
| 5 | Laporan dari Flutter tidak masuk realtime ke chart | Endpoint `GET /dashboard/chart-data` + `setInterval(refreshCharts, 15000)` di dashboard |
| 6 | Data Kejadian: hapus tombol tambah & hapus, laporan warga otomatis masuk, tombol Detail | `IncidentController` jadi arsip (tanpa store/destroy), event `CommunityReport::created` → `Incident::createFromCommunityReport()`, migration `add_community_report_id_to_incidents`, view `kejadian/show.blade.php`, polling `/data-kejadian/terbaru` |
| 7 | Status high/medium/low → Bahasa Indonesia | Accessor `CommunityReport::priority_label` (Tinggi/Sedang/Rendah); nilai di database tetap high/medium/low |
| 8 | Peta GIS fokus ke Kecamatan Ngemplak saja; warga luar wilayah tidak bisa lapor | `database/data/ngemplak_boundaries.json` (batas resmi OSM), `WilayahService` (point-in-polygon), rule `DalamKecamatanNgemplak`, `config/wilayah.php`, peta pakai `maxBounds` + masker di luar kecamatan |
| 9 | Titik di luar kecamatan hilang, warna area bahaya lebih mencolok | Filter titik via `WilayahService::desaAt()`, warna merah berkedip untuk desa darurat |
| 10 | Warga di luar wilayah tetap bisa lapor dengan alamat manual (pertanyaan "Apakah Anda berada di wilayah Ngemplak?") | Field `di_wilayah_ngemplak` di `PublicApiController::storeLaporan()`, migration `add_alamat_manual_to_community_reports` |
| 11 | Laporan Flutter tidak muncul di peta, area darurat tidak merah | Endpoint `/api/peta/realtime` mengirim `new_reports` + status `darurat` per desa; `StatusDaruratService` |
| 12 | Laporan darurat selesai → titik & warna area otomatis hilang | `realtime()` mengirim daftar `selesai`; JS menghapus marker; area dihitung dari kasus aktif saja |
| 13 | Halaman Analisis AI terpotong, harus realtime, hapus penjelasan metode | `analisis/index.blade.php` + endpoint `/analisis-prediksi-ai/versi` (polling 15 detik) |
| 14 | Tombol aksi konsisten di semua halaman | Gaya tombol seragam di view kejadian/laporan/SOS/early-warning |
| 15 | Bagian tertentu: background putih-abu, teks biru | Penyesuaian kelas Tailwind |
| 16 | Area warning muncul padahal tidak ada laporan | `StatusDaruratService` hanya menghitung kasus yang **titiknya tampil di peta** dan menentukan desa dari koordinat titik, bukan dari risk score statistik |

### Sesi 8 — 16 Okt 2026: GitHub & hosting (tanya-jawab)

- File yang tidak boleh di-push: `.env`, `vendor/`, `node_modules/`, `storage/*.log`, file `.zip`/backup — diatur lewat `.gitignore`.
- Cara push ke GitHub (`git add`, `git commit`, `git remote add origin`, `git push`).
- Agar pihak kecamatan cukup membuka link: website perlu di-hosting (VPS/shared hosting dengan PHP 8.2 + MySQL) atau di-tunnel sementara.
- Flutter bisa terhubung tanpa kabel setelah website di-hosting: base URL di aplikasi diganti ke domain publik (HTTPS), lalu memanggil `/api/public/...` dan `/api/v1/...`.

### Sesi 9 — 16 Nov 2026: Revisi dosen, tahap 1 (hapus Prediksi & Early Warning)

| Permintaan | Perubahan |
|---|---|
| Hapus fitur Prediksi (trend extrapolation, prediksi jenis kejadian) | `AiService` diganti `AnalitikService` tanpa `predictRegion`/`predictAllRegions`/`modelPerformance`; halaman `/analisis-prediksi-ai`, `AnalisisAiController`, model `AiPrediction` dihapus |
| Hapus Early Warning | `generateEarlyWarnings`, `EarlyWarningController`, model `EarlyWarning`, halaman, menu, banner & kartu dashboard, bagian PDF evaluasi dihapus |
| Tabel lama | Migration `2026_11_16_000000_drop_ai_predictions_and_early_warnings` menghapus `ai_predictions` & `early_warnings` |
| `regions.risk_score` tetap dipakai peta & mobile | Kini diisi Risk Index **terkini** (`refreshRiskIndex()`), tanpa ekstrapolasi tren |
| Smart Recommendation | Aturan "patroli" kini berbasis Risk Index + kategori kejadian terbanyak 30 hari; aturan "bencana" berbasis prediksi dihapus (akan diganti aturan berbasis kerawanan banjir) |
| Teks "AI" | Label diganti (Analisis Sentimen, Pengelompokan Laporan, dll.); angka acak `ai_confidence` tidak lagi ditampilkan |
| Test bawaan Breeze yang gagal | Disesuaikan: register web dimatikan, `/profile` tidak dipasang, `/` redirect |
| Dokumentasi | File ini dipindah ke `docs/` |

### Sesi 9 (lanjutan) — Tahap 2: tabel, seeder & importer data GIS

| Permintaan | Perubahan |
|---|---|
| Tabel analisis kerawanan banjir | Migration `2026_11_16_000100_create_flood_vulnerability_tables` (6 tabel, lihat 5.1) |
| Faktor, ambang kelas & matriks default | `FloodFactorSeeder` membaca `database/data/gis/ambang_kelas.json` |
| Import data GIS | `php artisan skkw:import-gis` (`GisImportService`): validasi seluruh CSV dulu, gagal tanpa menulis apa pun bila ada desa tidak cocok/kurang/skor bukan angka; salin PNG + bounds ke `storage/app/public/gis/` |
| `migrate:fresh --seed` langsung berisi data asli | `DatabaseSeeder` memanggil `FloodFactorSeeder` lalu `skkw:import-gis` |
| Konfigurasi | `config/kerawanan.php`: folder data, ambang kelas indeks (2,33 / 3,66), batas CR 0,10, tabel RI Saaty |

### Sesi 9 (lanjutan) — Tahap 3: perhitungan AHP

| Permintaan | Perubahan |
|---|---|
| Hitung AHP + indeks + kelas | `FloodVulnerabilityService`: fungsi murni `susunMatriks`, `validasiMatriks`, `hitungAhp`, `kontribusi`, `indeks`, `kelas`, `faktorDominan`, `hitungDesa`; lalu `hitungDanSimpan()` membaca faktor aktif + matriks + data desa dan menyimpan ke `ahp_results` & `region_flood_scores` |
| Command | `php artisan skkw:hitung-kerawanan` (juga dipanggil `DatabaseSeeder`); menolak CR ≥ 0,10, faktor aktif tanpa data (mis. lahan), dan data desa yang belum diimpor |
| Rekomendasi tipe `bencana` | Diganti: desa berkelas kerawanan banjir **Tinggi** pada hasil AHP terbaru → "Siagakan Mitigasi Banjir" (alasan menyebut indeks, faktor, dan faktor dominan) |
| Test | `tests/Unit/FloodVulnerabilityServiceTest` (skenario 2 & 3 faktor sesuai `ringkasan.txt`, matriks tidak konsisten/tidak valid, batas kelas 2,33/2,34/3,66/3,67) dan `tests/Feature/HitungKerawananTest` |

### Sesi 9 (lanjutan) — Tahap 4: API untuk aplikasi mobile

| Permintaan | Perubahan |
|---|---|
| `GET /api/public/peta` | Tiap desa menambah `flood` (`index`, `class`, `dominant_factor`, `scores`, `raw`), root menambah `flood_overlay` (`url`, `bounds`). Field lama tidak berubah |
| Endpoint baru | `GET /api/public/kerawanan-banjir`: faktor aktif + bobot + kelas skor, matriks & matriks ternormalisasi, λmax/CI/RI/CR, ringkasan per kelas, 12 desa urut indeks tertinggi |
| Aman di-parse Flutter | Kedua endpoint memakai `JSON_PRESERVE_ZERO_FRACTION` (2.0 tidak dikirim sebagai 2) |
| Kontrak | `docs/API_KERAWANAN_BANJIR.md` dengan contoh JSON dari data asli |
| Test | `tests/Feature/ApiKerawananBanjirTest` |

### Sesi 9 (lanjutan) — Tahap 5: halaman web admin & dashboard

| Permintaan | Perubahan |
|---|---|
| Menu "Analisis Kerawanan Banjir" | `KerawananBanjirController` + `kerawanan/index.blade.php`: peta Leaflet poligon 12 desa per kelas + legenda + popup + toggle raster, ringkasan & daftar desa Tinggi, tabel 12 desa (bisa diurutkan, ekspor CSV), panel AHP (matriks bisa diedit, matriks ternormalisasi, bobot, λmax/CI/RI/CR, status), pengaturan faktor (lahan terkunci), riwayat perhitungan, sumber data |
| Hak ubah | Semua admin bisa melihat; hanya `admin_kecamatan` yang bisa mengubah matriks/faktor (403 untuk role lain) |
| Dashboard | Kartu jumlah desa per kelas kerawanan banjir + daftar desa Tinggi |
| Dokumentasi | Bagian 7.6 (metode lengkap, contoh hitungan Gagaksipat, cara memperbarui data) |
| Test | `tests/Feature/KerawananBanjirWebTest` |

---

### Sesi 10 — Penghapusan fitur SOS Darurat (17 Nov 2026)

- Dihapus: halaman `/sos-darurat` (`SosController`, `resources/views/sos/`), model `SosReport`, menu sidebar, banner SOS di Dashboard, layer & titik SOS di Peta Wilayah (`/api/peta/sos`, `new_sos` dan `selesai.sos` di `/api/peta/realtime`, kartu `sos_aktif`), endpoint `POST /api/public/sos`, data contoh SOS di `DatabaseSeeder`, serta `primarySosCategories()` / `primaryRoleForSosCategory()` di `RoleScopeService`.
- `StatusDaruratService`: status darurat & kasus aktif per desa kini hanya dari kejadian. Field `darurat` di `/api/public/peta` dan `/api/peta/geojson` menjadi `{kejadian: n}` (field `sos` dihapus) — **aplikasi Flutter perlu menyesuaikan** (tombol SOS dan pembacaan `darurat.sos`).
- Migration `2026_11_17_000000_drop_sos_reports_table` menghapus tabel `sos_reports` beserta isinya (permanen).
- Tes: `tests/Feature/PenghapusanSosTest.php`.

### Sesi 11 — Smart Recommendation berbasis kerawanan banjir (17 Nov 2026)

- `AnalitikService::generateRecommendations()` kini hanya memakai hasil AHP terbaru: desa Tinggi → "Perlu Tindakan Segera", desa Sedang → "Perlu Dipantau", langkah tindakan menurut faktor dominan. Aturan patroli (Risk Index 30 hari) dan "Tindak Lanjut Massal" (klaster laporan) dihapus dari rekomendasi; `clusterCommunityReports()`/`detectAnomalies()` tetap dipakai halaman Laporan Masyarakat.
- `RoleScopeService::recommendationTypesFor()` dihapus; rekomendasi sama untuk semua role.
- Halaman `/smart-recommendation` ditulis ulang: tanpa ikon, tanpa "tingkat keyakinan", langkah tindakan berupa daftar bernomor, plus daftar "Sudah Ditindaklanjuti". Ikon di kartu rekomendasi Dashboard dihapus.

### Sesi 12 — Penghapusan fitur Smart Recommendation (20 Nov 2026)

- Fitur Smart Recommendation dihapus total: halaman & menu `/smart-recommendation` (route `rekomendasi.*`), `SmartRecommendationController`, model `AiRecommendation`, view `rekomendasi/`, kartu di Dashboard (grid kartu atas kini 2 kolom), dan bagian "4. Rekomendasi Tindakan" di PDF Evaluasi Program.
- `AnalitikService`: `generateRecommendations()`, `activeRecommendations()`, `$tindakanFaktor`, `$alasanFaktor` dihapus; `refreshAll()` kini hanya menghitung ulang Risk Index. Pemanggilan dari `CommunityReport::booted()`, `KerawananBanjirController` (`hitung`, `faktor`) dan `skkw:hitung-kerawanan` ikut dihapus.
- Migration `2026_11_20_000000_drop_ai_recommendations_table` menghapus tabel `ai_recommendations` (isi ikut terhapus permanen).
- Sisa penamaan "AI" dihapus: migration `2026_11_20_000100_remove_ai_naming` mengganti nama tabel `ai_reports` → `program_reports` (data tetap) dan menghapus kolom acak `community_reports.ai_confidence`; model `AiReport` → `ProgramReport`; deskripsi `composer.json` tidak lagi menyebut "AI Decision Support". Nama file migration lama (`..._create_ai_tables`, `..._drop_ai_predictions_...`) sengaja tidak diubah karena sudah tercatat di tabel `migrations`.
- Tes disesuaikan: `HitungKerawananTest` (2 tes rekomendasi dihapus), `KerawananBanjirWebTest::test_smart_recommendation_sudah_dihapus`, `PenghapusanPrediksiTest` (tabel `ai_recommendations` tidak ada lagi).

### Sesi 13 — Penghapusan Evaluasi Program & Manajemen Data (23 Nov 2026)

- Menu sidebar "Evaluasi Program" dan "Manajemen Data" dihapus, beserta route `evaluasi.*` (`/evaluasi-program`, `/evaluasi-program/generate`) dan `data-management.*` (`/manajemen-data`, `/import`, `/template/{jenis}`).
- File dihapus: `EvaluasiProgramController`, `DataManagementController`, model `ProgramReport`, `app/Imports/*` (Regions, Incidents, CommunityReports, SurveyResponses), `app/Exports/IncidentsExport`, view `evaluasi/` (index, pdf) dan `data-management/`.
- Migration `2026_11_23_000000_drop_program_reports_table` menghapus tabel `program_reports` (riwayat laporan; isi ikut terhapus permanen). File PDF lama di `storage/app/public/reports` tidak dihapus otomatis.
- Paket `barryvdh/laravel-dompdf` dan `maatwebsite/excel` masih tercantum di `composer.json` tetapi tidak dipakai lagi oleh kode aplikasi.
- Data wilayah/kejadian kini hanya masuk lewat seeder, aplikasi mobile, dan halaman Data Kejadian/Laporan Masyarakat (tidak ada lagi import CSV/Excel).
- Tes `PenghapusanPrediksiTest` disesuaikan: tabel `program_reports` tidak ada, `/evaluasi-program` dan `/manajemen-data` mengembalikan 404.

## 2. Teknologi

| Lapisan | Teknologi | Fungsi |
|---|---|---|
| Backend | PHP 8.2, **Laravel 11** | Framework MVC |
| Database | **MySQL** (`skkw_ngemplak`) | Penyimpanan data |
| Autentikasi web | **Laravel Breeze** (session) | Login admin |
| Autentikasi mobile | **Laravel Sanctum** (token) | Login warga di Flutter |
| Tampilan | Blade + **Tailwind CSS** (CDN) | Template HTML |
| Peta | **Leaflet 1.9.4** + tile **OpenStreetMap** / Esri Satelit | Peta GIS interaktif |
| Grafik | **Chart.js 4** | Grafik dashboard |
| API luar | **Nominatim (OSM)** reverse geocoding, **OpenWeatherMap / BMKG** cuaca | Alamat dari koordinat, cuaca per desa |
| Aplikasi warga | Flutter (project terpisah) | Kirim laporan, survei |

---

## 3. Arsitektur & Struktur Folder

```
skkw-ngemplak/
├── app/
│   ├── Http/
│   │   ├── Controllers/          ← "otak" tiap halaman (menerima request, panggil service, kirim ke view)
│   │   │   ├── Api/              ← API untuk aplikasi Flutter (PublicApiController, AuthController)
│   │   │   └── Auth/             ← bawaan Breeze (login, logout, reset password)
│   │   └── Middleware/EnsureRole.php   ← pembatas akses berdasarkan role
│   ├── Models/                   ← representasi tabel database (Eloquent)
│   ├── Services/                 ← logika bisnis: analitik, wilayah, cuaca, geocode, role, status darurat
│   ├── Rules/DalamKecamatanNgemplak.php ← validasi koordinat harus di dalam kecamatan
├── config/wilayah.php            ← saklar validasi lokasi
├── database/
│   ├── data/ngemplak_boundaries.json   ← batas kecamatan & 12 desa (OpenStreetMap)
│   ├── migrations/               ← struktur tabel
│   └── seeders/                  ← data awal (desa, admin, kejadian contoh, warga demo)
├── resources/views/              ← tampilan Blade per modul
├── routes/
│   ├── web.php                   ← halaman panel admin
│   ├── api.php                   ← API mobile
│   └── auth.php                  ← login (Breeze)
└── public/images/logo-skkw.png
```

Pola yang dipakai: **MVC + Service Layer**. Controller dibuat tipis; perhitungan berat (analitik, wilayah, status darurat) dipusatkan di `app/Services` supaya bisa dipakai bersama oleh panel admin dan API mobile.

---

## 4. Alur Utama Sistem

### 4.1 Alur laporan warga (paling penting)

```
[Aplikasi Flutter warga]
        │  POST /api/public/laporan  (judul, isi, kategori, lat/long, foto, di_wilayah_ngemplak)
        ▼
PublicApiController::storeLaporan()
   1. Cek jawaban "Apakah Anda di wilayah Ngemplak?"
        ├─ Ya    → GPS wajib, harus di dalam kecamatan (rule DalamKecamatanNgemplak)
        │          desa ditentukan otomatis dari GPS (WilayahService::desaAt)
        └─ Tidak → wajib isi alamat manual + pilih desa
   2. Simpan foto ke storage/app/public/laporan
   3. AnalitikService::classifySentiment(isi)  → Positif / Netral / Negatif
   4. AnalitikService::priorityFromSentiment() → high / medium / low
   5. CommunityReport::create(...)
        ▼
CommunityReport::booted()  (event model, otomatis)
   • creating : buat tracking_code  LP-YYMMDD-XXXX
   • created  : Incident::createFromCommunityReport()   → masuk Data Kejadian
                AnalitikService::refreshRiskIndex(desa)    → Risk Index desa dihitung ulang
        ▼
Respons ke Flutter: { message, tracking_code }
        ▼
[Panel admin — tanpa refresh manual]
   • Dashboard     : fetch /dashboard/chart-data  tiap 15 detik → grafik ter-update
   • Data Kejadian : fetch /data-kejadian/terbaru tiap 15 detik → reload bila ada ID baru
   • Peta GIS      : fetch /api/peta/realtime?since=... tiap 20 detik → marker baru, warna desa
```

### 4.2 Alur penyelesaian laporan

```
Admin klik "Selesai" di Data Kejadian
   → IncidentController::update(status=selesai)
   → laporan warga terkait ikut diubah ke 'resolved'
   (atau sebaliknya: CommunityReport::updated → Incident ikut 'selesai')
        ▼
Peta (polling realtime) menerima daftar `selesai` → marker dihapus
StatusDaruratService tidak lagi menghitung kasus itu → warna merah desa hilang
Warga bisa cek status: GET /api/public/laporan/lacak/{kode}
```

### 4.3 Alur login

```
Admin web : /login (Breeze, session) → middleware role:admin_* → dashboard
            akun 'masyarakat' yang mencoba login web langsung di-logout (EnsureRole)
Warga app : POST /api/v1/login (no. HP/email + password) → token Sanctum
            akun admin ditolak 403 di API mobile
```

---

## 5. Database

### 5.1 Daftar tabel

| Tabel | Isi | Kolom penting |
|---|---|---|
| `regions` | 12 desa | `name`, `latitude`, `longitude`, `boundary` (JSON poligon), `population_*`, `risk_score`, `risk_status`, `weather_*` |
| `users` | Admin & warga | `role` (`admin_kecamatan` / `admin_polsek` / `admin_damkar` / `masyarakat`), `phone`, `email` (boleh kosong), `region_id` |
| `landmarks` | Titik penting | `category` (bandara, waduk, sekolah, puskesmas, pos polisi, damkar, dll.) |
| `incidents` | Data Kejadian (arsip) | `code` (#INC-YYYY-NNN), `category`, `severity`, `status` (proses/selesai), `occurred_at`, `community_report_id` |
| `community_reports` | Laporan warga | `tracking_code`, `title`, `body`, `photos` (JSON), `sentiment`, `priority`, `status` (pending/assigned/resolved), `latitude`, `longitude`, `alamat_manual`, `source`, `user_id` |
| `survey_responses` | Survei kepuasan | 4 skor (keamanan, respon, petugas, transparansi), `comment`, `sentiment`, `channel` |
| `flood_factors` | Faktor kerawanan banjir | `kode` (jarak/elevasi/lereng/lahan), `nama`, `satuan`, `kolom_mentah`, `keterangan`, `urutan`, `aktif` |
| `flood_factor_classes` | Ambang reklasifikasi skor | `flood_factor_id`, `batas_bawah`, `batas_atas` (eksklusif), `skor` 1–5 |
| `ahp_comparisons` | Matriks perbandingan berpasangan (sel atas) | `faktor_a_id`, `faktor_b_id`, `nilai` |
| `ahp_results` | Riwayat perhitungan AHP | `faktor`, `matriks`, `matriks_normal`, `bobot` (JSON), `lambda_max`, `ci`, `cr` |
| `region_flood_data` | Hasil zonal statistics per desa dari CSV | `skor` (JSON per faktor), `nilai_mentah` (JSON), `sumber_file`, `imported_at` |
| `region_flood_scores` | Indeks & kelas per desa per hasil AHP | `skor`, `kontribusi` (JSON), `indeks`, `kelas`, `faktor_dominan` |
| `personal_access_tokens` | Token Sanctum | — |

### 5.2 Relasi

```
regions 1───* incidents, community_reports, survey_responses,
              landmarks, users
community_reports 1───1 incidents   (incidents.community_report_id, unique)
users 1───* community_reports (pelapor), incidents (handled_by)
```

### 5.3 Migration penting hasil revisi

| Migration | Tujuan |
|---|---|
| `2026_09_27_000000_add_masyarakat_fields` | Kolom `phone` di users dan `user_id` di laporan/SOS/survei |
| `2026_10_03_000000_add_photos_to_community_reports` | Foto bukti |
| `2026_10_03_000001_make_users_email_nullable` | Warga boleh daftar tanpa email |
| `2026_10_09_000000_add_community_report_id_to_incidents` | Menghubungkan laporan ↔ kejadian, sekaligus **mengisi kejadian untuk laporan lama** yang belum punya |
| `2026_10_09_000001_update_region_boundaries_from_osm` | Mengganti poligon desa dengan batas resmi OpenStreetMap |
| `2026_10_09_000002_add_alamat_manual_to_community_reports` | Penanda laporan dari luar wilayah |
| `2026_11_16_000000_drop_ai_predictions_and_early_warnings` | Revisi dosen: hapus tabel prediksi & early warning (isi ikut terhapus) |
| `2026_11_16_000100_create_flood_vulnerability_tables` | Tabel analisis kerawanan banjir (AHP) |
| `2026_11_20_000000_drop_ai_recommendations_table` | Hapus tabel Smart Recommendation (isi ikut terhapus) |
| `2026_11_20_000100_remove_ai_naming` | `ai_reports` → `program_reports`; hapus kolom `community_reports.ai_confidence` |
| `2026_11_23_000000_drop_program_reports_table` | Hapus tabel `program_reports` (fitur Evaluasi Program dihapus) |

### 5.4 Seeder

- `DatabaseSeeder`: 12 desa (batas dari JSON OSM), landmark, 3 akun admin, kejadian & laporan contoh, survei, lalu memanggil `refreshAll()` agar Risk Index desa langsung terisi.
- `FloodFactorSeeder` (dipanggil `DatabaseSeeder`): 4 faktor (jarak & elevasi aktif, lereng & lahan nonaktif), ambang kelas dari `ambang_kelas.json`, matriks default (jarak:elevasi 2, jarak:lereng 3, elevasi:lereng 2, jarak:lahan 4, elevasi:lahan 3, lereng:lahan 2). Aman dijalankan ulang: status aktif & nilai matriks yang diubah admin tidak ditimpa. Setelah itu `DatabaseSeeder` menjalankan `skkw:import-gis`.
- `MasyarakatDemoSeeder`: 3 akun warga demo (mis. `081234560001` / `warga12345`).

Akun admin (password `password`):

| Email | Role |
|---|---|
| kecamatan@skkw-ngemplak.go.id | admin_kecamatan |
| polsek@skkw-ngemplak.go.id | admin_polsek |
| damkar@skkw-ngemplak.go.id | admin_damkar |

---

## 6. Routes, Middleware & Hak Akses

### 6.1 `bootstrap/app.php`

- Mendaftarkan `routes/web.php`, `routes/api.php`, `routes/console.php`.
- Membuat alias middleware `role` → `EnsureRole`.
- Semua error di `/api/*` dikembalikan sebagai JSON (penting untuk Flutter).

### 6.2 `routes/web.php` — panel admin

Seluruh route dibungkus `middleware(['auth', 'verified', 'role:admin_kecamatan,admin_polsek,admin_damkar'])`.

| Modul | URL | Controller |
|---|---|---|
| Dashboard | `/dashboard`, `/dashboard/chart-data` | DashboardController |
| Peta GIS | `/peta-wilayah`, `/api/peta/geojson`, `/landmarks`, `/laporan-warga`, `/realtime`, `/alamat` | PetaWilayahController |
| Cuaca & geocode | `/api/cuaca`, `/api/cuaca/{region}`, `/api/geocode` | WeatherController, GeocodeController |
| Data Kejadian | `/data-kejadian`, `/terbaru`, `/{incident}` (GET detail, PATCH status) | IncidentController |
| Laporan Masyarakat | `/laporan-masyarakat` (+ detail, assign, resolve) | CommunityReportController |
| Survei | `/survei-kepuasan` | SurveyController |
| Analisis Kerawanan Banjir | `/kerawanan-banjir` (GET), `/export` (CSV), `/hitung` (POST), `/faktor` (PATCH) | KerawananBanjirController |

### 6.3 `routes/api.php` — aplikasi Flutter

| Endpoint | Login? | Rate limit | Fungsi |
|---|---|---|---|
| `GET /api/public/peta` | Tidak | 30/menit | Desa, landmark, status darurat per desa, batas kecamatan, kerawanan banjir per desa (`flood`) & raster (`flood_overlay`) |
| `GET /api/public/kerawanan-banjir` | Tidak | 30/menit | Hasil AHP terbaru lengkap (lihat `docs/API_KERAWANAN_BANJIR.md`) |
| `GET /api/public/laporan` | Tidak | 30/menit | 50 laporan terbaru (tanpa data pribadi) |
| `POST /api/public/laporan` | Tidak | 10/menit | Kirim laporan |
| `GET /api/public/laporan/lacak/{kode}` | Tidak | 30/menit | Cek status laporan |
| `POST /api/public/survei` | Tidak | 10/menit | Isi survei |
| `POST /api/v1/register` | Tidak | 5/menit | Daftar akun warga → token |
| `POST /api/v1/login` | Tidak | 10/menit | Login warga → token |
| `GET /api/v1/me`, `POST /api/v1/logout` | Token Sanctum + role masyarakat | — | Profil & logout |

### 6.4 `EnsureRole` (middleware)

Membaca `users.role`. Jika role tidak termasuk daftar yang diizinkan:
- request API → JSON `403 Akses ditolak`;
- request web → sesi di-logout dan diarahkan ke login dengan pesan "Akun ini tidak memiliki akses ke panel admin".

### 6.5 Pembagian data per role (`RoleScopeService`)

Satu website, tiga admin. Semua menu bisa dibuka, tetapi **datanya difilter**:

| Role | Kategori yang terlihat |
|---|---|
| admin_kecamatan | Semua |
| admin_polsek | Kriminalitas, Ketertiban |
| admin_damkar | Kebakaran, Bencana |

Fungsi kuncinya `allowedCategories($user)` mengembalikan array kategori atau `null` (= semua). Controller tinggal menambahkan `->when($categories, fn($q) => $q->whereIn('category', $categories))`. Halaman detail juga dicek: `abort_if(...)` 403 bila admin membuka kejadian di luar wewenangnya.

---

## 7. Services (Logika Inti)

### 7.1 `AnalitikService` — analitik berbasis aturan

Pendekatan: **aturan dan statistik deskriptif atas data yang sudah terjadi**, bukan prediksi dan bukan machine learning. Setiap angka bisa ditelusuri rumusnya.

**a. Regional Safety Risk Index — `calculateSafetyIndex()`** (Weighted Scoring / MCDA)

Data 30 hari terakhir:

```
P_kriminalitas  = kejadian Kriminalitas / total kejadian × 100
P_kebakaran     = kejadian Kebakaran+Bencana / total kejadian × 100
P_pengaduan     = min(laporan warga / total kejadian × 100, 100)
P_ketidakpuasan = 100 − rata-rata skor survei (default 70 bila belum ada survei)

Index = 0.35·P_kriminalitas + 0.20·P_kebakaran + 0.25·P_pengaduan + 0.20·P_ketidakpuasan
```

Status (`scoreToStatus`): ≥85 KRITIS, ≥65 TINGGI, ≥40 SEDANG, selain itu AMAN.

**b. Risk Index terkini per desa — `refreshRiskIndex()`**

Menjalankan rumus (a) untuk tiap desa dengan data 30 hari terakhir, lalu menyimpan hasilnya ke `regions.risk_score` dan `risk_status` (huruf kecil). Kolom ini dibaca peta admin, dashboard, dan aplikasi mobile. `refreshAll()` = `refreshRiskIndex()` untuk 12 desa + `generateRecommendations()`.

**c. Sentiment Analysis — `classifySentiment()`** (Lexicon-based, Bahasa Indonesia)

Daftar kata negatif (bahaya, rusak, mati, darurat, banjir, …) mengurangi skor; kata positif (cepat, ramah, aman, puas, …) menambah. Skor > 0 Positif, < 0 Negatif, 0 Netral.

`priorityFromSentiment()`: Negatif + kategori mendesak (Kelistrikan, Keamanan, Kriminalitas, Bencana) → `high`; Negatif lainnya → `medium`; sisanya `low`. Prioritas `high` menjadi severity `tinggi` di Data Kejadian, dan inilah yang memicu warna **DARURAT** di peta.

**d. Pengelompokan Laporan & Deteksi Lonjakan**

- `clusterCommunityReports()`: laporan 72 jam terakhir dikelompokkan per kategori; kelompok ≥3 laporan dianggap klaster (match score = 60 + 8 × jumlah, maks. 99).
- `detectAnomalies()`: kategori yang naik ≥30% dibanding minggu sebelumnya.

**e. Data grafik dashboard**

- `chartAnchorDate()`: tanggal akhir grafik = kejadian terakhir yang tercatat (bukan selalu hari ini), agar grafik tidak kosong bila data berhenti.
- `incidentTrend()`: jumlah kejadian per hari (14 hari).
- `incidentByCategory()`, `incidentByRegion()`: jumlah per kategori/desa (dashboard memakai 7 hari).
- `riskTrend()`: Risk Index harian dihitung ulang dengan jendela bergulir 30 hari per titik, memakai rumus yang sama dengan poin (a).

### 7.6 `FloodVulnerabilityService` — Analisis Pemetaan Kerawanan Banjir (AHP + Weighted Overlay)

Menentukan desa mana yang rawan banjir **hanya dari data geografis** (elevasi dan jarak ke sungai). Ini analisis spasial, **bukan prediksi**: tidak memakai data kejadian, data historis, maupun laporan warga.

**a. Sumber & pengolahan data (di luar aplikasi)**

| Data | Sumber | Pengolahan |
|---|---|---|
| Elevasi | DEMNAS (Badan Informasi Geospasial) | Dipotong ke Kec. Ngemplak + buffer 1 km, diproyeksikan ke UTM 49S (EPSG:32749), resolusi 8 m |
| Jarak ke sungai | Jaringan sungai OpenStreetMap | Garis sungai dirasterisasi, lalu Euclidean distance per piksel (m) |
| Lereng | Turunan DEM (gradien) | Disiapkan, faktor nonaktif |
| Tutupan lahan | — | Belum ada data |

Script `database/data/gis/ahp_gis.py` mereklasifikasi **setiap piksel** menjadi skor 1–5, lalu menghitung rata-rata skor piksel di dalam tiap desa (zonal statistics) → `zonal_desa.csv`. Script yang sama membuat raster `kerawanan_banjir.png` (2 faktor default) + `kerawanan_banjir_bounds.json`. Aplikasi memakai `mean_skor_*` dari CSV, bukan menghitung skor dari nilai rata-rata, karena rata-rata skor piksel ≠ skor dari rata-rata nilai (contoh: jarak rata-rata Gagaksipat 226,5 m berskor 4, tetapi rata-rata skor pikselnya 3,8403).

**b. Tabel skor (1 = tidak rawan, 5 = sangat rawan)** — aturan: x < b1 → 5; b1 ≤ x < b2 → 4; b2 ≤ x < b3 → 3; b3 ≤ x < b4 → 2; x ≥ b4 → 1. Disimpan di `flood_factor_classes` dari `ambang_kelas.json`.

| Faktor | Status | Skor 5 | Skor 4 | Skor 3 | Skor 2 | Skor 1 |
|---|---|---|---|---|---|---|
| Jarak ke sungai (m) | aktif | < 100 | 100 – < 250 | 250 – < 500 | 500 – < 1000 | ≥ 1000 |
| Elevasi (m), Jenks natural breaks | aktif | < 113,3 | 113,3 – < 125,3 | 125,3 – < 139,5 | 139,5 – < 156,7 | ≥ 156,7 |
| Kemiringan lereng (%) | nonaktif | < 2 | 2 – < 5 | 5 – < 8 | 8 – < 15 | ≥ 15 |
| Tutupan lahan | nonaktif, terkunci (data kosong) | — | — | — | — | — |

**c. Matriks perbandingan berpasangan default (skala Saaty)**

| | Jarak | Elevasi | Lereng | Lahan |
|---|---|---|---|---|
| Jarak | 1 | 2 | 3 | 4 |
| Elevasi | 1/2 | 1 | 2 | 3 |
| Lereng | 1/3 | 1/2 | 1 | 2 |
| Lahan | 1/4 | 1/3 | 1/2 | 1 |

Hanya baris/kolom faktor **aktif** yang dipakai (default: jarak & elevasi → matriks 2×2). Disimpan di `ahp_comparisons` (sel atas saja).

**d. Rumus**

```
1. A = matriks n×n faktor aktif; a_ii = 1; a_ji = 1 / a_ij
2. Normalisasi kolom: n_ij = a_ij / Σ_k a_kj
   Bobot: w_i = (Σ_j n_ij) / n
3. Konsistensi: λmax = rata-rata( (A·w)_i / w_i )
                CI   = (λmax − n) / (n − 1)
                CR   = CI / RI     RI Saaty: n=1→0; 2→0; 3→0,58; 4→0,90; 5→1,12
   n ≤ 2 → CR = 0 (matriks 2×2 selalu konsisten). CR ≥ 0,10 → matriks ditolak.
4. Indeks desa = Σ (w_i × mean_skor_i)            (rentang 1–5)
5. Kelas: indeks ≤ 2,33 Rendah; 2,33 < indeks ≤ 3,66 Sedang; indeks > 3,66 Tinggi
6. Faktor dominan = faktor dengan w_i × mean_skor_i terbesar
```

Batas kelas, batas CR, dan tabel RI ada di `config/kerawanan.php`. Semua langkah antara (matriks, matriks ternormalisasi, bobot, λmax, CI, CR, skor & kontribusi per desa) disimpan di `ahp_results` dan `region_flood_scores`, sehingga setiap angka bisa ditelusuri.

**e. Contoh hitungan lengkap — Desa Gagaksipat (konfigurasi default, 2 faktor)**

```
Matriks A          Jumlah kolom      Ternormalisasi            Bobot (rata-rata baris)
[1    2]           [1,5   3]         [1/1,5   2/3] = [0,6667  0,6667]   w_jarak   = 0,6667
[1/2  1]                             [0,5/1,5 1/3] = [0,3333  0,3333]   w_elevasi = 0,3333

A·w = [1×0,6667 + 2×0,3333 ; 0,5×0,6667 + 1×0,3333] = [1,3333 ; 0,6667]
λmax = (1,3333/0,6667 + 0,6667/0,3333) / 2 = 2,0000
CI = (2 − 2)/(2 − 1) = 0        RI(2) = 0        CR = 0  → konsisten

Data Gagaksipat (zonal_desa.csv):
  jarak rata-rata ke sungai 226,5 m  → mean_skor_jarak   = 3,8403
  elevasi rata-rata 116,35 m         → mean_skor_elevasi = 4,1314

Kontribusi: jarak   = 0,6667 × 3,8403 = 2,5602
            elevasi = 0,3333 × 4,1314 = 1,3771
Indeks     = 2,5602 + 1,3771 = 3,9373  (> 3,66) → TINGGI
Faktor dominan = jarak ke sungai (2,5602 > 1,3771)
```

Bila lereng diaktifkan (3 faktor): bobot jarak 0,539, elevasi 0,297, lereng 0,164; λmax 3,0092; CI 0,0046; RI 0,58; CR 0,0079 (konsisten); indeks Gagaksipat = 0,539×3,8403 + 0,297×4,1314 + 0,164×3,737 ≈ 3,910 (Tinggi).

**f. Hasil default (cocok dengan `database/data/gis/ringkasan.txt`)**

| Desa | Indeks | Kelas | Desa | Indeks | Kelas |
|---|---|---|---|---|---|
| Gagaksipat | 3,937 | Tinggi | Pandeyan | 2,790 | Sedang |
| Sawahan | 3,928 | Tinggi | Manggung | 2,566 | Sedang |
| Donohudan | 3,476 | Sedang | Ngargorejo | 2,393 | Sedang |
| Ngesrep | 2,998 | Sedang | Kismoyoso | 2,283 | Rendah |
| Dibal | 2,913 | Sedang | Giriroto | 1,974 | Rendah |
| Sindon | 2,905 | Sedang | Sobokerto | 1,606 | Rendah |

**g. Struktur kode**

- Fungsi murni (tanpa query, diuji di `tests/Unit/FloodVulnerabilityServiceTest`): `susunMatriks()`, `validasiMatriks()`, `hitungAhp()`, `kontribusi()`, `indeks()`, `kelas()`, `faktorDominan()`, `hitungDesa()`.
- Database: `hitungDanSimpan()` (faktor aktif + matriks + data desa → simpan hasil), `hasilTerbaru()`.
- Data siap pakai untuk API & web: `floodPerDesa()`, `overlay()`, `rasterSesuai()`, `laporan()`.
- `GisImportService` + `skkw:import-gis` mengimpor CSV & raster; `skkw:hitung-kerawanan` menghitung dari terminal.

**h. Cara memperbarui data**

1. Jalankan ulang `ahp_gis.py` (atau QGIS) dengan data baru, lalu ganti file di `database/data/gis/` (`zonal_desa.csv`, dan bila ada: `kerawanan_banjir.png`, `kerawanan_banjir_bounds.json`, `ambang_kelas.json`). Nama desa di CSV harus sama dengan tabel `regions` (huruf besar/kecil & spasi diabaikan), 12 desa lengkap.
2. Bila `ambang_kelas.json` berubah: `php artisan db:seed --class=FloodFactorSeeder` (ambang diperbarui; status aktif & matriks yang diubah admin tidak ditimpa).
3. `php artisan skkw:import-gis` — gagal tanpa mengubah data bila ada desa tidak cocok/kurang atau skor bukan angka.
4. `php artisan skkw:hitung-kerawanan` — atau tombol **Hitung Ulang** di halaman Analisis Kerawanan Banjir.
5. Menambah faktor baru (mis. tutupan lahan): isi kolom `mean_skor_<kode>` di CSV, tambahkan baris di `flood_factors` (+ ambang di `flood_factor_classes`) dan nilai perbandingannya di `ahp_comparisons`, lalu import & aktifkan dari halaman — tanpa mengubah kode.

### 7.2 `WilayahService` — batas wilayah

- Membaca `database/data/ngemplak_boundaries.json` (OpenStreetMap relation 9678191, lisensi ODbL): poligon kecamatan + poligon & centroid tiap desa.
- `inKecamatan(lat, lng)` dan `desaAt(lat, lng)` memakai algoritma **Ray Casting point-in-polygon**: tarik garis horizontal dari titik; jika memotong sisi poligon dalam jumlah ganjil, titik berada di dalam.
- `bounds()` dipakai peta untuk `fitBounds` / `maxBounds`.

### 7.3 Rule `DalamKecamatanNgemplak`

Validasi Laravel yang dipasang di field `latitude`, membaca `longitude` dari request yang sama, lalu memanggil `WilayahService::inKecamatan()`. Bisa dimatikan untuk pengujian dengan `WILAYAH_VALIDASI_LOKASI=false` di `.env`.

### 7.4 `StatusDaruratService` — warna area di peta

Dipakai bersama oleh peta admin dan peta publik supaya hasilnya sama.

- `daruratPerDesa()`: desa berstatus **DARURAT** bila dalam 24 jam terakhir punya kejadian severity `tinggi` yang belum selesai.
- `kasusAktifPerDesa()`: jumlah kasus belum selesai (kejadian 30 hari). Desa tanpa kasus aktif ditampilkan hijau walau risk score statistiknya tinggi.
- Desa ditentukan dari **lokasi titik** (bukan desa pilihan pelapor). Laporan tanpa koordinat atau di luar kecamatan tidak mewarnai desa mana pun. Inilah perbaikan untuk bug "area warning muncul padahal tidak ada titik".

### 7.5 `GeocodeService` & `WeatherService`

- **GeocodeService**: koordinat → alamat lewat Nominatim OpenStreetMap (gratis, tanpa API key), di-cache 7 hari.
- **WeatherService**: cuaca per desa dari OpenWeatherMap (butuh `OPENWEATHER_API_KEY`) atau BMKG (`WEATHER_PROVIDER=bmkg`), di-cache 30 menit dan disimpan ke kolom `weather_*` desa. `weatherRiskFactor()` memberi tambahan risiko 0–25 dari curah hujan & angin.

---

## 8. Models (Eloquent) & Event Otomatis

| Model | Hal penting di dalamnya |
|---|---|
| `Region` | Relasi ke semua data; accessor `population_density` |
| `CommunityReport` | Cast `photos` → array; accessor `priority_label` (Tinggi/Sedang/Rendah) dan `photo_urls`; **event `booted()`** (lihat bawah) |
| `Incident` | `createFromCommunityReport()` mengubah laporan warga jadi kejadian; event `creating` membuat kode unik `#INC-YYYY-NNN` |
| `SurveyResponse` | Accessor `overall_score` = rata-rata 4 skor |
| `User` | Trait `HasApiTokens` (Sanctum); password otomatis di-hash (cast `hashed`) |
| `Landmark` | Landmark |

**Event `CommunityReport::booted()`** — inti otomatisasi:

```php
static::creating(...)  // buat tracking_code LP-YYMMDD-XXXX
static::created(...)   // 1) Incident::createFromCommunityReport($report)
                       // 2) refreshRiskIndex(desa)
                       //    dibungkus try/catch: gagal hitung analitik tidak boleh menggagalkan laporan
static::updated(...)   // laporan 'resolved' → kejadian terkait ikut 'selesai'
```

Pemetaan laporan → kejadian: `priority high/medium/low` → `severity tinggi/sedang/rendah`, `source = laporan_masyarakat`, deskripsi = judul + isi.

---

## 9. Controllers (per file)

| Controller | Method | Penjelasan |
|---|---|---|
| **KerawananBanjirController** | `index` | Peta, ringkasan, tabel, panel AHP, pengaturan faktor, riwayat (semua admin) |
| | `hitung`, `faktor` | Simpan matriks (hanya bila CR < 0,10) / faktor aktif lalu hitung ulang dalam satu transaksi; hanya `admin_kecamatan` |
| | `export` | CSV tabel 12 desa hasil terbaru |
| **DashboardController** | `index` | Safety index, desa urut risiko, kartu kerawanan banjir, timeline kejadian hari ini, data 4 grafik |
| | `chartData` | JSON data grafik untuk polling realtime 15 detik |
| | `charts` (protected) | Tren 14 hari, per kategori & per desa 7 hari, tren risk index 14 hari |
| **PetaWilayahController** | `index` | Halaman peta: desa, landmark, kejadian 24 jam (bukan dari laporan warga & belum selesai), statistik, batas kecamatan |
| | `geoJson` | FeatureCollection desa + `darurat` + `kasus_aktif` |
| | `landmarksJson` | Titik landmark |
| | `communityReportsJson` | 100 laporan warga belum selesai yang punya koordinat / alamat manual |
| | `reportPoint` | Format titik laporan; alamat manual ditaruh di titik tengah desa dan ditandai `perkiraan` |
| | `realtime` | Sejak waktu `since`: kejadian baru, laporan baru, daftar yang sudah `selesai`, status terbaru tiap desa |
| | `alamat` | Reverse geocode saat peta diklik |
| **IncidentController** | `index` | Daftar kejadian (filter kategori/desa/tanggal, 8 per halaman), statistik & tingkat penyelesaian |
| | `show` | Detail kejadian + laporan warga & foto terkait |
| | `latest` | ID kejadian terbaru (untuk polling) |
| | `update` | Ubah status proses/selesai; ikut menyelesaikan laporan warga terkait. **Tidak ada tambah/hapus** — Data Kejadian bersifat arsip |
| **CommunityReportController** | `index` | Laporan belum selesai, klaster, anomali, distribusi sentimen 24 jam |
| | `show` | Detail laporan + foto + link Google Maps |
| | `store` | Input manual oleh admin (tetap dianalisis sentimen) |
| | `assign`, `resolve` | Teruskan ke instansi / tandai selesai |
| **SurveyController** | `index`, `store` | Rata-rata kepuasan per aspek, sentimen, kanal; simpan survei |
| **WeatherController** | `all`, `show` | Cuaca semua desa / satu desa |
| **GeocodeController** | `reverse` | Koordinat → alamat |
| **Api\PublicApiController** | `peta`, `laporanPublik`, `storeLaporan`, `lacakLaporan`, `storeSos`, `storeSurvei` | API publik Flutter (lihat bagian 4 & 6.3) |
| **Api\AuthController** | `register`, `login`, `me`, `logout` | Akun warga; nomor HP dinormalisasi (`+62 812…` → `0812…`); login dengan HP atau email |
| **ProfileController**, **Auth\\*** | — | Bawaan Breeze |

---

## 10. Tampilan (Blade) & JavaScript

### 10.1 Layout

`layouts/app.blade.php` memuat Tailwind (CDN), Leaflet 1.9.4, dan Chart.js 4, serta sidebar menu dengan penanda halaman aktif berwarna biru dan logo SKKW.

### 10.2 Peta GIS — `peta/index.blade.php`

```js
const map = L.map('gis-map', { maxBounds: kecamatanBounds.pad(0.12), maxBoundsViscosity: 1.0 });
map.fitBounds(kecamatanBounds);                    // langsung fokus ke Kec. Ngemplak
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png')   // peta jalan
L.tileLayer('...arcgisonline.com/.../World_Imagery/...')            // satelit
L.polygon([world, ...kecamatan.boundary])          // masker gelap di luar kecamatan
```

1. Ambil `/api/peta/geojson` → gambar poligon tiap desa. Warna: `darurat` → merah berkedip (`kritis`); ada kasus aktif → warna sesuai `risk_status`; tidak ada kasus → `aman`.
2. Ambil landmark, laporan warga → `L.marker(...)` dengan popup.
3. Popup berisi tombol Google Maps: `https://www.google.com/maps/search/?api=1&query=LAT,LNG` dan petunjuk arah `.../maps/dir/?api=1&destination=LAT,LNG`.
4. Klik peta → `/api/peta/alamat` → tampilkan alamat (Nominatim).
5. `setInterval(pollRealtime, 20000)`: tambah marker baru, hapus marker yang `selesai`, perbarui warna desa.

### 10.3 Dashboard — `dashboard/index.blade.php`

Empat `new Chart(...)`: tren kejadian (line), tren risk index (line), per kategori (bar, 7 hari), per desa (bar, 7 hari). `setInterval(refreshCharts, 15000)` mengambil `/dashboard/chart-data` lalu `chart.update()`.

### 10.4 Halaman lain

- `kejadian/index` — polling `/data-kejadian/terbaru`; reload bila ada ID baru. Tombol aksi: Detail & ubah status.
- `kejadian/show`, `laporan/show` — detail, galeri foto bukti, link Google Maps.
- `kerawanan/index` — peta Leaflet (`L.polygon` per desa diwarnai kelas, `L.imageOverlay` raster dengan bounds dari JSON, legenda), tabel yang bisa diurutkan, form matriks (sel bawah = 1/sel atas diperbarui JavaScript).
- `auth/login` — desain dua kolom gradasi biru, tombol ikon mata untuk melihat password.

---

## 11. Import & Export

Fitur import CSV/Excel (Manajemen Data) dan export PDF/Excel (Evaluasi Program) sudah dihapus pada Sesi 13 (23 Nov 2026).

---

## 12. Cara Menjalankan

```bash
composer install
cp .env.example .env          # isi DB_DATABASE=skkw_ngemplak, OPENWEATHER_API_KEY (opsional)
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=MasyarakatDemoSeeder
php artisan storage:link      # agar foto bukti bisa tampil
php artisan serve --host=0.0.0.0 --port=8000
```

- Panel admin: `http://localhost:8000/login`
- Flutter (satu jaringan Wi-Fi): base URL `http://<IP-laptop>:8000/api/...`. Setelah di-hosting: `https://<domain>/api/...`
- Uji dari luar Ngemplak: set `WILAYAH_VALIDASI_LOKASI=false` di `.env`, lalu `php artisan config:clear`.

---

## 13. Catatan Jujur untuk Presentasi

Bagian berikut sebaiknya diketahui sebelum ditanya dosen:

| Hal | Kondisi di kode |
|---|---|
| SLA 88% di Laporan Masyarakat, rata-rata respon 14,5 menit di Peta | Nilai tetap (placeholder) |
| Analitik | Rule-based & statistik deskriptif, **bukan** machine learning dan **bukan** prediksi (fitur prediksi & early warning dihapus pada revisi Nov 2026) |
| Realtime | Memakai **polling** (`setInterval` + `fetch`) tiap 15–20 detik, bukan WebSocket |

Jika ditanya cara meningkatkan: ganti nilai placeholder dengan perhitungan dari `received_at`/`resolved_at`, dan gunakan WebSocket (Laravel Reverb) untuk realtime sejati.
