# Dokumentasi API — Bantul Flood Intelligence

Dokumentasi ini menjelaskan seluruh endpoint REST API yang disediakan oleh runtime Laravel untuk mendukung dashboard analitik kebencanaan hidrometeorologi Kabupaten Bantul.

---

## 1. Daftar Endpoint

| Method | Endpoint | Fungsi | Format Respon | Sumber Primer |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/dashboard` | Mengembalikan seluruh dataset analitik, tabular, hero metrics, matriks insight, dan keterbatasan data untuk SPA Vue. | JSON (`application/json`) | Gabungan WFS Geoportal & REST API Satu Data Bantul |
| `GET` | `/api/geospatial/layers` | Metadata deskriptif seluruh layer spasial (ID, tipe geometri, CRS, jumlah fitur, status data, endpoint). | JSON (`application/json`) | WFS API Metadata |
| `GET` | `/api/geospatial/layers/risk` | Fitur GeoJSON zona risiko banjir Kabupaten Bantul (249 poligon zona). | GeoJSON (`application/geo+json`) | WFS Geoportal (`geonode:trisk_banjir`) |
| `GET` | `/api/geospatial/layers/settlement` | Fitur GeoJSON luas kawasan permukiman rawan banjir menurut 75 Kalurahan. | GeoJSON (`application/geo+json`) | WFS Geoportal (`stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`) |
| `GET` | `/api/geospatial/layers/stations` | Fitur GeoJSON 9 titik pos dan stasiun pemantau curah hujan terpetakan spasial. | GeoJSON (`application/geo+json`) | WFS Geoportal (`geonode:poshujan_pt_5k`) |
| `GET` | `/api/geospatial/layers/rainfall` | Fitur GeoJSON estimasi curah hujan tahunan interpolasi spasial 75 Kalurahan. | GeoJSON (`application/geo+json`) | Interpolasi Spasial Kalurahan |

---

## 2. Rincian Endpoint

### 2.1 `/api/dashboard`
Endpoint utama yang memuat data teragregasi untuk visualisasi antarmuka pengguna:
- **`sources`**:
  - `annual`: Statistik tahunan curah hujan (2021–2025) terhitung dinamis: `tahun`, `jumlah_stasiun`, `mean_mm`, `median_mm`, `min_mm`, `max_mm`, `std_mm`, `cv_pct`.
  - `monthly`: Statistik bulanan curah hujan (Januari–Desember): `bulan`, `nama_bulan`, `mean_mm`, `median_mm`, `min_mm`, `max_mm`, `std_mm`.
  - `stations`: Ringkasan akumulasi per stasiun untuk 9 stasiun pemantau spasial.
  - `settlement`: Agregasi tahunan paparan permukiman (2020–2023) menggunakan HANYA grain Kapanewon untuk mencegah *double-counting*.
  - `settlementQuality`: Kelengkapan data tahunan 2016–2024 (`jumlah_record`, `nilai_valid`, `nilai_missing`, `valid_pct`).
  - `dimWilayah`: Master dimensi wilayah 75 Kalurahan dan 17 Kapanewon tervalidasi 100%.
  - `riskRecords`: 249 record tabular zona risiko banjir (`risk_record_id`, `kode_desa`, `desa`, `kode_kec`, `kecamatan`, `trisk`, `skor_trisk`).
  - `riskIndicators`: 249 record atribut lengkap faktor pembentuk risiko (tata air `ta_ban`, tanah `ipt`, kerentanan `iker_ban`, kapasitas `tkap`, luas zonasi).
  - `riskKapanewonClassDist`: Distribusi frekuensi kelas risiko per Kapanewon.
  - `riskKalurahanSummary`: Ringkasan tingkat risiko representatif per Kalurahan.
  - `riskKapanewonSummary`: Statistik deskriptif skor risiko per Kapanewon (mean, median, min, max).
- **`analytics`**: Data tren dan komparasi persentase perubahan vs tahun sebelumnya untuk curah hujan, risiko, dan permukiman.
- **`geospatial`**: Salinan GeoJSON FeatureCollection untuk stasiun, kalurahan, dan kapanewon.
- **`limitations`**: Metadata keterbatasan sumber, rasio kalurahan valid (75/75), jumlah geometri risiko (249), penonaktifan peta prioritas/prediksi.
- **`meta`**: Atribusi sumber primer, status live API, dan timestamp peremajaan data.

### 2.2 `/api/geospatial/layers`
Menyediakan katalog layer spasial bagi modul Leaflet.js pada dashboard:
- Setiap objek layer mendefinisikan `id`, `title`, `shortName`, `source`, `sourceUrl`, `typeName`, `featureCount`, `status`, `crs`, `geometryType`, `endpoint`, dan `description`.

### 2.3 `/api/geospatial/layers/{layer}`
Mengembalikan payload representasi GeoJSON RFC 7946 standar:
- Header HTTP: `Content-Type: application/geo+json`
- Header Cache: `Cache-Control: public, max-age=3600`
- Sistem Proyeksi Koordinat: `EPSG:4326` (WGS84).

---

## 3. Penanganan Error dan Ketahanan (Resilience)

1. **HTTP Status Code:**
   - `200 OK`: Data berhasil diambil dari live API atau cache yang valid.
   - `404 Not Found`: Layer ID spasial tidak dikenali.
   - `503 Service Unavailable`: Sumber data primer dan seluruh fallback offline atau mengembalikan muatan korup.
2. **Timeout & Retry:**
   - WFS API: Timeout 30 detik, 2 kali retry dengan delay 500ms.
   - Satu Data REST API: Timeout 15 detik, delay antar-request 100ms.
3. **Validasi Geometri & Atribut:**
   - Setiap respon WFS divalidasi memiliki root `type: FeatureCollection`, fitur tidak kosong, koordinat geografis berada dalam batas koordinat Kabupaten Bantul (`[110.15, -8.10]` s.d. `[110.55, -7.75]`), serta atribut wajib tersedia.
