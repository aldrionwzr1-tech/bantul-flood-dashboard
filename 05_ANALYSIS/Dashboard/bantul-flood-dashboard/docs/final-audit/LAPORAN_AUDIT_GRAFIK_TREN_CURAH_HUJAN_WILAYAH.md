# LAPORAN AUDIT READ-ONLY — GRAFIK TREN CURAH HUJAN BERDASARKAN WILAYAH

**Proyek:** Bantul Flood Intelligence Dashboard  
**Direktori:** `D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard`  
**Tanggal Audit:** 1 Desember 2026  
**Sifat Audit:** 100% READ-ONLY (Pemeriksaan kode aktual, query `SELECT` PostgreSQL/PostGIS, pembacaan snapshot JSON/GeoJSON lokal, dan HTTP `GET` baca-saja ke REST API Satu Data Bantul)

---

## 1. Ringkasan Eksekutif

Audit menyeluruh terhadap grafik tren curah hujan pada **Halaman Beranda (`HomeView.vue`)** dan **Menu Curah Hujan (`RainfallView.vue`)** menemukan bahwa ketidaksesuaian grafik terhadap filter wilayah dan periode disebabkan oleh kombinasi masalah pada lapisan frontend, backend, mapping wilayah–stasiun, dan agregasi data — bukan karena kegagalan mekanisme sinkronisasi *on-first-open*:

1. **Grafik Beranda (`HomeView.vue`) bersifat statis Kabupaten Bantul untuk filter wilayah:** Fungsi `renderRainfallTrendChart()` hanya memeriksa `selectedKalurahan` (yang langsung menghancurkan grafik) dan `selectedStation`, namun **mengabaikan `selectedKapanewon` sepenuhnya** serta selalu membaca `analytics.value.annual` (agregasi global Kabupaten Bantul dari `GET /api/dashboard`). Selain itu, dropdown stasiun lokal mengalami ketidakcocokan string (`"Stasiun Gedongan"` vs `"Gedongan"`), sehingga memilih stasiun menghasilkan deret kosong `[null, null, null, null, null]`.
2. **Grafik Tren & Musiman Menu Curah Hujan (`RainfallView.vue`) tidak terfilter Kapanewon:** Computed `rainfallAnalysisStats` memfilter record berdasarkan `targetStationFilter` (sehingga kartu KPI, kartu insight, tabel stasiun, dan grafik perbandingan antarstasiun berubah mengikuti Kapanewon), tetapi **Grafik 1 (`rainfall-trend-chart`)** pada mode default dan **Grafik 3 (`rainfall-monthly-distribution-chart`)** memfilter `sources.value.rainfallRecords` secara langsung tanpa `targetStationFilter` dan tanpa `searchStationQuery`, sehingga tetap menampilkan rata-rata global seluruh Kabupaten Bantul.
3. **Mapping Wilayah–Stasiun menggunakan pencocokan substring naif dan memblokir seluruh Kalurahan:**
   - Di tingkat **Kapanewon**, `RainfallView.vue` mencocokkan nama Kapanewon terhadap `nama_stasiun` dengan `.includes()`. Akibatnya, **5 dari 17 Kapanewon** (Imogiri, Jetis, Kasihan, Pandak, Sewon) dianggap tidak memiliki stasiun (`"Data tidak tersedia"`), padahal berdasarkan uji spasial PostGIS `ST_Contains(dim_kalurahan.geom, dim_stasiun.geom)`, **4 di antaranya** (Jetis/Barongan, Kasihan/Nyemengan, Pandak/Gedongan, Sewon/Gandok) memiliki titik stasiun resmi di dalam batas wilayahnya. Untuk Kapanewon **Bantul**, pencocokan string hanya mengambil `BPP Bantul` (aktif 2024–2025) dan melewatkan `Ringinharjo` (aktif penuh 2021–2025 di Kalurahan Ringinharjo, Kapanewon Bantul).
   - Di tingkat **Kalurahan** (termasuk **Tirtohargo**), baik `HomeView.vue` maupun `RainfallView.vue` langsung memblokir seluruh Kalurahan karena relasi stasiun → Kalurahan belum tervalidasi, sementara data estimasi spasial IDW (`fact_curah_hujan_interpolasi`) hanya dihitung untuk 1 tahun (2025) dan **tidak pernah digunakan** oleh grafik tren di kedua halaman.
4. **Data Tahun 2026 memang belum diterbitkan oleh API sumber:** Pengujian HTTP `GET` baca-saja ke seluruh **22/22 endpoint** REST API Satu Data Bantul (`https://data.bantulkab.go.id/api/indikator/{id_data}`) mengembalikan `HTTP/1.1 200 OK`, tetapi seluruhnya hanya memuat tahun `2021–2025` dengan **0 entri untuk tahun 2026** (`ENDPOINTS WITH 2026 DATA: 0`). Hal ini identik dengan snapshot lokal dan PostgreSQL `fact_curah_hujan`.
5. **Temuan Kritis Metodologi Agregasi & IDW (di luar kerusakan filter):** `RainfallInterpolationService::generateInterpolation()` dan `RainfallDataService::getStationSummary()` tidak memfilter `jenis_periode = 'TAHUNAN'`, sehingga mencampur nilai `TAHUNAN` (1 entri ~2.000–2.900 mm) dengan 12 nilai `BULANAN` (~150–250 mm) ke dalam satu rata-rata aritmetika. Akibatnya nilai estimasi IDW tahun 2025 di `fact_curah_hujan_interpolasi` dan `rainfall_kalurahan.geojson` tercatat keliru di kisaran **315,00–428,49 mm** (bukan ~2.100–2.900 mm/tahun).

---

## 2. Inventarisasi Kode

| Lapisan | File / Artefak | Fungsi / Komponen / Simbol | Baris Kunci | Peran dalam Alur Grafik Curah Hujan |
| :--- | :--- | :--- | :--- | :--- |
| **State Filter Global** | `resources/js/composables/useDashboardFilters.js` | `selectedYear`, `selectedKapanewon`, `selectedKalurahan`, `selectedStation`, `onFilterChange`, `applyGlobalFilters` | L6–L12, L24–L40, L159–L184 | Menyimpan state filter singleton dan memanggil subscriber saat wilayah/tahun berubah. |
| **State Data Global** | `resources/js/composables/useDashboardData.js` | `sources`, `analytics`, `meta`, `geospatial`, `loadDashboard()` | L7–L15, L18–L49 | Mengisi ref global dari respons `/api/dashboard` (tanpa parameter query). |
| **HTTP Client** | `resources/js/services/dashboardApi.js` | `fetchDashboardData()` | L33–L61 | Memanggil `fetch('/api/dashboard')` tanpa parameter wilayah/periode. |
| **Shell Aplikasi & KPI** | `resources/js/components/DashboardApp.vue` | `yearCandidates`, `yearList`, `stationList`, `kpiData` | L44, L167–L194, L214–L419 | Menyusun daftar tahun (termasuk `2026`), daftar stasiun (`"Stasiun ..."`), dan kartu KPI global. |
| **Header Filter** | `resources/js/components/navigation/Navbar.vue` | Dropdown Tahun & Wilayah Fokus | L67–L99 | Tampil hanya di `overview`, mengikat `selectedYear` & `selectedKapanewon`. |
| **Grafik Beranda** | `resources/js/pages/HomeView.vue` | `annualStats`, `monthlyPeakStats`, `renderRainfallTrendChart()`, template kartu & grafik | L209–L243, L897–L972, L1225–L1247, L1937–L1969 | Menampilkan kartu insight 2021–2025 & grafik garis tren curah hujan tahunan. |
| **Grafik Menu Curah Hujan** | `resources/js/pages/RainfallView.vue` | `getValidRainfallValue()`, `computeMeanFromRecords()`, `rainfallAnalysisStats`, `heroMetricsRainfall`, `renderRainfallDetailCharts()` | L52–L64, L101–L119, L121–L480, L482–L515, L521–L751 | Menghitung KPI, tabel stasiun, dan merender 3 grafik (`rainfall-trend-chart`, `rainfall-station-comparison-chart`, `rainfall-monthly-distribution-chart`). |
| **Routing API** | `routes/api.php`, `routes/web.php` | `Route::get('/dashboard', [DashboardController::class, 'data'])` | `api.php` L7, `web.php` L7 | Rute tunggal pengambilan payload dashboard. |
| **Controller** | `app/Http/Controllers/DashboardController.php` | `data()`, `sanitizeRainfallRecords()` | L35–L191, L328–L352 | Mengembalikan seluruh dataset & agregasi global sekaligus; tidak menerima `Request` filter. |
| **Service Curah Hujan** | `app/Services/RainfallDataService.php` | `syncFromApi()`, `getRainfallRecords()`, `fetchRecordsFromDatabase()`, `getAnnualSummary()`, `getMonthlySummary()`, `getStationSummary()`, `getAnnualAnalytics()`, `getAreaRainfallEstimates()` | L138–L464, L828–L1014, L1282–L1734 | Sinkronisasi 22 indikator API, query `fact_curah_hujan`, agregasi tahunan/bulanan/stasiun, pembacaan `fact_curah_hujan_interpolasi`. |
| **Service Stasiun** | `app/Services/RainfallStationService.php` | `getStationsGeoJson()`, `fetchStationsFromDatabase()` | L71–L127, L164–L223 | Memuat 9 titik stasiun dari `dim_stasiun` / WFS `geonode:poshujan_pt_5k`. |
| **Service Interpolasi** | `app/Services/RainfallInterpolationService.php` | `generateInterpolation(?int $targetYear = null)`, `calculateIdw()` | L39–L338, L348–L390 | Menghitung IDW Power-2 untuk 75 Kalurahan & 17 Kapanewon dan menyimpannya ke `fact_curah_hujan_interpolasi` + GeoJSON. |
| **Tabel PostgreSQL** | Database `bantul_flood` | `fact_curah_hujan`, `fact_curah_hujan_interpolasi`, `dim_stasiun`, `dim_kalurahan`, `dim_kapanewon`, `api_sync_logs` | — | Penyimpanan observasi API (1.430 baris), hasil IDW (92 baris), 9 stasiun spasial, dan 75 kalurahan / 17 kapanewon. |

---

## 3. Tracing Data End-to-End

### A. Alur Grafik Beranda (`HomeView.vue`)

`Pemilihan Wilayah (Banner/Navbar)` → `useDashboardFilters` (`selectedKapanewon`, `selectedKalurahan`) → `applyGlobalFilters()` memicu `handleExternalFilterChange()` (`HomeView.vue` L1133) → `refreshOverviewCharts()` (L1122) → `renderRainfallTrendChart()` (L897–L972).

**Titik Putus Spesifik:**
1. **Tidak ada request ulang ke backend:** `fetchDashboardData()` (`dashboardApi.js` L44) hanya dipanggil sekali saat `DashboardApp.vue` `onMounted()` (`L776–L778`) ke `/api/dashboard` tanpa parameter `?kapanewon=...&kalurahan=...&tahun=...`.
2. **Backend mengabaikan wilayah:** `DashboardController::data()` (L35) tidak menyuntikkan `Illuminate\Http\Request` dan selalu memanggil `getAnnualAnalytics()` (L125) yang menghitung rata-rata global seluruh indikator `TAHUNAN` di `fact_curah_hujan`.
3. **Frontend mengabaikan `selectedKapanewon`:** Pada `HomeView.vue` L898–L935:
   - Jika `selectedKalurahan !== 'all'`: grafik langsung dihancurkan (`destroyChart('rainfall-trend-chart')`) dan diganti pesan `"Data tidak tersedia... Hubungan stasiun → Kalurahan belum tervalidasi secara resmi."` (L1958–L1961).
   - Jika `selectedKalurahan === 'all'` dan `selectedStation === 'all'`: meskipun `selectedKapanewon` diubah ke `Bantul`, `Kretek`, atau `Dlingo`, blok `else` (L930–L935) membaca `analytics.value.annual` (agregasi Kabupaten Bantul) yang tidak pernah berubah.
   - Jika `selectedStation !== 'all'`: `DashboardApp.vue` L186–L194 mengisi dropdown dengan nama `"Stasiun Gedongan"`, sedangkan `sources.value.rainfallRecords` menyimpan `nama_stasiun: "Gedongan"` (hasil regex `RainfallDataService::fetchRecordsFromDatabase()` L965–L968). Perbandingan ketat `r.nama_stasiun === selectedStation.value` (L914, L920) selalu gagal (`0` baris cocok), menghasilkan grafik kosong.
4. **Kartu Ringkasan Beranda tidak sinkron:** `annualStats` (L209–L225) dan `monthlyPeakStats` (L227–L243) membaca `analytics.value.annual` dan `analytics.value.monthly` statis Kabupaten Bantul. Sementara `kpiData` (`DashboardApp.vue` L379–L382) hanya mengecek `selectedKalurahan === 'all'`, sehingga untuk semua 17 Kapanewon tetap menampilkan `9 Titik` (`totalStations`).

### B. Alur Grafik Menu Curah Hujan (`RainfallView.vue`)

`Pemilihan Wilayah (Banner)` → `useDashboardFilters` (`selectedKapanewon`, `selectedKalurahan`, `selectedYear`) → Reaktif via `computed` `rainfallAnalysisStats` (L121) dan `watch(..., { deep: true })` (L733–L751) → `renderRainfallDetailCharts()` (L521–L725).

**Titik Putus Spesifik:**
1. **Blokir total tingkat Kalurahan:** `rainfallAnalysisStats` L123–L143 mengembalikan `hasData: false` begitu `selectedKalurahan !== 'all'`, sehingga `renderRainfallDetailCharts()` L523–L525 memanggil `destroyRainfallCharts()` dan menampilkan alert kosong (L768–L779). Kartu `heroMetricsRainfall` (L484–L507) menampilkan `Jaringan Stasiun: Belum Tervalidasi` dan `Rata-rata Curah Hujan: Data tidak tersedia`.
2. **Pemetaan Kapanewon → Stasiun berbasis pencocokan substring naif:** `rainfallAnalysisStats` L159–L189 memfilter `allStationNames` dengan `stNorm === kapNorm || stNorm.includes(kapNorm) || kapNorm.includes(stNorm)`. Jika `matched.length === 0` (terjadi pada 5 Kapanewon), langsung return `hasData: false`.
3. **Grafik Tren (`rainfall-trend-chart`) & Grafik Musiman (`rainfall-monthly-distribution-chart`) mengabaikan filter Kapanewon dan pencarian:**
   - Pada `renderRainfallDetailCharts()` L556–L563 (`else` saat `comparedStations.length === 0`), `yearRecs` memfilter `allRecords` hanya berdasarkan `tahun` dan `jenis_periode`, **tanpa menerapkan `targetStationFilter` (Kapanewon) maupun `searchStationQuery`**.
   - Hal yang sama terjadi pada Grafik 3 (`rainfall-monthly-distribution-chart`, L669–L673): `recs` memfilter `allRecords` hanya berdasarkan `jenis_periode === 'BULANAN'`, `bulan`, dan `selectedRainfallYear`, **tanpa filter Kapanewon/stasiun**.
   - Sebaliknya, **Grafik 2 (`rainfall-station-comparison-chart`, L620)** mengambil data dari `stats.stationRows`, sehingga grafik perbandingan antarstasiun, 5 kartu KPI, 3 kartu insight, dan tabel stasiun **ikut terfilter Kapanewon**, sedangkan Grafik 1 (Tren) dan Grafik 3 (Musiman) tetap menampilkan agregasi seluruh 22 indikator Kabupaten Bantul! Footer Grafik 1 (L996) bahkan secara eksplisit tertulis statis: `'Menampilkan rata-rata wilayah Kabupaten Bantul'`.

---

## 4. Audit Database dan API (2021–2026, NULL, Nol, dan Konsistensi)

### A. Ketersediaan Data Tahun 2026 (API Live vs Snapshot vs PostgreSQL)

Pengujian baca-saja dilakukan langsung terhadap REST API Satu Data Bantul (`https://data.bantulkab.go.id/api/indikator/{id_data}?instansi_code={code}`) untuk seluruh **22 indikator** (13 `instansi_code=10300` DPUPKP + 9 `instansi_code=20243` BMKG/BPP), serta inspeksi snapshot lokal dan PostgreSQL:

| Sumber Data | Status Akses / Jumlah Berkas | Tahun Tersedia | Jumlah Entri 2026 | Kesimpulan Teknis |
| :--- | :--- | :--- | :---: | :--- |
| **Live REST API Satu Data Bantul** (22 indikator) | **22/22 `HTTP/1.1 200 OK`** | `2021, 2022, 2023, 2024, 2025` | **0** (`ENDPOINTS WITH 2026 DATA: 0`) | Endpoint hidup (`200 OK`), tetapi API belum menerbitkan data tahun 2026 pada array `data.result[*].value[*]`. |
| **Snapshot Lokal** (`storage/app/rainfall_api_json/*.json`) | 22 berkas JSON | `2021..2025` (286 entri/tahun) | **0** | Konsisten 100% dengan API live. |
| **Arsip Mentah** (`01_RAW_DATA/Curah_Hujan_JSON/*.json`) | 22 berkas JSON | `2021..2025` (286 entri/tahun) | **0** | Konsisten 100% dengan API live. |
| **PostgreSQL** (`fact_curah_hujan`) | 1.430 baris total | `2021..2025` (286 baris/tahun) | **0** | Konsisten 100% dengan API live. |

> **Catatan Log Sinkronisasi:** Berkas `storage/app/rainfall_sync_status.json` mencatat eksekusi terakhir `2026-12-01T00:34:26+00:00` berstatus `FAILED` (HTTP 404 saat itu pada sesi sebelumnya, sementara `last_successful_sync` tercatat `2026-12-01T00:34:03+00:00`). Namun pengecekan langsung ke API live pada audit ini membuktikan **22/22 endpoint API live memang belum memiliki data tahun 2026**. Pilihan `'2026 (data belum tersedia)'` di dropdown tahun `DashboardApp.vue` (L44, L177–L183) sudah tepat menggambarkan ketiadaan data sumber.

### B. Distribusi Tahun 2021–2025, Nilai Valid, Nol, dan NULL pada `fact_curah_hujan`

Query `SELECT` pada tabel `fact_curah_hujan` (total **1.430 baris** = 22 indikator × 5 tahun × [12 `BULANAN` + 1 `TAHUNAN`]):

| Tahun | Periode | Total Baris | Positif (`> 0`) | Nol (`= 0`) | `NULL` / `status_data='tidakada'` | Keterangan |
| :---: | :---: | :---: | :---: | :---: | :---: | :--- |
| **2021** | `BULANAN` | 264 | 141 | 15 | 108 | 9 Pos BPP belum aktif (9 × 12 = 108 `NULL`) |
| **2021** | `TAHUNAN` | 22 | 13 | 0 | 9 | 13 stasiun aktif; 9 Pos BPP `NULL` |
| **2022** | `BULANAN` | 264 | 151 | 5 | 108 | 9 Pos BPP belum aktif (108 `NULL`) |
| **2022** | `TAHUNAN` | 22 | 13 | 0 | 9 | 13 stasiun aktif; 9 Pos BPP `NULL` |
| **2023** | `BULANAN` | 264 | 104 | 52 | 108 | Musim kemarau 2023 (52 bulan bernilai `0` valid); 9 Pos BPP `NULL` |
| **2023** | `TAHUNAN` | 22 | 13 | 0 | 9 | 13 stasiun aktif; 9 Pos BPP `0,00` dengan `status='tidakada'` → disimpan `NULL` |
| **2024** | `BULANAN` | 264 | 224 | 38 | 2 | 22 indikator aktif (BPP Banguntapan & BPP Bantul masing-masing 1 bulan `NULL`) |
| **2024** | `TAHUNAN` | 22 | 22 | 0 | 0 | Seluruh 22 indikator terisi |
| **2025** | `BULANAN` | 264 | 251 | 1 | 12 | `1.03.0017` (Stasiun Sedayu) 12 bulan `NULL` (`tidakada`) |
| **2025** | `TAHUNAN` | 22 | 21 | 0 | 1 | `1.03.0017` (Stasiun Sedayu) tahunan `NULL` (`tidakada`) |
| **Total** | **Semua** | **1.430** | **953** | **111** | **366** | **1.064 nilai numerik valid (953 + 111) dan 366 `NULL`** |

### C. Evaluasi Perhitungan Rata-Rata, NULL, Nol, dan Bug Agregasi

1. **Penanganan `NULL` vs `0` di Stage 1 (Sudah Benar pada `RainfallDataService`, `DashboardController`, dan `RainfallView`):**
   - `RainfallDataService::parseNumericValue()` (L1096–L1115) dan `fetchRecordsFromDatabase()` (L977–L981) mempertahankan `status_data = 'tidakada'` sebagai `null` (meskipun `value_raw = '0,00'`).
   - `DashboardController::sanitizeRainfallRecords()` (L328–L352) mempertahankan `curah_hujan_mm` sebagai `null`.
   - `RainfallView.vue::getValidRainfallValue()` (L101–L112) dan `computeMeanFromRecords()` (L114–L119) mengabaikan `null` baik dari pembilang maupun pembagi, serta mempertahankan nilai `0` (kemarau) sebagai observasi valid.
   - `RainfallDataService::getAnnualSummary()` (L1302) dan `getMonthlySummary()` (L1395) memfilter `curah_hujan_mm !== null`.
2. **Penanganan `NULL` pada `HomeView.vue` (Masih Bermasalah):**
   - `HomeView.vue` L924–L927 (fallback bulanan ketika `selectedStation !== 'all'`) melakukan `monthlyRecs.reduce((a, b) => a + Number(b.curah_hujan_mm || 0), 0)` tanpa memeriksa apakah seluruh `monthlyRecs` bernilai `null`. Jika sebuah stasiun memiliki 12 record `BULANAN` yang semuanya `NULL` (misal Pos BPP tahun 2021–2023), kondisi `monthlyRecs.length > 0` tetap terpenuhi dan menghasilkan **`0.0` mm**, bukan `null`!
3. **Bug Kritis Pencampuran `TAHUNAN` + `BULANAN` pada `RainfallInterpolationService.php` & `RainfallDataService::getStationSummary()`:**
   - Pada `RainfallInterpolationService.php` L123–L145, loop memproses seluruh `$records` tahun `$targetYear` (`2025`) **tanpa filter `$r['jenis_periode'] === 'TAHUNAN'`**. Akibatnya setiap stasiun mengumpulkan **1 nilai tahunan + 12 nilai bulanan = 13 nilai** (total ~2× akumulasi tahunan dibagi 13), lalu mengambil `array_sum($vals) / count($vals)`:
     - `Gedongan`: 1 tahunan (`2.489,0`) + 12 bulanan → rata-rata campuran **`382,92 mm`** (seharusnya `2.489,00 mm`)
     - `Dlingo`: 1 tahunan (`2.921,9`) + 12 bulanan → rata-rata campuran **`449,52 mm`** (seharusnya `2.921,90 mm`)
     - `Sedayu`: karena `1.03.0017` tahun 2025 `NULL` dan `stripos('BPP Sedayu', 'Sedayu')` cocok dengan `9.29.0008`, ia mengambil 1 tahunan (`2.123,0`) + 12 bulanan dari `BPP Sedayu` → **`326,62 mm`**!
     - Akibatnya seluruh 92 baris di `fact_curah_hujan_interpolasi` (75 Kalurahan: `315,00–428,49 mm`; 17 Kapanewon: `332,67–414,40 mm`) dan `rainfall_kalurahan.geojson` menampilkan angka **~6,5× lebih kecil** dari curah hujan tahunan sebenarnya!
   - Bug identik terjadi di `RainfallDataService::getStationSummary()` (L1492–L1511), yang mencampur `TAHUNAN` dan `BULANAN` lintas 2021–2025 (`Stasiun Gedongan` `n=65`, `mean=469,94 mm`; `Stasiun Sedayu` `n=78` karena bertabrakan dengan `BPP Sedayu`).
4. **Target Tahun Interpolasi (`RainfallInterpolationService.php`):**
   - Target tahun **tidak dikunci statis ke 2025**; baris L105–L107 menggunakan `$targetYear = max(array_keys($yearsWithData))` yang secara dinamis memilih tahun terbaru (`2025`). Namun proses ini hanya menghasilkan **1 tahun tunggal** (`2025`), bukan deret multi-tahun `2021–2025`.
5. **Bug Denominator Kelengkapan di `RainfallView.vue` (L325–L326):**
   - Array `newStations` menulis `'Bambanglipuro'`, `'Bantul'`, `'Kretek'`, dst. tanpa awalan `'BPP '`, sedangkan `nama_stasiun` dari `fetchRecordsFromDatabase()` adalah `'BPP Bambanglipuro'`, `'BPP Bantul'`, `'BPP Kretek'`, dst. Sehingga `newStations.includes(stName)` selalu `false` dan `expected` menjadi `60` alih-alih `24` (membuat kelengkapan BPP Bantul tampak `23/60 = 38%`, BPP Kretek `24/60 = 40%`).

---

## 5. Audit Mapping Wilayah dan Stasiun

### A. Kondisi Relasi Tabel Database
- **`fact_curah_hujan`**: Seluruh **1.430 baris memiliki `station_id = NULL`** (`non_null_station_id = 0`). Tidak ada foreign key yang terhubung ke `dim_stasiun`, `dim_kapanewon`, atau `dim_kalurahan`.
- **`dim_stasiun`**: Hanya berisi **9 titik stasiun** (`WFS geonode:poshujan_pt_5k`) dengan kolom `station_id, nama_stasiun, nama_stasiun_normalisasi, objectid, fcode, latitude, longitude, raw_properties, geom`. **Tidak ada kolom `kode_kapanewon` maupun `kode_kalurahan`**.
- **`dim_kalurahan`**: Berisi **75 Kalurahan** (`kode_kalurahan`, `kode_kapanewon`, `nama_kalurahan`, `geom`), berelasi ke `dim_kapanewon` (17 Kapanewon).

### B. Pemetaan 22 Indikator API vs 9 Stasiun Spasial vs PostGIS `ST_Contains`

Hasil overlay spasial `ST_Contains(dim_kalurahan.geom, dim_stasiun.geom)` di PostgreSQL/PostGIS untuk 9 titik `dim_stasiun`:

| No | `id_data` API | Nama Stasiun/Pos (`nama_stasiun`) | Data Aktif | Koordinat `dim_stasiun` | Hasil `ST_Contains` (Kalurahan / Kapanewon) | Status Mapping di `RainfallView.vue` (Substring) |
| :-: | :--- | :--- | :--- | :---: | :--- | :--- |
| 1 | `1.03.0008` | `Ringinharjo` | 2021–2025 (65/65) | Tidak ada di `dim_stasiun` | — (secara administratif di Kal. Ringinharjo, Kap. Bantul) | **Gagal di Kapanewon Bantul** (tidak cocok `'Bantul'`) |
| 2 | `1.03.0009` | `Nyemengan` | 2021–2025 (65/65) | Ada (`station_id=2`) | **Tirtonirmolo** (`3402140002`) / **Kasihan** (`3402140`) | **Gagal** (Kasihan = `NONE`) |
| 3 | `1.03.0010` | `Gandok` | 2021–2025 (65/65) | Ada (`station_id=1`) | **Bangunharjo** (`3402130003`) / **Sewon** (`3402130`) | **Gagal** (Sewon = `NONE`) |
| 4 | `1.03.0011` | `Kota Gede` | 2021–2025 (65/65) | Ada (`station_id=3`) | **OUTSIDE** (berada di luar poligon Kab. Bantul / batas Kota Yogyakarta) | Tidak cocok Kapanewon mana pun di Bantul |
| 5 | `1.03.0012` | `Pundong` | 2021–2025 (65/65) | Ada (`station_id=9`) | **Srihardono** (`3402040003`) / **Pundong** (`3402040`) | Cocok Kapanewon Pundong (`Pundong`) |
| 6 | `1.03.0013` | `Barongan` | 2021–2025 (65/65) | Ada (`station_id=8`) | **Trimulyo** (`3402170003`) / **Jetis** (`3402170`) | **Gagal** (Jetis = `NONE`) |
| 7 | `1.03.0014` | `Ngetal` | 2021–2025 (65/65) | Tidak ada di `dim_stasiun` | — | Tidak cocok Kapanewon mana pun |
| 8 | `1.03.0015` | `Gedongan` | 2021–2025 (65/65) | Ada (`station_id=6`) | **Caturharjo** (`3402060001`) / **Pandak** (`3402060`) | **Gagal** (Pandak = `NONE`) |
| 9 | `1.03.0016` | `Piyungan` | 2021–2025 (65/65) | Ada (`station_id=4`) | **Srimulyo** (`3402110002`) / **Piyungan** (`3402110`) | Cocok Kapanewon Piyungan (`Piyungan`) |
| 10 | `1.03.0017` | `Sedayu` | 2021–2024 (2025 `NULL`, 53/65) | Ada (`station_id=7`) | **Argodadi** (`3402160001`) / **Sedayu** (`3402160`) | Cocok Kapanewon Sedayu (bertabrakan dg `BPP Sedayu`) |
| 11 | `1.03.0018` | `Ngestiharjo` | 2021–2025 (65/65) | Tidak ada di `dim_stasiun` | — (secara administratif di Kal. Ngestiharjo, Kap. Kasihan) | **Gagal** (Kasihan = `NONE`) |
| 12 | `1.03.0019` | `Dlingo` | 2021–2025 (65/65) | Ada (`station_id=5`) | **Terong** (`3402090002`) / **Dlingo** (`3402090`) | Cocok Kapanewon Dlingo (`Dlingo`) |
| 13 | `1.03.0020` | `Karangploso` | 2021–2025 (65/65) | Tidak ada di `dim_stasiun` | — | Tidak cocok Kapanewon mana pun |
| 14–22 | `9.29.0002`–`9.29.0010` | `BPP Bambanglipuro`, `BPP Kretek`, `BPP Pajangan`, `BPP Pleret`, `BPP Sanden`, `BPP Srandakan`, `BPP Sedayu`, `BPP Banguntapan`, `BPP Bantul` | **2024–2025 saja** (2021–2023 `NULL`, 26–27/65) | Tidak ada di `dim_stasiun` | — (pos penyuluh tingkat **Kapanewon**) | Cocok masing-masing Kapanewon lewat substring nama BPP |

**Ringkasan Klasifikasi Wilayah:**
- **Memiliki data observasi stasiun tingkat Kapanewon (16 dari 17 Kapanewon jika mapping diperbaiki):** 12 Kapanewon memiliki kecocokan nama langsung (termasuk 9 Pos BPP + Dlingo, Piyungan, Pundong, Sedayu), dan **4 Kapanewon tambahan** (Jetis, Kasihan, Pandak, Sewon) terbukti secara spasial `ST_Contains` memiliki stasiun resmi di dalam wilayahnya, tetapi saat ini gagal dipetakan oleh filter substring.
- **Belum memiliki stasiun/pos dengan mapping tervalidasi di tabel maupun nama (1 Kapanewon):** **Imogiri** (`3402080`) — tidak terdapat titik `dim_stasiun` di dalamnya dan tidak ada indikator bernama Imogiri/BPP Imogiri (indikator `Ngetal` dan `Karangploso` tidak memiliki koordinat spasial dan tidak memiliki referensi Kapanewon di database).
- **Memiliki hasil interpolasi IDW (`fact_curah_hujan_interpolasi`):** Seluruh **75 Kalurahan** dan **17 Kapanewon** untuk **tahun 2025 saja**, namun saat ini bernilai tidak akurat (~315–428 mm) akibat bug pencampuran periode `TAHUNAN + BULANAN` dan **belum digunakan** pada grafik tren HomeView maupun RainfallView.
- **Belum memiliki mapping observasi langsung tervalidasi tingkat Kalurahan:** Seluruh 75 Kalurahan belum memiliki tabel relasi tervalidasi `stasiun → kalurahan`. Bahkan titik bernama `Stasiun Dlingo` secara koordinat PostGIS berada di **Kalurahan Terong** (bukan Kalurahan Dlingo).

---

## 6. Hasil Pengujian Wilayah (5 Kasus Uji)

| Parameter | Kasus 1: Kabupaten Bantul (`all`) | Kasus 2: Kapanewon Bantul (`3402070`) | Kasus 3: Kalurahan Tirtohargo (`3402030003`, Kap. Kretek) | Kasus 4: Kalurahan Dlingo (`3402090003`, Kap. Dlingo) | Kasus 5: Kalurahan Banguntapan (`3402120008`) / Parangtritis (`3402030002`) |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Sumber Data Aktual di DB** | 22 indikator `fact_curah_hujan` (2021–2025) | `BPP Bantul` (`9.29.0010`, 2024–2025) + `Ringinharjo` (`1.03.0008`, 2021–2025) | Tidak ada stasiun di Kalurahan; di Kapanewon induk ada `BPP Kretek` (`9.29.0003`, 2024–2025); IDW 2025 Kalurahan = `381,70 mm` (bug campuran) | Tidak ada stasiun di Kal. Dlingo (`Stasiun Dlingo` koordinatnya di Kal. Terong); IDW 2025 = `404,65 mm` (bug campuran) | Tidak ada stasiun di Kalurahan; Kapanewon induk memiliki `BPP Banguntapan` (`9.29.0009`) / `BPP Kretek` (`9.29.0003`); IDW 2025 = `362,39 mm` / tersedia |
| **Jumlah Valid / Nol / NULL (Sumber)** | Total 1.430: **1.064 valid** (incl. **111 nol**), **366 NULL**. Tahunan: 82 valid, 28 NULL. | `BPP Bantul` saja: Bulanan 23 valid (0 nol, 37 NULL); Tahunan 2 valid (3 NULL). +`Ringinharjo`: tambah 65 valid (13 nol, 0 NULL). | Di tingkat Kalurahan: **0 observasi stasiun**. (IDW 2025 ada 1 baris estimasi). | Di tingkat Kalurahan: **0 observasi stasiun tervalidasi** di poligon Kal. Dlingo. (Indikator `1.03.0019` Dlingo: 65 valid, 6 nol, 0 NULL). | Di tingkat Kalurahan: **0 observasi stasiun**. |
| **Nilai Tahunan Sumber (mm/thn)** | 2021: `2.427,3` · 2022: `3.098,3` · 2023: `1.256,9` · 2024: `2.106,2` · 2025: `2.449,0` | `BPP Bantul`: 2021–2023 `NULL`, 2024 `1.969,9`, 2025 `2.071,9`. (`Ringinharjo`: 1.537 / 2.878 / 936,5 / 3.196,2 / 2.032,2) | `BPP Kretek` (Kapanewon): 2021–2023 `NULL`, 2024 `2.105,5`, 2025 `2.756,5`. | `1.03.0019` (Stasiun Dlingo): `2.325,0` / `3.232,8` / `1.481,1` / `2.313,1` / `2.921,9` | `BPP Banguntapan` (Kapanewon): 2024 `1.696,5`, 2025 `2.172,5`. |
| **Status Mapping** | Agregasi Penuh Kabupaten | **Parsial/Salah** (`BPP Bantul` saja; `Ringinharjo` terlewat) | **Belum Tervalidasi** (Kalurahan) | **Belum Tervalidasi** (Kalurahan; koordinat stasiun ada di Kal. Terong) | **Belum Tervalidasi** (Kalurahan) |
| **Hasil Grafik Beranda (`HomeView`)** | Tampil 2021–2025 (`analytics.annual`) | **TIDAK BERUBAH** — tetap menampilkan agregasi Kabupaten Bantul (`2.427,3 .. 2.449,0`) | **TIDAK TAMPIL** — pesan `"Data tidak tersedia... Hubungan stasiun → Kalurahan belum tervalidasi"` | **TIDAK TAMPIL** — pesan `"Data tidak tersedia..."` (meskipun ada IDW & nama sama) | **TIDAK TAMPIL** — pesan `"Data tidak tersedia..."` |
| **Hasil Grafik Menu Curah Hujan (`RainfallView`)** | Tampil 2021–2025 (22 indikator, rata-rata global) | **TIDAK KONSISTEN**: KPI & Grafik 2 menampilkan `BPP Bantul` (`175,7 mm/bln`, `38%`), tetapi **Grafik 1 (Tren) & Grafik 3 (Musiman) tetap menampilkan rata-rata global Kab. Bantul**! | **TIDAK TAMPIL** — seluruh modul diblokir pesan `"Data tidak tersedia untuk wilayah/periode yang dipilih"` | **TIDAK TAMPIL** — diblokir pesan `"Data tidak tersedia..."` | **TIDAK TAMPIL** — diblokir pesan `"Data tidak tersedia..."` |
| **Penyebab Utama** | Normal (default global) | `HomeView` abaikan `selectedKapanewon`; `RainfallView` Grafik 1 & 3 abaikan `targetStationFilter` dan mapping `Ringinharjo` gagal | Blokir blanket `selectedKalurahan !== 'all'`; grafik tren tidak punya jalur fallback IDW berlabel estimasi | Blokir blanket `selectedKalurahan !== 'all'`; `Stasiun Dlingo` secara spasial berada di Kal. Terong | Blokir blanket `selectedKalurahan !== 'all'` tanpa membedakan estimasi IDW vs tanpa stasiun |

---

## 7. Daftar Temuan

### Critical
1. **[C-01] Grafik Tren `HomeView.vue` Mengabaikan Filter Kapanewon & Selalu Menampilkan Agregasi Global Bantul**
   - *Bukti:* `HomeView.vue` L897–L935 (`renderRainfallTrendChart`), `DashboardApp.vue` L759–L767, `dashboardApi.js` L44 (`fetch('/api/dashboard')` tanpa query params), `DashboardController.php` L35 (`data()` tanpa `Request`).
   - *Dampak:* Memilih Kapanewon apa pun pada filter global atau header tidak pernah mengubah grafik tren curah hujan maupun kartu insight Beranda (`annualStats` L209, `monthlyPeakStats` L227).
2. **[C-02] Grafik Tren & Pola Musiman `RainfallView.vue` Tidak Menggunakan Filter Wilayah (`targetStationFilter`)**
   - *Bukti:* `RainfallView.vue` L557–L563 (`yearRecs = allRecords.filter(...)` tanpa `targetStationFilter` & `searchStationQuery`) dan L669–L673 (`recs = allRecords.filter(...)` tanpa filter stasiun/Kapanewon).
   - *Dampak:* Ketika Kapanewon dipilih (mis. Bantul, Kretek, Dlingo), KPI & tabel stasiun berubah, tetapi Grafik Tren Curah Hujan dan Grafik Distribusi Bulanan tetap menampilkan rata-rata seluruh Kabupaten Bantul.
3. **[C-03] Bug Pencampuran Periode `TAHUNAN + BULANAN` pada Perhitungan IDW & Ringkasan Stasiun**
   - *Bukti:* `RainfallInterpolationService.php` L123–L145 (tidak memfilter `$r['jenis_periode'] === 'TAHUNAN'`) dan `RainfallDataService.php` L1492–L1511 (`getStationSummary()`). Terkonfirmasi di DB `fact_curah_hujan_interpolasi` (2025 Kalurahan = `315,00–428,49 mm`, Kapanewon = `332,67–414,40 mm`) serta `analytics.stations` (`Stasiun Gedongan mean = 469,94 mm`).
   - *Dampak:* Seluruh nilai estimasi IDW curah hujan tahunan pada DB dan layer peta GeoJSON menyimpang ~6,5× lebih rendah dari nilai tahunan aktual (~2.100–2.900 mm).

### High
4. **[H-01] Ketidakcocokan Nama Stasiun pada Dropdown Stasiun `HomeView.vue`**
   - *Bukti:* `DashboardApp.vue` L186–L194 menghasilkan `"Stasiun Gedongan"`, sedangkan `HomeView.vue` L914 & L920 membandingkan `r.nama_stasiun === selectedStation.value` di mana `r.nama_stasiun` bernilai `"Gedongan"` (`RainfallDataService.php` L965–L968).
   - *Dampak:* Memilih stasiun di Beranda selalu menghasilkan grafik kosong.
5. **[H-02] Mapping Kapanewon → Stasiun Berbasis Substring Gagal di 5 Kapanewon dan Melewatkan Stasiun Aktif**
   - *Bukti:* `RainfallView.vue` L159–L168 (`stNorm.includes(kapNorm)`), `dim_stasiun` vs `ST_Contains(dim_kalurahan.geom, dim_stasiun.geom)`, dan `fact_curah_hujan.station_id` (`0/1.430` terisi).
   - *Dampak:* Jetis (`Barongan`), Kasihan (`Nyemengan`, `Ngestiharjo`), Pandak (`Gedongan`), Sewon (`Gandok`) menampilkan `"Data tidak tersedia"`, dan Kapanewon Bantul melewatkan stasiun `Ringinharjo`.
6. **[H-03] Tidak Ada Jalur Visualisasi Estimasi IDW Kalurahan Multi-Tahun yang Terpisah Jelas di Grafik**
   - *Bukti:* `HomeView.vue` L898–L901 dan `RainfallView.vue` L123–L143 memblokir seluruh Kalurahan; `RainfallInterpolationService.php` L105–L107 hanya menghasilkan 1 tahun (`2025`), bukan seri 2021–2025.
   - *Dampak:* Kalurahan seperti Tirtohargo selalu menampilkan `"Data tidak tersedia"` tanpa informasi bahwa data observasi titik memang tidak ada di Kalurahan tersebut maupun opsi estimasi spasial IDW yang terpisah metodologinya.

### Medium
7. **[M-01] Tabrakan Nama `Sedayu` (`1.03.0017`) dan `BPP Sedayu` (`9.29.0008`) pada Pencocokan `stripos` Backend**
   - *Bukti:* `RainfallDataService.php` L1497–L1501 dan `RainfallInterpolationService.php` L133–L138 (`stripos($stName, 'Sedayu') !== false` cocok untuk kedua indikator).
   - *Dampak:* `Stasiun Sedayu` di `analytics.stations` memiliki `n=78` (seharusnya `65`) dan pada 2025 IDW mengambil data `BPP Sedayu` padahal `1.03.0017` tahun 2025 bernilai `NULL`.
8. **[M-02] Salah Perhitungan Denominator Kelengkapan Pos BPP di `RainfallView.vue`**
   - *Bukti:* `RainfallView.vue` L325–L326 (`newStations = ['Bambanglipuro', ..., 'Bantul', ...]` tanpa awalan `'BPP '`).
   - *Dampak:* Seluruh 9 Pos BPP dihitung dengan `expected = 60` (5 tahun) bukan `24` (2 tahun aktif 2024–2025), sehingga kelengkapan di tabel & kartu KPI turun artifisial menjadi ~38–43%.
9. **[M-03] Potensi Fallback Bulanan Menjadi `0.0` Saat Semua Record Bernilai `NULL` di `HomeView.vue`**
   - *Bukti:* `HomeView.vue` L924–L927 (`monthlyRecs.reduce((a, b) => a + Number(b.curah_hujan_mm || 0), 0)`).
10. **[M-04] Daftar Tahun Grafik Dikodekan Keras (`2021–2025`) & Teks Deskripsi `"21 titik"` Tidak Dinamis**
    - *Bukti:* `HomeView.vue` L904; `RainfallView.vue` L53, L63, L528, L762 (`"21 titik"` padahal 22 indikator), L789, L1150.
11. **[M-05] Kartu KPI `Stasiun Pantau` Beranda Tetap `9 Titik` Saat Filter Kapanewon Aktif**
    - *Bukti:* `DashboardApp.vue` L379–L382 (`hasStationData = selectedKalurahan.value === 'all'`).

### Low
12. **[L-01] `Stasiun Kota Gede` Berada di Luar Poligon Batas Bantul pada Uji `ST_Contains`**
    - *Bukti:* PostGIS `ST_Contains(dim_kalurahan.geom, dim_stasiun.geom)` untuk `station_id=3` (`-7.8212600, 110.4230600`) mengembalikan `OUTSIDE`.

---

## 8. Akar Permasalahan (Terpisah per Lapisan)

1. **Data Sumber (API Satu Data Bantul):**
   - Data tahun **2026 belum diterbitkan** oleh API sumber (22/22 HTTP 200 OK, 0 entri 2026).
   - 9 Pos Hujan BPP (`9.29.0002`–`9.29.0010`) baru memiliki observasi mulai 2024–2025 (2021–2023 kosong/`tidakada`).
   - `1.03.0017` (Stasiun Sedayu) belum memiliki data tahun 2025 (`tidakada`).
2. **Mapping Wilayah & Stasiun:**
   - Belum ada tabel/kolom relasi resmi tervalidasi antara **22 indikator API (`id_data`)**, **9 stasiun spasial (`dim_stasiun`)**, **17 Kapanewon (`dim_kapanewon`)**, dan **75 Kalurahan (`dim_kalurahan`)**.
   - 13 indikator (4 stasiun DPUPKP non-WFS + 9 Pos BPP) tidak memiliki koordinat di `dim_stasiun`.
3. **Database:**
   - Kolom `fact_curah_hujan.station_id` bernilai `NULL` di seluruh 1.430 baris.
   - `fact_curah_hujan_interpolasi` hanya menyimpan 1 tahun (`2025`) dan saat ini berisi angka keliru akibat bug pencampuran periode pada saat generasi.
4. **Backend & Agregasi:**
   - Endpoint `/api/dashboard` (`DashboardController::data()`) bersifat global tanpa dukungan parameter filter atau struktur data agregasi per Kapanewon.
   - `RainfallInterpolationService::generateInterpolation()` dan `RainfallDataService::getStationSummary()` mencampur `TAHUNAN` dan `BULANAN` dalam satu rata-rata.
   - Pencocokan `stripos` pada kata `'Sedayu'` menabrakkan dua indikator berbeda (`1.03.0017` dan `9.29.0008`).
5. **Frontend (`HomeView.vue`, `RainfallView.vue`, `DashboardApp.vue`):**
   - `HomeView.vue` tidak mengimplementasikan agregasi/filtering per Kapanewon dan mengalami mismatch prefix `"Stasiun "` pada filter stasiun.
   - `RainfallView.vue` hanya menerapkan filter Kapanewon pada kartu KPI/tabel/Grafik 2, namun melewatkannya pada Grafik 1 (Tren) dan Grafik 3 (Musiman), serta menggunakan substring matching naif dan daftar `newStations` tanpa prefix `'BPP '`.

---

## 9. Rekomendasi Perbaikan (Berdasarkan Prioritas & Ketergantungan)

### Prioritas 1 — Fondasi Mapping & Integritas Agregasi Backend (Prasyarat Utama)
1. **Perbaiki bug pencampuran `TAHUNAN` vs `BULANAN`:**
   - Pada `RainfallInterpolationService::generateInterpolation()`, filter secara eksplisit `$r['jenis_periode'] === 'TAHUNAN'` (atau hitung jumlah 12 bulan valid bila tahunan tidak ada) serta gunakan pencocokan eksak `id_data` / nama stasiun agar `'Sedayu'` (`1.03.0017`) tidak tertukar dengan `'BPP Sedayu'` (`9.29.0008`).
   - Pada `RainfallDataService::getStationSummary()`, pisahkan atau filter hanya `TAHUNAN` untuk ringkasan tahunan stasiun, dan gunakan pemetaan `id_data` resmi (bukan `stripos` substring).
2. **Bangun tabel/mapping tervalidasi `22 indikator (id_data) → Kapanewon`:**
   - Petakan 9 stasiun spasial via `ST_Contains` PostGIS (`Barongan`→Jetis, `Nyemengan`→Kasihan, `Gandok`→Sewon, `Gedongan`→Pandak, `Dlingo`→Dlingo, `Piyungan`→Piyungan, `Pundong`→Pundong, `Sedayu`→Sedayu; `Kota Gede` ditandai stasiun perbatasan/eksternal untuk IDW).
   - Petakan 9 Pos BPP (`9.29.0002`–`9.29.0010`) ke masing-masing Kapanewon induknya dan verifikasi administratif 4 indikator DPUPKP tanpa titik WFS (`Ringinharjo`→Bantul, `Ngestiharjo`→Kasihan; verifikasi lokasi resmi `Ngetal` & `Karangploso`). Simpan `kode_kapanewon` / metadata relasi di backend dan kirim dalam payload `/api/dashboard` (atau sediakan endpoint filter wilayah yang tetap kompatibel).

### Prioritas 2 — Perbaikan Grafik & Kartu Ringkasan Frontend (`HomeView.vue` & `RainfallView.vue`)
3. **Sinkronkan Grafik 1 & Grafik 3 di `RainfallView.vue`:**
   - Terapkan `targetStationFilter` (menggunakan mapping Kapanewon tervalidasi dari Prio-1) dan `searchStationQuery` ke dalam `rainfall-trend-chart` (L557) dan `rainfall-monthly-distribution-chart` (L671), serta perbarui footer dinamis agar mencerminkan wilayah terpilih.
   - Perbaiki `newStations` di `RainfallView.vue` L325 agar mengenali awalan `'BPP '` (`BPP Bantul`, `BPP Kretek`, dst.) sehingga denominator kelengkapan BPP adalah `24` bulan (2024–2025).
4. **Sinkronkan Grafik Tren, Dropdown Stasiun, dan Kartu Ringkasan `HomeView.vue`:**
   - Saat `selectedKapanewon !== 'all'` (dan `selectedKalurahan === 'all'`), hitung deret tahunan grafik `HomeView.vue` dari stasiun-stasiun yang tervalidasi berada di Kapanewon tersebut (menggunakan `curah_hujan_mm !== null`, tanpa memaksa `NULL` menjadi `0`). Perbarui juga `annualStats`, `monthlyPeakStats`, dan `kpiData.stationValue` agar sesuai dengan Kapanewon terpilih.
   - Normalisasi prefix `"Stasiun "` saat mencocokkan `selectedStation` di `HomeView.vue` L914 & L920, dan pastikan fallback bulanan L924–L927 mengembalikan `null` jika tidak ada observasi bulanan valid.

### Prioritas 3 — Penanganan Tingkat Kalurahan, Tahun Dinamis, dan Transparansi Metodologis
5. **Dukungan Multi-Tahun IDW & Pemisahan Label Observasi vs Estimasi untuk Tingkat Kalurahan:**
   - Perluas `RainfallInterpolationService` agar dapat menghitung seri estimasi IDW multi-tahun (`2021–2025`, dan otomatis bertambah jika `2026` terbit di API) dari 9 stasiun spasial (setelah bug Prio-1 diperbaiki).
   - Pada level **Kalurahan** (seperti **Tirtohargo**), jangan tampilkan sebagai error kosong tanpa konteks atau mencampur estimasi dengan observasi fisik: tampilkan seri estimasi IDW **dengan label metodologis eksplisit `"Estimasi Spasial IDW (Bukan Observasi Stasiun Resmi)"`**, atau tampilkan status jujur jika tidak ada stasiun tervalidasi di tingkat Kalurahan.
6. **Buat rentang tahun dinamis dari data tersedia** (menggantikan array statis `['2021', ..., '2025']` di `HomeView.vue` dan `RainfallView.vue`), sehingga ketika API Satu Data Bantul suatu saat menerbitkan data `2026` melalui mekanisme *on-first-open* yang sudah ada, grafik langsung menampilkan tahun `2026` tanpa ubah kode.

---

## 10. Kesimpulan

Mekanisme yang seharusnya digunakan agar kedua grafik konsisten mengikuti wilayah terpilih adalah **arsitektur berjenjang berbasis validitas data**:

1. **Tingkat Kabupaten Bantul (`all`):** Menampilkan agregasi rata-rata resmi dari seluruh indikator observasi aktif (`fact_curah_hujan`, `TAHUNAN` untuk tren tahunan dan `BULANAN` untuk pola musiman) dengan mengabaikan `NULL` pada pembilang dan pembagi.
2. **Tingkat Kapanewon:** Menggunakan **mapping tervalidasi berbasis `id_data` + `ST_Contains` spasial** (bukan pencocokan substring nama). Grafik tren dan kartu ringkasan pada Beranda maupun Menu Curah Hujan harus mengagregasi observasi stasiun/pos resmi yang berada di Kapanewon tersebut; untuk Kapanewon tanpa stasiun/pos tervalidasi (seperti Imogiri), sistem harus secara jujur menyatakan ketiadaan stasiun observasi atau menyajikan estimasi IDW Kapanewon dengan label estimasi terpisah.
3. **Tingkat Kalurahan (misalnya Tirtohargo):** Karena stasiun fisik tidak terikat resmi ke 75 Kalurahan, modul observasi stasiun tidak boleh mengklaim data stasiun sebagai observasi Kalurahan. Sebaliknya, nilai curah hujan Kalurahan hanya boleh disajikan menggunakan hasil **interpolasi spasial IDW yang sudah bebas dari bug pencampuran periode**, dengan keterangan metodologis eksplisit bahwa nilai tersebut adalah **estimasi spasial**, bukan observasi stasiun resmi.
4. **Periode Waktu (2021–2026):** Sumbu tahun grafik harus diturunkan secara dinamis dari tahun valid di database. Ketiadaan tahun **2026** pada grafik saat ini adalah **valid dan sesuai fakta** karena API Satu Data Bantul sendiri belum menerbitkan data curah hujan tahun 2026.
