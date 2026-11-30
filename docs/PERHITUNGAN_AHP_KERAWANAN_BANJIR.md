# Perhitungan AHP — Analisis Kerawanan Banjir Kecamatan Ngemplak

Dokumen ini menjelaskan cara sistem SKKW menentukan tingkat kerawanan banjir (Rendah / Sedang / Tinggi) untuk 12 desa di Kecamatan Ngemplak, Boyolali. Metodenya **AHP (Analytic Hierarchy Process)** untuk menentukan bobot faktor, lalu **Weighted Overlay** untuk menghitung indeks kerawanan tiap desa.

Analisis ini hanya memakai **kondisi geografis** (jarak ke sungai dan ketinggian wilayah). Analisis ini tidak memakai data kejadian, data historis, atau laporan warga, dan tidak meramal kapan banjir terjadi. Hasilnya adalah gambaran **potensi** tergenang menurut kondisi alam.

Semua angka di dokumen ini adalah hasil perhitungan sebenarnya dari data di `database/data/gis/zonal_desa.csv`. Angkanya sama dengan `database/data/gis/ringkasan.txt` dan hasil di aplikasi.

---

## 1. Alur besar

```
DEMNAS (BIG) + jaringan sungai OSM
        │  diolah di luar aplikasi: database/data/gis/ahp_gis.py (UTM 49S, resolusi 8 m)
        ▼
Raster per faktor ──► reklasifikasi tiap piksel menjadi skor 1–5
        │
        ▼  zonal statistics: rata-rata skor piksel di dalam batas tiap desa
zonal_desa.csv  ──►  php artisan skkw:import-gis
        │
        ▼  di aplikasi (FloodVulnerabilityService)
1. Matriks perbandingan berpasangan (skala Saaty)
2. Bobot faktor (normalisasi kolom)
3. Uji konsistensi (λmax, CI, CR) — ditolak bila CR ≥ 0,10
4. Indeks desa = Σ (bobot × skor)
5. Kelas: Rendah / Sedang / Tinggi
        │
        ▼
Peta Rawan Banjir, API aplikasi mobile
```

Perintah untuk menghitung: `php artisan skkw:hitung-kerawanan`.

---

## 2. Faktor dan pemberian skor

Setiap faktor diubah menjadi **skor 1–5** per piksel (8 m × 8 m). Skor 5 berarti paling rawan, skor 1 paling tidak rawan. Ambangnya ada di `database/data/gis/ambang_kelas.json`.

| Faktor                | Status    | Skor 5  | Skor 4          | Skor 3          | Skor 2          | Skor 1  | Sumber ambang                 |
| --------------------- | --------- | ------- | --------------- | --------------- | --------------- | ------- | ----------------------------- |
| Jarak ke sungai (m)   | **Aktif** | < 100   | 100 – < 250     | 250 – < 500     | 500 – < 1.000   | ≥ 1.000 | Buffer jarak dari sungai      |
| Elevasi (m)           | **Aktif** | < 113,3 | 113,3 – < 125,3 | 125,3 – < 139,5 | 139,5 – < 156,7 | ≥ 156,7 | Jenks natural breaks, 5 kelas |
| Kemiringan lereng (%) | Nonaktif  | < 2     | 2 – < 5         | 5 – < 8         | 8 – < 15        | ≥ 15    | Kelas lereng                  |
| Tutupan lahan         | Nonaktif  | –       | –               | –               | –               | –       | Belum ada data                |

**Logikanya:** semakin dekat ke sungai, semakin rendah letaknya, dan semakin datar lahannya, semakin mudah air menggenang. Karena itu skornya makin tinggi.

**Skor desa** adalah **rata-rata skor semua piksel** di dalam batas desa (zonal statistics), bukan skor dari nilai rata-rata mentah. Karena itu skornya bisa pecahan, misalnya Gagaksipat memiliki skor jarak 3,8403.

Faktor lereng dan tutupan lahan sudah disiapkan di sistem. Faktor lereng bisa diaktifkan lewat backend (endpoint `PATCH /kerawanan-banjir/faktor`, khusus Admin Kecamatan), karena halaman Peta Rawan Banjir tidak lagi menampilkan pengaturan faktor. Faktor tutupan lahan baru bisa diaktifkan setelah datanya tersedia.

---

## 3. Matriks perbandingan berpasangan (skala Saaty)

Setiap pasang faktor dibandingkan dengan pertanyaan: _"Seberapa penting faktor baris dibanding faktor kolom?"_

| Nilai      | Arti                                        |
| ---------- | ------------------------------------------- |
| 1          | Sama penting                                |
| 3          | Sedikit lebih penting                       |
| 5          | Lebih penting                               |
| 7          | Sangat lebih penting                        |
| 9          | Mutlak lebih penting                        |
| 2, 4, 6, 8 | Nilai antara                                |
| 1/2 … 1/9  | Kebalikan (baris kurang penting dari kolom) |

Aturan matriks:

- Diagonal selalu 1, karena faktor dibandingkan dengan dirinya sendiri.
- Sel bawah diagonal adalah kebalikan sel atasnya: a<sub>ji</sub> = 1 / a<sub>ij</sub>.

Nilai default (dari `database/seeders/FloodFactorSeeder.php`):

| Perbandingan                    | Nilai | Arti                                  |
| ------------------------------- | ----- | ------------------------------------- |
| Jarak ke sungai : Elevasi       | 2     | Jarak ke sungai sedikit lebih penting |
| Jarak ke sungai : Lereng        | 3     | Jarak ke sungai sedikit lebih penting |
| Elevasi : Lereng                | 2     | Elevasi sedikit lebih penting         |
| Jarak ke sungai : Tutupan lahan | 4     | –                                     |
| Elevasi : Tutupan lahan         | 3     | –                                     |
| Lereng : Tutupan lahan          | 2     | –                                     |

Hanya pasangan faktor yang **aktif** yang dipakai dalam perhitungan.

---

## 4. Langkah perhitungan bobot (konfigurasi aktif: 2 faktor)

### Langkah 1 — Susun matriks

|                  | Jarak     | Elevasi |
| ---------------- | --------- | ------- |
| **Jarak**        | 1         | 2       |
| **Elevasi**      | 1/2 = 0,5 | 1       |
| **Jumlah kolom** | **1,5**   | **3**   |

### Langkah 2 — Normalisasi kolom

Setiap sel dibagi dengan jumlah kolomnya:

|             | Jarak              | Elevasi        | Rata-rata baris = **Bobot** |
| ----------- | ------------------ | -------------- | --------------------------- |
| **Jarak**   | 1 / 1,5 = 0,6667   | 2 / 3 = 0,6667 | **0,6667**                  |
| **Elevasi** | 0,5 / 1,5 = 0,3333 | 1 / 3 = 0,3333 | **0,3333**                  |

Hasilnya: bobot **Jarak ke sungai = 66,67%** dan **Elevasi = 33,33%**. Jumlah bobot selalu 1.

### Langkah 3 — Uji konsistensi

1. Hitung **A·w**, yaitu matriks dikali bobot:
    - Jarak: 1 × 0,6667 + 2 × 0,3333 = 1,3333
    - Elevasi: 0,5 × 0,6667 + 1 × 0,3333 = 0,6667
2. Hitung **λmax** = rata-rata dari (A·w)<sub>i</sub> / w<sub>i</sub> = (1,3333/0,6667 + 0,6667/0,3333) / 2 = **2,0000**
3. Hitung **CI** = (λmax − n) / (n − 1) = (2 − 2) / 1 = **0**
4. Hitung **CR** = CI / RI. Untuk n = 2, RI = 0, jadi CR = **0**.

Matriks 2×2 **selalu konsisten**, karena hanya ada satu perbandingan yang tidak mungkin saling bertentangan.

---

## 5. Contoh dengan 3 faktor (bila lereng diaktifkan)

Contoh ini menunjukkan uji konsistensi yang sebenarnya, karena mulai n = 3 nilai CR bisa lebih dari 0.

**Matriks dan jumlah kolom**

|             | Jarak  | Elevasi | Lereng |
| ----------- | ------ | ------- | ------ |
| **Jarak**   | 1      | 2       | 3      |
| **Elevasi** | 1/2    | 1       | 2      |
| **Lereng**  | 1/3    | 1/2     | 1      |
| **Jumlah**  | 1,8333 | 3,5     | 6      |

**Normalisasi dan bobot**

|             | Jarak  | Elevasi | Lereng | **Bobot**  |
| ----------- | ------ | ------- | ------ | ---------- |
| **Jarak**   | 0,5455 | 0,5714  | 0,5000 | **0,5390** |
| **Elevasi** | 0,2727 | 0,2857  | 0,3333 | **0,2973** |
| **Lereng**  | 0,1818 | 0,1429  | 0,1667 | **0,1638** |

**Uji konsistensi**

|                                   | Jarak  | Elevasi | Lereng |
| --------------------------------- | ------ | ------- | ------ |
| (A·w)<sub>i</sub>                 | 1,6248 | 0,8943  | 0,4921 |
| (A·w)<sub>i</sub> / w<sub>i</sub> | 3,0147 | 3,0085  | 3,0044 |

- λmax = (3,0147 + 3,0085 + 3,0044) / 3 = **3,0092**
- CI = (3,0092 − 3) / (3 − 1) = **0,0046**
- RI (n = 3) = **0,58**
- CR = 0,0046 / 0,58 = **0,0079**, lebih kecil dari 0,10, jadi **konsisten**

Nilai Random Index (RI) Saaty yang dipakai (`config/kerawanan.php`): n=1 → 0; n=2 → 0; n=3 → 0,58; n=4 → 0,90; n=5 → 1,12.

**Aturan sistem:** bila CR ≥ 0,10, matriks dianggap tidak konsisten. Nilai perbandingan tidak disimpan dan hasil lama tetap dipakai.

---

## 6. Weighted Overlay — indeks kerawanan desa

```
Indeks desa = Σ (bobot faktor × skor faktor desa)
```

Karena skor bernilai 1–5 dan jumlah bobot = 1, indeks juga bernilai **1–5**.

**Contoh: Desa Gagaksipat** (skor jarak 3,8403; skor elevasi 4,1314)

| Faktor          | Bobot  | Skor   | Bobot × Skor |
| --------------- | ------ | ------ | ------------ |
| Jarak ke sungai | 0,6667 | 3,8403 | 2,5602       |
| Elevasi         | 0,3333 | 4,1314 | 1,3771       |
| **Indeks**      |        |        | **3,937**    |

### Kelas kerawanan

Rentang indeks 1–5 dibagi tiga sama besar, masing-masing (5 − 1) / 3 ≈ 1,33:

| Kelas      | Rentang indeks       |
| ---------- | -------------------- |
| **Rendah** | indeks ≤ 2,33        |
| **Sedang** | 2,33 < indeks ≤ 3,66 |
| **Tinggi** | indeks > 3,66        |

Indeks Gagaksipat 3,937 > 3,66, sehingga Gagaksipat masuk kelas **Tinggi**.

### Faktor dominan

Faktor dominan adalah faktor dengan nilai **bobot × skor terbesar**. Pada Gagaksipat, jarak ke sungai (2,5602) lebih besar dari elevasi (1,3771), jadi faktor dominannya **jarak ke sungai**. Faktor dominan dipakai untuk menjelaskan alasan desa itu rawan.

---

## 7. Hasil 12 desa (konfigurasi aktif: jarak 0,6667 + elevasi 0,3333)

| #   | Desa       | Jarak rata-rata ke sungai (m) | Elevasi rata-rata (m) | Skor jarak | Skor elevasi | Bobot × skor jarak | Bobot × skor elevasi | Indeks | Kelas      | Faktor dominan |
| --- | ---------- | ----------------------------- | --------------------- | ---------- | ------------ | ------------------ | -------------------- | ------ | ---------- | -------------- |
| 1   | Gagaksipat | 226,5                         | 116,35                | 3,8403     | 4,1314       | 2,5602             | 1,3771               | 3,937  | **Tinggi** | Jarak          |
| 2   | Sawahan    | 332,4                         | 103,40                | 3,3934     | 4,9986       | 2,2623             | 1,6662               | 3,928  | **Tinggi** | Jarak          |
| 3   | Donohudan  | 582,5                         | 108,60                | 2,7250     | 4,9792       | 1,8167             | 1,6597               | 3,476  | Sedang     | Jarak          |
| 4   | Ngesrep    | 637,5                         | 125,41                | 2,7204     | 3,5528       | 1,8136             | 1,1843               | 2,998  | Sedang     | Jarak          |
| 5   | Dibal      | 751,7                         | 113,13                | 2,0825     | 4,5753       | 1,3883             | 1,5251               | 2,913  | Sedang     | Elevasi        |
| 6   | Sindon     | 702,4                         | 118,78                | 2,3555     | 4,0045       | 1,5703             | 1,3348               | 2,905  | Sedang     | Jarak          |
| 7   | Pandeyan   | 947,4                         | 105,61                | 1,6865     | 4,9969       | 1,1243             | 1,6656               | 2,790  | Sedang     | Elevasi        |
| 8   | Manggung   | 930,1                         | 118,38                | 1,8135     | 4,0704       | 1,2090             | 1,3568               | 2,566  | Sedang     | Elevasi        |
| 9   | Ngargorejo | 831,6                         | 139,60                | 2,2910     | 2,5978       | 1,5273             | 0,8659               | 2,393  | Sedang     | Jarak          |
| 10  | Kismoyoso  | 1.797,2                       | 110,99                | 1,0336     | 4,7805       | 0,6891             | 1,5935               | 2,283  | Rendah     | Elevasi        |
| 11  | Giriroto   | 2.481,5                       | 120,71                | 1,0000     | 3,9224       | 0,6667             | 1,3075               | 1,974  | Rendah     | Elevasi        |
| 12  | Sobokerto  | 1.994,3                       | 145,66                | 1,3175     | 2,1832       | 0,8783             | 0,7277               | 1,606  | Rendah     | Jarak          |

**Ringkasan:** 2 desa Tinggi (Gagaksipat, Sawahan), 7 desa Sedang, dan 3 desa Rendah.

Jika lereng diaktifkan (bobot 0,539 / 0,297 / 0,164), Kismoyoso naik ke kelas Sedang (indeks 2,553). Kelas desa lain tidak berubah.

---

## 8. Letak di kode

| Bagian                                                                | File                                                                                                                              |
| --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Pengolahan raster, reklasifikasi, zonal statistics (di luar aplikasi) | `database/data/gis/ahp_gis.py`                                                                                                    |
| Ambang skor per faktor                                                | `database/data/gis/ambang_kelas.json`                                                                                             |
| Skor rata-rata per desa                                               | `database/data/gis/zonal_desa.csv`                                                                                                |
| Faktor & matriks default                                              | `database/seeders/FloodFactorSeeder.php`                                                                                          |
| Ambang kelas, CR maksimum, RI                                         | `config/kerawanan.php`                                                                                                            |
| Matriks, bobot, λmax/CI/CR, indeks, kelas, faktor dominan             | `app/Services/FloodVulnerabilityService.php` (`susunMatriks`, `hitungAhp`, `indeks`, `kelas`, `faktorDominan`, `hitungDanSimpan`) |
| Impor data GIS / hitung ulang                                         | `php artisan skkw:import-gis`, `php artisan skkw:hitung-kerawanan`                                                                |
| Tabel hasil                                                           | `ahp_results` (matriks, bobot, λmax, CI, CR), `region_flood_scores` (skor, indeks, kelas, faktor dominan per desa)                |
| Data lengkap via API                                                  | `GET /api/public/kerawanan-banjir`                                                                                                |

---

## 9. Batasan

- **Bobot berasal dari penilaian perbandingan** (nilai Saaty default), bukan dari data. Nilainya bisa diubah lewat backend (seeder atau endpoint `POST /kerawanan-banjir/hitung`, khusus Admin Kecamatan), dan sistem langsung menghitung ulang. Halaman web tidak menampilkan pengaturan ini.
- **Hanya 2 faktor yang aktif**, karena data tutupan lahan belum tersedia. Lereng tersedia tetapi nonaktif secara default.
- **Skor per desa adalah rata-rata.** Desa yang sebagian kecil wilayahnya sangat dekat sungai bisa tetap masuk kelas Sedang. Untuk sebaran yang lebih rinci, gunakan raster 8 m ("Tampilkan sebaran detail" di peta).
- **Ambang elevasi (Jenks)** dihitung dari piksel di dalam Kecamatan Ngemplak saja, sehingga sifatnya relatif terhadap wilayah ini.
- **Raster detail** dibuat dengan konfigurasi default di luar aplikasi. Raster ini tidak ikut berubah bila bobot diubah dari aplikasi, sedangkan warna desa tetap mengikuti perhitungan terbaru.
