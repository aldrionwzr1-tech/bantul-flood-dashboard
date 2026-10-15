# Catatan Kualitas Data, GIS, & Batasan Analisis
**Bantul Flood Intelligence**

Dokumen ini memuat catatan kejujuran teknis, keterbatasan sumber, serta prinsip integritas metodologis yang diterapkan pada sistem Bantul Flood Intelligence.

---

## 1. Status Integritas Geometri & Wilayah

1. **75/75 Kalurahan dan 17/17 Kapanewon Tervalidasi 100%:**
   - Geometri permukiman rawan banjir telah divalidasi penuh mencapai 75 dari 75 Kalurahan (100%) dan 17 dari 17 Kapanewon (100%) melalui rekonsiliasi layer WFS resmi Geoportal Bantul (`stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`).
   - Seluruh label historis lama seperti *"PARTIAL: 70 dari 75"* telah diperbarui dan tidak lagi berlaku pada versi terkini.
2. **249 Zona Poligon Risiko Banjir:**
   - Layer risiko banjir bersumber dari WFS Geoportal (`geonode:trisk_banjir`) dengan jumlah 249 fitur zona poligon.
   - Sistem Proyeksi Koordinat (CRS) terbukti dan terkonfirmasi valid pada `EPSG:4326` (WGS84).
   - Data risiko dipertahankan pada grain zona poligon aslinya tanpa deduplikasi paksa yang dapat mengaburkan variasi spasial sub-kalurahan.

---

## 2. Batasan Metodologi & Larangan Klaim Prediksi

> [!IMPORTANT]
> **Sistem ini BUKAN Sistem Prediksi Kejadian Banjir Real-Time.**
> Sistem ini dirancang sebagai platform intelijen deskriptif-historis dan eksplorasi data multi-sektor untuk mendukung perencanaan mitigasi bencana dan monitoring wilayah oleh Pemerintah Kabupaten Bantul.

1. **Bukan Sistem Peringatan Dini Instan (Early Warning System):**
   - Data observasi curah hujan berorientasi pada time-series bulanan dan tahunan historis (2021–2025).
   - Pola curah hujan tinggi pada suatu bulan tidak dapat disamakan secara langsung sebagai kepastian kejadian genangan banjir di lapangan tanpa integrasi pemodelan hidrologi/hidraulika aliran permukaan (*run-off*).
2. **Penonaktifan Fitur Prediksi dan Peta Prioritas Buatan:**
   - Fitur prediksi probabilitas banjir dan pembobotan skor prioritas baru secara sengaja dinonaktifkan (`predictionEnabled: false`, `priorityMapEnabled: false`).
   - Dashboard menyajikan skor risiko deskriptif resmi dari BPBD/Geoportal tanpa mengarang algoritma pembobotan sintetis.

---

## 3. Pencegahan Penghitungan Ganda (Anti Double-Counting)

- Dalam analisis agregasi paparan permukiman rawan banjir tingkat kabupaten (2020–2023), sistem **hanya menggunakan grain Kapanewon (17 entitas)**.
- Data tingkat Kalurahan (75 entitas) dan Kapanewon (17 entitas) tidak pernah dijumlahkan secara bersamaan karena luas permukiman kalurahan berada di dalam wilayah administratif kapanewon terkait. Menggabungkan keduanya akan menyebabkan *double-counting* hingga 200%.

---

## 4. Keterbatasan GIS & Interpolasi Spasial

1. **Ketiadaan Endpoint WFS Interpolasi Resmi:**
   - Geoportal Bantul saat ini hanya menyediakan titik spasial 9 pos pengamatan curah hujan (`geonode:poshujan_pt_5k`), dan belum menyediakan layer interpolasi WFS permukaan curah hujan berkelanjutan tingkat kalurahan.
   - Layer interpolasi kalurahan (`rainfall_kalurahan.geojson` dan `rainfall_area_estimates.json`) dihasilkan melalui pemodelan estimasi spasial berbasis jarak terhadap 9 stasiun pemantau, dan disajikan dengan label transparansi sumber yang jelas.
2. **Anomali Pencatatan Periode Observasi:**
   - Sebanyak 8 stasiun pemantau mencatat 65 bulan observasi, dan Stasiun Sedayu mencatat 78 bulan observasi pada rentang waktu historis. Hal ini menandakan adanya pencatatan multi-periode yang ditandai dengan status *"Perlu Verifikasi"* pada kartu insight stasiun.
   - Observasi dengan status `"tidakada"` atau nilai raw `"n/a"` secara otomatis disaring dari perhitungan mean dan deviasi standar untuk mencegah distorsi statistik.

---

## 5. Stasiun Spasial Resmi (9 Titik) vs Pos Observasi Tabular (22 Pos)

1. **Titik Spasial Resmi Geoportal (9 Stasiun):**
   - Layer spasial peta WFS (`geonode:poshujan_pt_5k`) hanya menyediakan 9 titik pengamatan yang memiliki koordinat lintang/bujur resmi terverifikasi pada sistem proyeksi `EPSG:4326`.
2. **Pos Observasi Tabular Satu Data Bantul (22 Pos):**
   - Portal Satu Data Bantul menyediakan 22 dataset indikator curah hujan bulanan/tahunan (13 stasiun pemantau DPUPKP + 9 pos hujan BPP).
   - Sebanyak 9 stasiun beririsan dan terpetakan spasial dengan data Geoportal.
   - Sebanyak 13 pos observasi lainnya disajikan murni secara tabular time-series.
   - **Prinsip Kejujuran Kartografis:** Sistem **tidak membuat, menebak, atau menginterpolasi koordinat fiktif/perkiraan** bagi 13 pos yang belum memiliki titik resmi di Geoportal, guna mencegah kesalahan penentuan lokasi fisik infrastruktur di lapangan.

---

## 6. Kelengkapan Data Permukiman Tahun 2024

1. **Status Kelengkapan Aktual (13 dari 17 Kapanewon):**
   - Berdasarkan audit verifikasi sumber API WFS `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon`, data luas permukiman rawan banjir tahun 2024 baru mencakup **13 dari 17 Kapanewon** (kelengkapan 76,47%).
   - Empat Kapanewon belum memiliki nilai pencatatan (*missing/null*): **Dlingo, Piyungan, Pleret, dan Sedayu**.
2. **Penyajian Data & Pelabelan Transparan:**
   - Data tahun 2024 diberi label eksplisit: **“Data berjalan — belum lengkap (13/17 Kapanewon)”**.
   - Data tahun 2024 **tidak disajikan sebagai deret tren resmi penuh** (deret tren resmi dibatasi pada periode konsisten 2020–2023).
   - Nilai permukiman yang belum tersedia untuk 4 Kapanewon tersebut **tidak ditampilkan sebagai angka nol (0)**, melainkan ditampilkan sebagai status *“Data belum tersedia”* / *“-”* agar tidak menimbulkan persepsi keliru bahwa risiko permukiman telah hilang.

---

## 7. Status Kompresi HTTP & Pengukuran Payload

1. **Pengukuran Payload Aktual `/api/dashboard`:**
   - Ukuran total payload JSON mentah: **2.651.950 bytes (~2,58 MB)**.
   - Komponen penyumbang terbesar:
     - Poligon batas Kalurahan & Kapanewon (`geospatial`): 1.623.918 bytes (~1,58 MB / 61%).
     - Record observasi curah hujan 1.430 baris (`rainfallRecords`): 349.298 bytes (~341 KB).
     - Deret waktu long permukiman Kalurahan (`settlementKalurahanLong`): 199.771 bytes (~195 KB).
     - Estimasi area curah hujan Kalurahan (`areaRainfallEstimates`): 187.069 bytes (~182 KB).
2. **Status Kompresi pada Lingkungan Runtime Aktual:**
   - Pada lingkungan pengujian lokal (`php artisan serve` via PHP built-in CLI server v8.5.5), **kompresi GZIP maupun Brotli TIDAK AKTIF** pada header respon HTTP (`Cache-Control: no-store, private`, tanpa header `Content-Encoding: gzip`).
   - Di lingkungan produksi yang menggunakan Nginx / Apache dengan modul `gzip` aktif, payload JSON 2,58 MB ini akan terkompresi secara otomatis menjadi sekitar **350–380 KB**.
3. **Pemisahan Bundle JavaScript (Code Splitting):**
   - Bundle monolitik awal sebesar **611,77 kB** telah dipecah melalui konfigurasi Vite `manualChunks` menjadi:
     - `app.js` (kode aplikasi): **196,10 kB** (gzip: 51,25 kB).
     - `vendor-chart.js`: **202,20 kB** (gzip: 69,28 kB).
     - `vendor-leaflet.js`: **148,73 kB** (gzip: 43,38 kB).
     - `vendor-vue.js`: **66,10 kB** (gzip: 25,99 kB).
   - Seluruh modul vendor pustaka berat kini dapat di-cache secara independen oleh peramban klien.

