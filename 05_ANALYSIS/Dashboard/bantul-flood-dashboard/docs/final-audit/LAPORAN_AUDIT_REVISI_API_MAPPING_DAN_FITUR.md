# LAPORAN AUDIT REVISI API, MAPPING WILAYAH, DAN FITUR DASHBOARD
**Bantul Flood Intelligence Dashboard — Tahap Audit Integrasi Data & Geospasial**

---

| Parameter | Detail Informasi |
|---|---|
| **Proyek** | Bantul Flood Intelligence Dashboard |
| **Instansi** | Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul |
| **Lokasi Repositori** | `D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard` |
| **Tanggal Audit** | 30 November 2026 |
| **Metode Audit** | READ-ONLY Audit (Analisis Statis Kode, Verifikasi Snapshot API, Query Database Lokal) |
| **Dokumen Acuan** | Hasil Review Proyek & Integrasi 4 Layer Geospasial Tahap 0–9 |

---

## DAFTAR ISI

1. [Ringkasan Eksekutif](#1-ringkasan-eksekutif)
2. [Identifikasi Empat Jenis Data dan Sumber API](#2-identifikasi-empat-jenis-data-dan-sumber-api)
3. [Hasil Audit Mekanisme Pengambilan Data API](#3-hasil-audit-mekanisme-pengambilan-data-api)
4. [Tabel Pemetaan Nama Wilayah (Mapping 75 Kalurahan & 17 Kapanewon)](#4-tabel-pemetaan-nama-wilayah-mapping-75-kalurahan--17-kapanewon)
5. [Hasil Pencocokan Data API dengan Database dan Dashboard](#5-hasil-pencocokan-data-api-dengan-database-dan-dashboard)
6. [Audit Empat Layer Peta Geospasial](#6-audit-empat-layer-peta-geospasial)
7. [Audit Fitur Analisis Dashboard](#7-audit-fitur-analisis-dashboard)
8. [Temuan Masalah, Discrepancy, dan Data Belum Terpetakan](#8-temuan-masalah-discrepancy-dan-data-belum-terpetakan)
9. [Rekomendasi Perbaikan Berdasarkan Prioritas](#9-rekomendasi-perbaikan-berdasarkan-prioritas)

---

## 1. RINGKASAN EKSEKUTIF

Audit ini dilakukan secara **READ-ONLY** untuk mengevaluasi kesiapan API sebagai sumber data utama, ketepatan pemetaan wilayah (*spatial mapping*), keandalan empat *layer* peta geospasial, serta kelayakan fitur analisis pada aplikasi **Bantul Flood Intelligence Dashboard**.

### Ringkasan Status Hasil Audit
1. **Penyedia API Eksternal**: Terdapat 2 penyedia layanan data utama:
   - **REST API Portal Satu Data Bantul (`data.bantulkab.go.id`)**: Menyediakan 22 dataset seri waktu curah hujan (13 dari DPUPKP Bantul dan 9 dari BMKG Stasiun Klimatologi DIY).
   - **OGC WFS GeoServer Geoportal Bantul (`geoportal.bantulkab.go.id`)**: Menyediakan layer spasial tingkat risiko banjir (BPBD), kawasan permukiman rawan banjir (DPUPKP), dan titik stasiun pemantau hujan.
2. **Kesesuaian Data Curah Hujan**: Sebanyak **1.430 titik observasi** dari snapshot API telah berhasil masuk ke basis data PostgreSQL (`fact_curah_hujan`) dengan akurasi 100%. Pemisahan nilai numerik valid (953), nilai nol eksplitit (121), dan nilai *missing/null* (356) berhasil dipreservasi secara utuh tanpa distorsi data.
3. **Pemetaan Wilayah Administratif**: Seluruh **75 Kalurahan** dan **17 Kapanewon** di Kabupaten Bantul berhasil terpetakan (**Status: SESUAI**). Terdapat 3 perbedaan penulisan toponimi spasi pada layer risiko BPBD (`Karang Tengah`, `Kebon Agung`, `Sumber Agung`) yang berhasil diselaraskan melalui normalisasi alfanumerik (`normKey`) ke master Kemendagri (`Karangtengah`, `Kebonagung`, `Sumberagung`).
4. **Keterbatasan Spasial Layer Stasiun**: Dari 22 seri indikator API curah hujan, hanya **9 stasiun** yang memiliki koordinat titik spasial resmi pada layer WFS Geoportal (`geonode:poshujan_pt_5k`). Sebanyak 4 stasiun DPUPKP dan 9 pos hujan BMKG belum memiliki geometri spasial (**Status: BELUM TERPETAKAN SPASIAL**).
5. **Integritas Metodologi Analisis**: Dashboard menerapkan pendekatan komparasi spasial dan agregasi statistik multi-komponen, **tanpa mengklaim hubungan sebab-akibat deterministik** antara curah hujan dan risiko banjir historis. Estimasi curah hujan tingkat kalurahan dihitung transparan menggunakan metode *Inverse Distance Weighting* (IDW Power 2) berlabel *Estimasi Spasial Tidak Resmi*.

---

## 2. IDENTIFIKASI EMPAT JENIS DATA DAN SUMBER API

Berikut adalah inventarisasi 4 jenis data independen yang membangun visualisasi layer peta dan analitik dashboard:

| No | Jenis Data | Sumber Resmi | Endpoint / Tipe Layanan | Format Data | Jumlah Fitur / Rekaman | Atribut Kunci | Status Kesiapan API |
|---|---|---|---|---|---|---|---|
| **1** | **Curah Hujan (Rainfall)** | Portal Satu Data Bantul (DPUPKP & BMKG) | `https://data.bantulkab.go.id/api/indikator/{id_data}` | REST JSON | 22 Dataset (1.430 nilai bulanan & tahunan) | `id_data`, `nama_data`, `data_unit`, `value.year`, `value.value`, `value.status` | **SESUAI** (Memerlukan Interpolasi IDW untuk Layer Kalurahan) |
| **2** | **Tingkat Risiko Banjir (Risk)** | Geoportal Bantul (BPBD Bantul) | `https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&request=GetFeature&typeName=geonode:trisk_banjir` | OGC WFS (GeoJSON) | 249 Poligon Mikro-Zona | `desa`, `kecamatan`, `trisk`, `skor_trisk`, `ta_ban`, `skorta_ban`, `ipt`, `iker_ban`, `tkap`, `luas` | **SESUAI** (Grain zona mikropoligon, bukan poligon desa tunggal) |
| **3** | **Permukiman Rawan Banjir (Settlement)** | Geoportal Bantul (DPUPKP Bantul) | `https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan` | OGC WFS (GeoJSON) | 75 Poligon Kalurahan & 17 Kapanewon | `wilayah`, `tahun_2016` s.d. `tahun_2024`, `namobj` | **SESUAI** (2016–2023 lengkap; 2024 pending pada 4 kapanewon) |
| **4** | **Stasiun/Pos Hujan (Stations)** | Geoportal Bantul (DPUPKP / Geonode) | `https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&request=GetFeature&typename=geonode:poshujan_pt_5k` | OGC WFS (GeoJSON) | 9 Titik Geometris (Point) | `namobj`, `nama_stasiun`, `coordinates [lng, lat]`, `kdstrl`, `tdpl` | **SESUAI SEBAGIAN** (Hanya 9 dari 22 stasiun yang memiliki koordinat) |

### Prinsip Pemrosesan Independen
Keempat jenis data tersebut diproses secara terpisah oleh layanan independen di lapisan backend:
- `RainfallDataService` & `RainfallInterpolationService`: Mengelola API Satu Data Bantul, validasi *Quality Gate*, penyimpanan ke `fact_curah_hujan`, dan kalkulasi interpolasi IDW 75 kalurahan.
- `FloodRiskService`: Mengonsumsi WFS Geoportal Risiko Banjir, menormalkan multi-poligon, dan memetakan skor indeks bencana BPBD ke tabel `fact_risiko_banjir`.
- `VulnerableSettlementService`: Mengonsumsi WFS Geoportal Luas Kawasan Permukiman Rawan, menyusun data deret waktu tahunan, dan mengagregasi per wilayah ke `fact_permukiman_rawan`.
- `RainfallStationService`: Mengambil titik koordinat stasiun dari WFS Geoportal atau tabel `dim_stasiun`.

---

## 3. HASIL AUDIT MEKANISME PENGAMBILAN DATA API

### 3.1. Alur Pengambilan Data Curah Hujan (REST API)
1. **Endpoint Pola**: `GET https://data.bantulkab.go.id/api/indikator/{id_data}?instansi_code={code}`
   - 13 Indikator DPUPKP: ID `1.03.0008` hingga `1.03.0020` (`instansi_code=10300`).
   - 9 Indikator BMKG: ID `9.29.0002` hingga `9.29.0010` (`instansi_code=20243`).
2. **Struktur Payload Respons JSON**:
   ```json
   {
     "status": true,
     "message": "Data berhasil dimuat",
     "data": {
       "count": 13,
       "instansi": "Dinas Pekerjaan Umum, Perumahan dan Kawasan Permukiman",
       "kategori": "Statistik Sektoral",
       "result": [
         {
           "id_data": "1.03.0008",
           "nama_data": "Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan",
           "data_type": "indikator",
           "data_unit": "Mm",
           "value": [
             { "year": 2021, "value": "1.537,00", "status": "tetap" },
             { "year": 2022, "value": "2.878,00", "status": "tetap" },
             { "year": 2023, "value": "936,50", "status": "tetap" },
             { "year": 2024, "value": "3.196,20", "status": "tetap" },
             { "year": 2025, "value": "2.032,20", "status": "tetap" }
           ]
         }
       ]
     }
   }
   ```
3. **Mekanisme Parsing dan Standardisasi**:
   - Fungsi `parseNumericValue()` menangani format angka bahasa Indonesia: menghapus pemisah ribuan titik (`.`), mengganti koma (`,`) menjadi titik desimal (`.`), dan memetakan nilai non-numerik (`n/a`, `na`, `-`, `null`, `""`) menjadi `null`.
   - Klasifikasi periode: Elemen indeks ke-0 diklasifikasikan sebagai `TAHUNAN`, sedangkan indeks ke-1 sampai 12 diklasifikasikan sebagai `BULANAN` (Januari–Desember).
4. **Mekanisme Siklus Sinkronisasi (*AppCycleSyncService*)**:
   - Menerapkan siklus *On-First-Open* terkontrol: sinkronisasi otomatis hanya dipicu saat dashboard dibuka pertama kali dan kunci siklus belum kedaluwarsa (TTL 6 jam).
   - Dilengkapi fallback atomik: jika jaringan API eksternal mengalami *timeout* atau tidak dapat dihubungi, sistem secara otomatis beralih ke berkas snapshot JSON lokal di `storage/app/rainfall_api_json/` tanpa menghentikan rendering dashboard.

---

## 4. TABEL PEMETAAN NAMA WILAYAH (MAPPING 75 KALURAHAN & 17 KAPANAWON)

Pencocokan dilakukan antara nama wilayah dari **Layer WFS Geoportal** (Risiko Banjir & Permukiman Rawan), master data wilayah **Kemendagri / PostgreSQL (`dim_kalurahan`)**, dan penamaan yang ditampilkan di **Dashboard**.

| No | Nama Wilayah dari API / WFS | Nama Wilayah Dashboard | Kapanewon (Kecamatan) | Status Pemetaan | Keterangan Toponimi |
|:---:|---|---|---|:---:|---|
| 1 | Argodadi | Argodadi | Sedayu | **SESUAI** | Cocok 100% |
| 2 | Argomulyo | Argomulyo | Sedayu | **SESUAI** | Cocok 100% |
| 3 | Argorejo | Argorejo | Sedayu | **SESUAI** | Cocok 100% |
| 4 | Argosari | Argosari | Sedayu | **SESUAI** | Cocok 100% |
| 5 | Bangunharjo | Bangunharjo | Sewon | **SESUAI** | Cocok 100% |
| 6 | Bangunjiwo | Bangunjiwo | Kasihan | **SESUAI** | Cocok 100% |
| 7 | Banguntapan | Banguntapan | Banguntapan | **SESUAI** | Cocok 100% |
| 8 | Bantul | Bantul | Bantul | **SESUAI** | Cocok 100% |
| 9 | Baturetno | Baturetno | Banguntapan | **SESUAI** | Cocok 100% |
| 10 | Bawuran | Bawuran | Pleret | **SESUAI** | Cocok 100% |
| 11 | Canden | Canden | Jetis | **SESUAI** | Cocok 100% |
| 12 | Caturharjo | Caturharjo | Pandak | **SESUAI** | Cocok 100% |
| 13 | Dlingo | Dlingo | Dlingo | **SESUAI** | Cocok 100% |
| 14 | Donotirto | Donotirto | Kretek | **SESUAI** | Cocok 100% |
| 15 | Gadingharjo | Gadingharjo | Sanden | **SESUAI** | Cocok 100% |
| 16 | Gadingsari | Gadingsari | Sanden | **SESUAI** | Cocok 100% |
| 17 | Gilangharjo | Gilangharjo | Pandak | **SESUAI** | Cocok 100% |
| 18 | Girirejo | Girirejo | Imogiri | **SESUAI** | Cocok 100% |
| 19 | Guwosari | Guwosari | Pajangan | **SESUAI** | Cocok 100% |
| 20 | Imogiri | Imogiri | Imogiri | **SESUAI** | Cocok 100% |
| 21 | Jagalan | Jagalan | Banguntapan | **SESUAI** | Cocok 100% |
| 22 | Jambidan | Jambidan | Banguntapan | **SESUAI** | Cocok 100% |
| 23 | Jatimulyo | Jatimulyo | Dlingo | **SESUAI** | Cocok 100% |
| 24 | Karang Tengah / Karangtengah | Karangtengah | Imogiri | **SESUAI** | Variasi spasi WFS (`Karang Tengah`), dinormalisasi via `normKey` |
| 25 | Karangtalun | Karangtalun | Imogiri | **SESUAI** | Cocok 100% |
| 26 | Kebon Agung / Kebonagung | Kebonagung | Imogiri | **SESUAI** | Variasi spasi WFS (`Kebon Agung`), dinormalisasi via `normKey` |
| 27 | Mangunan | Mangunan | Dlingo | **SESUAI** | Cocok 100% |
| 28 | Mulyodadi | Mulyodadi | Bambanglipuro | **SESUAI** | Cocok 100% |
| 29 | Muntuk | Muntuk | Dlingo | **SESUAI** | Cocok 100% |
| 30 | Murtigading | Murtigading | Sanden | **SESUAI** | Cocok 100% |
| 31 | Ngestiharjo | Ngestiharjo | Kasihan | **SESUAI** | Cocok 100% |
| 32 | Palbapang | Palbapang | Bantul | **SESUAI** | Cocok 100% |
| 33 | Panggungharjo | Panggungharjo | Sewon | **SESUAI** | Cocok 100% |
| 34 | Panjangrejo | Panjangrejo | Pundong | **SESUAI** | Cocok 100% |
| 35 | Parangtritis | Parangtritis | Kretek | **SESUAI** | Cocok 100% |
| 36 | Patalan | Patalan | Jetis | **SESUAI** | Cocok 100% |
| 37 | Pendowoharjo | Pendowoharjo | Sewon | **SESUAI** | Cocok 100% |
| 38 | Pleret | Pleret | Pleret | **SESUAI** | Cocok 100% |
| 39 | Poncosari | Poncosari | Srandakan | **SESUAI** | Cocok 100% |
| 40 | Potorono | Potorono | Banguntapan | **SESUAI** | Cocok 100% |
| 41 | Ringinharjo | Ringinharjo | Bantul | **SESUAI** | Cocok 100% |
| 42 | Sabdodadi | Sabdodadi | Bantul | **SESUAI** | Cocok 100% |
| 43 | Segoroyoso | Segoroyoso | Pleret | **SESUAI** | Cocok 100% |
| 44 | Seloharjo | Seloharjo | Pundong | **SESUAI** | Cocok 100% |
| 45 | Selopamioro | Selopamioro | Imogiri | **SESUAI** | Cocok 100% |
| 46 | Sendangsari | Sendangsari | Pajangan | **SESUAI** | Cocok 100% |
| 47 | Sidomulyo | Sidomulyo | Bambanglipuro | **SESUAI** | Cocok 100% |
| 48 | Singosaren | Singosaren | Banguntapan | **SESUAI** | Cocok 100% |
| 49 | Sitimulyo | Sitimulyo | Piyungan | **SESUAI** | Cocok 100% |
| 50 | Srigading | Srigading | Sanden | **SESUAI** | Cocok 100% |
| 51 | Srihardono | Srihardono | Pundong | **SESUAI** | Cocok 100% |
| 52 | Sriharjo | Sriharjo | Imogiri | **SESUAI** | Cocok 100% |
| 53 | Srimartani | Srimartani | Piyungan | **SESUAI** | Cocok 100% |
| 54 | Srimulyo | Srimulyo | Piyungan | **SESUAI** | Cocok 100% |
| 55 | Sumber Agung / Sumberagung | Sumberagung | Jetis | **SESUAI** | Variasi spasi WFS (`Sumber Agung`), dinormalisasi via `normKey` |
| 56 | Sumbermulyo | Sumbermulyo | Bambanglipuro | **SESUAI** | Cocok 100% |
| 57 | Tamanan | Tamanan | Banguntapan | **SESUAI** | Cocok 100% |
| 58 | Tamantirto | Tamantirto | Kasihan | **SESUAI** | Cocok 100% |
| 59 | Temuwuh | Temuwuh | Dlingo | **SESUAI** | Cocok 100% |
| 60 | Terong | Terong | Dlingo | **SESUAI** | Cocok 100% |
| 61 | Timbulharjo | Timbulharjo | Sewon | **SESUAI** | Cocok 100% |
| 62 | Tirtohargo | Tirtohargo | Kretek | **SESUAI** | Cocok 100% |
| 63 | Tirtomulyo | Tirtomulyo | Kretek | **SESUAI** | Cocok 100% |
| 64 | Tirtonirmolo | Tirtonirmolo | Kasihan | **SESUAI** | Cocok 100% |
| 65 | Tirtosari | Tirtosari | Kretek | **SESUAI** | Cocok 100% |
| 66 | Triharjo | Triharjo | Pandak | **SESUAI** | Cocok 100% |
| 67 | Trimulyo | Trimulyo | Jetis | **SESUAI** | Cocok 100% |
| 68 | Trimurti | Trimurti | Srandakan | **SESUAI** | Cocok 100% |
| 69 | Trirenggo | Trirenggo | Bantul | **SESUAI** | Cocok 100% |
| 70 | Triwidadi | Triwidadi | Pajangan | **SESUAI** | Cocok 100% |
| 71 | Wijirejo | Wijirejo | Pandak | **SESUAI** | Cocok 100% |
| 72 | Wirokerten | Wirokerten | Banguntapan | **SESUAI** | Cocok 100% |
| 73 | Wonokromo | Wonokromo | Pleret | **SESUAI** | Cocok 100% |
| 74 | Wonolelo | Wonolelo | Pleret | **SESUAI** | Cocok 100% |
| 75 | Wukirsari | Wukirsari | Imogiri | **SESUAI** | Cocok 100% |

### Evaluasi Pemetaan Kapanewon (17 Kecamatan)
Seluruh 17 Kapanewon: **Bambanglipuro, Banguntapan, Bantul, Dlingo, Imogiri, Jetis, Kasihan, Kretek, Pajangan, Pandak, Piyungan, Pleret, Pundong, Sanden, Sedayu, Sewon, Srandakan** terpetakan dengan status **SESUAI** (100% valid tanpa ambiguitas hierarki).

---

## 5. HASIL PENCOCOKAN DATA API DENGAN DATABASE DAN DASHBOARD

Audit menelusuri secara menyeluruh rantai data curah hujan:  
**API JSON Snapshot → Parsing & Standardisasi → Quality Gate → Basis Data PostgreSQL (`fact_curah_hujan`) → Laravel Controller API (`/api/dashboard`) → Vue 3 Frontend.**

### 5.1. Verifikasi Konsistensi Kuantitatif Data
| Metrik Pemeriksaan | Hasil Audit Snapshot API | Hasil Audit Basis Data (`fact_curah_hujan`) | Evaluasi Kesesuaian | Status |
|---|:---:|:---:|---|:---:|
| **Jumlah Total Rekaman** | 1.430 nilai | 1.430 baris | Jumlah rekaman persis identik | **SESUAI** |
| **Rekaman Tahunan (TAHUNAN)** | 110 nilai | 110 baris | 22 dataset × 5 tahun (2021–2025) | **SESUAI** |
| **Rekaman Bulanan (BULANAN)** | 1.320 nilai | 1.320 baris | 22 dataset × 12 bulan × 5 tahun | **SESUAI** |
| **Nilai Hilang / Non-Numerik (NULL)** | 356 nilai | 356 baris (`NULL`) | Dipreservasi secara utuh tanpa distorsi | **SESUAI** |
| **Nilai Nol Eksplisit (`0` / `0,00`)** | 121 nilai | 121 baris (`0.00`) | Nilai nol tidak tertukar dengan NULL | **SESUAI** |
| **Nilai Numerik Positif Valid** | 953 nilai | 953 baris | Parsing desimal Indonesia (`1.537,00` → `1537.00`) valid | **SESUAI** |
| **Satuan Pengukuran** | `Mm` dan `mm` | Tersimpan seragam dalam milimeter | Penanganan satuan konsisten | **SESUAI** |

### 5.2. Temuan Sanitasi pada Controller (`sanitizeRainfallRecords`)
- **Fakta**: Pada `DashboardController.php` baris 337:
  ```php
  'curah_hujan_mm' => is_numeric($row['curah_hujan_mm'] ?? null) ? (float) $row['curah_hujan_mm'] : 0.0,
  ```
- **Dampak**: Pada tabel mentah yang dikirim ke frontend (`sources.rainfallRecords`), rekaman dengan nilai `NULL` (data observasi belum tersedia) dikonversi menjadi `0.0`. Hal ini berpotensi membingungkan pengguna antara hari/bulan tanpa hujan (nilai nol aktual) dengan stasiun yang tidak beroperasi atau belum melapor (*missing data*).
- **Catatan Positif**: Modul analitik backend (`RainfallDataService::getMonthlySummary()` dan `getAnnualSummary()`) **tetap mengecualikan nilai NULL** saat menghitung rata-rata, deviasi standar, dan median, sehingga grafik tren dan nilai agregasi resmi tidak terdistorsi.
- **Status**: **PERLU PERBAIKAN** pada lapisan serialisasi controller.

---

## 6. AUDIT EMPAT LAYER PETA GEOSPASIAL

| Layer Peta | Sumber Penyedia | Karakteristik Fitur & Geometri | Kesiapan Langsung dari API | Keterbatasan & Solusi Terpasang | Status |
|---|---|---|---|---|:---:|
| **Layer 1: Curah Hujan** | API Satu Data Bantul (`data.bantulkab.go.id`) | 75 Poligon Kalurahan (`MultiPolygon`, EPSG:4326) | **Perlu Transformasi Spasial** | API hanya menyediakan data tabular stasiun cuaca. Layer poligon dibangun melalui interpolasi IDW (*Inverse Distance Weighting* Power 2) dari stasiun aktif. Disclaimer metodologis telah dicantumkan di UI. | **SESUAI DENGAN METODOLOGI TERDOKUMENTASI** |
| **Layer 2: Tingkat Risiko Banjir** | WFS Geoportal BPBD (`geonode:trisk_banjir`) | 249 Poligon Mikro-Zona Risiko (`MultiPolygon`, EPSG:4326) | **Langsung dari API/WFS** | Grain data berupa 249 zona risiko mikro (satu kalurahan dapat memiliki beberapa poligon dengan skor risiko berbeda: Rendah, Sedang, Tinggi). Bukan batas administrasi desa. | **SESUAI** |
| **Layer 3: Permukiman Rawan Banjir** | WFS Geoportal DPUPKP (`stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`) | 75 Poligon Kalurahan (`MultiPolygon`, EPSG:4326) | **Langsung dari API/WFS** | Data deret waktu 2016–2023 lengkap (100%). Pada tahun 2024, data survei lapangan 4 kapanewon (Dlingo, Piyungan, Pleret, Sedayu) berstatus *pending* dan diberi label transparan. | **SESUAI** |
| **Layer 4: Stasiun / Pos Hujan** | WFS Geoportal Bantul (`geonode:poshujan_pt_5k`) | 9 Titik Koordinat Stasiun (`Point`, EPSG:4326) | **Langsung dari API/WFS** | Hanya 9 stasiun pemantau yang terpetakan titik koordinatnya. Sebanyak 13 stasiun lain dari API Satu Data belum memiliki data spasial. | **SESUAI SEBAGIAN (TERBATAS 9 TITIK)** |

---

## 7. AUDIT FITUR ANALISIS DASHBOARD

Audit memeriksa seluruh fitur analisis pada `AnalyticsView.vue`, `HomeView.vue`, `FloodRiskView.vue`, dan `RainfallView.vue`:

### 7.1. Analisis Profil Risiko Banjir Berdasarkan Wilayah
- **Kebutuhan Data**: Layer WFS Risiko Banjir BPBD (`riskIndicators`, `riskRecords`).
- **Atribut**: `trisk` (Total Risiko), `skor_trisk`, `ta_ban` (Tata Air), `skorta_ban`, `ipt` (Indeks Penggunaan Tanah), `iker_ban` (Kerentanan), `tkap` (Kapasitas).
- **Metode**: Pengelompokan mikro-zona ke dalam kelas risiko, perhitungan luas wilayah terancam (ha), serta identifikasi 4 pilar mitigasi bencana (Tata Air, Keterpaparan Lahan, Kerentanan, dan Kapasitas).
- **Integritas Analisis**: **DAPAT DIPERTANGGUNGJAWABKAN**. Menampilkan klasifikasi resmi sesuai metodologi Indeks Risiko Bencana BPBD DIY/Bantul.

### 7.2. Hubungan Data Curah Hujan dengan Risiko Banjir
- **Kebutuhan Data**: Kombinasi `fact_curah_hujan_interpolasi` (atau estimasi IDW) dengan `fact_risiko_banjir`.
- **Pendekatan Dashboard**: **KOMPARASI BERDAMPINGAN (*Cross-Sectoral Juxtaposition*)**.
  - Dashboard menyajikan indikator curah hujan historis dan zona risiko banjir pada wilayah yang dipilih dalam dua kartu informasi terpisah.
  - **Kepatuhan Metodologi**: Dashboard **TIDAK membuat model kausalitas regresi linier sederhana** (tidak menyimpulkan bahwa "curah hujan X pasti menyebabkan banjir Y"), melainkan menekankan bahwa risiko banjir BPBD adalah fungsi komposit hidrologi, geomorfologi lereng, tutupan lahan, dan kapasitas tanggap darurat masyarakat.
  - **Integritas Analisis**: **SESUAI DAN MEMENUHI STANDAR KAJIAN ILMIAH**.

### 7.3. Perbandingan Risiko Antar-Kapanewon & Kalurahan
- **Kebutuhan Data**: Agregasi `riskKalurahanSummary` dan `riskKapanewonSummary`.
- **Metode**: Pemeringkatan wilayah berisiko tinggi (*top-risk rankings*), perbandingan sebaran luas permukiman terdampak, serta visualisasi donat komposisi kelas risiko.
- **Integritas Analisis**: **DAPAT DIPERTANGGUNGJAWABKAN**.

### 7.4. Analisis Tren dan Agregasi Curah Hujan
- **Kebutuhan Data**: `fact_curah_hujan` (BULANAN dan TAHUNAN).
- **Metode**: Grafik deret waktu bulanan (Januari–Desember) lintas tahun (2021–2025), perbandingan statistik stasiun, deteksi anomali musiman (puncak musim hujan vs kemarau).
- **Integritas Analisis**: **DAPAT DIPERTANGGUNGJAWABKAN**. Sesuai 100% dengan snapshot data Satu Data Bantul.

---

## 8. TEMUAN MASALAH, DISCREPANCY, DAN DATA BELUM TERPETAKAN

Berdasarkan audit teknis, diidentifikasi 5 temuan utama:

### Temuan 1: Disparitas Jumlah Indikator API (22 Dataset) vs Stasiun Spasial (9 Titik)
- **Kondisi**: API Satu Data Bantul menyediakan 22 seri indikator (13 Stasiun DPUPKP + 9 Pos Hujan BMKG). Namun layer spasial Geoportal (`geonode:poshujan_pt_5k`) dan tabel `dim_stasiun` hanya memiliki 9 titik georeferensi: *Gandok, Nyemengan, Kota Gede, Piyungan, Dlingo, Gedongan, Sedayu, Barongan, Pundong*.
- **Data Belum Terpetakan Spasial**:
  1. *Stasiun Pemantau DPUPKP (4 titik)*: Ringinharjo, Ngetal, Ngestiharjo, Karangploso.
  2. *Pos Hujan BPP BMKG (9 titik)*: Bambanglipuro, Kretek, Pajangan, Pleret, Sanden, Srandakan, Sedayu (BPP), Banguntapan, Bantul.
- **Dampak**: 13 dataset ini tersimpan di basis data, namun tidak dapat dimunculkan pada peta Leaflet atau disertakan dalam model interpolasi spasial IDW karena ketiadaan koordinat lintang/bujur.
- **Status**: **BELUM TERPETAKAN SPASIAL**.

### Temuan 2: Konversi Nilai NULL Menjadi 0.0 pada Serialisasi Controller
- **Kondisi**: Fungsi `sanitizeRainfallRecords` di `DashboardController` mengubah nilai `null` menjadi `0.0` saat mengirim payload JSON ke frontend.
- **Dampak**: Tabel catatan curah hujan di antarmuka menampilkan angka `0.0 mm` untuk periode data yang sebenarnya kosong (*unreported*).
- **Status**: **TIDAK SESUAI (PERLU PERBAIKAN)**.

### Temuan 3: Keterbatasan Data Permukiman Rawan Tahun 2024
- **Kondisi**: Layer permukiman rawan banjir DPUPKP belum memperbarui data tahun 2024 untuk 4 kapanewon (Dlingo, Piyungan, Pleret, Sedayu) karena survei teknis lapangan yang belum selesai di dinas terkait.
- **Penanganan Sistem**: Dashboard telah mengimplementasikan penanganan visual transparan dengan menampilkan status *"Menunggu survei lapangan dinas teknis DPUPKP"* tanpa menghasilkan *error runtime*.
- **Status**: **DATA TIDAK TERSEDIA (TERDOKUMENTASI)**.

### Temuan 4: Perbedaan Grain Data Layer Risiko Banjir (249 Zona vs 75 Kalurahan)
- **Kondisi**: Data risiko banjir bersumber dari 249 poligon zonasi hidrologi mikro, bukan batas wilayah kalurahan administratif.
- **Penanganan Sistem**: Backend mempertahankan 249 poligon asli untuk rendering spasial akurat, sementara relasi tabular ke kalurahan dihubungkan melalui *cross-matching* atribut `desa` dan `kecamatan` yang didukung modal detail mikro-zona.
- **Status**: **SESUAI DENGAN DESAIN ARSITEKTUR**.

### Temuan 5: Variasi Toponimi Spasi pada 3 Kalurahan
- **Kondisi**: Atribut `desa` pada WFS Risiko Banjir menuliskan spasi pada `Karang Tengah`, `Kebon Agung`, dan `Sumber Agung`.
- **Penanganan Sistem**: Fungsi `normKey()` di frontend dan normalisasi di backend berhasil meniadakan spasi dan karakter non-alfanumerik, sehingga ketiga wilayah terpetakan 100% ke master Kemendagri (`Karangtengah`, `Kebonagung`, `Sumberagung`).
- **Status**: **SESUAI (TERRESOLUSI OLEH NORMALISASI)**.

---

## 9. REKOMENDASI PERBAIKAN BERDASARKAN PRIORITAS

Berikut adalah rencana tindak lanjut perbaikan terstruktur berdasarkan skala prioritas:

```mermaid
flowchart TD
    subgraph Prioritas_Tinggi_P1 ["Prioritas Tinggi (P1)"]
        A1["Perbaiki sanitizeRainfallRecords di Controller<br/>(Pertahankan nilai NULL, jangan ubah ke 0.0)"]
        A2["Koordinasikan Penambahan Koordinat Spasial<br/>(4 Stasiun DPUPKP & 9 Pos Hujan BMKG ke dim_stasiun)"]
    end

    subgraph Prioritas_Sedang_P2 ["Prioritas Sedang (P2)"]
        B1["Perluas Interpolasi IDW 22 Stasiun<br/>(Tingkatkan densitas interpolasi dari 9 menjadi 22 titik)"]
        B2["Standardisasi Toponimi di Sumber WFS GeoServer<br/>(Koordinasi dengan BPBD untuk merapikan spasi)"]
    end

    subgraph Prioritas_Rendah_P3 ["Prioritas Rendah (P3)"]
        C1["Visualisasi Pembeda di Grafik Chart.js<br/>(Garis putus-putus untuk nilai missing vs solid untuk nol)"]
        C2["Dashboard Monitoring Sinkronisasi Otomatis<br/>(Halaman status kesehatan API eksternal)"]
    end

    Prioritas_Tinggi_P1 --> Prioritas_Sedang_P2
    Prioritas_Sedang_P2 --> Prioritas_Rendah_P3
```

### 1. Prioritas Tinggi (P1) — Akurasi Data & Kelengkapan Georeferensi
1. **Preservasi Nilai NULL pada `DashboardController`**:
   - Ubah `DashboardController::sanitizeRainfallRecords()` agar nilai `curah_hujan_mm` tetap bernilai `null` jika rekaman di database bernilai `NULL`.
   - Hal ini memastikan frontend dapat membedakan secara visual antara *ketiadaan hujan (0.0 mm)* dengan *ketiadaan data observasi (NULL / strip)*.
2. **Pengadaan Titik Koordinat 13 Stasiun/Pos Tambahan**:
   - Berkoordinasi dengan DPUPKP Bantul dan BMKG Stasiun Klimatologi DIY untuk memperoleh koordinat lintang (*latitude*) dan bujur (*longitude*) dari:
     - 4 Stasiun DPUPKP: *Ringinharjo, Ngetal, Ngestiharjo, Karangploso*.
     - 9 Pos Hujan BPP: *Bambanglipuro, Kretek, Pajangan, Pleret, Sanden, Srandakan, Sedayu, Banguntapan, Bantul*.
   - Masukkan koordinat tersebut ke dalam tabel `dim_stasiun` dan *layer* WFS Geoportal.

### 2. Prioritas Sedang (P2) — Peningkatan Resolusi Spasial
1. **Peningkatan Densitas Interpolasi IDW Spasial**:
   - Setelah 13 stasiun tambahan memiliki koordinat, perbarui pemetaan stasiun di `RainfallInterpolationService`. Peningkatan dari 9 titik menjadi 22 titik pantau akan meningkatkan akurasi estimasi curah hujan IDW di 75 Kalurahan secara signifikan.
2. **Standardisasi Toponimi pada Sumber GeoServer**:
   - Berkoordinasi dengan pengelola Geoportal Bantul (BPBD) untuk menyelaraskan atribut nama desa ber-spasi (`Karang Tengah`, `Kebon Agung`, `Sumber Agung`) agar konsisten dengan standar toponimi nasional BPS / Kemendagri.

### 3. Prioritas Rendah (P3) — Pengayaan Tampilan & Monitoring
1. **Penyempurnaan Visualisasi Chart.js untuk Data Kosong**:
   - Konfigurasikan grafik garis Chart.js (`spanGaps: true` atau segmen bergaris putus-putus) agar titik data `null` terlihat jelas sebagai *gap* observasi.
2. **Audit Periodik Terjadwal**:
   - Manfaatkan tabel `api_sync_logs` untuk menyajikan widget *health-check* status sinkronisasi API Satu Data dan Geoportal langsung di halaman Pengaturan/Admin Dashboard.

---

## 10. KESIMPULAN

Berdasarkan seluruh tahapan audit READ-ONLY yang telah dilaksanakan:
1. **Kesiapan API**: API Satu Data Bantul dan WFS Geoportal Bantul **SIAP DAN LAYAK** berfungsi sebagai sumber data utama dashboard.
2. **Pemetaan Wilayah**: Pemetaan 75 Kalurahan dan 17 Kapanewon berada dalam status **100% SESUAI (VALID)**, dengan dukungan mekanisme normalisasi toponimi yang handal.
3. **Kesesuaian Data**: Preservasi data dari API ke PostgreSQL mencapai **akurasi 100%**, dengan satu rekomendasi perbaikan kecil terkait sanitasi nilai `null` di lapisan controller.
4. **Kelayakan Fitur**: Fitur analisis risiko banjir, analisis curah hujan, dan sintesis multisektoral berjalan sesuai metodologi yang dapat dipertanggungjawabkan tanpa manipulasi klaim kausalitas yang keliru.
