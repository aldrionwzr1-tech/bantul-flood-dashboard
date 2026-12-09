# BAB IV — HASIL DAN PEMBAHASAN

## 4.1 Hasil Pelaksanaan Magang

Pelaksanaan Kerja Praktik Teknologi Informasi (KPTI) di Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul menghasilkan sistem **Bantul Flood Intelligence** yang terdiri atas *pipeline* pengolahan data 7 tahap (Python) serta aplikasi web dashboard analitik berbasis Laravel 13, Vue 3 SPA, Leaflet, Chart.js, dan PostgreSQL 16 + PostGIS 3.4. Seluruh komponen sistem berjalan secara terintegrasi untuk menyajikan data kebencanaan hidrometeorologi Kabupaten Bantul pada cakupan 75 Kalurahan dan 17 Kapanewon.

---

## 4.2 Hasil Pengembangan Sistem

Secara fungsional, sistem **Bantul Flood Intelligence** mengimplementasikan delapan cakupan domain informasi utama (Beranda, Analisis Risiko, Curah Hujan, Permukiman, Stasiun Hujan, Data & Sumber, Relasi & Integrasi Data, serta Tentang Sistem). Pada versi aplikasi web terkini (`resources/js/components/navigation/Sidebar.vue` dan `DashboardApp.vue`), kedelapan cakupan tersebut diorganisasikan ke dalam **6 menu navigasi utama** dengan tetap mempertahankan *alias* rute tampilan agar navigasi lebih ringkas dan terstruktur:

1. **Beranda / Overview (`HomeView.vue`, ID: `overview`):**  
   Menyajikan ringkasan eksekutif kondisi kebencanaan melalui 6 kartu KPI utama (status validasi 75/75 Kalurahan, total 249 record zona risiko banjir, 9 titik stasiun hujan, indikator curah hujan, dan paparan permukiman), grafik ringkasan, serta peta interaktif Leaflet 4 layer. Pada header halaman Beranda (`Navbar.vue`), tersedia filter cepat *Tahun Analisis* dan *Wilayah Fokus (17 Kapanewon)* beserta indikator status sinkronisasi.
   - `[SISIPKAN SCREENSHOT AKTUAL: Gambar 4.1 — Tampilan Halaman Beranda (Overview) Bantul Flood Intelligence]`
   - *Penjelasan Gambar 4.1:* Memperlihatkan tata letak dua kolom dengan sidebar navigasi di sebelah kiri, kontrol filter cepat di header atas, deretan kartu KPI, serta peta interaktif utama Kabupaten Bantul.

2. **Analisis Risiko (`FloodRiskView.vue`, ID: `risk`):**  
   Menyajikan distribusi **249 zona poligon tingkat risiko banjir** (`geonode:trisk_banjir`) tanpa deduplikasi paksa. Halaman ini menampilkan grafik *doughnut* distribusi kelas risiko (dilengkapi plugin `centerTextPlugin` adaptif *dark mode*), grafik batang risiko per Kapanewon, indikator penyusun risiko (tata air, penggunaan tanah, dan kerentanan), serta tabel rincian yang dapat difilter menurut kelas risiko dan wilayah.
   - `[SISIPKAN SCREENSHOT AKTUAL: Gambar 4.2 — Tampilan Halaman Analisis Risiko Banjir]`

3. **Curah Hujan (`RainfallView.vue`, ID: `rainfall`):**  
   Menyajikan deret waktu curah hujan historis periode **2021–2025** dari **22 indikator Satu Data Bantul** (13 stasiun pemantau dan 9 pos hujan BPP). Grafik tren tahunan dan bulanan (Chart.js) dikonfigurasi dengan `spanGaps: false` agar bulan tanpa observasi (`"tidakada"`/`null`) memutus garis grafik secara jujur dan tidak dihitung sebagai nilai nol (`0`) dalam kalkulasi rata-rata (`computeMeanFromRecords`).
   - `[SISIPKAN SCREENSHOT AKTUAL: Gambar 4.3 — Tampilan Halaman Curah Hujan]`

4. **Permukiman Rawan & Stasiun Hujan (`GeospatialView.vue`, ID: `geospatial`, alias: `settlement`, `stations`):**  
   Menggabungkan analisis luas kawasan permukiman rawan banjir (75 Kalurahan dan 17 Kapanewon) dengan pemetaan sebaran **9 titik stasiun hujan resmi** (`geonode:poshujan_pt_5k`). Halaman ini menampilkan grafik tren permukiman periode konsisten 2020–2023, tabel yang mendukung pencarian (`settlementSearchQuery`) serta pengurutan kolom (`setSettlementTableSort`), pelabelan transparan untuk data tahun 2024 yang baru terisi 13 dari 17 Kapanewon (`"-"` untuk Dlingo, Piyungan, Pleret, dan Sedayu), serta peta mini Leaflet sebaran stasiun (`stationMiniMap`).
   - `[SISIPKAN SCREENSHOT AKTUAL: Gambar 4.4 — Tampilan Halaman Peta Geospasial (Permukiman Rawan & Stasiun Hujan)]`

5. **Relasi, Integrasi & Analisis Data (`AnalyticsView.vue`, ID: `analytics`, alias: `relation`):**  
   Menampilkan analisis lintas dataset antara curah hujan wilayah (hasil interpolasi IDW), tingkat risiko banjir, dan paparan permukiman rawan banjir. Halaman ini dilengkapi matriks *insight*, grafik perbandingan antar-domain, serta peta konteks relasi (`relationMap`) yang menghubungkan data tabular ke poligon wilayah menggunakan fungsi normalisasi kunci (`normKey()`).
   - `[SISIPKAN SCREENSHOT AKTUAL: Gambar 4.5 — Tampilan Halaman Analisis Data dan Relasi Lintas Sektor]`

6. **Data & Sumber serta Tentang Sistem (`DataSourcesView.vue`, ID: `quality`, alias: `about`):**  
   Menyajikan transparansi penuh mengenai sumber data utama (`primarySources`), status koneksi aktual masing-masing sumber (`API_PRIMARY`, `VALIDATED_API`, atau `FALLBACK`), status siklus sinkronisasi (`meta.sync_cycle`), metrik kualitas Tahap 6 (`stage6Quality`), metadata 4 layer geospasial, serta pernyataan batasan sistem bahwa platform ini bersifat deskriptif-historis dan bukan sistem peringatan dini *real-time*.
   - `[SISIPKAN SCREENSHOT AKTUAL: Gambar 4.6 — Tampilan Halaman Sumber Data dan Informasi Sistem]`

---

## 4.3 Implementasi Pengolahan dan Integrasi Data

Pengolahan data dijalankan melalui *pipeline* 7 tahap berbasis Python (`Tahap_1` s.d. `Tahap_7`) dan dilanjutkan pada layanan backend Laravel (`app/Services/`). Sumber data yang diintegrasikan mencakup REST API Satu Data Bantul (22 indikator, 1.430 baris observasi curah hujan), GeoServer WFS Geoportal Bantul (4 layer spasial), berkas Excel awal (`Dataset/*.xls`), berkas JSON *snapshot* lokal (`01_RAW_DATA/Curah_Hujan_JSON/`), serta basis data **PostgreSQL 16 + PostGIS 3.4** (`dim_kapanewon`, `dim_kalurahan`, `dim_stasiun`, `fact_curah_hujan`, `fact_risiko_banjir`, `fact_permukiman_rawan`, `fact_curah_hujan_interpolasi`, `api_sync_logs`).

Pada proses pembersihan dan integrasi, sistem menerapkan tiga aturan integritas data utama:
1. **Pencegahan *Double-Counting*:** Agregasi paparan permukiman tingkat kabupaten hanya menggunakan *grain* **17 Kapanewon**, tidak pernah menjumlahkan 75 Kalurahan dan 17 Kapanewon secara bersamaan.
2. **Penanganan Nilai Kosong:** Status `"tidakada"` atau `"n/a"` dikonversi menjadi `null` (`NILAI_KOSONG_ATAU_TIDAK_TERSEDIA`) pada `DashboardController::sanitizeRainfallRecords()`, sedangkan 4 Kapanewon yang belum terisi pada data permukiman tahun 2024 dipertahankan sebagai `null` (bukan `0`).
3. **Kejujuran Kartografis:** Sebanyak 13 pos observasi curah hujan Satu Data yang tidak memiliki titik koordinat resmi di Geoportal disajikan murni secara tabular tanpa pembuatan koordinat fiktif.

Hasil penggabungan relasional antar-dataset pada `04_INTEGRATED_DATA/integration_relationship_check.csv` ditunjukkan pada **Tabel 4.1**.

**Tabel 4.1 — Hasil Integrasi Antar-Dataset Bantul Flood Intelligence**

| Relasi Dataset | Baris Sumber | Cocok | Tidak Cocok | Kunci & Metode Integrasi | Status |
|---|---:|---:|---:|---|---|
| Curah Hujan → Sebaran Stasiun | 1.430 | 1.430 | 0 | `left join` via `key_nama_stasiun`; seluruh baris dipertahankan | Match Lengkap |
| Permukiman Kalurahan → Profil Kalurahan | 75 | 75 | 0 | `left join` via `key_wilayah` (terstandardisasi 75 Kalurahan) | Terintegrasi |
| Risiko Banjir → Kalurahan | 249 | 240 | 9 | `left join` nama wilayah ternormalisasi; disimpan sebagai *bridge table* | Match Parsial |

*Sumber: `04_INTEGRATED_DATA/integration_relationship_check.csv`.*

Untuk menjaga keandalan *runtime*, backend menerapkan *two-tier resilience* (PostgreSQL/Cache/JSON *snapshot*), sinkronisasi *on-first-open* dengan *atomic cache lock* (`bantul_api_sync_lock`, TTL 180 detik) pada `AppCycleSyncService`, pemantauan delta payload pada `DataQualityMonitorService`, serta notifikasi Telegram/Webhook dengan *throttling* 15 menit pada `SyncAlertService`.

---

## 4.4 Implementasi Visualisasi dan Analisis Geospasial

Seluruh data spasial diseragamkan ke sistem koordinat **`EPSG:4326` (WGS 84)**. Di sisi database PostgreSQL/PostGIS, trait `ParsesGeospatialEwkt` mengekstrak geometri melalui `ST_AsEWKT(geom) as geom_ewkt` dan mengonversinya ke struktur GeoJSON (`MultiPolygon` dan `Point`).

Endpoint `/api/geospatial/layers/{layer}` menyajikan 4 layer GeoJSON independen (`rainfall`, `risk`, `settlement`, `stations`) dengan *caching* HTTP (`max-age=3600`) dan *in-memory cache* + *in-flight deduplication* pada `dashboardApi.js`. Pada antarmuka Leaflet (`HomeView.vue`), keempat layer dirender di atas *basemap* OpenStreetMap dengan urutan *z-index* pane terstruktur (`rainfallPane` < `settlementPane` [420] < `riskPane` [430] < `stationsPane` [450]) agar titik stasiun dan zona risiko tetap terlihat jelas. Sementara itu, estimasi curah hujan wilayah pada 75 Kalurahan dihitung melalui metode interpolasi **IDW Power 2** (`RainfallInterpolationService`) dari 9 stasiun spasial resmi.

Visualisasi peta statis hasil validasi Tahap 6 yang tersimpan pada `05_ANALYSIS/Geospatial/` ditunjukkan pada gambar referensi berikut:
- **Gambar 4.7 — Peta Sebaran Stasiun Pemantau Hujan Kabupaten Bantul** (`05_ANALYSIS/Geospatial/peta_sebaran_stasiun_hujan.png`) — *Menunjukkan distribusi spasial 9 titik pos/stasiun hujan resmi Geoportal pada proyeksi EPSG:4326.*
- **Gambar 4.8 — Peta Zona Tingkat Risiko Banjir Kabupaten Bantul** (`05_ANALYSIS/Geospatial/peta_risiko_banjir.png`) — *Menunjukkan 249 poligon zona risiko banjir yang menjadi dasar layer `risk`.*
- **Gambar 4.9 — Peta Luas Permukiman Rawan Banjir per Kalurahan Tahun 2023** (`05_ANALYSIS/Geospatial/peta_permukiman_rawan_kalurahan_2023.png`) — *Menunjukkan keterpaparan kawasan permukiman pada 75 Kalurahan tervalidasi.*

*(Catatan: Peta di atas berasal dari keluaran aktual pipeline Python Tahap 6 pada folder `05_ANALYSIS/Geospatial/`.)*

---

## 4.5 Hasil Pengujian Sistem

Pengujian sistem terbagi menjadi **pengujian historis terdokumentasi** (`docs/TESTING_AND_VERIFICATION.md`, 70/70 test PHPUnit lulus sebelum penambahan migrasi PostGIS) dan **pengujian aktual yang dijalankan langsung pada sesi audit** (tanpa mengubah source code maupun database). Ringkasan hasil pengujian ditunjukkan pada **Tabel 4.2**.

**Tabel 4.2 — Hasil Pengujian Aktual dan Historis Sistem Bantul Flood Intelligence**

| Fitur / Modul | Skenario Pengujian | Hasil yang Diharapkan | Hasil Aktual | Status |
|---|---|---|---|---|
| **Build Produksi Frontend (`npm run build`)** | Kompilasi seluruh modul Vue 3, Leaflet, Chart.js, dan CSS via Vite v8.3.1 | Seluruh modul ter-compile ke `public/build/` tanpa error | 1.907 modul ter-build dalam 841 ms (exit code 0) | **Lulus (Aktual)** |
| **Utilitas Format & Klasifikasi Risiko** | Eksekusi `node tests/test_frontend_utils.mjs` (10 skenario) | Format lokal Indonesia & pemetaan kelas risiko akurat | 10 PASS, 0 FAIL | **Lulus (Aktual)** |
| **Composables & Filter Cascading** | Eksekusi `node tests/test_composables.mjs` (12 skenario) | State singleton reaktif & *cascading filter* wilayah sinkron | 12 PASS, 0 FAIL | **Lulus (Aktual)** |
| **Service API Client (`dashboardApi.js`)** | Eksekusi `node tests/test_dashboard_api_service.mjs` (8 skenario) | Retry 3x dengan backoff, *in-memory cache*, dan deduplikasi request | 8 PASS, 0 FAIL | **Lulus (Aktual)** |
| **Integritas Nilai Kosong Curah Hujan** | Eksekusi `node tests/test_stage1_rainfall_null.mjs` (12 skenario) | Status `"tidakada"`/`null` tidak menjadi `0` dan `spanGaps: false` | 12 PASS, 0 FAIL | **Lulus (Aktual)** |
| **Integrasi 4 Layer Peta Leaflet** | Eksekusi `node tests/test_stage_7e3b3_integration.mjs` (18 suite, 151 asersi) | Toggle layer idempoten, *z-index* pane tepat, URL `/api/geospatial/layers/*` valid | 151 PASS, 0 FAIL | **Lulus (Aktual)** |
| **Backend PHPUnit (Baseline Historis)** | Eksekusi 70 test (44 Unit + 26 Feature) pada `docs/TESTING_AND_VERIFICATION.md` | Seluruh test unit & fitur lulus | 70/70 lulus (1.759 asersi) | **Lulus (Historis)** |
| **Backend PHPUnit (Sesi Audit Terkini)** | Eksekusi 172 test pada `php artisan test --compact` di mesin lokal Windows | Seluruh test unit & integrasi DB lulus | 118 passed, 8 failed, 46 errors (`could not find driver sqlite`) | **Parsial (Terkendala Driver Lokal)** |

*Sumber: Eksekusi langsung perintah pengujian pada `05_ANALYSIS/Dashboard/bantul-flood-dashboard/` dan `docs/TESTING_AND_VERIFICATION.md`.*

---

## 4.6 Evaluasi dan Pembahasan

### 4.6.1 Kelebihan Sistem
1. Mengintegrasikan *pipeline* data Python (7 tahap) dengan aplikasi web produksi Laravel 13 + Vue 3 + PostgreSQL/PostGIS secara end-to-end.
2. Memiliki ketahanan data berlapis (*two-tier resilience*), *atomic lock* untuk sinkronisasi *on-first-open*, serta pemantauan anomali payload otomatis.
3. Menerapkan prinsip kejujuran data (anti *double-counting*, tidak membuat koordinat fiktif, dan tidak mengubah nilai kosong menjadi nol).

### 4.6.2 Kekurangan Sistem
1. Pengujian backend berbasis SQLite (`php artisan test`) memerlukan ekstensi `pdo_sqlite` aktif pada PHP lokal (terbukti 46 error pada mesin tanpa driver tersebut).
2. Payload mentah `/api/dashboard` berukuran ~2,58 MB apabila server web belum mengaktifkan kompresi GZIP/Brotli.
3. Masih terdapat 9 dari 249 poligon risiko banjir yang berstatus *unmatched* pada pencocokan teks Kalurahan serta 13 pos hujan yang belum memiliki koordinat spasial resmi.

### 4.6.3 Kendala dan Solusi Selama Pengembangan
- **Inkonsistensi Penamaan Wilayah:** Diselesaikan dengan modul standardisasi `wilayah_standardizer.py` dan `normKey()`.
- **Risiko Timeout/SSL API Eksternal:** Diselesaikan dengan konfigurasi `satu_data_timeout=30`, opsi `satu_data_verify_ssl`, serta *fallback* snapshot lokal.
- **Sinkronisasi Ganda Saat Akses Bersamaan:** Diselesaikan dengan *atomic cache lock* (`bantul_api_sync_lock`) pada `AppCycleSyncService`.
- **Aset Frontend Tidak Ter-update Pasca-Pull:** Karena `public/build` masuk `.gitignore`, diselesaikan dengan menjalankan `npm run build` setiap ada pembaruan kode frontend.

### 4.6.4 Manfaat Sistem
Sistem memberikan manfaat nyata bagi Diskominfo Kabupaten Bantul dalam memusatkan pemantauan data curah hujan, risiko banjir, dan permukiman rawan banjir pada satu dashboard terpadu yang mudah diaudit.

---

## 4.7 Kontribusi Individu

Berdasarkan bukti riwayat commit Git (`git log --all`) dan source code pada repositori `bantul-flood-dashboard`:
- **Haikal** (identitas Git `Ekal <haikalhabibillah1@gmail.com>`, 15 commit) berkontribusi pada redesain antarmuka dashboard eksekutif (6 KPI, integrasi Leaflet GIS, Chart.js, *dark mode*, *hero wallpaper* Wisata Bantul & sidebar overlay), perbaikan bug UI (`summaryStats`, `ErrorBoundary`, kontrak `riskRecords`), optimasi performa *initial loading*, *polish* gaya *data governance*, serta pembaruan dokumentasi pengujian (`docs/TESTING_AND_VERIFICATION.md`).
- **Akun `Project PBO <2300018162@webmail.uad.ac.id>`** (5 commit pada repositori `aldrionwzr1-tech`) mencatat unggahan awal *pipeline* data Python & dataset, pengembangan *service* interpolasi IDW, monitoring kualitas & alert, integrasi PostgreSQL/PostGIS & *on-first-open sync*, modularisasi komponen Vue 3 menjadi 6 halaman + *composables*, serta penambahan *test suite* PHPUnit dan `.mjs`.

*(Catatan Kejujuran Pelaporan: Karena identitas Git di atas belum memisahkan secara eksplisit kontribusi antara **Aldrion** dan **Aldi** di balik akun `Project PBO`, bagian kontribusi individu pada paragraf akhir subbab ini wajib disesuaikan secara spesifik dengan peran nyata **`[NAMA MAHASISWA PENYUSUN]`** setelah konfirmasi pada dokumen `14_informasi_yang_masih_dibutuhkan.md`.)*
