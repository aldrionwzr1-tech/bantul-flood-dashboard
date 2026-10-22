# NOTA DINAS KOORDINASI & REKONSILIASI SATU DATA BANTUL
**PEMERINTAH KABUPATEN BANTUL**  
**DINAS KOMUNIKASI DAN INFORMATIKA (DISKOMINFO)**  
*Selaku Wali Data Daerah Kabupaten Bantul*

---

**Nomor:** 005 / ND-DISKOMINFO / DATA / X / 2024  
**Sifat:** Penting / Segera  
**Lampiran:** 1 (Satu) Berkas Rekapitulasi Spasial  
**Perihal:** Rekonsiliasi dan Pemutakhiran Atribut Luas Permukiman Rawan Banjir Tahun 2024 pada API GeoServer Geoportal Bantul  

**Kepada Yth:**
1. Kepala Dinas Pekerjaan Umum, Perumahan dan Kawasan Permukiman (DPUPKP) Kabupaten Bantul *(Produsen Data Urusan Kebinamargaan & Cipta Karya)*
2. Kepala Pelaksana Badan Penanggulangan Bencana Daerah (BPBD) Kabupaten Bantul *(Produsen Data Kebencanaan)*

---

### I. DASAR HUKUM
1. Undang-Undang Nomor 24 Tahun 2007 tentang Penanggulangan Bencana.
2. Peraturan Presiden Nomor 39 Tahun 2019 tentang Satu Data Indonesia.
3. Peraturan Bupati Bantul Nomor 72 Tahun 2021 tentang Penyelenggaraan Satu Data Kabupaten Bantul.
4. Mandat Diskominfo Kabupaten Bantul sebagai **Wali Data Daerah** dalam tata kelola arsitektur data terpadu (Satu Data Bantul & Geoportal Bantul).

---

### II. LATAR BELAKANG & TEMUAN AUDIT
Berdasarkan hasil audit sistem pada platform analitik **Bantul Flood Intelligence (Diskominfo Bantul)** per Oktober 2024 terhadap layer spasial API WFS GeoServer:
* **Layer:** `statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon`
* **Status Kelengkapan:** Baru mencakup **13 dari 17 Kapanewon (76,47%)**.
* Sebanyak **4 (empat) Kapanewon belum memiliki nilai pencatatan (*null/unrecorded*)**, yaitu:
  1. **Kapanewon Dlingo** *(Nilai Historis 2023: 72,00 ha)*
  2. **Kapanewon Piyungan** *(Nilai Historis 2023: 36,00 ha)*
  3. **Kapanewon Pleret** *(Nilai Historis 2023: 60,00 ha)*
  4. **Kapanewon Sedayu** *(Nilai Historis 2023: 48,00 ha)*

Sesuai kaidah Satu Data Indonesia, data yang belum masuk **tidak diperkenankan diisi angka nol (0)** karena akan menimbulkan bias informasi seolah-olah kawasan rawan banjir telah bebas secara total di wilayah tersebut.

---

### III. MATRIKS REKONSILIASI KELENGKAPAN DATA 2024

| No | Kapanewon | Luas Rawan 2023 (ha) | Status API WFS 2024 | Luas Tercatat 2024 (ha) | Tindak Lanjut DPUPKP / BPBD |
|:---:|:---|:---:|:---:|:---:|:---|
| 1 | Bambanglipuro | 36,00 | Tervalidasi | 99,03 | Arsip Tetap |
| 2 | Banguntapan | 96,00 | Tervalidasi | 0,30 | Arsip Tetap |
| 3 | Bantul | 60,00 | Tervalidasi | 22,64 | Arsip Tetap |
| 4 | **Dlingo** | **72,00** | **MENUNGGU DATA** | **-** | **Input Luas Rawan 2024 & Overlay Spasial** |
| 5 | Imogiri | 96,00 | Tervalidasi | 25,11 | Arsip Tetap |
| 6 | Jetis | 48,00 | Tervalidasi | 21,50 | Arsip Tetap |
| 7 | Kasihan | 48,00 | Tervalidasi | 29,73 | Arsip Tetap |
| 8 | Kretek | 60,00 | Tervalidasi | 135,70 | Arsip Tetap |
| 9 | Pajangan | 36,00 | Tervalidasi | 85,06 | Arsip Tetap |
| 10 | Pandak | 48,00 | Tervalidasi | 25,29 | Arsip Tetap |
| 11 | **Piyungan** | **36,00** | **MENUNGGU DATA** | **-** | **Input Luas Rawan 2024 & Overlay Spasial** |
| 12 | **Pleret** | **60,00** | **MENUNGGU DATA** | **-** | **Input Luas Rawan 2024 & Overlay Spasial** |
| 13 | Pundong | 36,00 | Tervalidasi | 160,34 | Arsip Tetap |
| 14 | Sanden | 48,00 | Tervalidasi | 23,12 | Arsip Tetap |
| 15 | **Sedayu** | **48,00** | **MENUNGGU DATA** | **-** | **Input Luas Rawan 2024 & Overlay Spasial** |
| 16 | Sewon | 48,00 | Tervalidasi | 103,63 | Arsip Tetap |
| 17 | Srandakan | 24,00 | Tervalidasi | 225,12 | Arsip Tetap |
| **Total** | **Kab. Bantul** | **900,00 ha** | **13/17 Valid (76,5%)** | **956,57 ha\*** | **4 Wilayah Butuh Penyelesaian** |

*\*Catatan: Nilai total 2024 (956,57 ha) adalah data parsial 13 Kapanewon. Jika dibandingkan secara like-for-like terhadap 13 Kapanewon yang sama di tahun 2023 (684,00 ha), terjadi kenaikan keterpaparan sebesar +39,85%.*

---

### IV. SPESIFIKASI TEKNIS PEMUTAKHIRAN KE GEOPORTAL
Untuk menyelesaikan pengisian 4 Kapanewon tersebut ke database PostgreSQL/PostGIS GeoServer Geoportal Bantul, dimohon tim teknis GIS DPUPKP dan BPBD mengisi field berikut:
1. **Nama Layer PostGIS:** `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon`
2. **Field Target:** `tahun_2024` (Tipe Data: `Numeric(10,2)`, Satuan: `Hektar`)
3. **Kriteria Geometri:** CRS Proyeksi `EPSG:4326` (WGS 84), batas poligon harus saling berhimpit (*snapped*) dengan poligon batas administrasi resmi Bappeda/BIG tahun 2023.

---

### V. TINDAK LANJUT BERSAMA
Sehubungan dengan persiapan Laporan Final Magang Diskominfo dan Penyusunan Dashboard Kebijakan Pimpinan Daerah:
1. Diskominfo memohon kesediaan DPUPKP dan BPBD untuk menghadiri **Rapat Koordinasi Rekonsiliasi Data Spasial Kebencanaan** pada jadwal yang akan dikoordinasikan lebih lanjut.
2. Hasil rekonsiliasi akan langsung disinkronkan ke dalam dashboard produksi Bantul Flood Intelligence secara otomatis melalui API WFS.

Demikian Nota Dinas ini kami sampaikan. Atas perhatian, sinergi, dan kerja sama yang baik, diucapkan terima kasih.

---
**Bantul, 19 Oktober 2024**  
**Dinas Komunikasi dan Informatika Kabupaten Bantul**  
*Bidang Tata Kelola E-Government & Statistik Daerah*
