# 01 — Inventarisasi Proyek Bantul Flood Intelligence

Dokumen ini berisi hasil inventarisasi struktur direktori, file backend, file frontend, konfigurasi, migrasi database, aset, serta library/dependencies yang terverifikasi langsung pada source code proyek **Bantul Flood Intelligence**.

---

## 1. Struktur Folder Tingkat Atas

Lokasi root repositori: `d:\Proyek Magang Diskominfo\Proyek Magang Diskominfo\`

| Direktori / File | Fungsi Utama |
|---|---|
| `01_RAW_DATA/` | Penyimpanan dataset mentah (curah hujan, data spasial/CSV/JSON) sebagai sumber awal & fallback lokal |
| `02_VALIDATED_STANDARDIZED_DATA/` | Output pipeline tahap validasi dan standardisasi wilayah (75 Kalurahan, 17 Kapanewon) |
| `03_ANALYSIS/` | Output antara hasil pemrosesan analitik Python |
| `04_INTEGRATED_DATA/` | Dataset terintegrasi lintas sumber (curah hujan, risiko, permukiman, stasiun) |
| `05_ANALYSIS/Dashboard/bantul-flood-dashboard/` | **Aplikasi Web Utama** (Laravel 13 + Vue 3 SPA + PHPUnit + Vite) |
| `05_ANALYSIS/Dashboard/dashboard.css` | Stylesheet utama dashboard (4.000+ baris, design tokens, dark mode, 10 `@media` breakpoints) |
| `Dataset/` | File sumber Excel awal (`Permukiman Rawan Banjir`, `Sebaran Stasiun`, `Tingkat Risiko Banjir`, `Curah Hujan`) |
| `docker/` & `docker-compose.yml` | Konfigurasi container PostgreSQL 16 + PostGIS 3.4 (`bantul_postgis_db`) dan backend Laravel (`bantul_dashboard_backend`) |
| `docs/` | Dokumentasi teknis (`API_DOCUMENTATION.md`, `DATA_QUALITY_AND_GIS_LIMITATIONS.md`, `FALLBACK_AND_RESILIENCE.md`, `PIPELINE_DOCUMENTATION.md`, `TESTING_AND_VERIFICATION.md`) |
| `Tahap_1` s.d. `Tahap_7` (`.ipynb` & `.py`) | Pipeline riset dan rekayasa data 7 tahap berbasis Python |
| `geoportal_wfs_collector.py`, `wilayah_standardizer.py`, `run_pipeline.py` | Utilitas pengumpulan WFS Geoportal, standardisasi wilayah, dan orkestrasi pipeline Python |
| `generate_postgis_migration.py`, `migrate_to_postgres.py` | Skrip generator migrasi dan pemindahan data ke PostgreSQL/PostGIS |
| `documentation_laporan_kpti/` | Direktori khusus penyimpanan hasil audit penyusunan Laporan KPTI |

---

## 2. Inventarisasi Aplikasi Web (`05_ANALYSIS/Dashboard/bantul-flood-dashboard/`)

### A. Routing & Bootstrap
- `bootstrap/app.php`: Mengonfigurasi routing `web.php`, `api.php` (prefix `/api`), `console.php`, endpoint health check `/up`, middleware default Laravel 13 (tidak ada direktori `app/Http/Middleware` kustom), serta rendering exception JSON otomatis untuk request `/api/*`.
- `routes/web.php`:
  - `GET /` → `DashboardController@index` (name: `dashboard`)
  - `GET /api/dashboard` → `DashboardController@data`
  - `GET /api/geospatial/layers` → `DashboardController@layers`
  - `GET /api/geospatial/layers/{layer}` → `DashboardController@layer`
- `routes/api.php`: Mendefinisikan ulang rute API dengan prefix otomatis `/api` (`/api/dashboard`, `/api/geospatial/layers`, `/api/geospatial/layers/{layer}`).
- `routes/console.php`: Penjadwalan otomatis Laravel Scheduler:
  - `bantul:sync-rainfall --delay=150` setiap Senin `02:00` WIB
  - `bantul:interpolate-rainfall` setiap Senin `02:30` WIB
  - `bantul:sync-rainfall --delay=150 --force` setiap tanggal 1 pukul `01:00` WIB

### B. Controllers, Jobs, Commands & Services (`app/`)
- **Controller:** `app/Http/Controllers/DashboardController.php`
- **Job:** `app/Jobs/SyncRainfallJob.php`
- **Console Commands:**
  - `app/Console/Commands/ImportGeospatialCommand.php`
  - `app/Console/Commands/ImportRainfallCommand.php`
  - `app/Console/Commands/InterpolateRainfallCommand.php`
  - `app/Console/Commands/ResetSyncCycleCommand.php`
  - `app/Console/Commands/SyncSatuDataRainfallCommand.php`
- **Services:**
  - `app/Services/FloodRiskService.php`
  - `app/Services/RainfallDataService.php`
  - `app/Services/RainfallStationService.php`
  - `app/Services/VulnerableSettlementService.php`
  - `app/Services/RainfallInterpolationService.php`
  - `app/Services/DataQualityMonitorService.php`
  - `app/Services/SyncAlertService.php`
  - `app/Services/AppCycleSyncService.php`
  - `app/Services/Concerns/ParsesGeospatialEwkt.php` (Trait)

### C. Models & Database Migrations
- **Models (`app/Models/`):** `ApiSyncLog.php`, `DimKalurahan.php`, `DimKapanewon.php`, `DimStasiun.php`, `FactCurahHujan.php`, `FactCurahHujanInterpolasi.php`, `FactPermukimanRawan.php`, `FactRisikoBanjir.php`, `User.php`.
- **Migrations (`database/migrations/`):**
  - Bawaan Laravel: `0001_01_01_000000_create_users_table.php`, `0001_01_01_000001_create_cache_table.php`, `0001_01_01_000002_create_jobs_table.php`.
  - Skema Star-Schema & PostGIS Bantul:
    - `2026_11_05_000001_create_postgis_extension.php`
    - `2026_11_05_000002_create_dim_kapanewon_table.php`
    - `2026_11_05_000003_create_dim_kalurahan_table.php`
    - `2026_11_05_000004_create_dim_stasiun_table.php`
    - `2026_11_05_000005_create_fact_curah_hujan_table.php`
    - `2026_11_05_000006_create_fact_risiko_banjir_table.php`
    - `2026_11_05_000007_create_fact_permukiman_rawan_table.php`
    - `2026_11_05_000008_create_fact_curah_hujan_interpolasi_table.php`
    - `2026_11_05_000009_create_api_sync_logs_table.php`

### D. Frontend, Blade & Assets (`resources/` & `public/`)
- **Blade View:** `resources/views/dashboard.blade.php` (memuat Google Fonts, `@vite(['resources/css/app.css', 'resources/js/app.js'])`, dan mount point `<div id="dashboard-app">` dengan atribut `data-logo`, `data-wallpaper`, `data-landscape`).
- **Entry & CSS:** `resources/js/app.js`, `resources/css/app.css` (mengimpor `leaflet/dist/leaflet.css` dan `../../../dashboard.css`).
- **Vue Components:**
  - Root & Layout: `DashboardApp.vue`, `layouts/DashboardLayout.vue`, `components/navigation/Navbar.vue`, `components/navigation/Sidebar.vue`, `components/ErrorBoundary.vue`, `components/PageHero.vue`.
  - Pages (6 Views): `pages/HomeView.vue`, `pages/FloodRiskView.vue`, `pages/RainfallView.vue`, `pages/GeospatialView.vue`, `pages/AnalyticsView.vue`, `pages/DataSourcesView.vue`.
- **Composables, Services & Utils:**
  - `composables/`: `useChartManager.js`, `useDashboardData.js`, `useDashboardFilters.js`, `useMapLayers.js`, `useTheme.js`.
  - `services/dashboardApi.js`
  - `utils/`: `formatters.js`, `riskCalculators.js`.
- **Assets (`public/images/`):** `Logo Kabupaten Bantul.png`, `Wallpaper Wisata Bantul.jpg`, `sidebar-landscape.svg`, dan `wallpaper-bantul.jpg` (atau varian wallpaper lokal).
- **Konfigurasi:** `config/bantul.php`, `vite.config.js`, `phpunit.xml`, `.env.example`, `docker-compose.yml`.

---

## 3. Library dan Dependencies Terverifikasi

- **PHP (`composer.json`):** `php: ^8.3`, `laravel/framework: ^13.17`, `laravel/tinker: ^3.0`, dev: `phpunit/phpunit: ^12.5.12`, `mockery/mockery: ^1.6`, `laravel/pint: ^1.27`, `nunomaduro/collision: ^8.6`, `fakerphp/faker: ^1.23`, `laravel/pail: ^1.2.5`, `laravel/pao: ^1.0.6`.
- **JavaScript (`package.json`):** `vue: ^3.5.43`, `leaflet: ^1.9.4`, `chart.js: ^4.5.1`, `@lucide/vue: ^1.49.0`, dev: `vite: ^8.0.0`, `@vitejs/plugin-vue: ^6.0.9`, `laravel-vite-plugin: ^3.1`, `tailwindcss: ^4.0.0`, `@tailwindcss/vite: ^4.0.0`, `concurrently: ^10.0.3`.
- **Python (`requirements.txt`):** `pandas>=2.2`, `numpy>=1.26`, `requests>=2.31`, `openpyxl>=3.1`, `xlrd>=2.0`, `geopandas>=1.0`, `shapely>=2.0`, `pyproj>=3.6`, `fiona>=1.9`, `matplotlib>=3.8`, `folium>=0.16`, `plotly>=5.20`, `ipython>=8.20`, `nbformat>=5.10`, `psycopg2-binary>=2.9.9`, `sqlalchemy>=2.0`.
