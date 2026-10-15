# Bantul Flood Intelligence System
**Sistem Intelijen Kebencanaan Hidrometeorologi Kabupaten Bantul**
*Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics Platform*

---

## 1. Tentang Proyek

**Bantul Flood Intelligence** adalah platform intelijen dan analitik kebencanaan berbasis data terbuka yang mengintegrasikan data observasi curah hujan historis, pemetaan zona risiko banjir poligon, serta dinamika paparan kawasan permukiman rawan banjir di seluruh 75 Kalurahan dan 17 Kapanewon Kabupaten Bantul.

Sistem dikembangkan melalui kolaborasi Diskominfo Bantul dengan pendekatan rekayasa data 7 tahap (Data Collection, Validation & Standardization, Data Integration, Exploratory Data Analysis, Insight & Analytics, Geospatial Intelligence, and Dashboard Development).

Aplikasi runtime mengandalkan arsitektur modern berbasis **Laravel 13** dan **Vue 3 SPA**, terhubung langsung dengan **WFS GeoServer Geoportal Bantul** serta **REST API Satu Data Bantul**, dilengkapi mekanisme ketahanan berlapis (*two-tier resilience*), komputasi statistik dinamis, dan verifikasi spasial 100%.

---

## 2. Kebutuhan Sistem (System Requirements)

- **PHP**: Versi 8.2 atau 8.3+ (ekstensi: `curl`, `json`, `mbstring`, `openssl`, `pdo_sqlite` / `pdo_pgsql`)
- **Composer**: Versi 2.5+
- **Node.js & npm**: Node.js 18+ (disarankan Node.js 20+) dan npm 9+
- **Python (Opsional untuk pipeline riset)**: Python 3.10+ (dengan pustaka: `pandas`, `geopandas`, `shapely`, `openpyxl`, `matplotlib`, `folium`, `requests`)

---

## 3. Panduan Instalasi & Konfigurasi

### 3.1 Menyiapkan Aplikasi Web (Dashboard Runtime)

1. Masuk ke direktori aplikasi Laravel:
   ```powershell
   cd "d:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard"
   ```

2. Pasang dependensi PHP dan Node.js:
   ```powershell
   composer install
   npm install
   ```

3. Konfigurasi file environment `.env`:
   ```powershell
   cp .env.example .env
   php artisan key:generate
   ```

4. Variabel konfigurasi utama pada `.env`:
   ```env
   APP_NAME="Bantul Flood Intelligence"
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000

   # Sumber API Geoportal Bantul (WFS)
   GEOSERVER_WFS_RISK_URL="https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=geonode:trisk_banjir&outputFormat=application/json"
   GEOSERVER_WFS_SETTLEMENT_KALURAHAN_URL="https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan&outputFormat=application/json"
   GEOSERVER_WFS_SETTLEMENT_KAPANEWON_URL="https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon&outputFormat=application/json"
   GEOSERVER_WFS_STATIONS_URL="https://geoportal.bantulkab.go.id/geoserver/ows?outputFormat=json&request=GetFeature&service=WFS&srs=EPSG%3A4326&srsName=EPSG%3A4326&typename=geonode%3Aposhujan_pt_5k&version=1.0.0"

   # Sumber API Satu Data Bantul (REST API)
   BANTUL_SATU_DATA_BASE_URL="https://data.bantulkab.go.id/api/indikator"
   BANTUL_SATU_DATA_TIMEOUT=15
   BANTUL_WFS_TIMEOUT=30
   BANTUL_WFS_CACHE_TTL=3600
   ```

5. Kompilasi aset frontend untuk produksi:
   ```powershell
   npm run build
   ```

---

## 4. Cara Menjalankan Aplikasi

### 4.1 Menjalankan Server Web Lokal
Jalankan server pengembangan Laravel:
```powershell
php artisan serve
```
Aplikasi dapat diakses melalui browser di: `http://127.0.0.1:8000`.

Untuk mode pengembangan frontend aktif (Hot Module Replacement):
```powershell
npm run dev
```

### 4.2 Menjalankan Sinkronisasi Curah Hujan Satu Data
Untuk menyinkronkan 22 dataset curah hujan time-series dari portal Satu Data Bantul secara manual:
```powershell
php artisan bantul:sync-rainfall
```
*(Perintah ini juga telah terdaftar di penjadwal otomatis mingguan pada `routes/console.php`).*

---

## 5. Struktur Direktori Proyek

```text
d:/Proyek Magang Diskominfo/
├── 01_RAW_DATA/                      # Data mentah API Satu Data (JSON) & Geoportal (GeoJSON/SHP)
│   ├── Curah_Hujan_JSON/             # 22 file JSON curah hujan stasiun & pos pengamatan
│   └── Geoportal_WFS/                # Ekstrak WFS mentah batas wilayah, risiko, & permukiman
├── 02_VALIDATED_STANDARDIZED_DATA/   # Hasil pembersihan, kamus data, normalisasi nama wilayah
│   ├── data_dictionary.csv           # Kamus data atribut multi-sektor
│   └── mapping_kalurahan_report.csv  # Laporan rekonsiliasi ejaan 75 Kalurahan
├── 03_ANALYSIS/                      # Lembar kerja analisis per-tahap (Data Understanding s.d. Integrasi)
├── 04_INTEGRATED_DATA/               # Tabel integrasi relasional, dimensi wilayah, & bridge tables
│   ├── dim_wilayah.csv               # Master referensi 75 Kalurahan & 17 Kapanewon
│   └── integrated_risk_settlement_bridge.csv
├── 05_ANALYSIS/                      # Tahap analitik lanjutan dan aplikasi runtime
│   ├── EDA/                          # Hasil statistik eksploratif dan matriks korelasi
│   ├── Geospatial/                   # Lapisan spasial tervalidasi 100% (EPSG:4326)
│   ├── Insight_Analytics/            # Matriks insight multi-domain
│   └── Dashboard/
│       ├── tables/                   # Artefak CSV visualisasi Tahap 7
│       └── bantul-flood-dashboard/   # >>> APLIKASI WEB RUNTIME UTAMA (Laravel 13 + Vue 3) <<<
│           ├── app/
│           │   ├── Console/Commands/ # Command CLI Artisan (bantul:sync-rainfall)
│           │   ├── Http/Controllers/ # DashboardController (API & Layer Provider)
│           │   └── Services/         # 4 Service Utama (FloodRisk, Settlement, Rainfall, Station)
│           ├── config/               # Konfigurasi bantul.php (endpoint, timeout, TTL)
│           ├── resources/js/         # Aplikasi antarmuka SPA Vue 3 & Leaflet.js
│           ├── storage/app/          # Snapshot lokal tervalidasi & offline fallback
│           └── tests/                # Test suite komprehensif (Unit, Feature, Smoke Test)
├── docs/                             # Dokumentasi teknis terpadu proyek
│   ├── API_DOCUMENTATION.md          # Spesifikasi lengkap endpoint REST API
│   ├── PIPELINE_DOCUMENTATION.md     # Metodologi 7 tahap pipeline rekayasa data
│   ├── DATA_QUALITY_AND_GIS_LIMITATIONS.md # Catatan batasan analisis & GIS
│   ├── FALLBACK_AND_RESILIENCE.md    # Arsitektur ketahanan & fallback
│   └── TESTING_AND_VERIFICATION.md   # Laporan hasil verifikasi pengujian aktual
├── Tahap_1_*.ipynb s.d. Tahap_7_*.ipynb # Notebook Jupyter reproduksi penelitian 7 tahap
├── geoportal_wfs_collector.py        # Skrip otomatisasi ekstraksi layer WFS Geoportal
├── wilayah_standardizer.py           # Skrip algoritma standardisasi nomenklatur wilayah DIY
└── docker-compose.yml                # Konfigurasi containerisasi database & PostGIS
```

---

## 6. Verifikasi & Pengujian

Sistem dilengkapi rangkaian pengujian otomatis end-to-end yang dapat dijalankan melalui:
```powershell
cd "d:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard"

# Menjalankan 55 unit dan feature test Laravel
php artisan test

# Menjalankan kompilasi frontend Vite
npm run build

# Menjalankan regression smoke test 8 halaman antarmuka
node tests/smoke_test.mjs
```
*Hasil aktual terkini: 55 tests passed (1.188 asersi), Vite built dalam 589ms, dan seluruh 8 modul antarmuka lulus pengujian integritas.* Rincian pengujian terdokumentasi pada [`docs/TESTING_AND_VERIFICATION.md`](file:///d:/Proyek%20Magang%20Diskominfo/docs/TESTING_AND_VERIFICATION.md).

---

## 7. Referensi Dokumentasi Lengkap

- [Spesifikasi REST API](file:///d:/Proyek%20Magang%20Diskominfo/docs/API_DOCUMENTATION.md)
- [Alur Pipeline Rekayasa Data](file:///d:/Proyek%20Magang%20Diskominfo/docs/PIPELINE_DOCUMENTATION.md)
- [Catatan Kualitas Data & Batasan GIS](file:///d:/Proyek%20Magang%20Diskominfo/docs/DATA_QUALITY_AND_GIS_LIMITATIONS.md)
- [Strategi Ketahanan & Fallback](file:///d:/Proyek%20Magang%20Diskominfo/docs/FALLBACK_AND_RESILIENCE.md)
- [Laporan Pengujian & Verifikasi](file:///d:/Proyek%20Magang%20Diskominfo/docs/TESTING_AND_VERIFICATION.md)
