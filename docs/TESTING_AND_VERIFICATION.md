# Dokumentasi Pengujian & Hasil Aktual (Verification)
**Bantul Flood Intelligence**

Dokumentasi ini mencantumkan bukti verifikasi aktual dari seluruh rangkaian pengujian unit, integrasi fitur, build aset frontend, dan pengujian asap (*smoke test*) reaktivitas antarmuka.

> **CATATAN HISTORIS:** angka pengujian, durasi, dan hasil pada dokumen ini adalah snapshot saat penyusunan dan tidak diperbarui otomatis. Untuk hasil terbaru, jalankan ulang perintah pada §4. Status adapter Portal HTML 2026 ada pada [`PORTAL_RAINFALL_ADAPTER.md`](../05_ANALYSIS/Dashboard/bantul-flood-dashboard/docs/PORTAL_RAINFALL_ADAPTER.md).

---

## 1. Ringkasan Hasil Pengujian Terakhir

| Rangkaian Pengujian | Alat Pengujian | Jumlah Pengujian | Hasil Aktual | Durasi |
| :--- | :--- | :---: | :---: | :---: |
| **Backend & Service Test Suite** | PHPUnit / Laravel Artisan | 70 Pengujian (1.759 asersi) | **100% LULUS** (0 error, 0 fail) | ~26 detik |
| **Frontend Production Build** | Vite v8.3.1 / Rolldown | 1.887 modul | **100% LULUS** (0 error) | 894 ms |
| **Frontend Reactive Smoke Test** | Node.js ESM (`smoke_test.mjs`) | 8 Halaman (8 Skenario) | **100% LULUS** | ~1–2 detik |

---

## 2. Rincian Pengujian Unit & Fitur Backend (`php artisan test`)

### Unit Tests (44 Tests)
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
   - Menguji pemformatan persentase kelengkapan data.
3. **`Tests\Unit\RainfallStationServiceTest` (12 tests):**
   - Menguji validasi koordinat 9 titik stasiun pemantau dalam *bounding box* geografis Kabupaten Bantul.
   - Menguji pengecekan format Point EPSG:4326 dan penolakan geometri non-point.
   - Menguji normalisasi kompatibilitas atribut `namobj` dan `nama_stasiun`.
   - Menguji ekstraksi data tabular koordinat aktual dan fallback GeoJSON lokal.
4. **`Tests\Unit\RainfallDataServiceTest` (10 tests):**
   - Menguji pembacaan record observasi deret waktu mencakup 2021 hingga 2025.
   - Menguji sinkronisasi REST API Satu Data Bantul dengan validasi skema payload.
   - Menguji mekanisme *atomic writing* (`.tmp` → replace) dan *fallback retention*.
   - Menguji penghitungan dinamis statistik tahunan, bulanan, dan stasiun dari data mentah/snapshot.
   - Menguji penyaringan observasi hilang (`"tidakada"`, `"n/a"`) dan invalidasi cache.

### Feature Tests (26 Tests)
1. **`Tests\Feature\DashboardDataTest` (1 test):**
   - Menguji endpoint `/api/dashboard` hanya menyajikan layer peta yang telah tervalidasi.
2. **`Tests\Feature\DashboardFilterAuditTest` (5 tests):**
   - Menguji cakupan tahun curah hujan dan kesiapan 2026 (status kelengkapan FULL/PARTIAL), bukan melarang keberadaan 2026. Per audit 11 Des 2026, API resmi belum menyediakan 2026; adapter Portal HTML (nonaktif) tidak dihitung sebagai data resmi.
   - Menguji kelengkapan data permukiman 2024 (13 dari 17 Kapanewon) dan pencegahan *zero-fallback* wilayah missing (Dlingo, Piyungan, Pleret, Sedayu).
   - Menguji sifat dataset risiko banjir sebagai 249 poligon zona statis tanpa dimensi waktu tahunan.
   - Menguji konsistensi hierarki administratif 17 Kapanewon dan 75 Kalurahan.
   - Menguji integritas 9 stasiun spasial tanpa relasi foreign key buatan ke kalurahan.
3. **`Tests\Feature\DataIntegrationAuditTest` (4 tests):**
   - Menguji konsistensi dimensi wilayah (`dim_wilayah`) dan grain settlement API.
   - Menguji mapping toponimi risiko banjir yang dapat diaudit tanpa menghilangkan record tidak cocok.
   - Menguji keselarasan spasial dan observasi stasiun hujan.
   - Menguji penyelarasan periode temporal dan ketiadaan konflik satuan.
4. **`Tests\Feature\ExampleTest` (1 test):**
   - Menguji responsivitas HTTP 200 pada rute beranda aplikasi.
5. **`Tests\Feature\GeospatialLayersTest` (3 tests):**
   - Menguji katalog metadata `/api/geospatial/layers` (4 layer mandiri).
   - Menguji endpoint individual layer spasial menghasilkan GeoJSON mandiri dengan Content-Type `application/geo+json`.
   - Menguji rute layer tidak dikenal mengembalikan HTTP 404.
6. **`Tests\Feature\SyncSatuDataRainfallCommandTest` (12 tests):**
   - Menguji eksekusi CLI Artisan `php artisan bantul:sync-rainfall` sukses 100%.
   - Menguji perlindungan snapshot lokal saat kegagalan parsial maupun total.
   - Menguji mode *dry-run*, kode keluar (exit code 0/1), dan logging channel terdedikasi.
   - Menguji integrasi notifikasi kegagalan sinkronisasi (`SyncAlertService`) via webhook/Telegram.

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
public/build/assets/app-C3x2SIZP.css               31.57 kB │ gzip:  5.27 kB
public/build/assets/app-Bq0U53Y2.css               70.06 kB │ gzip: 12.67 kB
public/build/assets/rolldown-runtime-CbXtAM7H.js    0.58 kB │ gzip:  0.36 kB
public/build/assets/vendor-vue-CZBLft_O.js         66.48 kB │ gzip: 26.12 kB
public/build/assets/vendor-leaflet-DDPxUAUD.js    148.73 kB │ gzip: 43.38 kB
public/build/assets/vendor-chart-UvFdTJ6B.js      202.20 kB │ gzip: 69.28 kB
public/build/assets/app-CUKx_Siw.js               251.56 kB │ gzip: 64.19 kB
✓ built in 894ms
```

### Smoke Test Reaktivitas 8 Halaman (`node tests/smoke_test.mjs`)
- **Skenario 1 (Live Real API / Full Fixture Payload):**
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
  - Memverifikasi nilai fallback baseline KPI Kalurahan (75) dan Settlement (900,0 ha) [PASS].
- **Skenario 4 (Filter Pergantian Tahun 2020-2026):**
  - Memverifikasi penanganan tahun 2026 pada API resmi (`"Data belum tersedia"`), 2024 parsial (13 dari 17 Kapanewon), dan 2023 [PASS].
  - Catatan 2026: bila sumber pelengkap Portal HTML aktif (saat ini **NONAKTIF**), tahun 2026 disajikan terpisah sebagai **PARTIAL**, bukan data resmi. Lihat `PORTAL_RAINFALL_ADAPTER.md`.
- **Skenario 5 (Filter Wilayah & Hierarki Administrasi):**
  - Memverifikasi cascading Kapanewon ke Kalurahan dan auto-select parent Kapanewon saat Kalurahan dipilih [PASS].
- **Skenario 6 (Reset Filter Consistency):**
  - Memverifikasi tombol reset mengembalikan 100% parameter filter ke kondisi awal [PASS].
- **Skenario 7 (Zero-Fallback Prevention):**
  - Memverifikasi pencegahan angka nol palsu pada wilayah survei berjalan (Dlingo 2024) [PASS].
- **Skenario 8 (Relasi & Integrasi Multi-Sektor):**
  - Memverifikasi integrasi numerik terpadu TRISK, estimasi hujan IDW, dan luasan permukiman tanpa klaim kausalitas semu [PASS].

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
