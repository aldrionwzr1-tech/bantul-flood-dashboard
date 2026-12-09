# Audit Tahap 1 — Pemahaman Proyek & Panduan KPTI

**Proyek:** Bantul Flood Intelligence  
**Instansi Mitra:** Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul  
**Acuan Akademik:** Draf Buku Panduan Kerja Praktik Teknologi Informasi (KPTI) — Program Studi S1 Informatika, Fakultas Teknologi Industri, Universitas Ahmad Dahlan (Kurikulum 2026)

---

## 1. Ringkasan Proyek

**Bantul Flood Intelligence** adalah sistem analitik, pemetaan geospasial, dan pemantauan kebencanaan hidrometeorologi untuk Kabupaten Bantul yang mencakup seluruh **75 Kalurahan** dan **17 Kapanewon**. Sistem ini dibangun dalam dua lapisan utama yang saling melengkapi:

1. **Pipeline Rekayasa & Analisis Data (Python, Tahap 1–7):**  
   Mengumpulkan data terbuka dari WFS GeoServer Geoportal Bantul dan REST API Satu Data Bantul, melakukan validasi serta standardisasi nama wilayah (`wilayah_standardizer.py`), mengintegrasikan dataset mentah (`01_RAW_DATA`) hingga terintegrasi (`04_INTEGRATED_DATA`), menjalankan Exploratory Data Analysis (EDA), Insight & Analytics, analisis geospasial, serta menyediakan skrip migrasi ke PostgreSQL/PostGIS (`generate_postgis_migration.py`, `migrate_to_postgres.py`).
2. **Aplikasi Web Dashboard (Laravel 13 + Vue 3 SPA + PostgreSQL/PostGIS):**  
   Menyajikan hasil integrasi dan analitik secara interaktif melalui 6 modul tampilan utama (**Beranda**, **Risiko Banjir**, **Curah Hujan**, **Peta Geospasial**, **Analisis Data**, dan **Sumber Data**), dilengkapi mekanisme *two-tier resilience* (cache + fallback snapshot lokal), sinkronisasi otomatis terjadwal maupun *on-first-open*, interpolasi curah hujan metode IDW (*Inverse Distance Weighting*), pemantauan kualitas data, serta sistem peringatan (*alerting*).

---

## 2. Ringkasan Ketentuan Buku Panduan KPTI (S1 Informatika UAD)

Berdasarkan *Draf Buku Panduan KPTI* yang dilampirkan:
- **Identitas Mata Kuliah:** Bobot **3 SKS** pada Kurikulum 2026 (prasyarat nilai minimal C).
- **Mekanisme yang Relevan:** **Magang Industri** (durasi efektif minimal 3 bulan di instansi/industri; maksimal 3 mahasiswa dalam 1 instansi pada periode yang sama).
- **Luaran Wajib:**
  1. **Laporan KPTI** (individual meskipun proyek berkelompok; memuat pembagian tugas & kontribusi individual).
  2. **Poster** (ukuran A3, 1 per kelompok/karya, berisi judul, tim, latar belakang, tujuan, gambaran produk, fitur, tahapan, cara kerja, kesimpulan, *acknowledgement*).
  3. **Video Teaser** (durasi 3–5 menit, landscape, audio narasi, identitas prodi/universitas & tim, bukan slideshow foto melainkan rekaman/taping langsung).
- **Luaran Tambahan (Opsional):** Pendaftaran HKI (Hak Cipta atas aplikasi/source code).
- **Sistematika Laporan KPTI (Bab VI):**
  1. Halaman Judul (Lampiran B)
  2. Lembar Pengesahan (Lampiran C)
  3. Kata Pengantar
  4. Daftar Isi / Daftar Tabel / Daftar Gambar
  5. **BAB I Pendahuluan** (latar belakang, tujuan, ruang lingkup)
  6. **BAB II Tinjauan Umum** (profil mitra/klien, profil calon pengguna, landasan teori)
  7. **BAB III Metodologi** (alat & bahan, langkah/tahapan pengembangan, dan evaluasi)
  8. **BAB IV Hasil dan Pembahasan**
  9. **BAB V Penutup** (kesimpulan, saran)
  10. Daftar Pustaka
  11. Lampiran (Logbook minimal 4x sebelum UTS & 3x setelah UTS [Lampiran A], dokumentasi, kontribusi individual, tautan source code/repository, poster, video teaser, bukti validasi sistem)
- **Komponen Penilaian:**
  - **Proses Pembimbingan (60%):** Logbook (10%), Kedisiplinan/Etika/Intensitas (10%), Kualitas Karya (20%), Media Pendukung Poster & Video (10%), Bimbingan (10%).
  - **Luaran dan Ujian (40%):** Kualitas Karya (10%), Laporan Akhir & Lampiran Kontribusi (15%), Media Pendukung (5%), Ujian Akhir Seminar / Gelar Karya (10%).

---

## 3. Tujuan dan Manfaat Sistem

- **Tujuan:**
  - Mengintegrasikan data curah hujan, zona risiko banjir, sebaran stasiun hujan, dan kawasan permukiman rawan banjir Kabupaten Bantul ke dalam satu platform terpusat.
  - Menyediakan antarmuka analitik dan peta geospasial interaktif untuk mendukung pemantauan dan pengambilan keputusan kebencanaan.
  - Menjamin keandalan ketersediaan data melalui mekanisme sinkronisasi otomatis, *fallback* data lokal, validasi kualitas data, dan penyimpanan terstruktur di PostgreSQL/PostGIS.
- **Manfaat:**
  - **Bagi Diskominfo & Pemangku Kebijakan Kabupaten Bantul:** Mempermudah monitoring wilayah rawan banjir di tingkat Kapanewon dan Kalurahan secara visual dan terukur.
  - **Bagi Pengelola Data Sektoral:** Mengotomatiskan sinkronisasi API Satu Data Bantul dan WFS GeoServer beserta audit log dan deteksi anomali data.
  - **Bagi Mahasiswa:** Penerapan nyata rekayasa data, pengembangan *full-stack web*, sistem informasi geografis (GIS), dan pengujian perangkat lunak.

---

## 4. Permasalahan yang Diselesaikan

1. **Data Terfragmentasi:** Data curah hujan (Satu Data Bantul) dan data spasial kebencanaan (WFS GeoServer Geoportal Bantul) sebelumnya tersebar di beberapa sumber dan format berbeda.
2. **Inkonsistensi Penamaan Wilayah:** Perbedaan ejaan/penulisan nama Kalurahan dan Kapanewon antar-dataset yang menyulitkan penggabungan data (diselesaikan dengan modul standardisasi 75 Kalurahan & 17 Kapanewon).
3. **Ketergantungan pada Ketersediaan API Eksternal:** Risiko *timeout*, gangguan jaringan, atau kegagalan endpoint eksternal (diselesaikan dengan *two-tier resilience* — cache dan snapshot lokal, serta pencatatan di `api_sync_logs`).
4. **Keterbatasan Sebaran Stasiun Hujan:** Tidak semua wilayah memiliki stasiun pengamatan langsung (diselesaikan dengan layanan interpolasi spasial IDW pada `RainfallInterpolationService`).
5. **Risiko Sinkronisasi Ganda:** Akses bersamaan dari beberapa pengguna dapat memicu proses sinkronisasi berulang (diselesaikan dengan *atomic lock* pada `AppCycleSyncService`).

---

## 5. Teknologi yang Digunakan (Terverifikasi dari Source Code)

| Lapisan | Teknologi & Versi Aktual | Sumber Verifikasi |
|---|---|---|
| **Backend Framework** | PHP `^8.3`, Laravel Framework `^13.17`, Laravel Tinker `^3.0` | `composer.json` |
| **Template Engine** | Blade (`resources/views/dashboard.blade.php`) sebagai *shell* pemuat SPA & aset Vite | `resources/views/dashboard.blade.php`, `routes/web.php` |
| **Frontend Framework** | Vue `^3.5.43` (SPA, Composition API), `@vitejs/plugin-vue` `^6.0.9` | `package.json`, `resources/js/` |
| **Build Tool & Styling** | Vite `^8.0.0`, `laravel-vite-plugin` `^3.1`, Tailwind CSS `^4.0.0` (`@tailwindcss/vite`), Lucide Icons (`@lucide/vue` `^1.49.0`) | `package.json` |
| **Geospasial & Visualisasi Web** | Leaflet `^1.9.4`, Chart.js `^4.5.1` | `package.json` |
| **Database & Container** | PostgreSQL 16 + PostGIS 3.4 (`postgis/postgis:16-3.4`), Docker Compose, serta SQLite untuk fallback/env lokal | `docker-compose.yml`, `.env.example`, `database/migrations/` |
| **Sumber Data Eksternal** | GeoServer WFS Geoportal Bantul (`geonode:trisk_banjir`, `geonode:poshujan_pt_5k`, layer permukiman rawan) & REST API Satu Data Bantul | `config/bantul.php`, `.env.example`, `README.md` |
| **Pipeline Data (Python)** | Python (`pandas>=2.2`, `numpy>=1.26`, `geopandas>=1.0`, `shapely>=2.0`, `pyproj>=3.6`, `fiona>=1.9`, `requests>=2.31`, `openpyxl>=3.1`, `xlrd>=2.0`, `matplotlib>=3.8`, `folium>=0.16`, `plotly>=5.20`, `psycopg2-binary>=2.9.9`, `sqlalchemy>=2.0`) | `requirements.txt` |
| **Pengujian & Code Quality** | PHPUnit `^12.5.12`, Mockery `^1.6`, Laravel Pint `^1.27`, Node.js test scripts (`tests/*.mjs`) | `composer.json`, `package.json`, `tests/` |

---

## 6. Gambaran Umum Modul Aplikasi

### A. Pipeline Data & Riset (Python)
- `Tahap_1` – `Tahap_6` (`.ipynb` & `.py`), `run_pipeline.py`, `geoportal_wfs_collector.py`, `wilayah_standardizer.py`, `validate_dashboard_logic.py`, `generate_postgis_migration.py`, `migrate_to_postgres.py`.

### B. Backend Laravel (`05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/`)
- **HTTP & Routing (`routes/web.php`, `DashboardController.php`):**
  - `GET /` → merender view Blade `dashboard`.
  - `GET /api/dashboard` → mengembalikan seluruh payload analitik agregat & metadata sumber data + memicu `checkAndTriggerOnFirstOpen()`.
  - `GET /api/geospatial/layers` & `GET /api/geospatial/layers/{layer}` → menyajikan layer GeoJSON (`rainfall`, `risk`, `settlement`, `stations`).
- **Services (`app/Services/`):**
  - `FloodRiskService`, `RainfallDataService`, `RainfallStationService`, `VulnerableSettlementService`, `RainfallInterpolationService`, `DataQualityMonitorService`, `SyncAlertService`, `AppCycleSyncService`, `Concerns/ParsesGeospatialEwkt`.
- **Console Commands & Queue Jobs (`app/Console/Commands/`, `app/Jobs/`, `routes/console.php`):**
  - `ImportGeospatialCommand`, `ImportRainfallCommand`, `SyncSatuDataRainfallCommand`, `InterpolateRainfallCommand`, `ResetSyncCycleCommand`, `SyncRainfallJob`.
- **Database Schema & Models (`database/migrations/2026_11_05_*`, `app/Models/`):**
  - Dimensi: `DimKapanewon`, `DimKalurahan`, `DimStasiun`.
  - Fakta & Log: `FactCurahHujan`, `FactRisikoBanjir`, `FactPermukimanRawan`, `FactCurahHujanInterpolasi`, `ApiSyncLog`.

### C. Frontend Vue 3 SPA (`resources/js/`)
- **Layout & Navigasi:** `DashboardApp.vue`, `DashboardLayout.vue`, `Navbar.vue`, `Sidebar.vue`, `ErrorBoundary.vue`, `PageHero.vue`.
- **6 Halaman Utama (`pages/`):**
  1. `HomeView.vue` (Beranda)
  2. `FloodRiskView.vue` (Risiko Banjir)
  3. `RainfallView.vue` (Curah Hujan)
  4. `GeospatialView.vue` (Peta Geospasial)
  5. `AnalyticsView.vue` (Analisis Data)
  6. `DataSourcesView.vue` (Sumber Data)
- **Composables, Services & Utils:** `useDashboardData.js`, `useDashboardFilters.js`, `useMapLayers.js`, `useChartManager.js`, `useTheme.js`, `dashboardApi.js`, `formatters.js`, `riskCalculators.js`.

---

## 7. Daftar Hal yang Masih Perlu Diperiksa (Audit Tahap Berikutnya)

1. **Detail Alur Kerja & Formula Setiap Service Backend:**
   - Cara kerja detail `RainfallDataService` (validasi threshold, kualitas data, mekanisme fallback DB vs JSON snapshot).
   - Formula perhitungan interpolasi spasial IDW pada `RainfallInterpolationService`.
   - Mekanisme *atomic lock* dan siklus sinkronisasi pada `AppCycleSyncService` & `SyncRainfallJob`.
   - Detail *EWKT geometry parsing* pada `ParsesGeospatialEwkt` dan migrasi PostGIS (`2026_11_05_000001` – `000009`).
2. **Detail Fitur Tiap Halaman Frontend:**
   - Grafik, KPI card, filter global (Tahun, Kapanewon, Kalurahan, Kelas Risiko), serta layer peta Leaflet di masing-masing dari 6 view (`HomeView` hingga `DataSourcesView`).
3. **Verifikasi Pengujian & Hasil Uji Aktual:**
   - Memeriksa skenario uji pada `tests/Feature/`, `tests/Unit/`, serta `tests/*.mjs` (termasuk status driver SQLite/PostGIS di lingkungan lokal).
4. **Data Administratif KPTI (Untuk Penulisan Laporan):**
   - Data anggota kelompok & pembagian tugas individual (sesuai ketentuan Bab 5.3 & Bab 6.1 Panduan KPTI).
   - Data identitas mahasiswa, dosen pembimbing, pembimbing lapangan, dan periode tanggal magang.
