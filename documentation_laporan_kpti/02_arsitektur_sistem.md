# 02 — Arsitektur Sistem Bantul Flood Intelligence

Dokumen ini menjelaskan arsitektur aplikasi, hubungan frontend dan backend, aliran request–response, aliran data dari sumber eksternal ke database hingga dashboard, berdasarkan implementasi aktual pada source code.

---

## 1. Gambaran Umum Arsitektur

**Bantul Flood Intelligence** menggunakan arsitektur **Hybrid Analytical & Web Application** yang memisahkan:
1. **Offline/Batch Data Engineering Pipeline (Python):** Mengolah data mentah dari GeoServer WFS dan Satu Data Bantul melalui 7 tahap terstruktur hingga siap diimpor ke database maupun digunakan sebagai fallback snapshot.
2. **Runtime Web Application (Laravel 13 + Vue 3 SPA):**
   - **Backend (Laravel 13)** berperan sebagai *API Gateway*, *Service Layer* analitik, pengelola *two-tier resilience* (PostgreSQL/PostGIS + Cache + JSON Snapshot), dan orkestrator sinkronisasi asinkron (*Queue Job* & *Scheduler*).
   - **Frontend (Vue 3 SPA)** dirender melalui satu halaman Blade (`resources/views/dashboard.blade.php`) dan berkomunikasi dengan backend secara asinkron via `fetch()` (`resources/js/services/dashboardApi.js`).
3. **Database Spasial (PostgreSQL 16 + PostGIS 3.4):** Dijalankan melalui Docker (`docker-compose.yml` service `database`) dengan skema bintang (*star schema*) untuk menyimpan data dimensi wilayah/stasiun serta tabel fakta curah hujan, interpolasi, risiko banjir, permukiman rawan, dan log sinkronisasi API.

---

## 2. Diagram Arsitektur Sistem

```mermaid
flowchart TB
    subgraph EXT["Sumber Data Eksternal (Diskominfo & Geoportal Bantul)"]
        WFS["GeoServer WFS Geoportal Bantul\n(trisk_banjir, poshujan_pt_5k,\npermukiman rawan kalurahan/kapanewon)"]
        SATUDATA["REST API Satu Data Bantul\n(data.bantulkab.go.id/api/indikator\n22 indikator curah hujan 2021-2025)"]
    end

    subgraph PY["Pipeline Data Python (Tahap 1-6)"]
        COLLECT["geoportal_wfs_collector.py\n& Tahap_1 Collection"]
        VALID["wilayah_standardizer.py\n& Tahap_2 Validation"]
        INTEG["Tahap_3-6 Integration, EDA,\nGeospatial & migrate_to_postgres.py"]
        COLLECT --> VALID --> INTEG
    end

    subgraph DB_CACHE["Layer Penyimpanan & Ketahanan"]
        PG[("PostgreSQL 16 + PostGIS 3.4\n(dim_kapanewon, dim_kalurahan, dim_stasiun,\nfact_*, api_sync_logs, jobs)")]
        SNAP[("Fallback Local Snapshot\n(storage/app/rainfall_api_json\n& 01_RAW_DATA / 04_INTEGRATED_DATA)")]
        CACHE[("Laravel Cache & Atomic Lock\n(bantul_api_sync_lock,\nsync_cycle_state.json)")]
    end

    subgraph BE["Backend Laravel 13 (bantul-flood-dashboard)"]
        ROUTES["routes/web.php & routes/api.php\n(/, /api/dashboard, /api/geospatial/layers/*)"]
        CTRL["DashboardController"]
        SYNC["AppCycleSyncService +\nSyncRainfallJob + Scheduler (console.php)"]
        SERVICES["Services Layer:\nFloodRiskService, RainfallDataService,\nRainfallStationService, VulnerableSettlementService,\nRainfallInterpolationService (IDW),\nDataQualityMonitorService, SyncAlertService"]
        ROUTES --> CTRL
        CTRL --> SYNC
        CTRL --> SERVICES
        SYNC --> SERVICES
    end

    subgraph FE["Frontend Vue 3 SPA (Vite + Leaflet + Chart.js)"]
        BLADE["dashboard.blade.php\n(@vite app.css & app.js)"]
        API_CLIENT["services/dashboardApi.js\n(Retry + Backoff + In-Memory Layer Cache)"]
        STATE["Composables:\nuseDashboardData, useDashboardFilters,\nuseMapLayers, useChartManager, useTheme"]
        VIEWS["6 Halaman Dashboard:\nHomeView, FloodRiskView, RainfallView,\nGeospatialView, AnalyticsView, DataSourcesView"]
        BLADE --> API_CLIENT --> STATE --> VIEWS
    end

    WFS -->|HTTP GET GeoJSON EPSG:4326| COLLECT
    WFS -->|Live WFS Fetch| SERVICES
    SATUDATA -->|HTTP GET JSON| SERVICES
    INTEG -->|SQL / Migrasi| PG
    INTEG -->|CSV / JSON| SNAP
    SERVICES <--> PG
    SERVICES <--> CACHE
    SERVICES -->|Fallback jika API/DB gagal| SNAP
    CTRL -->|JSON & GeoJSON| API_CLIENT
    SYNC -->|Alert Telegram/Webhook| EXT_ALERT["Telegram / Slack Webhook\n(SyncAlertService)"]
```

---

## 3. Hubungan Frontend dan Backend & Aliran Request–Response

1. **Inisialisasi Halaman (`GET /`):**
   - Browser meminta `/`, ditangani oleh `DashboardController::index()` (`routes/web.php:6`), yang mengembalikan view Blade `resources/views/dashboard.blade.php`.
   - Blade memuat bundel Vite (`resources/css/app.css` dan `resources/js/app.js`) dan menyuntikkan path aset gambar melalui atribut `data-logo`, `data-wallpaper`, dan `data-landscape` pada `<div id="dashboard-app">`.
   - `app.js` me-mount `DashboardApp.vue` ke `#dashboard-app`.

2. **Pengambilan Payload Analitik (`GET /api/dashboard`):**
   - Saat komponen ter-mount, `useDashboardData.js` memanggil `fetchDashboardData()` di `resources/js/services/dashboardApi.js` (dilengkapi mekanisme *retry* hingga 3 kali dengan *linear backoff* 500ms).
   - Di backend, `DashboardController::data()` menjalankan:
     - `AppCycleSyncService::checkAndTriggerOnFirstOpen()` untuk memeriksa status siklus sinkronisasi (`sync_cycle_state.json`) dan memicu `SyncRainfallJob` secara non-blocking menggunakan *atomic lock* (`bantul_api_sync_lock`, TTL 180 detik) jika diperlukan.
     - Mengumpulkan seluruh data dari `VulnerableSettlementService`, `FloodRiskService`, `RainfallDataService`, dan `RainfallStationService`.
     - Menyusun response JSON terstruktur berisi `sources`, `analytics`, `geospatial`, `stage6Quality`, `limitations`, dan `meta` (termasuk `sync_cycle` dan `sourceStatus`) dengan header `Cache-Control: no-store`.
     - Jika terjadi `RuntimeException`, controller mengembalikan HTTP `503`.

3. **Pengambilan Layer Peta Spasial (`GET /api/geospatial/layers/{layer}`):**
   - Komponen peta (`GeospatialView.vue`, `HomeView.vue`) memanggil `fetchGeospatialLayer(layerKey)` di `dashboardApi.js` untuk layer `rainfall`, `risk`, `settlement`, atau `stations`.
   - `dashboardApi.js` menerapkan *in-memory cache* (`layerGeoJsonCache`) dan *in-flight promise deduplication* (`inFlightLayerPromises`) agar tidak terjadi request duplikat.
   - `DashboardController::layer(string $layer)` mengembalikan string `application/geo+json` dengan header `Cache-Control: public, max-age=3600` (atau HTTP `404` jika nama layer tidak valid, HTTP `503` jika gagal dimuat).

---

## 4. Aliran Data, Integrasi API, dan Ketahanan Sistem

1. **Integrasi Satu Data Bantul (`RainfallDataService` & `SyncSatuDataRainfallCommand`):**
   - Mengambil 22 indikator curah hujan (13 Stasiun Pemantau `instansi_code: 10300` dan 9 Pos Hujan BPP `instansi_code: 20243`) dari `config/bantul.php`.
   - Setiap hasil sinkronisasi dibandingkan dengan snapshot sebelumnya melalui `DataQualityMonitorService::compareSnapshots()` untuk mendeteksi lonjakan/penurunan jumlah record, perubahan cakupan tahun, *missing values* (`tidakada`, `n/a`, `null`), dan anomali struktur.
   - Hasil sinkronisasi dicatat ke tabel `api_sync_logs` (`ApiSyncLog`). Jika terjadi kegagalan atau pemulihan, `SyncAlertService` mengirim notifikasi ke Telegram/Webhook dengan perlindungan anti-flood (*throttling* default 15 menit).

2. **Interpolasi Spasial IDW (`RainfallInterpolationService` & `InterpolateRainfallCommand`):**
   - Menggunakan data curah hujan stasiun yang valid dan koordinat stasiun (`EPSG:4326`) untuk menghitung estimasi curah hujan di 75 Kalurahan dan 17 Kapanewon menggunakan metode *Inverse Distance Weighting* (IDW Power 2), lalu menyimpannya ke tabel `fact_curah_hujan_interpolasi`.

3. **Penjadwalan Otomatis (`routes/console.php`):**
   - Sinkronisasi mingguan rutin (Senin 02:00 WIB), rekalkulasi interpolasi IDW (Senin 02:30 WIB), dan pengarsipan snapshot bulanan (tanggal 1 pukul 01:00 WIB).
