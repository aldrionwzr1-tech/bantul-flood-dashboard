# BAB III — METODOLOGI

## 3.1 Alat dan Bahan

Pelaksanaan magang dan pengembangan sistem **Bantul Flood Intelligence** menggunakan perangkat keras, perangkat lunak, serta bahan data yang terverifikasi sebagai berikut:

### 3.1.1 Perangkat Lunak (Alat Pengembangan)
1. **Lingkungan Backend & Runtime Web:** PHP `^8.3`, Laravel Framework `^13.17`, Composer, serta Laravel Tinker `^3.0`.
2. **Lingkungan Frontend & Build Tool:** Node.js, npm, Vue `^3.5.43`, Vite `^8.0.0`, Tailwind CSS `^4.0.0` (`@tailwindcss/vite`), `@lucide/vue` `^1.49.0`, Leaflet `^1.9.4`, dan Chart.js `^4.5.1`.
3. **Basis Data & Kontainerisasi:** Docker dan Docker Compose dengan image `postgis/postgis:16-3.4` (PostgreSQL 16 + PostGIS 3.4), serta SQLite untuk lingkungan pengujian lokal.
4. **Lingkungan Pipeline Data (Python):** Python dengan pustaka `pandas>=2.2`, `numpy>=1.26`, `geopandas>=1.0`, `shapely>=2.0`, `pyproj>=3.6`, `fiona>=1.9`, `requests>=2.31`, `openpyxl>=3.1`, `xlrd>=2.0`, `matplotlib>=3.8`, `folium>=0.16`, `plotly>=5.20`, `psycopg2-binary>=2.9.9`, dan `sqlalchemy>=2.0`.
5. **Pengujian & Manajemen Kode:** PHPUnit `^12.5.12`, Mockery `^1.6`, Laravel Pint `^1.27`, Node.js ESM test scripts, dan Git/GitHub.

### 3.1.2 Bahan (Sumber Data Sistem)
1. **REST API Satu Data Bantul (`https://data.bantulkab.go.id/api/indikator`):** 22 indikator curah hujan bulanan/tahunan periode 2021–2025 (13 stasiun pemantau kode instansi `10300` dan 9 pos hujan BPP kode instansi `20243`).
2. **GeoServer WFS Geoportal Bantul (`https://geoportal.bantulkab.go.id/geoserver/`):**
   - `geonode:trisk_banjir` (249 zona poligon tingkat risiko banjir).
   - `geonode:poshujan_pt_5k` (9 titik koordinat stasiun/pos hujan).
   - `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan` (luas permukiman rawan banjir pada 75 Kalurahan).
   - `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon` (luas permukiman rawan banjir pada 17 Kapanewon).
3. **Berkas Dataset & Snapshot Lokal:** Berkas Excel historis pada folder `Dataset/`, 22 berkas JSON pada `01_RAW_DATA/Curah_Hujan_JSON/`, serta berkas CSV hasil validasi dan integrasi pada `02_VALIDATED_STANDARDIZED_DATA/` dan `04_INTEGRATED_DATA/`.

---

## 3.2 Metode Pengembangan

Berdasarkan artefak aktual dalam repositori (`docs/PIPELINE_DOCUMENTATION.md`, `Tahap_1` s.d. `Tahap_7`, dan riwayat commit Git), pengembangan sistem tidak menggunakan klaim metode formal secara sepihak, melainkan menerapkan **alur kerja rekayasa data 7 tahap (*7-Stage Data Engineering & Analytics Pipeline*) yang dipadukan dengan pengembangan aplikasi web secara iteratif**.

Setiap tahap menghasilkan keluaran terukur (*quality gate*) sebelum masuk ke tahap berikutnya:
- Tahap 1–6 berfokus pada penyiapan, pembersihan, integrasi, analisis eksploratif, dan validasi geospasial data menggunakan Python.
- Tahap 7 berfokus pada pembangunan aplikasi web produksi (Laravel 13 + Vue 3 SPA + PostgreSQL/PostGIS) yang mengalami penyempurnaan bertahap (*baseline* dashboard, redesain antarmuka eksekutif, optimasi performa *loading*, integrasi basis data PostGIS dan sinkronisasi otomatis, hingga modularisasi komponen frontend).

---

## 3.3 Tahapan Pelaksanaan

Alur pelaksanaan teknis yang dijalankan pada proyek ini mencakup langkah-langkah berikut:

1. **Tahap Pengumpulan dan Pemahaman Data (*Data Collection & Understanding*):**  
   Mengambil data mentah dari REST API Satu Data Bantul, GeoServer WFS Geoportal (`geoportal_wfs_collector.py`), dan berkas Excel awal (`Tahap_1`). Pada tahap ini dilakukan pemetaan struktur kolom, rentang waktu, serta identifikasi ketidakterisian data permukiman tahun 2024 (13 dari 17 Kapanewon).
2. **Tahap Validasi, Pembersihan, dan Standardisasi (*Data Validation, Cleaning & Standardization*):**  
   Menormalisasi penulisan 75 nama Kalurahan dan 17 Kapanewon menggunakan `wilayah_standardizer.py` (`Tahap_2`), mengonversi format angka Indonesia ke numerik, serta mengubah nilai berstatus `"tidakada"`/`"n/a"` menjadi `null` agar tidak mendistorsi perhitungan statistik.
3. **Tahap Integrasi Data (*Data Integration*):**  
   Membentuk tabel dimensi wilayah (`dim_wilayah.csv`) dan dimensi stasiun (`dim_station.csv`), menyusun *bridge table* antara risiko banjir dan kalurahan (`Tahap_3`), serta menyiapkan skema bintang pada PostgreSQL/PostGIS melalui 9 file migrasi (`2026_11_05_000001` s.d. `000009`).
4. **Tahap Analisis Eksploratif dan Geospasial (*EDA, Analytics & Geospatial Intelligence*):**  
   Melakukan analisis statistik deskriptif dan korelasi (`Tahap_4`, `Tahap_5`), memvalidasi topologi 75/75 Kalurahan dan 249 zona poligon risiko pada CRS `EPSG:4326` (`Tahap_6`), serta mengimplementasikan interpolasi curah hujan *IDW Power 2* pada `RainfallInterpolationService`.
5. **Tahap Pengembangan Backend dan Ketahanan Data (Laravel 13):**  
   Membangun `DashboardController` dan layanan domain (`FloodRiskService`, `RainfallDataService`, `RainfallStationService`, `VulnerableSettlementService`), mekanisme *two-tier resilience* (database/cache/snapshot JSON), *on-first-open sync* dengan *atomic lock* (`AppCycleSyncService` & `SyncRainfallJob`), pemantau kualitas (`DataQualityMonitorService`), notifikasi (`SyncAlertService`), dan penjadwalan mingguan/bulanan (`routes/console.php`).
6. **Tahap Pengembangan Frontend dan Modularisasi (Vue 3 SPA):**  
   Mengintegrasikan Blade (`dashboard.blade.php`) dengan Vue 3 + Vite, membangun 6 halaman (`HomeView`, `FloodRiskView`, `RainfallView`, `GeospatialView`, `AnalyticsView`, `DataSourcesView`), filter global *cascading* (`useDashboardFilters`), manajemen grafik Chart.js (`useChartManager`), serta peta Leaflet 4 layer bertingkat *z-index* (`useMapLayers`).

---

## 3.4 Pengujian Sistem

Pengujian dilakukan untuk memverifikasi keandalan logika backend, integritas data, dan reaktivitas antarmuka frontend tanpa mengubah data produksi:

1. **Pengujian Unit dan Fitur Backend (`php artisan test`):**  
   Mencakup pengujian *service* risiko banjir, permukiman (anti *double-counting*), stasiun hujan (`EPSG:4326`), sinkronisasi dan validasi *threshold* curah hujan, *parsing* geometri EWKT PostGIS (`ParsesGeospatialEwktTest`), *concurrency/atomic lock* (`ConcurrencyAndAtomicLockTest`), dan integrasi endpoint `/api/dashboard` serta `/api/geospatial/layers/{layer}`.
2. **Pengujian Build Produksi Frontend (`npm run build`):**  
   Memverifikasi kompilasi seluruh modul Vue, Leaflet, Chart.js, dan CSS melalui Vite v8.3.1 beserta pemisahan *chunk* (`vendor-vue`, `vendor-leaflet`, `vendor-chart`, `app`).
3. **Pengujian Unit & Integrasi Frontend (`tests/*.mjs`):**  
   Menjalankan skrip uji Node.js ESM untuk memverifikasi utilitas format dan klasifikasi risiko (`test_frontend_utils.mjs`), reaktivitas *composables* (`test_composables.mjs`), layanan HTTP API (`test_dashboard_api_service.mjs`), integritas nilai kosong curah hujan (`test_stage1_rainfall_null.mjs`), dan integrasi 4 layer peta Leaflet (`test_stage_7e3b3_integration.mjs`).
