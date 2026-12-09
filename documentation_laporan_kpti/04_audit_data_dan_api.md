# 04 — Audit Sumber Data, API, dan Proses Data Engineering

Dokumen ini memetakan seluruh sumber data aktual serta rincian 10 tahapan *data engineering* pada sistem **Bantul Flood Intelligence**.

---

## 1. Identifikasi Sumber Data Aktual

Berdasarkan pemeriksaan terhadap folder `Dataset/`, `01_RAW_DATA/`, `02_VALIDATED_STANDARDIZED_DATA/`, `04_INTEGRATED_DATA/`, `config/bantul.php`, dan `docker-compose.yml`, sistem **tidak hanya menggunakan API**, melainkan memadukan beberapa jenis sumber data:

| Jenis Sumber | Nama / Lokasi Sumber | Cakupan Data | Bukti Implementasi |
|---|---|---|---|
| **REST API** | Portal Satu Data Bantul (`https://data.bantulkab.go.id/api/indikator`) | 22 indikator curah hujan bulanan/tahunan 2021–2025 (13 stasiun `10300`, 9 pos BPP `20243`) | `config/bantul.php:23-43`, `RainfallDataService.php` |
| **GeoServer WFS (OGC)** | Geoportal Bantul (`geoportal.bantulkab.go.id/geoserver/ows` & `/statistik/ows`) | 4 layer WFS (`geonode:trisk_banjir`, `geonode:poshujan_pt_5k`, `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`, `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon`) | `config/bantul.php:5-20`, `geoportal_wfs_collector.py` |
| **Excel (`.xls`/`.xlsx`)** | `Dataset/` (`Curah Hujan/`, `Permukiman Rawan Banjir – Kalurahan.xls`, `Permukiman Rawan Banjir – Kapanewon.xls`, `Sebaran Stasiun Pemantau Curah Hujan.xls`, `Tingkat Risiko Banjir.xls`) | Dataset awal historis & referensi offline | `Dataset/`, `Tahap_1` |
| **JSON Snapshot Lokal** | `01_RAW_DATA/Curah_Hujan_JSON/*.json` (22 file) & `storage/app/rainfall_api_json/` | Salinan payload API Satu Data sebagai *fallback* offline (*two-tier resilience*) | `01_RAW_DATA/Curah_Hujan_JSON/`, `RainfallDataService.php:30-56` |
| **CSV Terproses** | `02_VALIDATED_STANDARDIZED_DATA/*.csv` (8 file) & `04_INTEGRATED_DATA/*.csv` (29 file) | Dataset hasil validasi, standardisasi, bridge table, dan readiness audit | `02_VALIDATED_STANDARDIZED_DATA/`, `04_INTEGRATED_DATA/` |
| **Database Relasional & Spasial** | PostgreSQL 16 + PostGIS 3.4 (Docker `bantul_postgis_db`) & SQLite (fallback/env lokal) | Tabel dimensi (`dim_*`), tabel fakta (`fact_*`), dan `api_sync_logs` | `docker-compose.yml`, `database/migrations/2026_11_05_*`, `.env.example` |

---

## 2. Analisis 10 Tahapan Proses Data Engineering

### Tahap 1: Data Collection
- **Tujuan:** Mengumpulkan seluruh dataset kebencanaan hidrometeorologi Kabupaten Bantul dari sumber resmi.
- **Input:** Endpoint REST API Satu Data Bantul, GeoServer WFS Geoportal Bantul, dan file Excel di `Dataset/`.
- **Proses:** Pengambilan 22 indikator curah hujan JSON dan 4 layer WFS berformat GeoJSON/Shapefile.
- **Teknologi:** Python (`requests`, `openpyxl`, `xlrd`), Laravel HTTP Client (`Illuminate\Support\Facades\Http`).
- **File Implementasi:** `Tahap_1_Bantul_Flood_Intelligence_Data_Collection_Understanding.py`/`.ipynb`, `geoportal_wfs_collector.py`, `SyncSatuDataRainfallCommand.php`.
- **Output:** `01_RAW_DATA/Curah_Hujan_JSON/` (22 file JSON) dan `01_RAW_DATA/Geoportal_WFS/`.
- **Kendala:** Risiko *timeout* jaringan dan perbedaan sertifikat SSL pada API eksternal (diatasi dengan timeout 30s dan `satu_data_verify_ssl`).

### Tahap 2: Data Understanding
- **Tujuan:** Memahami struktur kolom, tipe data, cakupan tahun, *grain* data, dan anomali awal.
- **Input:** Dataset mentah dari `Dataset/` dan `01_RAW_DATA/`.
- **Proses:** Profiling jumlah baris, rentang tahun (curah hujan 2021–2025, permukiman 2016–2024), serta identifikasi status `"tidakada"` / `"n/a"`.
- **Teknologi:** Python (`pandas`, `numpy`).
- **File Implementasi:** `Tahap_1_Bantul_Flood_Intelligence_Data_Collection_Understanding.py`/`.ipynb`.
- **Output:** `02_VALIDATED_STANDARDIZED_DATA/data_dictionary.csv` dan `validation_issue_register.csv`.
- **Kendala:** Ditemukan ketidaklengkapan data permukiman tahun 2024 (hanya 13 dari 17 Kapanewon) dan panjang periode stasiun yang tidak seragam (Sedayu 78 bulan vs 8 stasiun lain 65 bulan).

### Tahap 3: Data Validation
- **Tujuan:** Memastikan keabsahan nilai numerik, cakupan wilayah, dan integritas skema sebelum digabungkan.
- **Input:** Data mentah dari Tahap 1–2 serta payload API baru saat sinkronisasi runtime.
- **Proses:** Pengecekan nilai kosong/anomali, validasi *threshold* jumlah record dan cakupan tahun pada `DataQualityMonitorService::compareSnapshots()`.
- **Teknologi:** Python (`pandas`), PHP/Laravel (`DataQualityMonitorService`).
- **File Implementasi:** `Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.py`, `DataQualityMonitorService.php`.
- **Output:** `02_VALIDATED_STANDARDIZED_DATA/*_validated.csv` dan `storage/app/rainfall_monitoring_history.json`.
- **Kendala:** Perubahan payload API mendadak berpotensi merusak data eksisting; diatasi dengan komparasi snapshot sebelum overwrite.

### Tahap 4: Data Cleaning
- **Tujuan:** Membersihkan karakter non-standar, nilai `"tidakada"`/`"n/a"`, dan duplikasi atau *null* yang menyesatkan.
- **Input:** Record curah hujan dan permukiman rawan banjir mentah.
- **Proses:** Nilai `"tidakada"` atau kosong pada curah hujan diubah menjadi `null` dengan label `NILAI_KOSONG_ATAU_TIDAK_TERSEDIA` (bukan `0`) agar tidak mendistorsi rata-rata; 4 Kapanewon kosong di tahun 2024 tetap dipertahankan sebagai `null` (bukan `0`).
- **Teknologi:** Python (`pandas`), PHP (`DashboardController::sanitizeRainfallRecords()`).
- **File Implementasi:** `Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.py`, `DashboardController.php:328-352`.
- **Output:** Dataset bersih di `02_VALIDATED_STANDARDIZED_DATA/rainfall_master_validated.csv`.
- **Kendala:** Format angka Indonesia (koma sebagai desimal, titik sebagai ribuan) memerlukan konversi numerik eksplisit.

### Tahap 5: Data Standardization
- **Tujuan:** Menyeragamkan ejaan nama wilayah (75 Kalurahan, 17 Kapanewon) dan sistem koordinat.
- **Input:** Nama wilayah dari berbagai sumber (Satu Data, GeoServer WFS, Excel).
- **Proses:** Normalisasi huruf, spasi, dan pemetaan variasi penulisan ke nomenklatur baku DIY, serta penyeragaman CRS ke `EPSG:4326`.
- **Teknologi:** Python (`wilayah_standardizer.py`), PHP (`FloodRiskService::getWfsUrlWithCrs()`, `VulnerableSettlementService::formatWfsUrl()`).
- **File Implementasi:** `wilayah_standardizer.py`, `Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.py`.
- **Output:** `02_VALIDATED_STANDARDIZED_DATA/data_lineage.csv` dan dataset terstandarisasi.
- **Kendala:** Variasi penulisan nama Kalurahan di poligon risiko banjir (9 dari 249 poligon tidak langsung cocok sebelum/meski dinormalisasi).

### Tahap 6: Data Integration
- **Tujuan:** Menggabungkan dataset lintas sumber menjadi skema relasional yang siap dianalisis.
- **Input:** 5 file `*_validated.csv` di `02_VALIDATED_STANDARDIZED_DATA/`.
- **Proses:** Pembentukan tabel dimensi (`dim_wilayah.csv`, `dim_station.csv`), *bridge table* (`integrated_risk_settlement_bridge.csv`), pengecekan kunci duplikat & integritas referensial, serta pemuatan ke tabel bintang PostgreSQL (`dim_*`, `fact_*`).
- **Teknologi:** Python (`pandas`), PostgreSQL/PostGIS (`migrate_to_postgres.py`, `ImportRainfallCommand.php`, `ImportGeospatialCommand.php`).
- **File Implementasi:** `Tahap_3_Bantul_Flood_Intelligence_Data_Integration.py`, `migrate_to_postgres.py`, `database/migrations/2026_11_05_*`.
- **Output:** 29 file CSV di `04_INTEGRATED_DATA/` dan tabel relasional di PostgreSQL.
- **Kendala:** Perbedaan *grain* antar dataset (stasiun titik vs poligon risiko vs administrasi kalurahan) yang membatasi join langsung (dirinci di dokumen `05_integrasi_dataset.md`).

### Tahap 7: Exploratory Data Analysis (EDA)
- **Tujuan:** Memahami pola statistik, distribusi kelas risiko, pencilan, dan korelasi antarvariabel.
- **Input:** Dataset terintegrasi di `04_INTEGRATED_DATA/`.
- **Proses:** Statistik deskriptif curah hujan, distribusi kelas risiko banjir per Kapanewon, dan evaluasi korelasi Spearman tahunan.
- **Teknologi:** Python (`pandas`, `numpy`, `matplotlib`, `plotly`).
- **File Implementasi:** `Tahap_4_Bantul_Flood_Intelligence_EDA.py`/`.ipynb`.
- **Output:** Artefak di `05_ANALYSIS/EDA/` dan `Bantul_Flood_Intelligence_EDA_FINAL.xlsx`.
- **Kendala:** Potensi *double-counting* jika Kalurahan dan Kapanewon dijumlahkan bersama (dicegah dengan mengunci agregasi kabupaten hanya pada grain 17 Kapanewon).

### Tahap 8: Data Analytics
- **Tujuan:** Menghasilkan metrik analitik siap pakai, matriks insight, dan estimasi curah hujan wilayah.
- **Input:** Data terintegrasi dan hasil EDA.
- **Proses:** Agregasi tahunan/bulanan/stasiun, perhitungan *settlement completeness*, serta interpolasi spasial IDW Power 2 untuk estimasi curah hujan di 75 Kalurahan dan 17 Kapanewon.
- **Teknologi:** Python (`Tahap_5`), PHP/Laravel (`RainfallDataService`, `RainfallInterpolationService`, `FloodRiskService`, `VulnerableSettlementService`).
- **File Implementasi:** `Tahap_5_Bantul_Flood_Intelligence_Insight_&_Analytics.py`, `RainfallInterpolationService.php`.
- **Output:** `05_ANALYSIS/Insight_Analytics/` dan payload `analytics` pada `/api/dashboard`.
- **Kendala:** Tidak tersedianya endpoint WFS resmi untuk permukaan curah hujan berkelanjutan, sehingga estimasi wilayah dihitung melalui model IDW dengan label transparansi sumber.

### Tahap 9: Geospatial Intelligence
- **Tujuan:** Memvalidasi topologi geometri, koordinat, dan menyiapkan layer peta web.
- **Input:** Layer WFS Geoportal Bantul dan tabel `fact_risiko_banjir`, `dim_kalurahan`, `dim_stasiun`.
- **Proses:** Validasi 75/75 Kalurahan dan 17/17 Kapanewon, verifikasi 249 zona poligon risiko (`EPSG:4326`), dan konversi PostGIS EWKT ke GeoJSON melalui trait `ParsesGeospatialEwkt`.
- **Teknologi:** Python (`geopandas`, `shapely`, `pyproj`, `fiona`, `folium`), PostGIS (`ST_AsEWKT`), PHP (`ParsesGeospatialEwkt.php`).
- **File Implementasi:** `Tahap_6_Bantul_Flood_Intelligence_Geospatial.py`/`.ipynb`, `ParsesGeospatialEwkt.php`.
- **Output:** File `.geojson` di `05_ANALYSIS/Geospatial/` dan endpoint `/api/geospatial/layers/{layer}`.
- **Kendala:** Hanya 9 dari 22 pos curah hujan yang memiliki titik koordinat resmi di Geoportal; 13 pos lainnya disajikan murni tabular tanpa mengarang koordinat.

### Tahap 10: Dashboard Development
- **Tujuan:** Menyajikan seluruh hasil analitik dan pemetaan ke dalam aplikasi web interaktif bagi Diskominfo Bantul.
- **Input:** Endpoint `/api/dashboard` dan `/api/geospatial/layers/{layer}`.
- **Proses:** Pembangunan SPA Vue 3 modular (6 halaman utama, filter global *cascading*, grafik Chart.js, peta interaktif Leaflet, *dark mode*, serta sinkronisasi otomatis *on-first-open* dan terjadwal).
- **Teknologi:** Laravel 13, Blade, Vue 3, Vite, Leaflet, Chart.js, Tailwind/CSS kustom.
- **File Implementasi:** `Tahap_7_Bantul_Flood_Intelligence_Dashboard.py`, `DashboardController.php`, `resources/js/` (`DashboardApp.vue`, `pages/*.vue`).
- **Output:** Aplikasi web **Bantul Flood Intelligence Dashboard**.
- **Kendala:** Payload mentah `/api/dashboard` berukuran ~2,58 MB (sehingga layer peta dipecah ke endpoint terpisah `/api/geospatial/layers/{layer}` dengan *in-memory cache*), serta folder `public/build` masuk `.gitignore` sehingga memerlukan `npm run build` setelah pembaruan kode frontend.
