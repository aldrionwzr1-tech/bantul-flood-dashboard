# 09 — Dokumentasi Pengujian Sistem Bantul Flood Intelligence

Dokumen ini memisahkan secara tegas antara **pengujian historis yang sudah terdokumentasi sebelum fase audit** dan **pengujian aktual yang dijalankan langsung selama sesi audit ini** (tanpa mengubah source code maupun database).

---

## 1. Perbandingan Pengujian Terdokumentasi vs Pengujian Aktual Saat Audit

### A. Pengujian yang Sudah Pernah Dilakukan (Sumber: `docs/TESTING_AND_VERIFICATION.md`)
- **Backend & Service Test Suite (`php artisan test`):** 70 pengujian (44 Unit + 26 Feature, 1.759 asersi) tercatat **100% LULUS** sebelum penambahan modul migrasi PostgreSQL/PostGIS terbaru.
- **Frontend Production Build (`npm run build`):** Vite v8.3.1 (1.887 modul) tercatat **100% LULUS** dalam 894 ms.
- **Frontend Reactive Smoke Test (`node tests/smoke_test.mjs`):** 8 halaman (8 skenario) tercatat **100% LULUS**.

### B. Pengujian Aktual yang Baru Dijalankan pada Sesi Audit (Teramati Langsung)
1. **Frontend Production Build (`npm run build`):**
   - **Hasil Aktual:** Vite v8.3.1 berhasil meng-compile **1.907 modul** menjadi bundel produksi (`public/build/manifest.json` + chunk `vendor-vue`, `vendor-leaflet`, `vendor-chart`, `app`) dalam **841 ms** dengan exit code `0`.
2. **Frontend Unit & Integration Tests (Node.js ESM, 5 Suite):**
   - `node tests/test_frontend_utils.mjs` → **10 PASS, 0 FAIL**
   - `node tests/test_composables.mjs` → **12 PASS, 0 FAIL**
   - `node tests/test_dashboard_api_service.mjs` → **8 PASS, 0 FAIL**
   - `node tests/test_stage1_rainfall_null.mjs` → **12 PASS, 0 FAIL**
   - `node tests/test_stage_7e3b3_integration.mjs` → **151 PASS, 0 FAIL**
   - **Total Frontend Tests Baru Dijalankan:** **193 PASS, 0 FAIL (100% LULUS)**.
3. **Backend PHPUnit Suite (`php artisan test --compact`):**
   - **Hasil Aktual:** Dari **172 test** (2.005 asersi, durasi ~208 detik): **118 PASSED**, **8 FAILED**, **46 ERRORS** (`risky: 20`).
   - **Penyebab Kegagalan Teridentifikasi:** Lingkungan PHP lokal pada mesin audit ini belum mengaktifkan ekstensi driver `pdo_sqlite` (`could not find driver (Connection: sqlite, Database: database/database.sqlite)`), sehingga seluruh test fitur terbaru yang berinteraksi dengan database (`OnFirstOpenSyncTest`, `ApiSyncDatabaseIntegrationTest`, `DatabaseDrivenServicesTest`, dll.) mengalami error koneksi SQLite, serta 8 test sinkronisasi curah hujan gagal karena ketergantungan kondisi database/HTTP terkait.

---

## 2. Tabel Ringkasan Skenario & Hasil Pengujian

| Fitur / Modul | Skenario Pengujian | Hasil yang Diharapkan | Hasil Aktual | Status | Bukti |
|---|---|---|---|---|---|
| **Build Aset Frontend** | Kompilasi aset Vue 3, Leaflet, Chart.js, CSS dengan `npm run build` | Seluruh modul ter-compile ke `public/build/` tanpa error | 1.907 modul berhasil di-build dalam 841 ms | **PASS** | Output terminal `npm run build` |
| **Utilitas Format & Risiko** | Uji `normKey`, `formatNumber`, `formatDate`, `getRiskCategory`, `getRiskScore` | Output sesuai standar lokal Indonesia & kategori risiko baku | 10 skenario lulus (0 gagal) | **PASS** | `node tests/test_frontend_utils.mjs` |
| **Composables & State** | Uji singleton `useTheme`, `useChartManager`, `useDashboardData`, `useDashboardFilters`, `useMapLayers` | State reaktif, *cascading filter*, dan sinkronisasi layer bekerja | 12 skenario lulus (0 gagal) | **PASS** | `node tests/test_composables.mjs` |
| **API Client (`dashboardApi.js`)** | Uji *retry* + *linear backoff*, *in-memory cache*, dan *in-flight deduplication* | Retry 3x, cache pada panggilan ke-2, tanpa request duplikat | 8 skenario lulus (0 gagal) | **PASS** | `node tests/test_dashboard_api_service.mjs` |
| **Integritas Data Kosong Curah Hujan** | Uji pengecualian `"tidakada"`/`null` dan `spanGaps: false` di `RainfallView.vue` | Nilai kosong tidak diubah jadi `0` dan garis grafik terputus | 12 skenario lulus (0 gagal) | **PASS** | `node tests/test_stage1_rainfall_null.mjs` |
| **Integrasi Layer Peta Leaflet** | Uji 18 suite: toggle 10x, `focusOnly`, urutan *z-index* pane, dan endpoint `/api/geospatial/layers/*` | Tidak ada duplikasi layer, urutan pane `settlement < risk < stations` | 151 skenario lulus (0 gagal) | **PASS** | `node tests/test_stage_7e3b3_integration.mjs` |
| **Backend PHPUnit (Baseline Terdokumentasi)** | Eksekusi 70 test (44 Unit + 26 Feature) pada dokumentasi proyek | Seluruh test unit & fitur lulus | 70/70 lulus (1.759 asersi) | **PASS (Historis)** | `docs/TESTING_AND_VERIFICATION.md` |
| **Backend PHPUnit (Aktual Saat Audit)** | Eksekusi 172 test pada `php artisan test --compact` di lingkungan lokal saat ini | Seluruh test unit & integrasi DB lulus | 118 passed, 8 failed, 46 errors (`could not find driver sqlite`) | **PARTIAL / ENV BLOCKED** | Output `php artisan test --compact` |
