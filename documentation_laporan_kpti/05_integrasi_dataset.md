# 05 — Audit Integrasi Dataset Bantul Flood Intelligence

Dokumen ini menganalisis relasi antar-dataset, kunci relasi, dataset yang dapat digabungkan langsung, yang memerlukan transformasi, serta batasan integrasi sesuai bukti aktual pada `04_INTEGRATED_DATA/integration_relationship_check.csv`, `docs/DATA_QUALITY_AND_GIS_LIMITATIONS.md`, dan service Laravel.

---

## 1. Hubungan Antar-Dataset Utama

Lima domain data yang dikelola sistem adalah:
1. **Data Curah Hujan** (1.430 baris observasi historis 2021–2025 dari 22 indikator Satu Data Bantul).
2. **Data Sebaran Stasiun Hujan** (9 titik spasial resmi Geoportal `geonode:poshujan_pt_5k`).
3. **Data Risiko Banjir** (249 zona poligon dari Geoportal `geonode:trisk_banjir`).
4. **Data Permukiman Rawan Banjir** (75 Kalurahan dan 17 Kapanewon dari WFS statistik Geoportal).
5. **Data Wilayah Administrasi** (`dim_wilayah.csv` / `dim_kapanewon` & `dim_kalurahan`: 17 Kapanewon, 75 Kalurahan).

---

## 2. Status Penggabungan & Kunci Relasi (Bukti: `integration_relationship_check.csv`)

| Relasi Dataset | Baris Sumber | Cocok | Tidak Cocok | Kunci & Metode Integrasi | Status |
|---|---:|---:|---:|---|---|
| **Curah Hujan → Sebaran Stasiun** | 1.430 | 1.430 | 0 | `left join` via `key_nama_stasiun`; seluruh baris rainfall dipertahankan | **MATCH LENGKAP** |
| **Permukiman Kalurahan → Kalurahan Profile** | 75 | 75 | 0 | `left join` via `key_wilayah` (nama Kalurahan terstandardisasi) | **TERINTEGRASI** |
| **Risiko Banjir → Kalurahan** | 249 | 240 | 9 | `left join` nama wilayah ternormalisasi; disimpan sebagai *bridge table* | **MATCH PARSIAL** |

---

## 3. Klasifikasi Integrasi Dataset

### A. Dataset yang Dapat Digabungkan Langsung (Setelah Standardisasi Kunci)
- **Permukiman Kalurahan ↔ Profil Kalurahan (`dim_wilayah`):** Sama-sama berada pada *grain* **75 Kalurahan** (`75/75` cocok 100%).
- **Curah Hujan ↔ Dimensi Stasiun (`dim_station`):** Setiap baris observasi memiliki kunci nama stasiun (`key_nama_stasiun` / `id_data`) yang terhubung ke tabel dimensi stasiun.

### B. Dataset yang Membutuhkan Transformasi Terlebih Dahulu
1. **Curah Hujan Titik Stasiun → Estimasi Wilayah Kalurahan/Kapanewon:**
   - Curah hujan hanya tercatat pada titik pos/stasiun, bukan per poligon Kalurahan.
   - **Transformasi:** `RainfallInterpolationService::generateInterpolation()` melakukan interpolasi spasial **IDW (Inverse Distance Weighting) Power 2** dari koordinat stasiun `EPSG:4326` ke centroid/wilayah 75 Kalurahan dan 17 Kapanewon (`fact_curah_hujan_interpolasi`).
2. **Risiko Banjir (249 Poligon) → Ringkasan Kalurahan/Kapanewon:**
   - Satu Kalurahan dapat memiliki lebih dari satu zona poligon risiko banjir (249 zona untuk 75 Kalurahan), dan 9 poligon tidak langsung cocok berdasarkan nama atribut teks.
   - **Transformasi:** Dibentuk *bridge table* (`integrated_risk_settlement_bridge.csv`, `integrated_risk_kapanewon_bridge.csv`) tanpa melakukan deduplikasi paksa terhadap 249 poligon asli agar variasi risiko sub-kalurahan tidak hilang.
3. **Permukiman Rawan Banjir (Format Wide → Format Long):**
   - Data WFS/Excel asli berbentuk kolom per tahun (`2016..2024`).
   - **Transformasi:** Diubah menjadi format *long* (`settlement_kalurahan_long.csv`, `settlement_kapanewon_long.csv`) untuk keperluan analitik tren waktu.

### C. Dataset yang Tidak Dapat Digabungkan Secara Langsung
1. **13 Pos Observasi Tabular Satu Data ↔ Koordinat Peta Geoportal:**
   - Dari 22 indikator curah hujan Satu Data Bantul, hanya **9 stasiun** yang memiliki titik koordinat resmi di layer WFS `geonode:poshujan_pt_5k`.
   - **13 pos lainnya** tidak dapat digabungkan ke peta titik spasial karena tidak memiliki koordinat resmi (sistem secara sengaja **tidak membuat koordinat fiktif** dan menampilkannya murni secara tabular).
2. **Agregasi Permukiman Kalurahan (75) + Kapanewon (17) secara Bersamaan:**
   - Secara hierarki, Kalurahan berada di dalam Kapanewon. Menggabungkan/menjumlahkan keduanya secara langsung akan menyebabkan **penghitungan ganda (*double-counting*) hingga 200%**. Agregasi tingkat kabupaten dikunci hanya menggunakan *grain* **17 Kapanewon**.

---

## 4. Potensi Ketidaksesuaian Data yang Teridentifikasi

1. **Perbedaan Periode Observasi Stasiun:** 8 stasiun memiliki 65 bulan observasi, sedangkan Stasiun Sedayu memiliki 78 bulan observasi.
2. **Kelengkapan Tahun 2024 pada Permukiman Rawan:** Baru mencakup **13 dari 17 Kapanewon** (76,47%); Dlingo, Piyungan, Pleret, dan Sedayu bernilai `null` dan dilabeli eksplisit sebagai *"Data belum tersedia"*.
3. **9 Poligon Risiko Banjir Unmatched pada Join Teks:** Pada `integration_relationship_check.csv`, 9 dari 249 zona poligon risiko belum cocok pada pencocokan nama Kalurahan berbasis teks.
4. **Nilai Missing `"tidakada"` / `"n/a"`:** Disaring dari perhitungan rata-rata dan deviasi standar agar tidak menurunkan nilai statistik secara artifisial.
