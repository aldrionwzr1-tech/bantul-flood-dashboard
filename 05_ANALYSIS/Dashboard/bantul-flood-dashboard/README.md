# Bantul Flood Intelligence Dashboard — Runtime Application

Aplikasi web dashboard runtime **Bantul Flood Intelligence** dibangun menggunakan arsitektur **Laravel 13** dan **Vue 3 Single Page Application (SPA)**, diintegrasikan dengan **Leaflet.js** untuk visualisasi peta interaktif dan **Chart.js** untuk analitik tren multi-dimensi.

---

## 1. Menjalankan Aplikasi

### Kebutuhan
- PHP 8.2 atau 8.3+
- Composer 2.5+
- Node.js 18+ & npm

### Menjalankan Server Lokal
```powershell
# Pasang dependensi
composer install
npm install

# Kompilasi aset frontend
npm run build

# Jalankan server lokal
php artisan serve
```
Buka browser pada alamat: `http://127.0.0.1:8000`.

Untuk mode pengembangan frontend aktif (Hot Module Reloading):
```powershell
npm run dev
```

### Sinkronisasi Curah Hujan Satu Data
Untuk menyinkronkan data curah hujan historis dari REST API Satu Data Bantul secara manual:
```powershell
php artisan bantul:sync-rainfall
```

---

## 2. Arsitektur Layanan Backend (`app/Services`)

Aplikasi mengandalkan 4 service utama yang memisahkan tanggung jawab domain secara modular:

1. **`FloodRiskService`**:
   - Menghubungkan aplikasi ke API WFS Geoportal Bantul layer `geonode:trisk_banjir`.
   - Mengelola 249 zona risiko banjir (CRS EPSG:4326), analitik kelas risiko, dan fallback lokal.
2. **`VulnerableSettlementService`**:
   - Mengambil data permukiman rawan tingkat Kalurahan (75 entitas) dan Kapanewon (17 entitas) dari WFS Geoportal.
   - Menerapkan prinsip pencegahan *double-counting* (hanya memakai grain Kapanewon untuk ringkasan kabupaten).
   - Menghitung kelengkapan data periode 2016–2024 dan tren tahunan 2020–2023.
3. **`RainfallStationService`**:
   - Mengambil data 9 pos dan stasiun pemantau curah hujan terpetakan spasial dari WFS Geoportal layer `geonode:poshujan_pt_5k`.
   - Memvalidasi batas koordinat geografis wilayah Kabupaten Bantul.
4. **`RainfallDataService`**:
   - Mengelola sinkronisasi 22 dataset indikator curah hujan bulanan/tahunan dari REST API Satu Data Bantul (`data.bantulkab.go.id`).
   - Menerapkan *atomic writing* dan *fallback retention* untuk keamanan data lokal.
   - Menghitung secara dinamis rata-rata, median, deviasi standar, dan koefisien variasi tanpa memblokir pembaruan data mentah.

---

## 3. Status Integritas & Kualitas Data

- **Geometri Kalurahan & Kapanewon:** 75/75 Kalurahan (100%) dan 17/17 Kapanewon (100%) valid berkat rekonsiliasi data WFS API resmi.
- **Geometri Risiko Banjir:** 249 zona poligon terpetakan dengan CRS terbukti valid pada EPSG:4326 (WGS84).
- **Stasiun Pemantau:** 9/9 titik koordinat valid.
- **Batasan Analisis:** Sistem ini berfokus pada analisis historis dan monitoring wilayah; fitur prediksi kejadian banjir real-time dan skor prioritas sintetis dinonaktifkan untuk menjaga integritas metodologis.

---

## 4. Rangkaian Pengujian (Testing)

```powershell
# Jalankan test suite PHPUnit (70 tests / 1.759 asersi)
php artisan test

# Jalankan pengujian reaktivitas antarmuka 8 halaman
node tests/smoke_test.mjs
```
Dokumentasi teknis lengkap dan panduan API tersedia pada direktori [`../../docs/`](file:///d:/Proyek%20Magang%20Diskominfo/docs/).
