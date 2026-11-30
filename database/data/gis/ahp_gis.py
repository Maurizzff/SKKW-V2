"""Olah DEM + sungai menjadi data AHP kerawanan banjir per desa (Kecamatan Ngemplak).

Keluaran (folder out):
  zonal_desa.csv, kerawanan_banjir.png, kerawanan_banjir_bounds.json, ambang_kelas.json, ringkasan.txt
"""
import json, sys
import numpy as np
import geopandas as gpd
import rasterio
from rasterio.warp import calculate_default_transform, reproject, Resampling
from rasterio.features import rasterize, geometry_mask
from rasterio.mask import mask as rmask
from scipy import ndimage
import mapclassify
from PIL import Image

DEM, BATAS, SUNGAI, OUT = sys.argv[1:5]
UTM = "EPSG:32749"
RES = 8.0  # meter, mendekati resolusi DEMNAS

batas = gpd.read_file(BATAS).to_crs(UTM)
kec = batas[batas.jenis == "Kecamatan"]
desa = batas[batas.jenis == "Desa"].reset_index(drop=True)
sungai = gpd.read_file(SUNGAI).to_crs(UTM)

# 1) Potong DEM ke kecamatan + buffer 1 km (WGS84), lalu proyeksikan ke UTM 49S
area = kec.buffer(1000).to_crs("EPSG:4326")
with rasterio.open(DEM) as src:
    arr, tr = rmask(src, area.geometry, crop=True, nodata=-9999, filled=True)
    src_crs = src.crs
arr = arr[0].astype("float32")
arr[arr <= 0] = np.nan  # DEMNAS: 0 = tanpa data
h, w = arr.shape
left, top = tr.c, tr.f
right, bottom = left + tr.a * w, top + tr.e * h
dtr, dw, dh = calculate_default_transform(src_crs, UTM, w, h, left, bottom, right, top, resolution=RES)
dem = np.full((dh, dw), np.nan, "float32")
reproject(arr, dem, src_transform=tr, src_crs=src_crs, dst_transform=dtr, dst_crs=UTM,
          resampling=Resampling.bilinear, src_nodata=np.nan, dst_nodata=np.nan)

# 2) Lereng (%) dari gradien Horn sederhana
gy, gx = np.gradient(dem, RES)
lereng = np.hypot(gx, gy) * 100.0

# 3) Jarak ke sungai (m): rasterisasi garis sungai, lalu Euclidean distance transform
sg = rasterize(((g, 1) for g in sungai.geometry), out_shape=dem.shape, transform=dtr, all_touched=True, fill=0)
jarak = ndimage.distance_transform_edt(sg == 0) * RES

# 4) Mask kecamatan
inside = ~geometry_mask(kec.geometry, dem.shape, dtr)
valid = inside & np.isfinite(dem) & np.isfinite(lereng)

# 5) Reklasifikasi ke skor 1-5 (5 = paling rawan)
def skor_ambang(x, batas_naik, skor):  # batas_naik: [b1,b2,b3,b4]; skor untuk 5 kelas
    idx = np.digitize(x, batas_naik, right=False)
    return np.asarray(skor, "float32")[idx]

AMBANG_JARAK = [100, 250, 500, 1000]
AMBANG_LERENG = [2, 5, 8, 15]
jb = mapclassify.NaturalBreaks(dem[valid][::7], k=5).bins  # Jenks pada sampel piksel
AMBANG_ELEV = [round(float(b), 1) for b in jb[:4]]

s_jarak = skor_ambang(jarak, AMBANG_JARAK, [5, 4, 3, 2, 1])
s_elev = skor_ambang(dem, AMBANG_ELEV, [5, 4, 3, 2, 1])
s_lereng = skor_ambang(lereng, AMBANG_LERENG, [5, 4, 3, 2, 1])

# 6) Zonal statistics per desa
rows = []
for _, d in desa.iterrows():
    m = ~geometry_mask([d.geometry], dem.shape, dtr) & valid
    rows.append(dict(
        nama_desa=d.nama,
        mean_skor_jarak=round(float(s_jarak[m].mean()), 4),
        mean_skor_elevasi=round(float(s_elev[m].mean()), 4),
        mean_skor_lereng=round(float(s_lereng[m].mean()), 4),
        mean_skor_lahan="",
        mean_jarak_sungai_m=round(float(jarak[m].mean()), 1),
        mean_elevasi_m=round(float(dem[m].mean()), 2),
        mean_lereng_persen=round(float(lereng[m].mean()), 2),
        _piksel=int(m.sum()),
    ))

import csv
cols = ["nama_desa", "mean_skor_jarak", "mean_skor_elevasi", "mean_skor_lereng", "mean_skor_lahan",
        "mean_jarak_sungai_m", "mean_elevasi_m", "mean_lereng_persen"]
with open(f"{OUT}/zonal_desa.csv", "w", newline="", encoding="utf-8") as f:
    wr = csv.DictWriter(f, cols, extrasaction="ignore"); wr.writeheader(); wr.writerows(rows)

json.dump({
    "jarak_sungai_m": {"batas": AMBANG_JARAK, "skor": [5, 4, 3, 2, 1], "aturan": "x < b1 -> 5; b1<=x<b2 -> 4; ...; x >= b4 -> 1"},
    "elevasi_m": {"batas": AMBANG_ELEV, "skor": [5, 4, 3, 2, 1], "metode": "Jenks natural breaks, 5 kelas, piksel dalam kecamatan"},
    "lereng_persen": {"batas": AMBANG_LERENG, "skor": [5, 4, 3, 2, 1]},
}, open(f"{OUT}/ambang_kelas.json", "w"), indent=2)

# 7) AHP (pendekatan normalisasi kolom) - untuk pratinjau; sistem menghitung ulang sendiri
RI = {1: 0, 2: 0, 3: 0.58, 4: 0.90, 5: 1.12}
def ahp(M):
    M = np.asarray(M, float); n = len(M)
    w = (M / M.sum(0)).mean(1)
    lam = float((M @ w / w).mean())
    ci = (lam - n) / (n - 1) if n > 1 else 0.0
    cr = ci / RI[n] if RI[n] else 0.0
    return w, lam, ci, cr

def kelas(i):
    return "Rendah" if i <= 2.33 else ("Sedang" if i <= 3.66 else "Tinggi")

skenario = {
    "2 faktor (jarak, elevasi)": ([[1, 2], [1/2, 1]], ["jarak", "elevasi"]),
    "3 faktor (jarak, elevasi, lereng)": ([[1, 2, 3], [1/2, 1, 2], [1/3, 1/2, 1]], ["jarak", "elevasi", "lereng"]),
}
lines = []
for nama, (M, fk) in skenario.items():
    w, lam, ci, cr = ahp(M)
    lines.append(f"== {nama}\nbobot: " + ", ".join(f"{k}={v:.3f}" for k, v in zip(fk, w)) +
                 f" | lambda_max={lam:.4f} CI={ci:.4f} CR={cr:.4f}")
    res = []
    for r in rows:
        idx = sum(wi * r[f"mean_skor_{k}"] for wi, k in zip(w, fk))
        res.append((idx, r["nama_desa"]))
    for idx, n in sorted(res, reverse=True):
        lines.append(f"  {n:12s} {idx:.3f} {kelas(idx)}")
lines.append("\nAmbang elevasi (Jenks): " + str(AMBANG_ELEV))
lines.append("Nilai mentah per desa:")
for r in rows:
    lines.append(f"  {r['nama_desa']:12s} elev={r['mean_elevasi_m']:7.2f} m  lereng={r['mean_lereng_persen']:5.2f} %  "
                 f"jarak={r['mean_jarak_sungai_m']:7.1f} m  piksel={r['_piksel']}")
open(f"{OUT}/ringkasan.txt", "w").write("\n".join(lines) + "\n")
print("\n".join(lines))

# 8) Raster overlay (2 faktor = default sistem) -> PNG di EPSG:4326 untuk Leaflet/flutter_map
w2, *_ = ahp(skenario["2 faktor (jarak, elevasi)"][0])
idx = w2[0] * s_jarak + w2[1] * s_elev
idx[~valid] = np.nan
dst_crs = "EPSG:4326"
ub = (dtr.c, dtr.f + dtr.e * dem.shape[0], dtr.c + dtr.a * dem.shape[1], dtr.f)  # left, bottom, right, top
gtr, gw, gh = calculate_default_transform(UTM, dst_crs, dem.shape[1], dem.shape[0], *ub)
geo = np.full((gh, gw), np.nan, "float32")
reproject(idx.astype("float32"), geo, src_transform=dtr, src_crs=UTM, dst_transform=gtr, dst_crs=dst_crs,
          resampling=Resampling.nearest, src_nodata=np.nan, dst_nodata=np.nan)
rgba = np.zeros((gh, gw, 4), "uint8")
rgba[(geo >= 1) & (geo <= 2.33)] = (46, 160, 67, 170)
rgba[(geo > 2.33) & (geo <= 3.66)] = (240, 190, 40, 170)
rgba[geo > 3.66] = (215, 48, 39, 170)
Image.fromarray(rgba, "RGBA").save(f"{OUT}/kerawanan_banjir.png", optimize=True)
west, north = gtr.c, gtr.f
east, south = west + gtr.a * gw, north + gtr.e * gh
json.dump({"crs": "EPSG:4326", "faktor": ["jarak", "elevasi"], "bobot": [round(float(x), 4) for x in w2],
           "bounds": [[round(south, 6), round(west, 6)], [round(north, 6), round(east, 6)]],
           "keterangan": "bounds format Leaflet [[lat_selatan, lng_barat], [lat_utara, lng_timur]]"},
          open(f"{OUT}/kerawanan_banjir_bounds.json", "w"), indent=2)
