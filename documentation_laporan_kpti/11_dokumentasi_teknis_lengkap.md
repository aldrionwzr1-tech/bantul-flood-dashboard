# 11 — Dokumentasi Teknis Lengkap Bantul Flood Intelligence

Dokumen ini merupakan sintesis menyeluruh dari hasil audit **BAGIAN 1 s.d. BAGIAN 4** sebagai fondasi teknis penyusunan Laporan Kerja Praktik Teknologi Informasi (KPTI) Program Studi S1 Informatika, Universitas Ahmad Dahlan.

---

## 1. Latar Belakang & Tujuan Pengembangan
- **Konteks Instansi:** Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul mengelola berbagai portal data sektoral terbuka, antara lain **Satu Data Bantul** dan **Geoportal Bantul**. Data terkait kebencanaan hidrometeorologi (curah hujan, zona risiko banjir, stasiun hujan, dan permukiman rawan banjir) sebelumnya tersebar pada beberapa sumber dan format berbeda.
- **Tujuan Pengembangan:** Membangun platform **Bantul Flood Intelligence** untuk mengintegrasikan data multidomain pada cakupan **75 Kalurahan dan 17 Kapanewon** Kabupaten Bantul ke dalam satu sistem analitik dan pemetaan geospasial interaktif yang andal, transparan, dan terukur.

## 2. Arsitektur & Teknologi Sistem
- **Pola Arsitektur:** *Hybrid Analytical & Web Application* (Pipeline Batch Python 7 Tahap + Aplikasi Web Laravel 13 / Vue 3 SPA + PostgreSQL 16 / PostGIS 3.4 via Docker).
- **Teknologi Terverifikasi:**
  - **Backend:** PHP `^8.3`, Laravel Framework `^13.17`, Tinker `^3.0`.
  - **Frontend:** Blade (`dashboard.blade.php`), Vue `^3.5.43` (Composition API), Vite `^8.0.0`, Tailwind CSS `^4.0.0` (`@tailwindcss/vite`) + `dashboard.css`, Lucide Icons (`@lucide/vue` `^1.49.0`), Leaflet `^1.9.4`, Chart.js `^4.5.1`.
  - **Database & Container:** PostgreSQL 16 + PostGIS 3.4 (`docker-compose.yml`), SQLite (fallback/env lokal).
  - **Pipeline Data:** Python (`pandas`, `numpy`, `geopandas`, `shapely`, `pyproj`, `fiona`, `requests`, `openpyxl`, `xlrd`, `matplotlib`, `folium`, `plotly`, `psycopg2-binary`, `sqlalchemy`).
  - **Pengujian:** PHPUnit `^12.5.12`, Mockery `^1.6`, Laravel Pint `^1.27`, Node.js ESM test scripts (`tests/*.mjs`).

## 3. Sumber Data & Rekayasa Data (Data Engineering)
- **Multi-Sumber Aktual:**
  1. **REST API Satu Data Bantul:** 22 indikator curah hujan 2021–2025 (13 stasiun `10300` + 9 pos BPP `20243`).
  2. **GeoServer WFS Geoportal Bantul:** 4 layer (`geonode:trisk_banjir` [249 poligon], `geonode:poshujan_pt_5k` [9 titik], `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan` [75 poligon], dan `..._kapanewon` [17 poligon]).
  3. **Excel & Snapshot Lokal:** `Dataset/*.xls`, 22 JSON di `01_RAW_DATA/Curah_Hujan_JSON/` & `storage/app/rainfall_api_json/`, serta CSV hasil pipeline di `02_VALIDATED_STANDARDIZED_DATA/` dan `04_INTEGRATED_DATA/`.
- **10 Tahapan Pengolahan Data:** Data Collection → Understanding → Validation → Cleaning (`"tidakada"` → `null`) → Standardization (75 Kalurahan, 17 Kapanewon, CRS `EPSG:4326`) → Integration (`dim_wilayah`, *bridge table*, skema bintang PostGIS) → EDA → Analytics (interpolasi IDW Power 2) → Geospatial Intelligence (`ParsesGeospatialEwkt`) → Dashboard Development.
- **Prinsip Integritas Data:** Anti *double-counting* (agregasi kabupaten hanya memakai 17 Kapanewon), tidak mengarang koordinat fiktif bagi 13 pos hujan non-spasial, dan pelabelan transparan data permukiman 2024 (13/17 Kapanewon).

## 4. Modul, Fitur, Integrasi API, Visualisasi & Geospasial
- **Backend Modules (`app/`):** `DashboardController`, 8 services + 1 trait (`FloodRiskService`, `RainfallDataService`, `RainfallStationService`, `VulnerableSettlementService`, `RainfallInterpolationService`, `DataQualityMonitorService`, `SyncAlertService`, `AppCycleSyncService`, `ParsesGeospatialEwkt`), 5 Artisan commands, `SyncRainfallJob`, dan 9 migrasi tabel bintang (`dim_*`, `fact_*`, `api_sync_logs`).
- **Ketahanan & Otomasi:** *Two-tier resilience* (PostgreSQL/Cache/JSON fallback), *on-first-open sync* dengan *atomic lock* (`bantul_api_sync_lock`), monitoring delta kualitas snapshot, notifikasi Telegram/Webhook anti-flood, serta scheduler mingguan/bulanan (`routes/console.php`).
- **Frontend Modules (`resources/js/`):** 6 halaman utama (`HomeView`, `FloodRiskView`, `RainfallView`, `GeospatialView`, `AnalyticsView`, `DataSourcesView`), filter global *cascading* (`useDashboardFilters`), *singleton chart registry* (`useChartManager`), dan peta Leaflet 4 layer bertingkat *z-index* (`useMapLayers`).

## 5. Pengujian Sistem
- **Frontend Tests (Teramati Saat Audit):** 5 suite `.mjs` (**193 PASS, 0 FAIL**) + `npm run build` (**1.907 modul, 841 ms, 0 error**).
- **Backend PHPUnit:** Baseline terdokumentasi di `docs/TESTING_AND_VERIFICATION.md` (**70/70 lulus**). Pada pengujian aktual sesi audit (`php artisan test --compact`), **118/172 passed**, sedangkan 46 error & 8 fail disebabkan oleh ekstensi `pdo_sqlite` yang belum aktif pada PHP lokal mesin audit.
