# Manifest Fallback Geospatial

Lokasi: `resources/data/geospatial/`
Konfigurasi: `bantul.geospatial_fallback_dir` (default `resource_path('data/geospatial')`, override `BANTUL_GEOSPATIAL_FALLBACK_DIR`).

Baseline mengikuti keputusan P11H. Berkas disalin **byte-identik** dari arsip P11 tanpa normalisasi.

| File | Sumber arsip | Ukuran | Fitur | CRS | Properti wajib | SHA-256 |
|---|---|---|---|---|---|---|
| `risk_flood_zones.geojson` | `ARCHIVE_P11\BACKUPS\storage_backups\risk_flood_zones.geojson.bak_20261209` | 1.252.359 | 249 | EPSG:4326 | `ogc_fid, desa, kecamatan, trisk, skor_trisk, luas, kelas` | `68d569e61a305647084ea3c25b2a24c89b3e5534ec9a431bb222c10f694311b0` |
| `rainfall_stations.geojson` | `...\rainfall_stations.geojson.bak_20261209` | 3.247 | 9 | EPSG:4326 | `namobj, objectid, fcode` | `7b800f31cb05360c28477a710567d49db2b360866cd601fe6810ecc0e531d79e` |
| `settlement_kalurahan_2023.geojson` | `...\settlement_kalurahan_2023.geojson.bak_20261209` | 1.116.770 | 75 | EPSG:4326 | `wilayah, namobj, objectid, tahun_2016…tahun_2024` | `46606e19151b552f5cc5966dc56750eb150dbe5e95d8eb8b60d017daa556a31b` |
| `settlement_kapanewon_2023.geojson` | `...\settlement_kapanewon_2023.geojson.bak` | 680.697 | 17 | EPSG:4326 | `wilayah, namobj, objectid, tahun_2016…tahun_2024` | `df2df7c9df153489c14cad38d3001e9c1405d99c19cfc2d207d7019f47c287aa` |

## Catatan

- Keempat berkas telah divalidasi: JSON valid, `FeatureCollection`, jumlah fitur sesuai, CRS EPSG:4326, properti wajib ada pada setiap fitur, dan `tahun_2016`–`tahun_2024` ada pada kedua berkas settlement.
- Service Laravel **belum** diubah untuk memakai direktori ini pada tahap P11I.
- Direktori lama `05_ANALYSIS/Geospatial` belum diarsipkan atau dihapus.
- Baseline arsip berbeda dari snapshot storage saat ini (khususnya 2024: arsip 17/17 Kapanewon, storage 13/17). Perbedaan ini didokumentasikan pada P11H dan harus dipertimbangkan saat mengaktifkan fallback.
