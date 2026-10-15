# Dokumentasi Pengujian & Hasil Aktual (Verification)
**Bantul Flood Intelligence**

Dokumentasi ini mencantumkan bukti verifikasi aktual dari seluruh rangkaian pengujian unit, integrasi fitur, build aset frontend, dan pengujian asap (*smoke test*) reaktivitas antarmuka.

---

## 1. Ringkasan Hasil Pengujian Terakhir

| Rangkaian Pengujian | Alat Pengujian | Jumlah Pengujian | Hasil Aktual | Durasi |
| :--- | :--- | :---: | :---: | :---: |
| **Backend & Service Test Suite** | PHPUnit / Laravel Artisan | 55 Pengujian (1.188 asersi) | **100% LULUS** (0 error, 0 fail) | ~26–63 detik |
| **Frontend Production Build** | Vite v8.3.1 / Rolldown | 1.887 modul | **100% LULUS** (0 error) | 589 ms |
| **Frontend Reactive Smoke Test** | Node.js ESM (`smoke_test.mjs`) | 8 Halaman (2 Skenario) | **100% LULUS** | ~1–2 detik |

---

## 2. Rincian Pengujian Unit & Fitur Backend (`php artisan test`)

### Unit Tests
1. **`Tests\Unit\FloodRiskServiceTest` (10 tests):**
   - Menguji pembuatan URL WFS dengan parameter CRS EPSG:4326.
   - Menguji transformasi 249 poligon zona risiko menjadi record tabular.
   - Menguji ekstraksi atribut indikator tata air, penggunaan tanah, dan kerentanan.
   - Menguji analitik skor rata-rata risiko per Kapanewon dan distribusi kelas risiko.
   - Menguji *graceful fallback* membaca GeoJSON lokal ketika WFS offline.
2. **`Tests\Unit\VulnerableSettlementServiceTest` (12 tests):**
   - Menguji pemuatan WFS 75 Kalurahan dan 17 Kapanewon.
   - Menguji pencegahan *double-counting* (hanya memakai grain Kapanewon untuk ringkasan tahunan).
   - Menguji kelengkapan atribut `tahun_2016` s.d. `tahun_2024`.
   - Menguji perhitungan tren tahunan dan persentase perubahan vs tahun sebelumnya.
3. **`Tests\Unit\RainfallStationServiceTest` (7 tests):**
   - Menguji validasi koordinat 9 titik stasiun pemantau dalam *bounding box* geografis Kabupaten Bantul.
   - Menguji pengecekan format Point EPSG:4326.
   - Menguji normalisasi kompatibilitas atribut `namobj` dan `nama_stasiun`.
4. **`Tests\Unit\RainfallDataServiceTest` (11 tests):**
   - Menguji sinkronisasi REST API Satu Data Bantul dengan validasi skema payload.
   - Menguji mekanisme *atomic writing* (`.tmp` → replace) dan *fallback retention*.
   - Menguji penghitungan dinamis statistik tahunan, bulanan, dan stasiun dari data mentah/snapshot.
   - Menguji penyaringan observasi hilang (`"tidakada"`, `"n/a"`).

### Feature Tests
1. **`Tests\Feature\DashboardDataTest` (3 tests):**
   - Menguji response format, status HTTP 200, dan integritas payload `/api/dashboard`.
   - Menguji keberadaan seluruh kunci wajib pada struktur `sources`, `analytics`, `geospatial`, `limitations`, dan `meta`.
2. **`Tests\Feature\GeospatialLayersTest` (2 tests):**
   - Menguji katalog metadata `/api/geospatial/layers` (4 layer mandiri).
   - Menguji endpoint individual layer spasial `/api/geospatial/layers/{risk|settlement|stations|rainfall}` menghasilkan `Content-Type: application/geo+json`.
3. **`Tests\Feature\DataIntegrationAuditTest` (5 tests):**
   - Menguji validitas referensial antara entitas kalurahan/kapanewon terhadap dimensi wilayah (`dim_wilayah`).
4. **`Tests\Feature\SyncSatuDataRainfallCommandTest` (4 tests):**
   - Menguji eksekusi CLI Artisan `php artisan bantul:sync-rainfall`.
   - Menguji penanganan kegagalan parsial secara aman tanpa menghapus data snapshot lama.

---

## 3. Rincian Pengujian Frontend & Reaktivitas

### Kompilasi Aset Vite (`npm run build`)
```text
vite v8.3.1 building client environment for production...
✓ 1887 modules transformed.
rendering chunks...
public/build/assets/layers-BWBAp2CZ.png             0.69 kB
public/build/assets/layers-2x-Bpkbi35X.png          1.25 kB
public/build/assets/marker-icon-hN30_KVU.png        1.46 kB
public/build/manifest.json                          1.87 kB │ gzip:  0.44 kB
public/build/assets/app--AqV2PDg.css               19.30 kB │ gzip:  3.49 kB
public/build/assets/app-C6lypxno.css               64.50 kB │ gzip: 11.88 kB
public/build/assets/rolldown-runtime-CbXtAM7H.js    0.58 kB │ gzip:  0.36 kB
public/build/assets/vendor-vue-CQnqtO8d.js         66.10 kB │ gzip: 25.99 kB
public/build/assets/vendor-leaflet-DDPxUAUD.js    148.73 kB │ gzip: 43.38 kB
public/build/assets/app-CUVsjwH_.js               196.10 kB │ gzip: 51.25 kB
public/build/assets/vendor-chart-UvFdTJ6B.js      202.20 kB │ gzip: 69.28 kB
✓ built in 577ms
```

### Smoke Test Reaktivitas 8 Halaman (`node tests/smoke_test.mjs`)
- **Skenario 1 (Live Real API Payload):**
  - Halaman Beranda: Kalurahan Valid 75/75, Risiko Tinggi 107 Record, Stasiun Pantau 9 Titik [PASS].
  - Halaman Analisis Risiko: Total Record 249, 4 Kelas Risiko, Puncak Risiko Imogiri [PASS].
  - Halaman Curah Hujan: 9 Stasiun, Tahun Terbasah 2022, Bulan Puncak Januari [PASS].
  - Halaman Permukiman: Paparan 2023 900,0 ha, Tren -9,5%, Geometri 75/75 [PASS].
  - Halaman Stasiun Hujan: 9 Titik Stasiun, Curah Tertinggi Gedongan [PASS].
  - Halaman Relasi & Integrasi Data: Relasi Wilayah 75/75 Kalurahan, 6 Parameter [PASS].
  - Halaman Data & Sumber: 6 Sumber Aktif, Quality Gate Stage 6, Geometri 75/75 [PASS].
  - Halaman Tentang: Fokus Historis, Cakupan Kab. Bantul, Diskominfo [PASS].
- **Skenario 2 (Zero State Safety):**
  - Seluruh 8 halaman diuji dengan muatan kosong `{}` untuk memastikan tidak ada kesalahan JavaScript (*null pointer/undefined error*) [PASS].
- **Skenario 3 (Aggregations & Fallbacks Verification):**
  - Memverifikasi nilai fallback KPI Kalurahan (75) dan Settlement (900,0 ha) [PASS].

---

## 4. Cara Menjalankan Ulang Seluruh Pengujian

Jalankan perintah berikut di terminal:
```powershell
# 1. Jalankan unit dan feature test Laravel
cd "d:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard"
php artisan test

# 2. Jalankan kompilasi frontend
npm run build

# 3. Jalankan regression smoke test
node tests/smoke_test.mjs
```
