# Kontrak API — Kerawanan Banjir (untuk Aplikasi Mobile)

Dokumen ini untuk pengembang aplikasi Flutter SKKW. Isinya perubahan pada `GET /api/public/peta` dan endpoint baru `GET /api/public/kerawanan-banjir`. Semua contoh JSON di bawah diambil dari respons server dengan data GIS asli (`database/data/gis/zonal_desa.csv`) dan konfigurasi default (2 faktor).

Kerawanan banjir adalah **analisis spasial**, bukan prediksi. Nilainya dihitung dari data geografis per desa (elevasi dan jarak ke sungai, dari DEMNAS BIG dan jaringan sungai OpenStreetMap) dengan metode AHP + Weighted Overlay. Data kejadian dan laporan warga tidak dipakai, sehingga nilainya hanya berubah bila admin mengganti data GIS atau konfigurasi AHP.

## Ringkasan perubahan

| Endpoint | Perubahan | Dampak ke aplikasi lama |
|---|---|---|
| `GET /api/public/peta` | Tiap desa menambah `flood`; root menambah `flood_overlay` | Tidak ada. Semua field lama tetap ada dengan tipe yang sama |
| `GET /api/public/kerawanan-banjir` | **Baru** | — |
| `GET /api/v1/me` | Tidak berubah | — |
| Endpoint prediksi / early warning | Tidak pernah ada di API mobile | — |

Catatan arti `risk_score` / `risk_status` (di `/public/peta` dan `/v1/me`): field dan tipenya tidak berubah, tetapi sejak revisi ini nilainya adalah **Regional Safety Risk Index terkini** (30 hari terakhir), bukan lagi proyeksi 30 hari ke depan.

Kedua endpoint publik (tanpa login), rate limit 30 permintaan/menit.

---

## 1. `GET /api/public/peta`

### Field baru per desa: `flood`

`null` bila analisis belum pernah dihitung di server.

| Field | Tipe | Keterangan |
|---|---|---|
| `index` | double | Indeks kerawanan 1–5 (4 desimal) = Σ bobot × skor |
| `class` | string | `"rendah"` (≤ 2,33), `"sedang"` (≤ 3,66), `"tinggi"` (> 3,66) |
| `dominant_factor` | string | Kode faktor dengan bobot × skor terbesar, mis. `"jarak"` |
| `scores` | object | `{ <kode_faktor>: double }` — rata-rata skor 1–5 faktor yang **aktif** (1 = tidak rawan, 5 = sangat rawan). Kuncinya bisa bertambah bila admin mengaktifkan faktor lain (mis. `lereng`) |
| `raw` | object | Nilai mentah rata-rata desa: `jarak_sungai_m`, `elevasi_m`, `lereng_persen` (double, bisa `null`). Selalu berisi ketiga kunci ini |

### Field baru di root: `flood_overlay`

`null` bila raster belum diimpor ke server.

| Field | Tipe | Keterangan |
|---|---|---|
| `url` | string | URL PNG transparan (hijau = rendah, kuning = sedang, merah = tinggi) |
| `bounds` | `[[lat_s, lng_w], [lat_n, lng_e]]` | Sudut barat daya & timur laut raster (EPSG:4326) |
| `faktor`, `bobot` | array | Konfigurasi yang dipakai saat raster dibuat (raster dibuat di luar aplikasi dengan konfigurasi default) |

### Contoh respons (dipangkas: 1 desa, batas poligon dipotong)

```json
{
    "regions": [
        {
            "id": 4,
            "name": "Gagaksipat",
            "latitude": -7.519417,
            "longitude": 110.766081,
            "boundary": [
                [
                    -7.512635,
                    110.777698
                ],
                [
                    -7.514904,
                    110.777112
                ],
                "…"
            ],
            "risk_score": 26,
            "risk_status": "aman",
            "dominant_issue": "Kriminalitas",
            "darurat": {
                "kejadian": 1
            },
            "flood": {
                "index": 3.9373,
                "class": "tinggi",
                "dominant_factor": "jarak",
                "scores": {
                    "jarak": 3.8403,
                    "elevasi": 4.1314
                },
                "raw": {
                    "jarak_sungai_m": 226.5,
                    "elevasi_m": 116.35,
                    "lereng_persen": 4.77
                }
            }
        },
        "…"
    ],
    "landmarks": [
        "…"
    ],
    "kecamatan": {
        "boundary": "…",
        "bounds": [
            [
                -7.534485,
                110.710721
            ],
            [
                -7.481493,
                110.815746
            ]
        ]
    },
    "flood_overlay": {
        "url": "http://localhost:8000/storage/gis/kerawanan_banjir.png",
        "bounds": [
            [
                -7.543646,
                110.701572
            ],
            [
                -7.472331,
                110.824923
            ]
        ],
        "faktor": [
            "jarak",
            "elevasi"
        ],
        "bobot": [
            0.6667,
            0.3333
        ]
    }
}
```

---

## 2. `GET /api/public/kerawanan-banjir`

Hasil perhitungan AHP terbaru lengkap dengan langkah-langkahnya, untuk halaman "Kerawanan Banjir" / penjelasan metode di aplikasi.

| Field | Tipe | Keterangan |
|---|---|---|
| `available` | bool | `false` bila belum pernah dihitung (lihat contoh di bawah) |
| `method` | string | `"AHP + Weighted Overlay"` |
| `calculated_at` | string ISO 8601 | Waktu perhitungan |
| `ahp_result_id` | int | ID hasil perhitungan |
| `factors[]` | array | Faktor aktif sesuai urutan baris/kolom matriks: `code`, `name`, `unit` (bisa `null`), `weight` (bobot AHP), `classes[]` (`min`, `max` eksklusif, `score`; `null` = tanpa batas), `note` (metode/aturan reklasifikasi) |
| `matrix` | double[][] | Matriks perbandingan berpasangan (skala Saaty) |
| `normalized_matrix` | double[][] | Matriks setelah tiap sel dibagi jumlah kolomnya |
| `lambda_max`, `ci`, `ri`, `cr` | double | Uji konsistensi: λmax, Consistency Index, Random Index, Consistency Ratio |
| `consistent` | bool | `cr < 0.10` |
| `cr_note` | string \| null | Keterangan bila matriks 2×2 (selalu konsisten, CR = 0) |
| `class_thresholds` | object | `rendah_max` = 2.33, `sedang_max` = 3.66 |
| `summary` | object | Jumlah desa per kelas: `rendah`, `sedang`, `tinggi` |
| `regions[]` | array | 12 desa, **urut indeks tertinggi**: `id`, `name`, `index`, `class`, `dominant_factor`, `scores`, `contributions` (bobot × skor per faktor), `raw` |
| `flood_overlay` | object \| null | Sama seperti di `/public/peta` |
| `overlay_matches_result` | bool | `false` bila admin mengubah faktor/bobot sehingga raster tidak lagi sama dengan hasil ini. Tampilkan keterangan "raster mengikuti konfigurasi default" |
| `data_source` | string | Keterangan sumber data |

### Contoh respons (dipangkas: 3 dari 12 desa, kelas elevasi dipotong)

```json
{
    "available": true,
    "method": "AHP + Weighted Overlay",
    "calculated_at": "2026-11-16T13:23:19+00:00",
    "ahp_result_id": 1,
    "factors": [
        {
            "code": "jarak",
            "name": "Jarak ke sungai",
            "unit": "m",
            "weight": 0.6667,
            "classes": [
                {
                    "min": null,
                    "max": 100.0,
                    "score": 5
                },
                {
                    "min": 100.0,
                    "max": 250.0,
                    "score": 4
                },
                {
                    "min": 250.0,
                    "max": 500.0,
                    "score": 3
                },
                {
                    "min": 500.0,
                    "max": 1000.0,
                    "score": 2
                },
                {
                    "min": 1000.0,
                    "max": null,
                    "score": 1
                }
            ],
            "note": "x < b1 -> 5; b1<=x<b2 -> 4; ...; x >= b4 -> 1"
        },
        {
            "code": "elevasi",
            "name": "Elevasi",
            "unit": "m",
            "weight": 0.3333,
            "classes": [
                {
                    "min": null,
                    "max": 113.3,
                    "score": 5
                },
                "… 4 kelas lainnya …"
            ],
            "note": "Jenks natural breaks, 5 kelas, piksel dalam kecamatan"
        }
    ],
    "matrix": [
        [
            1.0,
            2.0
        ],
        [
            0.5,
            1.0
        ]
    ],
    "normalized_matrix": [
        [
            0.6667,
            0.6667
        ],
        [
            0.3333,
            0.3333
        ]
    ],
    "lambda_max": 2.0,
    "ci": 0.0,
    "ri": 0.0,
    "cr": 0.0,
    "consistent": true,
    "cr_note": "Matriks 2×2 (atau lebih kecil) selalu konsisten, CR = 0.",
    "class_thresholds": {
        "rendah_max": 2.33,
        "sedang_max": 3.66
    },
    "summary": {
        "rendah": 3,
        "sedang": 7,
        "tinggi": 2
    },
    "regions": [
        {
            "id": 4,
            "name": "Gagaksipat",
            "index": 3.9373,
            "class": "tinggi",
            "dominant_factor": "jarak",
            "scores": {
                "jarak": 3.8403,
                "elevasi": 4.1314
            },
            "contributions": {
                "jarak": 2.5602,
                "elevasi": 1.3771
            },
            "raw": {
                "jarak_sungai_m": 226.5,
                "elevasi_m": 116.35,
                "lereng_persen": 4.77
            }
        },
        {
            "id": 6,
            "name": "Sawahan",
            "index": 3.9285,
            "class": "tinggi",
            "dominant_factor": "jarak",
            "scores": {
                "jarak": 3.3934,
                "elevasi": 4.9986
            },
            "contributions": {
                "jarak": 2.2623,
                "elevasi": 1.6662
            },
            "raw": {
                "jarak_sungai_m": 332.4,
                "elevasi_m": 103.4,
                "lereng_persen": 5.29
            }
        },
        "… 9 desa lainnya, urut indeks menurun …",
        {
            "id": 2,
            "name": "Sobokerto",
            "index": 1.6061,
            "class": "rendah",
            "dominant_factor": "jarak",
            "scores": {
                "jarak": 1.3175,
                "elevasi": 2.1832
            },
            "contributions": {
                "jarak": 0.8783,
                "elevasi": 0.7277
            },
            "raw": {
                "jarak_sungai_m": 1994.3,
                "elevasi_m": 145.66,
                "lereng_persen": 7.16
            }
        }
    ],
    "flood_overlay": {
        "url": "http://localhost:8000/storage/gis/kerawanan_banjir.png",
        "bounds": [
            [
                -7.543646,
                110.701572
            ],
            [
                -7.472331,
                110.824923
            ]
        ],
        "faktor": [
            "jarak",
            "elevasi"
        ],
        "bobot": [
            0.6667,
            0.3333
        ]
    },
    "overlay_matches_result": true,
    "data_source": "DEMNAS (BIG) dan jaringan sungai OpenStreetMap, diolah dengan proyeksi UTM 49S (EPSG:32749), resolusi 8 m."
}
```

### Belum dihitung

```json
{
    "available": false,
    "message": "Analisis kerawanan banjir belum dihitung.",
    "regions": [],
    "flood_overlay": null
}
```

---

## 3. Catatan implementasi Flutter

- **Angka desimal:** server mengirim `2.0` (bukan `2`), tetapi parse tetap dengan `(json['index'] as num).toDouble()` agar aman.
- **Nilai null:** `flood`, `flood_overlay`, `unit`, `cr_note`, nilai di `raw`, dan `min`/`max` kelas bisa `null`.
- **Kunci faktor dinamis:** baca `scores` sebagai `Map<String, dynamic>`, jangan sebagai kelas dengan field tetap. Nama faktor untuk label diambil dari `factors[].name` di `/public/kerawanan-banjir`.
- **Warna kelas** (sama dengan web admin dan raster): rendah `#2EA043`, sedang `#F0BE28`, tinggi `#D73027`.
- **Raster di `flutter_map`:**

```dart
final o = json['flood_overlay'];
if (o != null) {
  final b = o['bounds'] as List;
  OverlayImageLayer(overlayImages: [
    OverlayImage(
      bounds: LatLngBounds(
        LatLng((b[0][0] as num).toDouble(), (b[0][1] as num).toDouble()),
        LatLng((b[1][0] as num).toDouble(), (b[1][1] as num).toDouble()),
      ),
      opacity: 0.7,
      imageProvider: NetworkImage(o['url'] as String),
    ),
  ]);
}
```

- **URL raster** mengikuti host yang diakses aplikasi (sama seperti foto laporan). Server harus sudah menjalankan `php artisan storage:link`.

## 4. Kapan data berubah

Data hanya berubah bila admin:

1. mengganti `database/data/gis/zonal_desa.csv` lalu menjalankan `php artisan skkw:import-gis` dan `php artisan skkw:hitung-kerawanan`, atau
2. mengubah faktor aktif / matriks perbandingan lalu menekan "Hitung Ulang" di panel admin.

Aplikasi cukup memuat ulang data saat halaman peta dibuka; tidak perlu polling.
