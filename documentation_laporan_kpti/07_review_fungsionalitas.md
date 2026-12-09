# 07 — Review Fungsionalitas Aplikasi Bantul Flood Intelligence

Dokumen ini mengulas seluruh halaman, cakupan fitur, interaksi pengguna, mekanisme pengambilan data, dan penanganan error pada aplikasi **Bantul Flood Intelligence**.

> **Catatan Refactoring Navigasi (Terverifikasi di `Sidebar.vue` & `DashboardApp.vue`):**  
> Pada versi awal terdapat 8 menu terpisah, yang kemudian pada versi terkini dikonsolidasikan menjadi **6 menu navigasi utama** dengan mempertahankan *alias* rute tampilan:
> - `overview` → **Beranda** (`HomeView.vue`)
> - `risk` → **Risiko Banjir** (`FloodRiskView.vue`)
> - `rainfall` → **Curah Hujan** (`RainfallView.vue`)
> - `geospatial` (alias: `settlement`, `stations`) → **Peta Geospasial** (`GeospatialView.vue`, mencakup Permukiman Rawan & Stasiun Hujan)
> - `analytics` (alias: `relation`) → **Analisis Data** (`AnalyticsView.vue`, mencakup Relasi & Integrasi Data)
> - `quality` (alias: `about`) → **Sumber Data** (`DataSourcesView.vue`, mencakup Data & Sumber serta Tentang Sistem)

---

## 1. Review Setiap Halaman / Domain Fitur

### 1. Beranda / Overview (`HomeView.vue`, ID: `overview`)
- **Fungsi:** Menyajikan ringkasan eksekutif kondisi kebencanaan hidrometeorologi Kabupaten Bantul sekaligus peta interaktif multi-layer utama.
- **Informasi yang Ditampilkan:** 6 KPI ringkasan (Kalurahan valid 75/75, jumlah record risiko, stasiun pantau 9 titik, total curah hujan, paparan permukiman), grafik ringkasan, dan peta 4 layer.
- **Sumber Data:** Payload `/api/dashboard` (`sources`, `analytics`, `limitations`, `meta`) dan `/api/geospatial/layers/{layer}`.
- **Komponen Visualisasi:** KPI Cards, Chart.js (grafik ringkasan), dan Peta Leaflet utama (`mainMap` dengan `rainfallLayerGroup`, `riskLayerGroup`, `settlementLayerGroup`, `stationLayerGroup`).
- **Interaksi Pengguna:** Filter Tahun Analisis & Wilayah Kapanewon pada Navbar (`Navbar.vue:67-98`), toggle 4 layer peta, klik fitur poligon/titik untuk popup informasi, serta toggle *dark mode*.
- **Cara Kerja:** Saat mounted, mengambil data via `useDashboardData` dan me-render peta setelah container siap, disinkronkan dengan `useMapLayers` dan `useDashboardFilters`.
- **Status Implementasi:** **Selesai & Aktif.**

### 2. Analisis Risiko (`FloodRiskView.vue`, ID: `risk`)
- **Fungsi:** Menganalisis distribusi zona tingkat risiko banjir di Kabupaten Bantul tanpa deduplikasi paksa.
- **Informasi yang Ditampilkan:** 249 zona poligon risiko banjir, distribusi 4 kelas risiko (*Tinggi*, *Sedang*, *Rendah*, dll.), skor risiko per Kapanewon/Kalurahan, serta indikator penyusun risiko (tata air, penggunaan tanah, kerentanan).
- **Sumber Data:** `sources.riskRecords`, `sources.riskIndicators`, `analytics.risk`, `analytics.riskClass` (dari WFS `geonode:trisk_banjir` / `FactRisikoBanjir`).
- **Komponen Visualisasi:** Doughnut chart dengan plugin `centerTextPlugin`, bar chart per Kapanewon, dan tabel rincian risiko.
- **Interaksi Pengguna:** Filter kelas risiko, filter Kapanewon/Kalurahan, pencarian tabel, dan pengurutan kolom.
- **Cara Kerja:** Mengagregasi `riskRecords` secara reaktif di sisi klien berdasarkan filter aktif.
- **Status Implementasi:** **Selesai & Aktif.**

### 3. Curah Hujan (`RainfallView.vue`, ID: `rainfall`)
- **Fungsi:** Memantau tren curah hujan historis bulanan/tahunan (2021–2025) dan performa tiap stasiun/pos hujan.
- **Informasi yang Ditampilkan:** Tren curah hujan tahunan & bulanan, rata-rata per stasiun (22 indikator Satu Data Bantul), dan status ketersediaan data (`tidakada` ditampilkan sebagai *"Tidak tersedia"*).
- **Sumber Data:** `sources.rainfallRecords`, `sources.annual`, `sources.monthly`, `sources.stations` (REST API Satu Data Bantul / `FactCurahHujan`).
- **Komponen Visualisasi:** Line & Bar Chart (`Chart.js`) dengan `spanGaps: false` agar garis grafik terputus jujur saat data kosong, serta tabel observasi stasiun.
- **Interaksi Pengguna:** Pemilihan tahun, stasiun, dan filter wilayah.
- **Cara Kerja:** Menggunakan helper `getValidRainfallValue` dan `computeMeanFromRecords` agar record bernilai `null`/`tidakada` tidak dihitung sebagai `0`.
- **Status Implementasi:** **Selesai & Aktif** (terverifikasi oleh `test_stage1_rainfall_null.mjs`).

### 4 & 5. Permukiman Rawan & Stasiun Hujan (`GeospatialView.vue`, ID: `geospatial`, alias: `settlement`, `stations`)
- **Fungsi:** Menggabungkan pemantauan kawasan permukiman rawan banjir (75 Kalurahan, 17 Kapanewon) dan sebaran 9 titik stasiun hujan resmi Geoportal.
- **Informasi yang Ditampilkan:** Luas kawasan permukiman rawan banjir (2020–2023 + catatan kelengkapan 2024: 13/17 Kapanewon), persentase perubahan tren, tabel sortable per wilayah, dan peta mini sebaran 9 stasiun hujan.
- **Sumber Data:** `sources.settlement`, `sources.settlementQuality`, `sources.kapanewon`, `geospatial.stations` (WFS Geoportal Bantul).
- **Komponen Visualisasi:** Leaflet mini-map (`stationMiniMap`, `mapStationMiniLayer`), grafik tren permukiman (`Chart.js`), dan tabel interaktif dengan pencarian & sorting (`setSettlementTableSort`).
- **Interaksi Pengguna:** Pencarian wilayah (`settlementSearchQuery`), sorting kolom tabel (`asc`/`desc`), dan inspeksi popup koordinat stasiun di peta mini.
- **Cara Kerja:** Menggunakan *grain* 17 Kapanewon untuk ringkasan kabupaten agar bebas *double-counting*, serta menampilkan `"-"` untuk 4 Kapanewon kosong di tahun 2024.
- **Status Implementasi:** **Selesai & Aktif.**

### 6 & 7. Relasi, Integrasi & Analisis Data (`AnalyticsView.vue`, ID: `analytics`, alias: `relation`)
- **Fungsi:** Menampilkan analisis korelasi lintas dataset (curah hujan, risiko banjir, dan permukiman rawan) beserta peta konteks relasi spasial.
- **Informasi yang Ditampilkan:** Matriks insight multi-domain, estimasi curah hujan wilayah hasil interpolasi IDW, serta keterhubungan antar-dataset.
- **Sumber Data:** `sources.insights`, `sources.areaRainfallEstimates`, `sources.dimWilayah`, dan layer GeoJSON.
- **Komponen Visualisasi:** Grafik analitik (`Chart.js`), matriks insight, dan Leaflet `relationMap`.
- **Interaksi Pengguna:** Filter wilayah, kategori analisis, dan eksplorasi layer relasi.
- **Cara Kerja:** Mengombinasikan data tabular terintegrasi dengan geometri batas wilayah menggunakan `normKey()`.
- **Status Implementasi:** **Selesai & Aktif.**

### 8. Data & Sumber serta Tentang Sistem (`DataSourcesView.vue`, ID: `quality`, alias: `about`)
- **Fungsi:** Menyediakan transparansi sumber data, status kesehatan API/fallback, batasan metodologi, dan informasi umum sistem.
- **Informasi yang Ditampilkan:** Daftar sumber utama (`primarySources`), status aktual masing-masing sumber (`sourceStatus`: `API_PRIMARY`, `VALIDATED_API`, atau `FALLBACK`), status validasi Tahap 6 (`stage6Quality`), status siklus sinkronisasi (`meta.sync_cycle`), dan batasan sistem (*bukan prediksi real-time*).
- **Sumber Data:** `meta`, `limitations`, `stage6Quality`, `geospatial.layers`.
- **Komponen Visualisasi:** Kartu status sumber data, tabel metadata 4 layer spasial, dan panel informasi/batasan sistem.
- **Interaksi Pengguna:** Inspeksi metadata layer dan waktu sinkronisasi terakhir (`updated_at_display`).
- **Cara Kerja:** Membaca langsung objek `meta` dan `limitations` dari `/api/dashboard`.
- **Status Implementasi:** **Selesai & Aktif.**

---

## 2. Review Mekanisme Fungsionalitas Lintas Sistem

- **Filter, Pencarian & Dropdown:** `useDashboardFilters.js` menyediakan filter global *cascading* (Kapanewon → Kalurahan otomatis tersaring) dengan pola *subscriber* (`applyGlobalFilters`), sedangkan pencarian dan sorting lokal tersedia pada tabel di halaman terkait (seperti `settlementSearchQuery` di `GeospatialView.vue`).
- **Pengambilan Data & Caching:** `dashboardApi.js` menerapkan 3 kali *retry* dengan *linear backoff* (500ms) untuk `/api/dashboard`, serta *in-memory cache* dan *in-flight promise deduplication* untuk 4 endpoint `/api/geospatial/layers/{layer}`.
- **Penanganan Error:**
  - *UI Level:* `ErrorBoundary.vue` dan `onErrorCaptured` di `DashboardApp.vue` mencegah seluruh aplikasi *crash* jika satu komponen gagal render.
  - *Backend Level:* `DashboardController` menangkap `RuntimeException`/`Throwable` dan mengembalikan HTTP `503`/`404` JSON, sementara service lapisan bawah otomatis beralih ke JSON snapshot lokal (*two-tier resilience*).
