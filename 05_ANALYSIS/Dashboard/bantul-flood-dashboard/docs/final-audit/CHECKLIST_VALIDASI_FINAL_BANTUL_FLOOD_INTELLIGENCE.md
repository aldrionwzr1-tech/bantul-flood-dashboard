# Checklist Validasi Final — Bantul Flood Intelligence Dashboard

**Direktori Proyek:** `D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard`  
**Acuan:** Refactoring Frontend Tahap 0–9  

---

## 1. Validasi Arsitektur & Kode (Terverifikasi Otomatis / Audit Kode)

- [x] `DashboardApp.vue` berfungsi sebagai orchestrator aplikasi (**1.035 baris**, turun dari **9.170 baris** pada `HEAD`).
- [x] Utilitas murni diekstrak ke `resources/js/utils/formatters.js` dan `resources/js/utils/riskCalculators.js`.
- [x] Layanan HTTP & cache diekstrak ke `resources/js/services/dashboardApi.js`.
- [x] Lima singleton composables aktif: `useTheme.js`, `useChartManager.js`, `useDashboardData.js`, `useDashboardFilters.js`, `useMapLayers.js`.
- [x] Layout & navigasi terpisah ke `DashboardLayout.vue`, `Sidebar.vue`, dan `Navbar.vue`.
- [x] Enam halaman utama terpisah ke `resources/js/pages/`:
  - [x] `HomeView.vue` (`overview`)
  - [x] `FloodRiskView.vue` (`risk`)
  - [x] `RainfallView.vue` (`rainfall`)
  - [x] `GeospatialView.vue` (`geospatial`, `settlement`, `stations`)
  - [x] `AnalyticsView.vue` (`analytics`, `relation`)
  - [x] `DataSourcesView.vue` (`quality`, `about`)
- [x] Shared state (`kpiData`, `riskAnalysisStats`, `settlementAnalysisStats`, `stationTopStats`, `yearList`, `stationList`) dihitung satu kali di `DashboardApp.vue`.
- [x] Perbaikan runtime error `selectedRiskClasses is not defined`, `limitations is not defined`, dan error turunan `validKalGeo` telah diterapkan di `DashboardApp.vue`.
- [x] Konsolidasi CSS scoped dari `DashboardApp.vue` ke `AnalyticsView.vue`, `GeospatialView.vue`, dan `HomeView.vue` selesai; `.filter-fallback-pill` tetap di `DashboardApp.vue`.
- [x] `loadDashboard()` hanya dipanggil satu kali di `DashboardApp.vue` (`onMounted`), sehingga mekanisme sinkronisasi *on-first-open* tidak terpicu ulang saat navigasi.
- [x] `git diff --check` bersih tanpa error whitespace atau konflik.

---

## 2. Validasi Build & Suite Pengujian Otomatis (Terverifikasi)

- [x] `npm run build` lulus (`1907 modules transformed`, `872ms`, exit code `0`).
- [x] `node tests/test_composables.mjs`: **12 PASS, 0 FAIL**.
- [x] `node tests/test_frontend_utils.mjs`: **10 PASS, 0 FAIL**.
- [x] `node tests/test_dashboard_api_service.mjs`: **8 PASS, 0 FAIL**.
- [x] `node tests/test_stage_7e3b3_integration.mjs`: **151 PASS, 0 FAIL**.
- [x] `npm test` (`tests/smoke_test.mjs`): **ALL SMOKE TEST SCENARIOS PASSED WITH ZERO REGRESSIONS**.

---

## 3. Checklist Pengujian Manual Browser (Menunggu Eksekusi Pengguna)

> **Catatan:** Pengujian otomasi browser belum dapat dijalankan karena `DevToolsActivePort` Chrome tidak ditemukan. Jalankan `php artisan serve --host=127.0.0.1 --port=8000`, buka `http://127.0.0.1:8000` dengan DevTools Console terbuka, lalu centang item berikut setelah diverifikasi:

### A. Muat Awal & Console
- [ ] Halaman dashboard tampil utuh (tidak kosong/blank).
- [ ] Tidak ada `ReferenceError`, `TypeError` (`validKalGeo`), atau uncaught exception di Console.
- [ ] Data termuat via mekanisme *on-first-open* tanpa pemanggilan `/api/dashboard` berulang saat navigasi.

### B. Enam Menu & Navigasi Bolak-Balik
- [ ] Menu **Beranda** tampil lengkap (PageHero, 3 insight, 6 KPI, Filter Panel, Proporsi Risiko, Top 10, Peta 4 Layer, 3 grafik bawah).
- [ ] Menu **Risiko Banjir** tampil lengkap beserta 3 grafik Chart.js dan tabel risiko.
- [ ] Menu **Curah Hujan** tampil lengkap beserta 3 grafik Chart.js dan tabel stasiun/bulanan.
- [ ] Menu **Peta Geospasial** tampil lengkap beserta `stationMiniMap`, marker 9 stasiun, dan `settlement-combo-chart`.
- [ ] Menu **Analisis Data** tampil lengkap beserta `relationMap`, filter wilayah analisis, kartu fokus perhatian, dan tabel integrasi multi-sektor.
- [ ] Menu **Sumber Data** tampil lengkap untuk sub-tampilan kualitas data (`quality`) dan tentang (`about`).
- [ ] Navigasi bolak-balik (`Beranda → Risiko → Curah Hujan → Peta Geospasial → Analisis Data → Sumber Data → Beranda`) tidak menimbulkan duplikasi peta Leaflet, error `Map container is already initialized`, atau Chart.js canvas reuse error.

### C. Filter Global, Layer Peta & Dark/Light Mode
- [ ] Global Filter Banner (`Kapanewon`, `Kalurahan`, `Tahun`, `Reset Filter`) berfungsi konsisten di seluruh halaman.
- [ ] Filter Kelas Risiko Banjir (`Tinggi`, `Sedang`, `Rendah`) pada Beranda dan Risiko Banjir berfungsi dengan benar.
- [ ] Keempat checkbox layer pada peta utama Beranda menyinkronkan layer Leaflet dan legenda dinamis.
- [ ] Pergantian tema Dark Mode dan Light Mode memperbarui warna kartu, tabel, grafik Chart.js, dan peta di seluruh halaman.
