# SKKW - Sistem Keamanan & Keselamatan Wilayah
### Kecamatan Ngemplak, Kabupaten Boyolali, Jawa Tengah — Capstone Project (Laravel 11)

Scaffold Laravel untuk modul keamanan wilayah + analitik berbasis aturan + GIS real-time,
dibangun dengan **data resmi BPS/Disdukcapil Kabupaten Boyolali 2024** untuk
12 desa di Kecamatan Ngemplak.

## Modul Aplikasi

1. **Dashboard** — Risk Index, kartu kerawanan banjir, **grafik analitik** (tren kejadian, perbandingan kategori, distribusi per desa, tren risk score)
2. **Peta Wilayah (GIS)** — poligon batas desa, landmark nyata (Bandara Adi Soemarmo, Waduk Cengklik, dll), real-time polling, klik-untuk-alamat, layer cuaca
3. **Data Kejadian** — CRUD log insiden
4. **Laporan Masyarakat** — moderasi + pengelompokan laporan serupa + deteksi lonjakan
5. **Survei Kepuasan** — IKM per aspek + sentiment analysis
6. **Analisis Kerawanan Banjir** — pemetaan desa rawan banjir dari data geografis (elevasi & jarak ke sungai) dengan AHP + Weighted Overlay: peta per kelas + raster, tabel & ekspor CSV, matriks AHP yang bisa diedit, uji konsistensi, riwayat perhitungan

## Data Wilayah: Kecamatan Ngemplak, Kabupaten Boyolali

12 desa dengan data penduduk resmi **Disdukcapil Kabupaten Boyolali 2024**:

| Desa | Pria | Wanita | Total |
|---|---|---|---|
| Ngargorejo | 1.928 | 1.966 | 3.894 |
| Sobokerto | 3.841 | 3.839 | 7.680 |
| Ngesrep | 3.517 | 3.519 | 7.036 |
| Gagaksipat | 5.146 | 5.152 | 10.298 |
| Donohudan | 4.033 | 4.008 | 8.041 |
| Sawahan | 5.988 | 6.048 | 12.036 |
| Pandeyan | 4.494 | 4.351 | 8.845 |
| Kismoyoso | 5.066 | 4.894 | 9.960 |
| Dibal | 3.572 | 3.598 | 7.170 |
| Sindon | 2.845 | 2.945 | 5.790 |
| Manggung | 3.889 | 3.782 | 7.671 |
| Giriroto | 3.528 | 3.406 | 6.934 |
| **Total** | **47.847** | **47.508** | **95.355** |

Landmark nyata yang disertakan: Bandara Internasional Adi Soemarmo, Waduk Cengklik,
Waduk Cengklik Park, Sungai Pepe, Kali Pepe Land, Asrama Haji Donohudan, Kantor
Kecamatan Ngemplak, Puskesmas, Polsek, 2 SMP Negeri, dan 2 Gerbang Tol.

**⚠️ Catatan penting:** Koordinat centroid desa & poligon batas wilayah bersifat
**perkiraan** (disusun dari referensi geografis publik — Wikipedia/Wikidata),
karena shapefile batas administratif resmi (BIG/Kemendagri) belum tersedia untuk
capstone ini. Setelah Anda memperoleh data resmi dari pihak Kecamatan, perbarui
lewat seeder / database (menu Manajemen Data sudah dihapus).

## 1. Buat project Laravel dasar

```bash
composer create-project laravel/laravel skkw-ngemplak
cd skkw-ngemplak
composer require laravel/breeze --dev
php artisan breeze:install blade
composer require barryvdh/laravel-dompdf maatwebsite/excel
```

## 2. Salin file dari paket ini

**PENTING -- Kalau Anda meng-update project yang sudah ada (bukan project baru):**
Untuk folder `database/migrations/`, HAPUS DULU seluruh isi folder tersebut
(kecuali `0001_01_01_000001_create_cache_table.php` dan `0001_01_01_000002_create_jobs_table.php`),
baru paste file migration dari paket ini. Jangan langsung "timpa" -- karena penomoran
file bisa berbeda antar versi paket, timpa langsung berisiko file lama & baru
menumpuk dan bikin `migrate:fresh` gagal dengan error "table already exists".

```
app/Models/*            -> app/Models/
app/Http/Controllers/*  -> app/Http/Controllers/ (termasuk folder Api/)
app/Services/*          -> app/Services/
app/Exports/*           -> app/Exports/
app/Imports/*           -> app/Imports/
config/services.php.snippet -> tempel isinya ke dalam array return[] di config/services.php
database/migrations/*   -> database/migrations/ (lihat peringatan di atas -- bersihkan dulu)
database/seeders/*      -> database/seeders/
resources/views/*       -> resources/views/  (layout kami menggantikan layout Breeze bawaan
                             untuk halaman-halaman utama; halaman login/register Breeze tetap
                             pakai layout Breeze aslinya)
routes/web.php          -> routes/web.php
routes/api.php          -> routes/api.php (BARU -- lihat bagian "API Publik" di bawah, perlu
                             `php artisan install:api` dulu agar file ini otomatis dimuat)
routes/auth.php         -> routes/auth.php (opsional, cek kecocokan dengan versi Breeze Anda)
.env.example             -> jadikan referensi untuk .env Anda
```

## 3. Konfigurasi .env

```env
DB_CONNECTION=mysql
DB_DATABASE=skkw_ngemplak
DB_USERNAME=root
DB_PASSWORD=

WEATHER_PROVIDER=openweather
OPENWEATHER_API_KEY=isi_api_key_anda
```

## 4. Migrasi & Seeder

```bash
php artisan key:generate
php artisan config:clear
php artisan migrate --seed
php artisan storage:link
```

Akun demo (3 role, lihat "Sistem Role" di bawah untuk detail cakupan aksesnya):
- **kecamatan@skkw-ngemplak.go.id** / `password` — Admin Kecamatan (akses penuh)
- **polsek@skkw-ngemplak.go.id** / `password` — Admin Polsek (Kriminalitas & Ketertiban)
- **damkar@skkw-ngemplak.go.id** / `password` — Admin Damkar (Kebakaran & Bencana)

## 5. Jalankan

```bash
php artisan serve
```

## Analitik (`app/Services/AnalitikService.php`)

Berbasis aturan & statistik deskriptif atas data yang sudah terjadi (bukan prediksi) —
transparan untuk dipertanggungjawabkan di sidang capstone:

| Fitur | Method | Teknik |
|---|---|---|
| Regional Safety Risk Index | `calculateSafetyIndex()` | Weighted Scoring / MCDA |
| Risk Index terkini per desa → `regions.risk_score` | `refreshRiskIndex()` | Hasil `calculateSafetyIndex()` 30 hari terakhir |
| Sentiment Analysis | `classifySentiment()` | Lexicon-based (Bahasa Indonesia) |
| Pengelompokan laporan | `clusterCommunityReports()` | Rule-based grouping |
| Deteksi lonjakan | `detectAnomalies()` | Statistical % change threshold |
| Data grafik dashboard | `incidentTrend()`, `incidentByCategory()`, `incidentByRegion()`, `riskTrend()` | Agregasi SQL |

Risk Index desa dihitung ulang otomatis (`refreshAll()`) setiap kali ada data
baru masuk (laporan warga) — dashboard dan peta
selalu konsisten dengan data terbaru.

> Revisi Nov 2026: fitur Prediksi (trend extrapolation & prediksi jenis kejadian) dan
> Early Warning dihapus atas arahan dosen. Tabel `ai_predictions` & `early_warnings`
> dihapus lewat migration `2026_11_16_000000_drop_ai_predictions_and_early_warnings`.

## Analisis Kerawanan Banjir (`app/Services/FloodVulnerabilityService.php`)

Analisis spasial, **bukan prediksi**: hanya memakai data geografis per desa, tidak memakai data kejadian atau laporan warga.

- **Sumber data:** DEMNAS (BIG) dan jaringan sungai OpenStreetMap, diolah dengan proyeksi UTM 49S, resolusi 8 m (`database/data/gis/`, script `ahp_gis.py`).
- **Faktor:** jarak ke sungai `[100, 250, 500, 1000]` m dan elevasi `[113,3, 125,3, 139,5, 156,7]` m (Jenks) aktif; lereng `[2, 5, 8, 15]` % disiapkan; tutupan lahan belum ada data. Skor 1 (tidak rawan) – 5 (sangat rawan).
- **Matriks default:** jarak : elevasi = 2 → bobot 0,667 / 0,333, λmax 2, CR 0.
- **Rumus:** bobot = rata-rata baris matriks ternormalisasi kolom; CR = CI/RI ditolak bila ≥ 0,10; indeks desa = Σ bobot × rata-rata skor; kelas ≤ 2,33 Rendah, ≤ 3,66 Sedang, > 3,66 Tinggi.
- **Contoh Gagaksipat:** 0,6667 × 3,8403 + 0,3333 × 4,1314 = 3,937 → **Tinggi** (faktor dominan: jarak ke sungai). Hasil lengkap 12 desa = `database/data/gis/ringkasan.txt`.

Penjelasan lengkap (tabel skor, matriks 4 faktor, contoh hitungan langkah demi langkah): [docs/DOKUMENTASI_ALUR_SISTEM.md](docs/DOKUMENTASI_ALUR_SISTEM.md) bagian 7.6. Kontrak API mobile: [docs/API_KERAWANAN_BANJIR.md](docs/API_KERAWANAN_BANJIR.md).

**Memperbarui data:** ganti `database/data/gis/zonal_desa.csv` (dan raster bila ada), lalu

```bash
php artisan skkw:import-gis        # validasi + import 12 desa, salin raster ke storage/app/public/gis
php artisan skkw:hitung-kerawanan  # atau tombol "Hitung Ulang" di halaman Analisis Kerawanan Banjir
php artisan storage:link           # sekali saja, agar raster bisa diakses
```

`php artisan migrate:fresh --seed` sudah otomatis menjalankan import & perhitungan dengan data asli.

## Sistem Role: 1 Website, 3 Admin

Satu aplikasi, satu halaman login, tapi tampilan & data berbeda sesuai role:

| Role | Login | Data Kejadian & Laporan | Modul lain |
|---|---|---|---|
| **admin_kecamatan** | kecamatan@skkw-ngemplak.go.id | Semua kategori | Akses penuh, semua data |
| **admin_polsek** | polsek@skkw-ngemplak.go.id | Kriminalitas, Ketertiban | Akses modul sama, data terfilter |
| **admin_damkar** | damkar@skkw-ngemplak.go.id | Kebakaran, Bencana | Akses modul sama, data terfilter |

Semua password demo: `password`. Logika pembagian akses ada di **satu tempat**:
`app/Services/RoleScopeService.php` — kalau nanti ingin menambah role baru (misal `admin_bpbd`), cukup ubah file ini.

## Data difilter per role

- Data Kejadian, Laporan Masyarakat, grafik Dashboard → difilter otomatis by kategori sesuai role (`RoleScopeService::allowedCategories()`)

## API Publik untuk Aplikasi Masyarakat (`routes/api.php`)

Endpoint ini disiapkan supaya **Aplikasi Masyarakat yang akan dibangun terpisah nanti** (web/mobile) tinggal langsung connect tanpa perlu ubah backend admin. Untuk sekarang, bisa dites dengan dummy data via curl/Postman:

```bash
# Warga submit laporan (otomatis dianalisis sentimennya + dapat kode pelacakan)
curl -X POST http://localhost:8000/api/public/laporan \
  -H "Content-Type: application/json" \
  -d '{"region_id":1,"title":"Lampu jalan mati","body":"Sudah 3 hari mati, warga khawatir kriminalitas","category":"Infrastruktur","reporter_name":"Budi","latitude":-7.531,"longitude":110.758}'

# Warga cek status laporan pakai kode pelacakan (tanpa login)
curl http://localhost:8000/api/public/laporan/lacak/LP-260721-AB12

# Peta GIS publik (untuk ditampilkan di Aplikasi Masyarakat)
curl http://localhost:8000/api/public/peta

# Hasil analisis kerawanan banjir (AHP) — kontrak lengkap: docs/API_KERAWANAN_BANJIR.md
curl http://localhost:8000/api/public/kerawanan-banjir
```

**PENTING — Laravel 11 tidak otomatis memuat `routes/api.php`.** Jalankan salah satu:
```bash
php artisan install:api
```
lalu timpa `routes/api.php` yang baru dibuat dengan punya paket ini. Detail lengkap di file `bootstrap-app-api-routing.snippet.php`.

Titik laporan warga di **Peta Wilayah** (layer "📍 Laporan Warga") sekarang menampilkan **lokasi asli pelapor** (dari koordinat yang dikirim ke `/api/public/laporan`), bukan cuma titik kejadian yang diinput admin manual.

## Modul GIS

- **Poligon desa** (`regions.boundary`, disederhanakan) + **landmark** (`landmarks` table) di-render di Leaflet.js
- **Real-time**: polling `/api/peta/realtime` tiap 20 detik
- **Klik-untuk-alamat**: reverse geocoding via Nominatim/OpenStreetMap (`GeocodeService`)
- **Cuaca**: `WeatherService` mendukung BMKG (resmi, berbasis kode wilayah) & OpenWeatherMap (uji coba, berbasis lat/long — Google tidak menyediakan REST API cuaca publik resmi)

## Struktur Database

`regions` (+ populasi & boundary), `landmarks` *(baru)*, `incidents`, `community_reports`,
`survey_responses`, tabel kerawanan banjir
(`flood_factors`, `flood_factor_classes`, `ahp_comparisons`, `ahp_results`, `region_flood_data`, `region_flood_scores`).
Dokumentasi alur lengkap: [docs/DOKUMENTASI_ALUR_SISTEM.md](docs/DOKUMENTASI_ALUR_SISTEM.md).
