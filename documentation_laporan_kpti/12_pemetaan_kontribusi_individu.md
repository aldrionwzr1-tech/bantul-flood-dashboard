# 12 — Pemetaan Kontribusi Individu & Kelompok

Proyek **Bantul Flood Intelligence** dikerjakan oleh tim beranggotakan tiga mahasiswa: **Haikal**, **Aldrion**, dan **Aldi**. Pemetaan di bawah ini disusun **murni berdasarkan bukti aktual** dari riwayat commit Git (`git log --all`), nama branch, dan source code, tanpa mengasumsikan pembagian kerja yang tidak tertulis.

---

## 1. Pekerjaan Kelompok (Kolaborasi Tim)
Secara keseluruhan, sistem berikut merupakan hasil kerja bersama tim pada repositori `bantul-flood-dashboard`:
- Perancangan arsitektur 7 tahap *data engineering* (Python) hingga integrasi dashboard web (Laravel 13 + Vue 3 + PostgreSQL/PostGIS).
- Pengumpulan, validasi, dan standardisasi dataset kebencanaan Kabupaten Bantul (75 Kalurahan, 17 Kapanewon, 22 indikator curah hujan, 249 poligon risiko banjir, 9 stasiun spasial).
- Penyusunan dokumentasi teknis di `docs/` dan `Hasil Prompt AI/`.

---

## 2. Bukti Kontribusi Berdasarkan Riwayat Git (`git shortlog`)

Repositori mencatat **20 commit** yang berasal dari **2 identitas author Git**:
1. **`Ekal <haikalhabibillah1@gmail.com>`** — 15 commit (teridentifikasi sebagai **Haikal**; juga terdapat branch lokal `feature/hekalhira`).
2. **`Project PBO <2300018162@webmail.uad.ac.id>`** — 5 commit pada remote `https://github.com/aldrionwzr1-tech/bantul-flood-dashboard.git` (pemilik repositori GitHub `aldrionwzr1-tech` mengarah ke **Aldrion**, namun identitas git commit menggunakan nama akun bersama `Project PBO` dengan email NIM `2300018162@webmail.uad.ac.id`).

> **Catatan Penting Keterbatasan Bukti:**  
> Tidak ditemukan identitas author Git terpisah atas nama **Aldi** pada riwayat commit repositori. Oleh karena itu, kontribusi spesifik **Aldi** (serta pemisahan pasti antara pekerjaan **Aldrion** dan **Aldi** di balik akun `Project PBO` atau aktivitas non-Git seperti pengumpulan data lapangan, pengujian manual, poster, dan video) **belum dapat dipastikan dari source code saja** dan harus dikonfirmasi melalui daftar pertanyaan pada dokumen `14_informasi_yang_masih_dibutuhkan.md`.

---

## 3. Pemetaan Bidang Kontribusi yang Terverifikasi

### A. Kontribusi Haikal (`Ekal <haikalhabibillah1@gmail.com>`)
- **Frontend & UI/UX:**
  - *Redesign* dashboard eksekutif dengan 6 KPI, Leaflet GIS, Chart.js, *dark mode*, serta *hero wallpaper* Wisata Bantul & sidebar overlay (`0878ec9`, `cff4418`, `76b948c`, `7afb1e9`).
  - Perbaikan *reference error* `summaryStats`, penambahan `ErrorBoundary` dan *fallback field* (`23a0003`), serta pemulihan kontrak payload `riskRecords` (`60cc3fc`).
  - Optimasi performa *initial loading* dashboard (`b9aa9e7`, `2a6ad6a`, `ec3b07c`).
  - *Polish* gaya *data governance* (`1ecadd5`).
- **Dokumentasi & Verifikasi:**
  - Pembaruan dokumentasi pengujian dan metrik verifikasi (`1ecadd5` — `docs/TESTING_AND_VERIFICATION.md`).

### B. Kontribusi Akun `Project PBO <2300018162@webmail.uad.ac.id>` (Repo `aldrionwzr1-tech` — Perlu Konfirmasi Pemisahan Aldrion vs Aldi)
- **Pipeline Data & Analisis Data:**
  - Upload awal dataset mentah, pipeline Python (`Tahap_1` s.d. `Tahap_7`), `02_VALIDATED_STANDARDIZED_DATA/`, `04_INTEGRATED_DATA/`, dan `05_ANALYSIS/` (`d43ac62`).
- **Backend, Integrasi API & Database PostGIS:**
  - Penambahan `InterpolateRainfallCommand`, `RainfallInterpolationService` (IDW), `DataQualityMonitorService`, dan `SyncAlertService` (`259a60f`).
  - Integrasi Docker PostgreSQL 16 + PostGIS 3.4, 9 migrasi skema bintang & model Eloquent, `ImportGeospatialCommand`, `ImportRainfallCommand`, `ResetSyncCycleCommand`, `AppCycleSyncService`, `SyncRainfallJob`, dan `ParsesGeospatialEwkt` (`dbd8a93`, `6b71da9`).
- **Modularisasi Frontend & Pengujian:**
  - Pemecahan `DashboardApp.vue` menjadi `DashboardLayout`, `Navbar`, `Sidebar`, 6 `pages/*.vue`, 5 `composables/`, `dashboardApi.js`, dan `utils/` (`6b71da9`).
  - Penambahan feature/unit tests PHPUnit baru (`ApiSyncDatabaseIntegrationTest`, `ConcurrencyAndAtomicLockTest`, `DatabaseDrivenServicesTest`, `ParsesGeospatialEwktTest`, dll.) serta 5 suite uji `.mjs` frontend (`6b71da9`).
  - Penambahan dokumen audit di `Hasil Prompt AI/` dan `05_ANALYSIS/Dashboard/bantul-flood-dashboard/LAPORAN_*.md`.

### C. Kontribusi Aldi
- **Status Bukti:** Belum teridentifikasi secara eksplisit pada author Git maupun metadata file. **Memerlukan konfirmasi langsung dari tim** (lihat `14_informasi_yang_masih_dibutuhkan.md`).
