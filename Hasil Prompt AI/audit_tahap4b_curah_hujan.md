# LAPORAN AUDIT & PERBAIKAN TAHAP 4B — MENU CURAH HUJAN
**Bantul Flood Early Warning & Risk Analytics Dashboard**  
**Role**: Hydrometeorological Data Analyst & Frontend Engineer  
**Status**: AUDIT SELESAI & PERBAIKAN TELAH DITERAPKAN  
**Tanggal**: 26 Oktober 2026  
**File Dimodifikasi**: [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue)  

---

## 1. RINGKASAN EKSEKUTIF

Tahap 4B melakukan audit komprehensif dan perbaikan presisi pada modul **Curah Hujan (Rainfall Intelligence)**, arsitektur data hidrometeorologi Satu Data Bantul, serta model interpolasi spasial IDW (Inverse Distance Weighting) Power-2.

Audit membuktikan bahwa:
1. **Dataset Observasi Stasiun vs Estimasi Spasial Wilayah**:
   - Menu Curah Hujan menyajikan data **observasi fisik stasiun pemantau** BMKG & DPUPKP (22 titik pantau resmi).
   - Di tingkat Kalurahan, data bersumber dari **model interpolasi spasial IDW Power-2** (`areaRainfallEstimates`), karena secara fisik tidak terdapat stasiun pengamatan di setiap 75 Kalurahan.
2. **Penyebab Anomali Historis Mulyodadi, Sidomulyo, dan Sumbermulyo**:
   - Angka **2.496,19 mm** (tahun 2025) adalah nilai estimasi spasial **Kapanewon Bambanglipuro** (`tingkat_wilayah: 'KAPANEWON'`).
   - Tiga Kalurahan di bawahnya masing-masing memiliki nilai interpolasi independen yang berbeda:
     - **Mulyodadi**: `2.521,18 mm`
     - **Sidomulyo**: `2.493,33 mm`
     - **Sumbermulyo**: `2.486,97 mm`
   - Nilai 2.496,19 mm muncul di kartu wilayah ketika pengguna memfilter Kapanewon Bambanglipuro atau terjadi fallback Kapanewon. Sementara itu, tabel di Menu Curah Hujan menampilkan *"Data tidak tersedia"* saat Kalurahan dipilih karena stasiun observasi fisik memang tidak terikat ke wilayah Kalurahan secara administratif.
3. **Perbaikan Masalah Terbukti yang Diterapkan**:
   - **Eliminasi Pencampuran Periode**: Menghapus tombol "Semua Jenis" (`selectedRainfallPeriodType = 'all'`) yang sebelumnya mencampur aduk record akumulasi tahunan (~2.400 mm) dengan observasi bulanan (~200 mm), menghasilkan rata-rata semu 258,98 mm. Kini filter dibatasi secara tegas pada dua mode ilmiah: **Bulanan (Observasi)** dan **Tahunan (Akumulasi)**.
   - **Sinkronisasi Grafik Tren**: Memperbaiki `rainfall-trend-chart` agar menampilkan data akumulasi tahunan saat mode Tahunan aktif (2021: 2.427,3 mm; 2022: 3.098,3 mm; 2023: 1.256,9 mm; 2024: 2.106,2 mm; 2025: 2.449,0 mm).
   - **Perbaikan Bug Top Period Insight**: Memperbaiki bug di mana saat mode Tahunan aktif, query mencari `r.jenis_periode === 'BULANAN'` yang menghasilkan array kosong dan nilai `0.0 mm/bln`.
   - **Penyelarasan Unit & Subtext KPI**: Kartu rata-rata curah hujan kini secara dinamis menampilkan unit `mm/bln` (Bulanan) atau `mm/thn` (Tahunan).
   - **Banner Edukatif Kalurahan**: Memberikan panduan analitik saat Kalurahan dipilih di Menu Curah Hujan, mengarahkan pengguna ke Menu Beranda atau Relasi untuk melihat model estimasi spasial IDW Kalurahan.

---

## 2. HASIL AUDIT PER POIN (1–9)

### 1. Sumber Data Curah Hujan Bulanan dan Tahunan
* **Sumber Primer**: API Satu Data Bantul (`satu_data:curah_hujan_bulanan`), disinkronkan oleh `SyncSatuDataRainfallCommand.php` ke direktori lokal `storage/app/rainfall_api_json/`.
* **Pemrosesan Backend**: [`RainfallDataService.php`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/RainfallDataService.php) memvalidasi dan memisahkan record ke dalam:
  - `sources.annual` & `analytics.annual`: 5 record tahunan (2021–2025).
  - `sources.monthly` & `analytics.monthly`: 12 record pola bulanan (Januari–Desember).
  - `sources.rainfallRecords`: 1.430 record rincian stasiun.
  - `sources.areaRainfallEstimates`: 460 record estimasi IDW Power-2 wilayah Kalurahan dan Kapanewon.

### 2. Cakupan Periode, Kelengkapan Observasi, dan Satuan Milimeter (mm)
* **Rentang Waktu**: 2021–2025 (5 tahun observasi aktif).
* **Ketiadaan Data**: Tahun 2019, 2020, dan 2026 tidak tersedia pada API Satu Data Bantul.
* **Titik Pantau**:
  - 13 stasiun pengamatan historis penuh (2021–2025).
  - 9 pos pantau perluasan BPP di Kapanewon (aktif 2024–2025), total 22 stasiun unik.
* **Satuan**: Seluruh metrik menggunakan milimeter (`mm`), dengan pembedaan spesifik frekuensi `mm/bulan` (observasi bulanan) dan `mm/tahun` (akumulasi tahunan).

### 3. Konsistensi Angka antara Tabel, Grafik, Kartu Ringkasan, dan Popup
* **Sebelum Perbaikan**:
  - Terdapat tombol filter *"Semua Jenis"* (`selectedRainfallPeriodType === 'all'`).
  - Akibatnya, `overallMean` di kartu KPI menjumlahkan 1.320 observasi bulanan dengan 110 akumulasi tahunan, menghasilkan rata-rata cacat **258,98 mm** (bukan bulanan, bukan tahunan).
  - Grafik tren hanya memplot data bulanan, sedangkan tabel stasiun menjumlahkan kedua jenis record, menyebabkan inkonsistensi antara grafik dan tabel.
* **Setelah Perbaikan**:
  - Mode filter dikunci menjadi: `Bulanan (Observasi)` vs `Tahunan (Akumulasi)`.
  - Pada mode Bulanan: rata-rata = **139,7 mm/bln**, grafik memplot rata-rata bulanan, tabel menghitung observasi bulanan (maks 60 observasi per stasiun).
  - Pada mode Tahunan: rata-rata = **2.267,5 mm/thn**, grafik memplot akumulasi tahunan, tabel menghitung akumulasi 5 tahun (maks 5 observasi per stasiun).

### 4. Penanganan Bulan Kosong, Duplikasi, dan Nilai Ekstrem
* **Bulan Kosong / Kemarau**: Nilai 0.0 mm (nihil hujan) ditangani secara tepat pada bulan-bulan kering (Juli–September).
* **Nilai Ekstrem**: Nilai ekstrem tertinggi (misal 973,0 mm di Stasiun Barongan pada Februari 2022) dicatat dengan benar di kartu Ekstrem Tertinggi beserta identitas stasiun dan periodenya.
* **Duplikasi**: Normalisasi key komposit `stasiun|tahun|bulan|jenis_periode` di `RainfallDataService` menjamin tidak ada duplikasi data.

### 5. Perhitungan Agregasi Sesuai Definisi Data
* **Akumulasi Tahunan Resmi (Rata-rata Seluruh Stasiun)**:
  - 2021: **2.427,26 mm** (13 stasiun)
  - 2022: **3.098,28 mm** (13 stasiun — Puncak Tertinggi)
  - 2023: **1.256,90 mm** (13 stasiun — Anomali El Nino)
  - 2024: **2.106,17 mm** (22 stasiun)
  - 2025: **2.448,97 mm** (21 stasiun)
* **Rata-rata 5 Tahun**: **2.267,51 mm/tahun**.
* **Pola Musiman Bulanan (Januari s.d. Desember)**:
  - Puncak Basah: **Januari (383,28 mm/bln)**
  - Puncak Kering: **Agustus (18,40 mm/bln)**

### 6. Konsistensi Filter Tahun dan Wilayah
* **Filter Tahun**: Tombol filter tahun (Semua, 2021, 2022, 2023, 2024, 2025) tersinkronisasi mulus ke seluruh 3 grafik dan tabel stasiun.
* **Filter Wilayah**:
  - Pemilihan Kapanewon (misal Kapanewon Bambanglipuro) memfilter stasiun yang berlokasi di wilayah tersebut (`BPP Bambanglipuro`).
  - Pemilihan Kalurahan menampilkan notifikasi tata kelola data bahwa stasiun fisik tidak terikat ke tingkat Kalurahan.

### 7 & 8. Asal Angka Kalurahan: Observasi Langsung vs Estimasi Spasial IDW
* **Status**: **100% ESTIMASI SPASIAL IDW POWER-2**.
* **Fakta Teknis**: Tidak ada stasiun pemantau hujan fisik di masing-masing 75 Kalurahan. Seluruh angka curah hujan tingkat Kalurahan pada peta, kartu wilayah, dan tabel integrasi adalah **estimasi interpolasi spasial matematis** berbasis jarak kuadrat terbalik dari titik representatif kalurahan ke 9 stasiun pemantau utama.
* **Transparansi Metodologi**: Label kartu wilayah secara eksplisit mencantumkan keterangan: `"Tahun [Tahun] · Estimasi IDW Spasial"`.

### 9. Larangan Menyalin Nilai tanpa Aturan Spasial
* **Status**: **TERBUKTI TIDAK ADA PENYALINAN ILEGAL**.
* Seluruh 75 Kalurahan memiliki koordinat representatif dan nilai IDW yang dihitung secara independen dalam `rainfall_area_estimates.json`. Nilai tidak disalin secara arbitrer antar wilayah.

---

## 3. INVESTIGASI KHUSUS: MULYODADI, SIDOMULYO, DAN SUMBERMULYO

### Perbandingan Data Aktual Tahun 2025:
| Tingkat Wilayah | Nama Wilayah | Curah Hujan Estimasi 2025 | Metode / Sumber |
|---|---|:---:|---|
| **Kapanewon** | **Bambanglipuro** | **2.496,19 mm** | IDW Power-2 (Centroid Kapanewon) |
| **Kalurahan** | **Mulyodadi** | **2.521,18 mm** | IDW Power-2 (Centroid Kalurahan) |
| **Kalurahan** | **Sidomulyo** | **2.493,33 mm** | IDW Power-2 (Centroid Kalurahan) |
| **Kalurahan** | **Sumbermulyo** | **2.486,97 mm** | IDW Power-2 (Centroid Kalurahan) |
| **Stasiun Fisik** | **BPP Bambanglipuro** | **2.642,50 mm** | Observasi Akumulasi Fisik Alat |

### Penjelasan Akar Masalah Ketidaksesuaian Historis:
1. **Mengapa Kartu Wilayah pernah menampilkan 2.496,19 mm?**  
   Angka `2.496,19 mm` adalah estimasi IDW untuk **Kapanewon Bambanglipuro**. Jika pada versi sebelumnya filter berada pada grain Kapanewon atau sistem melakukan fallback ke Kapanewon saat Kalurahan dipilih, angka Kapanewon (2.496,19 mm) tampil pada kartu. Pada implementasi saat ini, saat Kalurahan dipilih secara spesifik, kartu wilayah mengambil nilai Kalurahan yang tepat (`2.521,18 mm` untuk Mulyodadi, `2.493,33 mm` untuk Sidomulyo, dan `2.486,97 mm` untuk Sumbermulyo).
2. **Mengapa Tabel Tertentu menampilkan "Data Tidak Tersedia"?**  
   Di Menu Curah Hujan (`activeView === 'rainfall'`), tabel yang ada adalah **Tabel Stasiun Pemantau (Observasi Fisik)**. Karena stasiun tidak terikat ke batas Kalurahan, sistem secara ketat menampilkan pesan *"Data observasi stasiun tidak tersedia untuk Kalurahan ini (Hubungan stasiun ke Kalurahan belum tervalidasi secara resmi)"*. Tabel tersebut tidak menampilkan 2.496,19 mm karena tabel stasiun bukan tabel estimasi IDW Kalurahan.
3. **Kesimpulan**:  
   Perbedaan tersebut adalah **perbedaan grain dan domain data** (Observasi Fisik Stasiun vs Model Estimasi Spasial IDW Wilayah). Nilai tidak boleh dipaksakan disalin dari kartu ke tabel stasiun.

---

## 4. PERBAIKAN KODE YANG DILAKUKAN

| Lokasi File | Baris | Perubahan yang Diterapkan |
|---|---|---|
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L987 | Membatasi state `selectedRainfallPeriodType` hanya bernilai `'BULANAN' \| 'TAHUNAN'` (menghilangkan nilai `'all'`). |
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L1108–L1110 | Menghapus kondisi toleransi `selectedRainfallPeriodType === 'all'` pada filter record observasi stasiun. |
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L1276–L1331 | Memperbaiki komputasi `topPeriodInsight` agar menghitung data tahunan saat mode `TAHUNAN` aktif (mengeliminasi bug array kosong / 0.0 mm/bln). |
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L4021–L4061 | Menambahkan percabangan `isAnnual` pada `rainfall-trend-chart` agar memplot akumulasi tahunan saat mode Tahunan aktif. |
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L6093–L6102 | Menambahkan kotak panduan analitik edukatif pada alert empty-state ketika Kalurahan dipilih di Menu Curah Hujan. |
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L6140–L6150 | Menghapus tombol filter *"Semua Jenis"* dari antarmuka filter periode. |
| [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue) | L6205–L6208 | Menyesuaikan unit `mm/bln` vs `mm/thn` dan subtext kartu KPI Rata-rata Curah Hujan. |

---

## 5. HASIL PENGUJIAN & VALIDASI

1. **Vite Production Build**:
   ```text
   npm run build
   ✓ 1887 modules transformed.
   ✓ built in 1.29s (public/build/assets/app-l_8gSL-N.js: 246.62 kB)
   Status: BERHASIL TANPA ERROR
   ```
2. **PHPUnit Backend Suite**:
   ```text
   php artisan test
   Tests: 70 passed (1759 assertions)
   Duration: 13.96s
   Status: 100% PASSED
   ```
3. **Uji Validasi Angka Wilayah Pembanding (IDW 2025)**:
   - **Mulyodadi**: 2.521,18 mm (Tervalidasi di kartu wilayah & tabel integrasi)
   - **Sidomulyo**: 2.493,33 mm (Tervalidasi di kartu wilayah & tabel integrasi)
   - **Sumbermulyo**: 2.486,97 mm (Tervalidasi di kartu wilayah & tabel integrasi)
   - **Bambanglipuro (Kapanewon)**: 2.496,19 mm (Tervalidasi di kartu wilayah grain Kapanewon)
   - **Ngestiharjo (Kasihan)**: 2.188,40 mm (Tervalidasi)
   - **Trimulyo (Jetis)**: 2.383,65 mm (Tervalidasi)
   - **Srimulyo (Piyungan)**: 2.362,34 mm (Tervalidasi)
4. **Uji Filter Mode Periode**:
   - Mode Bulanan: Rata-rata 139,7 mm/bln, Puncak Periode: Januari, Grafik Tren: Garis bulanan.
   - Mode Tahunan: Rata-rata 2.267,5 mm/thn, Puncak Periode: Tahun 2022 (3.098,3 mm/thn), Grafik Tren: Garis akumulasi tahunan (2021: 2.427,3 mm; 2022: 3.098,3 mm; 2023: 1.256,9 mm; 2024: 2.106,2 mm; 2025: 2.449,0 mm).
   - Seluruh metrik KPI, grafik, dan tabel kini 100% konsisten.

---
*Laporan Audit dan Perbaikan Tahap 4B selesai disusun dan kode telah siap di lingkungan kerja.*
