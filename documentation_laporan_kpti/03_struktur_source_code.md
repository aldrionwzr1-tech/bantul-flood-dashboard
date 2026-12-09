# 03 — Audit Detail Source Code (Backend, Database, dan Frontend)

Dokumen ini merinci temuan audit teknis per file pada aplikasi **Bantul Flood Intelligence** (`05_ANALYSIS/Dashboard/bantul-flood-dashboard/`).

---

## 1. Audit Backend (Laravel 13)

### A. Routing & Exception Handling
- **`bootstrap/app.php`:**
  - Mendaftarkan `routes/web.php`, `routes/api.php`, `routes/console.php`, serta endpoint health `/up`.
  - Menggunakan middleware standar Laravel 13 (tanpa middleware kustom tambahan).
  - Menetapkan `$exceptions->shouldRenderJsonWhen()` untuk rute `api/*` atau request `expectsJson()`.
- **`routes/web.php` & `routes/api.php`:**
  - `GET /` → `DashboardController::index()`
  - `GET /api/dashboard` → `DashboardController::data()`
  - `GET /api/geospatial/layers` → `DashboardController::layers()`
  - `GET /api/geospatial/layers/{layer}` → `DashboardController::layer()`

### B. Controller (`app/Http/Controllers/DashboardController.php`)
- Menggunakan *Constructor Dependency Injection* untuk 5 service utama (`FloodRiskService`, `VulnerableSettlementService`, `RainfallStationService`, `RainfallDataService`, `AppCycleSyncService`) dengan fallback `app(...)`.
- **`data()` (baris 35–191):**
  - Memicu `$this->cycleSyncService->checkAndTriggerOnFirstOpen()` secara non-blocking.
  - Menggabungkan data permukiman rawan, dimensi wilayah (`dimWilayah`), record risiko terfilter kalurahan valid, analitik curah hujan, GeoJSON stasiun/kalurahan/kapanewon, serta metadata status sumber (`is_fallback`, `sourceStatus`, `sync_cycle`).
  - Melakukan sanitasi data melalui `sanitizeRiskRecords()` (menghapus atribut `wilayah_kalurahan` dan `namobj_kalurahan` yang redundan) dan `sanitizeRainfallRecords()` (mengonversi nilai `tidakada` atau kosong menjadi `null` dengan status `NILAI_KOSONG_ATAU_TIDAK_TERSEDIA`).
  - Penanganan error: menangkap `RuntimeException` dan mengembalikan HTTP `503`.
- **`layer(string $layer)` (baris 200–255):**
  - Melayani 4 layer (`risk`, `settlement`, `stations`, `rainfall`), menangkap `Throwable` dengan HTTP `503`, atau mengembalikan HTTP `404` untuk layer tidak dikenal.

### C. Business Logic, Integrasi API, Validasi & Error Handling (`app/Services/`)
1. **`RainfallDataService.php`:**
   - Mengelola pengambilan data curah hujan dari database (`FactCurahHujan`), cache (`satu_data_rainfall_records`), maupun fallback JSON (`storage/app/rainfall_api_json` dan `01_RAW_DATA/Curah_Hujan_JSON`).
   - Melakukan agregasi tahunan (`getAnnualSummary`), bulanan (`getMonthlySummary`), per stasiun (`getStationSummary`), estimasi wilayah (`getAreaRainfallEstimates`), matriks insight (`getInsightsMatrix`), dan penyediaan GeoJSON layer curah hujan.
2. **`FloodRiskService.php`:**
   - Menggunakan trait `ParsesGeospatialEwkt` untuk mengonversi geometri EWKT PostGIS menjadi koordinat GeoJSON.
   - Mengambil data risiko banjir (`geonode:trisk_banjir`) dari database (`FactRisikoBanjir`) atau WFS Geoportal Bantul (`srsName=EPSG:4326`) dengan cache & fallback lokal.
3. **`VulnerableSettlementService.php`:**
   - Mengelola data luas permukiman rawan banjir tingkat Kalurahan dan Kapanewon (`YEARS = 2016..2024`, `ACTIVE_TREND_YEARS = 2020..2023`), menghitung kelengkapan data (`getSettlementCompleteness`), serta menyediakan GeoJSON layer.
4. **`RainfallStationService.php`:**
   - Mengelola data spasial 9 stasiun/pos hujan (`geonode:poshujan_pt_5k`) dalam format tabular dan GeoJSON.
5. **`RainfallInterpolationService.php`:**
   - Mengimplementasikan algoritma interpolasi spasial **IDW (Inverse Distance Weighting) Power 2** (`generateInterpolation()`) menggunakan koordinat stasiun hujan `EPSG:4326` dan data curah hujan tahun referensi, lalu menyimpan hasilnya ke `FactCurahHujanInterpolasi`.
6. **`AppCycleSyncService.php` & `app/Jobs/SyncRainfallJob.php`:**
   - Mengelola status siklus sinkronisasi (`IDLE`, `PENDING`, `RUNNING`, `SUCCESS`, `FAILED`) pada `storage/app/sync_cycle_state.json` dan Cache.
   - Mencegah *race condition* dengan *atomic cache lock* (`bantul_api_sync_lock`, TTL 180 detik) dan memiliki mekanisme *self-healing stale lock recovery* serta *cooldown* kegagalan (300 detik).
7. **`DataQualityMonitorService.php`:**
   - Membandingkan payload API baru terhadap snapshot lama (`compareSnapshots()`) untuk mengecek delta jumlah record, perubahan tahun, proporsi *missing values*, dan perubahan skema atribut.
8. **`SyncAlertService.php`:**
   - Mengirimkan peringatan kegagalan (`sendFailureAlert`) maupun pemulihan (`sendRecoveryAlert`) ke Telegram Bot / Slack Webhook, dilengkapi *anti-flood throttling* (`alert_last_sent.json`, default 15 menit).

### D. Database Migrations & Models
- Skema relasional & spasial PostGIS (`database/migrations/2026_11_05_*`):
  - Ekstensi `postgis` (`000001`)
  - Tabel dimensi: `dim_kapanewon` (`000002`), `dim_kalurahan` (`000003`), `dim_stasiun` (`000004`)
  - Tabel fakta & log: `fact_curah_hujan` (`000005`), `fact_risiko_banjir` (`000006`), `fact_permukiman_rawan` (`000007`), `fact_curah_hujan_interpolasi` (`000008`), `api_sync_logs` (`000009`)
- Setiap tabel memiliki model Eloquent di `app/Models/`.

---

## 2. Audit Frontend (Blade, Vue 3, Vite, CSS, Chart.js, Leaflet)

### A. Blade & Bootstrapping
- **`resources/views/dashboard.blade.php`:** Bertindak sebagai *entry shell* HTML5 berbahasa Indonesia (`<html lang="id">`), memuat font Google (`Inter`, `Plus Jakarta Sans`, `Poppins`, `Sora`), direktif `@vite(['resources/css/app.css', 'resources/js/app.js'])`, dan elemen `#dashboard-app`.
- **`resources/js/app.js`:** Menginisialisasi `createApp(DashboardApp).mount('#dashboard-app')`.

### B. Arsitektur Komponen Vue 3 (`resources/js/`)
- **Orkestrator & Layout:**
  - `components/DashboardApp.vue`: Menghubungkan state dari composables (`useTheme`, `useDashboardData`, `useDashboardFilters`), mendefinisikan 6 modul menu navigasi, dan me-render view aktif di dalam `DashboardLayout.vue`.
  - `layouts/DashboardLayout.vue`, `components/navigation/Navbar.vue`, `components/navigation/Sidebar.vue` (memuat logo Kabupaten Bantul, wallpaper Wisata Bantul, dan 6 menu navigasi responsif).
  - `components/ErrorBoundary.vue` dan `components/PageHero.vue` untuk penanganan error komponen UI dan header tiap halaman.
- **6 Halaman Modul (`resources/js/pages/`):**
  1. `HomeView.vue` — Ringkasan KPI eksekutif, ikhtisar risiko & curah hujan, serta ringkasan status.
  2. `FloodRiskView.vue` — Analisis tingkat risiko banjir per Kapanewon dan Kalurahan.
  3. `RainfallView.vue` — Analisis curah hujan historis (2021–2025), bulanan, tahunan, dan per stasiun.
  4. `GeospatialView.vue` — Peta interaktif Leaflet dengan 4 layer (`rainfall`, `risk`, `settlement`, `stations`), kontrol layer, dan modal metadata.
  5. `AnalyticsView.vue` — Analisis hubungan lintas dataset (curah hujan, risiko banjir, permukiman rawan).
  6. `DataSourcesView.vue` — Transparansi sumber data, status API/fallback, kualitas data Tahap 6, dan status siklus sinkronisasi.

### C. Composables, Visualisasi & Peta
- **`composables/useChartManager.js`:** Mengimpor `chart.js/auto`, mengelola *singleton registry* `Map` untuk instance chart (`replaceChart`, `destroyChart`, `clearAllCharts`) agar tidak terjadi kebocoran memori atau error canvas terpakai ulang, serta menyertakan plugin kustom `centerTextPlugin` untuk grafik *doughnut* yang adaptif terhadap *dark mode*.
- **`composables/useMapLayers.js`:** Mengelola visibilitas 4 layer geospasial (`rainfall`, `risk`, `settlement`, `stations`) yang tersinkronisasi dengan `selectedAnalysisType` dari filter global.
- **`composables/useDashboardFilters.js`:** Mengelola filter global *cascading* (Tahun, Kapanewon → Kalurahan, Kelas Risiko Tinggi/Sedang/Rendah, Grain, Tipe Analisis, Stasiun) dengan pola *subscriber* (`onFilterChange`, `applyGlobalFilters`).
- **`composables/useDashboardData.js` & `services/dashboardApi.js`:** Mengelola pemuatan data `/api/dashboard` (retry + backoff) dan `/api/geospatial/layers/*` (in-memory cache + promise deduplication).
- **`composables/useTheme.js`:** Mengelola preferensi tema terang/gelap (*dark mode*).

### D. CSS, Tailwind & Responsive Layout
- **`vite.config.js`:** Mengaktifkan plugin `@tailwindcss/vite`, `@vitejs/plugin-vue`, dan `laravel-vite-plugin`, serta *code splitting* `manualChunks` untuk `vendor-leaflet`, `vendor-chart`, dan `vendor-vue`.
- **`resources/css/app.css` & `05_ANALYSIS/Dashboard/dashboard.css`:** Meskipun plugin Tailwind v4 terpasang di Vite, styling utama dashboard menggunakan `dashboard.css` yang diimpor dari `app.css` bersama `leaflet/dist/leaflet.css`. `dashboard.css` memuat 10 aturan `@media` responsif (`max-width: 1280px`, `1200px`, `1024px`, `960px`, `768px`, `640px`, `max-height: 820px/680px`, serta `prefers-reduced-motion: reduce`) untuk memastikan tampilan adaptif di desktop, tablet, dan mobile.
