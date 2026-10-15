# Dokumentasi Pipeline Data — Bantul Flood Intelligence

Proyek **Bantul Flood Intelligence** dibangun melalui metodologi rekayasa data 7 tahap terstruktur dari pengumpulan data mentah, validasi standar, integrasi, analisis eksploratif, analitik insight, kualitas geospasial, hingga penyajian dashboard interaktif.

```mermaid
flowchart TD
    T1[Tahap 1: Data Collection & Understanding] --> T2[Tahap 2: Data Validation & Standardization]
    T2 --> T3[Tahap 3: Data Integration & Wilayah Dim]
    T3 --> T4[Tahap 4: Exploratory Data Analysis]
    T4 --> T5[Tahap 5: Insight & Analytics Matrix]
    T5 --> T6[Tahap 6: Geospatial Intelligence & Quality Gate]
    T6 --> T7[Tahap 7: Dashboard Development & Laravel Runtime]
```

---

## 1. Rincian 7 Tahap Pipeline

### Tahap 1: Pengumpulan & Pemahaman Data (Data Collection & Understanding)
- **Artefak:** [`Tahap_1_Bantul_Flood_Intelligence_Data_Collection_Understanding.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_1_Bantul_Flood_Intelligence_Data_Collection_Understanding.ipynb) / `.py`
- **Tujuan:** Mengumpulkan data mentah dari portal Satu Data Bantul (22 dataset curah hujan bulanan/tahunan) dan Geoportal Bantul (Shapefile/WFS risiko banjir, stasiun hujan, permukiman rawan kalurahan dan kapanewon).
- **Output:** Disimpan di `01_RAW_DATA/Curah_Hujan_JSON/` dan `01_RAW_DATA/Geoportal_WFS/`.

### Tahap 2: Validasi & Standardisasi Data (Data Validation & Standardization)
- **Artefak:** [`Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.ipynb) / `.py`
- **Tujuan:** Standarisasi format penomoran Indonesia (koma sebagai desimal, titik sebagai ribuan), normalisasi ejaan nama Kalurahan (75 entitas) dan Kapanewon (17 entitas) sesuai nomenklatur baku DIY.
- **Skrip Pembantu:** [`wilayah_standardizer.py`](file:///d:/Proyek%20Magang%20Diskominfo/wilayah_standardizer.py)
- **Output:** `02_VALIDATED_STANDARDIZED_DATA/` (`data_dictionary.csv`, `mapping_kalurahan_report.csv`, `permukiman_*_validated.csv`, dll.).

### Tahap 3: Integrasi Data & Dimensi Wilayah (Data Integration)
- **Artefak:** [`Tahap_3_Bantul_Flood_Intelligence_Data_Integration.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_3_Bantul_Flood_Intelligence_Data_Integration.ipynb) / `.py`
- **Tujuan:** Pembentukan tabel dimensi referensi wilayah (`dim_wilayah.csv`), integrasi relasional antara stasiun hujan dan observasi historis, serta jembatan penghubung (*bridge table*) risiko terhadap permukiman.
- **Output:** `04_INTEGRATED_DATA/` (`dim_wilayah.csv`, `integrated_risk_settlement_bridge.csv`, `settlement_kalurahan_long.csv`, dll.).

### Tahap 4: Exploratory Data Analysis (EDA)
- **Artefak:** [`Tahap_4_Bantul_Flood_Intelligence_EDA.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_4_Bantul_Flood_Intelligence_EDA.ipynb) / `.py`
- **Tujuan:** Analisis statistik univariat dan bivariat, deteksi pencilan (outlier), visualisasi distribusi kelas risiko banjir, evaluasi korelasi Spearman tahunan antara risiko dan paparan permukiman.
- **Output:** `05_ANALYSIS/EDA/` dan `Bantul_Flood_Intelligence_EDA_FINAL.xlsx`.

### Tahap 5: Insight & Analytics
- **Artefak:** [`Tahap_5_Bantul_Flood_Intelligence_Insight_&_Analytics.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_5_Bantul_Flood_Intelligence_Insight_&_Analytics.ipynb) / `.py`
- **Tujuan:** Ekstraksi fakta kunci multi-domain, interpretasi dampak, implikasi kebijakan, dan batasan operasional untuk mendukung matriks insight dashboard.
- **Output:** `05_ANALYSIS/Insight_Analytics/` dan `Bantul_Flood_Intelligence_Insight_Analytics_FINAL.xlsx`.

### Tahap 6: Geospatial Intelligence & GIS Quality Gate
- **Artefak:** [`Tahap_6_Bantul_Flood_Intelligence_Geospatial.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_6_Bantul_Flood_Intelligence_Geospatial.ipynb) / `.py`
- **Tujuan:** Validasi topologi spasial, CRS EPSG:4326, rekonsiliasi poligon kalurahan (mencapai 75/75 valid), pemetaan sebaran 9 stasiun hujan, dan pembuatan peta statis referensi.
- **Skrip Pembantu:** [`geoportal_wfs_collector.py`](file:///d:/Proyek%20Magang%20Diskominfo/geoportal_wfs_collector.py)
- **Output:** `05_ANALYSIS/Geospatial/` (`risk_flood_zones.geojson`, `settlement_kalurahan_2023.geojson`, `settlement_kapanewon_2023.geojson`, `rainfall_stations.geojson`, `rainfall_kalurahan.geojson`).

### Tahap 7: Dashboard Development & Laravel Modern Runtime
- **Artefak:** [`Tahap_7_Bantul_Flood_Intelligence_Dashboard.ipynb`](file:///d:/Proyek%20Magang%20Diskominfo/Tahap_7_Bantul_Flood_Intelligence_Dashboard.ipynb) & `05_ANALYSIS/Dashboard/bantul-flood-dashboard`
- **Tujuan:** Implementasi aplikasi web modern berstandar enterprise (Laravel 13 + Vue 3 SPA + Leaflet.js + Chart.js) yang mengintegrasikan seluruh hasil analitik, live WFS API, dan REST API Satu Data Bantul.
