# LAPORAN AUDIT LANJUTAN — VALIDASI INTEGRASI API, DATABASE, DAN FITUR DASHBOARD
**Bantul Flood Intelligence Dashboard — Evaluasi Teknis Kesiapan Data & Analitik**

---

| Informasi Audit | Keterangan Teknis |
|---|---|
| **Proyek** | Bantul Flood Intelligence Dashboard |
| **Instansi** | Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul |
| **Lokasi Repositori** | `D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard` |
| **Tanggal Audit** | 30 November 2026 |
| **Metode Audit** | READ-ONLY Audit (Analisis Statis Kode, Query PostgreSQL Aktual, Verifikasi Snapshot API JSON) |
| **Status Lingkungan** | Sandbox Terisolasi (Localhost 127.0.0.1:8000, PostgreSQL 5432) |
| **Prinsip Utama** | Bukti Faktual Kode & Query (No Assumptions, No Fabricated Endpoints) |

---

## DAFTAR ISI

1. [Ringkasan Hasil Audit](#1-ringkasan-hasil-audit)
2. [Tabel Pemetaan 22 Indikator Curah Hujan](#2-tabel-pemetaan-22-indikator-curah-hujan)
3. [Rekonsiliasi Data API, Database, dan Dashboard](#3-rekonsiliasi-data-api-database-dan-dashboard)
   - [3.1. Penelusuran Disparitas Rekon 356 vs 366 NULL](#31-penelusuran-disparitas-rekon-356-vs-366-null)
   - [3.2. Rekonsiliasi Kuantitatif Penuh (API vs PostgreSQL vs Controller)](#32-rekonsiliasi-kuantitatif-penuh-api-vs-postgresql-vs-controller)
4. [Hasil Audit Pengolahan Data, NULL, dan Nilai Nol](#4-hasil-audit-pengolahan-data-null-dan-nilai-nol)
   - [4.1. Alur Pemrosesan Data End-to-End](#41-alur-pemrosesan-data-end-to-end)
   - [4.2. Investigasi Mendalam Sanitasi Controller (`sanitizeRainfallRecords`)](#42-investigasi-mendalam-sanitasi-controller-sanitizerainfallrecords)
   - [4.3. Evaluasi Dampak Per Komponen Dashboard](#43-evaluasi-dampak-per-komponen-dashboard)
5. [Hasil Pemeriksaan Empat Layer Peta Geospasial](#5-hasil-pemeriksaan-empat-layer-peta-geospasial)
6. [Evaluasi Fitur Analisis Risiko Berdasarkan Stasiun](#6-evaluasi-fitur-analisis-risiko-berdasarkan-stasiun)
   - [6.1. Relasi Spasial Stasiun ke Kalurahan](#61-relasi-spasial-stasiun-ke-kalurahan)
   - [6.2. Relasi Stasiun ke Poligon Risiko Banjir](#62-relasi-stasiun-ke-poligon-risiko-banjir)
   - [6.3. Analisis Hubungan Curah Hujan vs Risiko Banjir & Fallacy Hidrologi](#63-analisis-hubungan-curah-hujan-vs-risiko-banjir--fallacy-hidrologi)
7. [Daftar Temuan Berdasarkan Prioritas](#7-daftar-temuan-berdasarkan-prioritas)
8. [Rekomendasi Perbaikan dan Urutan Implementasi](#8-rekomendasi-perbaikan-dan-urutan-implementasi)
9. [Kesimpulan Kesiapan Sistem](#9-kesimpulan-kesiapan-sistem)

---

## 1. RINGKASAN HASIL AUDIT

Audit lanjutan ini memverifikasi integrasi teknis antara REST API Satu Data Bantul, layanan OGC WFS Geoportal Bantul, basis data PostgreSQL (`bantul_flood`), lapisan layanan Laravel backend, dan antarmuka Vue 3 frontend secara **READ-ONLY**.

### Sorotan Utama Temuan Audit:
1. **Pemetaan 22 Indikator API Curah Hujan**:
   - Dari 22 dataset indikator API (13 milik DPUPKP dan 9 milik BMKG), hanya **9 stasiun pemantau DPUPKP** yang memiliki geometri koordinat titik pada layer WFS Geoportal (`geonode:poshujan_pt_5k`) dan tabel `dim_stasiun`.
   - Sebanyak **13 indikator lainnya** (4 stasiun DPUPKP: *Ringinharjo, Ngetal, Ngestiharjo, Karangploso* serta 9 Pos Hujan BPP BMKG) **belum memiliki titik koordinat spasial** pada WFS Geoportal.
2. **Penyelesaian Misteri Disparitas NULL (356 vs 366)**:
   - Terbukti secara matematis dan query basis data: Angka **366** berasal dari jumlah rekaman dengan metadata API `status = 'tidakada'`.
   - Dari 366 rekaman tersebut, **356 rekaman** memiliki string non-numerik (`n/a`, `na`, `-`, `null`) yang disimpan sebagai `curah_hujan_mm IS NULL`.
   - Sedangkan **10 rekaman** lainnya memiliki nilai teks `value_raw = '0,00'` namun berstatus `tidakada` (terjadi pada 9 Pos Hujan BPP tahun 2023 dan Stasiun Sedayu tahun 2025). Laporan sebelumnya mengelompokkan 10 rekaman ini ke dalam "NULL/tidak tersedia", sementara laporan terbaru mengelompokkannya sebagai "nilai nol numerik (121 nol)". Keduanya valid sesuai sudut pandang agregasi (*business logic status* vs *SQL data type*).
3. **Audit Sanitasi Data NULL di Controller**:
   - Fungsi `DashboardController::sanitizeRainfallRecords()` terbukti mengubah nilai `NULL` menjadi `0.0` pada feed mentah `sources.rainfallRecords`.
   - Modul agregasi analitik backend (`RainfallDataService`) dan interpolasi IDW (`RainfallInterpolationService`) **TIDAK TERPENGARUH** karena membaca langsung dari model database/snapshot mentah dengan preservasi NULL.
   - Namun, antarmuka interaktif frontend (`RainfallView.vue` pada fitur perbandingan stasiun) **TERPENGARUH**, di mana ketiadaan data dihitung sebagai curah hujan 0.0 mm dan membagi rata-rata bulanan dengan pembagi 12 bulan alih-alih jumlah bulan aktif.
4. **Kesiapan Empat Layer Peta**:
   - Layer 1 (Curah Hujan Kalurahan): 75 poligon hasil interpolasi IDW Power 2 berstatus valid dan transparan berlabel estimasi spasial.
   - Layer 2 (Risiko Banjir): 249 poligon zona mikro BPBD valid dengan grain hidrologi.
   - Layer 3 (Permukiman Rawan): 75 kalurahan valid, dengan dokumentasi transparan 4 kapanewon berstatus *survey pending* tahun 2024.
   - Layer 4 (Stasiun Hujan): 9 titik valid EPSG:4326.
5. **Evaluasi Fitur Analisis Risiko Berdasarkan Stasiun**:
   - Menghubungkan curah hujan stasiun langsung sebagai penyebab tingkat risiko banjir kalurahan adalah **cacat metodologi (*Hydrological Fallacy*)** karena dinamika Daerah Aliran Sungai (DAS Opak, Progo, Oyo) mengalirkan air dari hulu (lereng utara/timur) ke hilir (dataran rendah selatan). Fitur komparasi berdampingan yang diterapkan dashboard saat ini sudah tepat dan harus dipertahankan.

---

## 2. TABEL PEMETAAN 22 INDIKATOR CURAH HUJAN

Berikut adalah audit terperinci terhadap 22 indikator API Satu Data Bantul (`data.bantulkab.go.id/api/indikator/{id_data}`):

| No | ID Indikator API | Nama Indikator API | Instansi Penyedia | Entitas Wilayah / Stasiun Terkait | Kapanewon Terkait | Koordinat Spasial (EPSG:4326) | Kesesuaian Nama dengan Dashboard | Status Mapping Geometri | Status Mapping Wilayah |
|:---:|:---:|---|:---:|---|---|---|:---:|:---:|:---:|
| 1 | `1.03.0008` | Curah hujan di stasiun pemantau Ringinharjo | DPUPKP | Kalurahan Ringinharjo | Bantul | *Tidak Tersedia di WFS* | Sesuai (Kal. Ringinharjo) | **UNMATCHED** | **MATCH** |
| 2 | `1.03.0009` | Curah hujan di stasiun pemantau Nyemengan | DPUPKP | Stasiun Nyemengan (Dusun Nyemengan) | Pandak / Bantul | Lat: -7.84390, Lng: 110.34602 | Sesuai (Stasiun Nyemengan) | **MATCH** | **PARTIAL MATCH** |
| 3 | `1.03.0010` | Curah hujan di stasiun pemantau Gandok | DPUPKP | Stasiun Gandok (Dusun Gandok) | Sewon / Bantul | Lat: -7.85898, Lng: 110.37551 | Sesuai (Stasiun Gandok) | **MATCH** | **PARTIAL MATCH** |
| 4 | `1.03.0011` | Curah hujan di stasiun pemantau Kota Gede | DPUPKP | Stasiun Kota Gede | Banguntapan (Perbatasan Kota) | Lat: -7.82126, Lng: 110.42306 | Sesuai (Stasiun Kota Gede) | **MATCH** | **PARTIAL MATCH** |
| 5 | `1.03.0012` | Curah hujan di stasiun pemantau Pundong | DPUPKP | Stasiun Pundong | Pundong | Lat: -7.95818, Lng: 110.34345 | Sesuai (Kapanewon Pundong) | **MATCH** | **MATCH** |
| 6 | `1.03.0013` | Curah hujan di stasiun pemantau Barongan | DPUPKP | Stasiun Barongan (Dusun Barongan) | Jetis | Lat: -7.90908, Lng: 110.37329 | Sesuai (Stasiun Barongan) | **MATCH** | **PARTIAL MATCH** |
| 7 | `1.03.0014` | Curah hujan di stasiun pemantau Ngetal | DPUPKP | Stasiun Ngetal (Dusun Ngetal, Kal. Mulyodadi) | Bambanglipuro | *Tidak Tersedia di WFS* | Sesuai (Stasiun Ngetal) | **UNMATCHED** | **PARTIAL MATCH** |
| 8 | `1.03.0015` | Curah hujan di stasiun pemantau Gedongan | DPUPKP | Stasiun Gedongan (Dusun Gedongan) | Srandakan / Pandak | Lat: -7.95394, Lng: 110.26761 | Sesuai (Stasiun Gedongan) | **MATCH** | **PARTIAL MATCH** |
| 9 | `1.03.0016` | Curah hujan di stasiun pemantau Piyungan | DPUPKP | Stasiun Piyungan | Piyungan | Lat: -7.83373, Lng: 110.47154 | Sesuai (Kapanewon Piyungan) | **MATCH** | **MATCH** |
| 10 | `1.03.0017` | Curah hujan di stasiun pemantau Sedayu | DPUPKP | Stasiun Sedayu (DPUPKP) | Sedayu | Lat: -7.84721, Lng: 110.24920 | Sesuai (Kapanewon Sedayu) | **MATCH** | **MATCH** |
| 11 | `1.03.0018` | Curah hujan di stasiun pemantau Ngestiharjo | DPUPKP | Kalurahan Ngestiharjo | Kasihan | *Tidak Tersedia di WFS* | Sesuai (Kal. Ngestiharjo) | **UNMATCHED** | **MATCH** |
| 12 | `1.03.0019` | Curah hujan di stasiun pemantau Dlingo | DPUPKP | Stasiun Dlingo (Kalurahan Dlingo) | Dlingo | Lat: -7.88782, Lng: 110.46414 | Sesuai (Kal. & Kap. Dlingo) | **MATCH** | **MATCH** |
| 13 | `1.03.0020` | Curah hujan di stasiun pemantau Karangploso | DPUPKP | Stasiun Karangploso (Dusun Karangploso, Sitimulyo) | Piyungan | *Tidak Tersedia di WFS* | Sesuai (Stasiun Karangploso) | **UNMATCHED** | **PARTIAL MATCH** |
| 14 | `9.29.0002` | Curah Hujan di Pos Hujan BPP Bambanglipuro | BMKG | BPP Bambanglipuro | Bambanglipuro | *Tidak Tersedia di WFS* | Sesuai (Kapanewon Bambanglipuro) | **UNMATCHED** | **MATCH** |
| 15 | `9.29.0003` | Curah Hujan di Pos Hujan BPP Kretek | BMKG | BPP Kretek | Kretek | *Tidak Tersedia di WFS* | Sesuai (Kapanewon Kretek) | **UNMATCHED** | **MATCH** |
| 16 | `9.29.0004` | Curah Hujan di Pos Hujan BPP Pajangan | BMKG | BPP Pajangan | Pajangan | *Tidak Tersedia di WFS* | Sesuai (Kapanewon Pajangan) | **UNMATCHED** | **MATCH** |
| 17 | `9.29.0005` | Curah Hujan di Pos Hujan BPP Pleret | BMKG | BPP Pleret | Pleret | *Tidak Tersedia di WFS* | Sesuai (Kal. & Kap. Pleret) | **UNMATCHED** | **MATCH** |
| 18 | `9.29.0006` | Curah Hujan di Pos Hujan BPP Sanden | BMKG | BPP Sanden | Sanden | *Tidak Tersedia di WFS* | Sesuai (Kapanewon Sanden) | **UNMATCHED** | **MATCH** |
| 19 | `9.29.0007` | Curah Hujan di Pos Hujan BPP Srandakan | BMKG | BPP Srandakan | Srandakan | *Tidak Tersedia di WFS* | Sesuai (Kapanewon Srandakan) | **UNMATCHED** | **MATCH** |
| 20 | `9.29.0008` | Curah Hujan di Pos Hujan BPP Sedayu | BMKG | BPP Sedayu (Berbeda fisik dengan DPUPKP) | Sedayu | *Tidak Tersedia di WFS* | Sesuai (Kapanewon Sedayu) | **UNMATCHED** | **MATCH** |
| 21 | `9.29.0009` | Curah Hujan di Pos Hujan BPP Banguntapan | BMKG | BPP Banguntapan | Banguntapan | *Tidak Tersedia di WFS* | Sesuai (Kal. & Kap. Banguntapan) | **UNMATCHED** | **MATCH** |
| 22 | `9.29.0010` | Curah Hujan di Pos Hujan BPP Bantul | BMKG | BPP Bantul | Bantul | *Tidak Tersedia di WFS* | Sesuai (Kal. & Kap. Bantul) | **UNMATCHED** | **MATCH** |

### Ringkasan Status Mapping 22 Indikator:
- **Geometri Spasial Stasiun (WFS `geonode:poshujan_pt_5k` / `dim_stasiun`)**:
  - `MATCH` (Memiliki titik koordinat): **9 Indikator** (Gandok, Nyemengan, Kota Gede, Piyungan, Dlingo, Gedongan, Sedayu DPUPKP, Barongan, Pundong).
  - `UNMATCHED` (Tidak memiliki titik koordinat): **13 Indikator** (4 stasiun DPUPKP + 9 Pos Hujan BPP BMKG).
- **Relasi Toponimi Wilayah Administratif**:
  - `MATCH` (Mencocokkan nama Kapanewon atau Kalurahan resmi secara langsung): **16 Indikator**.
  - `PARTIAL MATCH` (Penamaan berdasarkan toponimi dusun lokal tempat stasiun berada): **6 Indikator** (*Gandok, Nyemengan, Barongan, Gedongan, Ngetal, Karangploso*). Seluruhnya dapat diverifikasi keberadaan lokasinya di wilayah Kabupaten Bantul.

---

## 3. REKONSILIASI DATA API, DATABASE, DAN DASHBOARD

### 3.1. Penelusuran Disparitas Rekon 356 vs 366 NULL

Pada laporan audit terdahulu tercatat data:
- *Laporan Sebelumnya*: 1.064 nilai numerik dan 366 NULL dari total 1.430 record.
- *Laporan Terbaru*: 953 nilai positif, 121 nilai nol, dan 356 NULL dari total 1.430 record.

#### Bukti Query SQL Basis Data (`fact_curah_hujan`):
```sql
SELECT status_data, 
       COUNT(*) AS total_rekaman,
       SUM(CASE WHEN curah_hujan_mm IS NULL THEN 1 ELSE 0 END) AS null_sql,
       SUM(CASE WHEN curah_hujan_mm = 0 THEN 1 ELSE 0 END) AS nol_sql,
       SUM(CASE WHEN curah_hujan_mm > 0 THEN 1 ELSE 0 END) AS positif_sql
FROM fact_curah_hujan
GROUP BY status_data;
```

#### Hasil Eksekusi Query Aktual:
| Atribut `status_data` API | Total Rekaman | `curah_hujan_mm IS NULL` | `curah_hujan_mm = 0` | `curah_hujan_mm > 0` |
|---|:---:|:---:|:---:|:---:|
| `tidakada` | **366** | **356** | **10** | 0 |
| `tetap` | 956 | 0 | 101 | 855 |
| `Tetap` | 108 | 0 | 10 | 98 |
| **TOTAL KESELURUHAN** | **1.430** | **356** | **121** | **953** |

#### Akar Penyebab Perbedaan (*Root Cause Explained*):
1. **Asal Usul Angka 366**: Berasal dari perhitungan berbasis atribut metadata API `status_data = 'tidakada'` ($356 + 10 = 366$). Laporan sebelumnya menganggap semua data yang berstatus `'tidakada'` sebagai nilai hilang (*missing data / NULL*).
2. **Asal Usul Angka 1.064**: Berasal dari total rekaman yang berstatus resmi tetap ($956 + 108 = 1.064$).
3. **Fakta 10 Rekaman Anomali**: Pada 10 rekaman berikut, teks mentah dari API bertuliskan `value_raw = '0,00'`, tetapi statusnya adalah `status = 'tidakada'`:
   - 9 Pos Hujan BPP BMKG (`9.29.0002` s.d. `9.29.0010`) pada tahun **2023** (periode TAHUNAN).
   - 1 Stasiun Pemantau Sedayu DPUPKP (`1.03.0017`) pada tahun **2025** (periode TAHUNAN).
4. **Kesimpulan Rekonsiliasi**:
   - Jika ditinjau dari **Tipe Data SQL**, kolom `curah_hujan_mm` berisi: **356 NULL**, **121 NOL**, dan **953 POSITIF** (Total non-null = $121 + 953 = 1.074$).
   - Jika ditinjau dari **Integritas Bisnis API**, data yang valid dan terkonfirmasi tetap berjumlah **1.064 numerik**, sementara **366 data** berstatus belum ada/tidak tersedia (di mana 10 data di antaranya terisi angka nol default dari instansi penyedia).

### 3.2. Rekonsiliasi Kuantitatif Penuh (API vs PostgreSQL vs Controller)

```
[API Snapshot JSON (22 Berkas)]
  └─ Total Nilai: 1.430
       ├─ Non-numerik ('n/a', '-', 'null'): 356
       ├─ Angka '0,00' berstatus 'tidakada': 10
       ├─ Angka '0,00' berstatus 'tetap': 111
       └─ Angka > 0 berstatus 'tetap'/'Tetap': 953
            │
            ▼ (Parsing oleh RainfallDataService::parseNumericValue)
[PostgreSQL Table: fact_curah_hujan]
  └─ Total Baris: 1.430 (286 id_data unik: 22 Tahunan + 264 Bulanan)
       ├─ curah_hujan_mm IS NULL: 356 (Konsisten 100%)
       ├─ curah_hujan_mm = 0.00: 121 (Konsisten 100%)
       └─ curah_hujan_mm > 0.00: 953 (Konsisten 100%)
            │
            ├─► Digunakan oleh RainfallDataService (getAnnualSummary, getMonthlySummary)
            │     └─ Nilai NULL dikecualikan dari kalkulasi statistik (Rata-rata/Median Valid)
            │
            ├─► Digunakan oleh RainfallInterpolationService (generateInterpolation IDW)
            │     └─ Nilai NULL dilewati saat menghitung bobot stasiun (Estimasi IDW Valid)
            │
            ▼ (Serialisasi oleh DashboardController::sanitizeRainfallRecords)
[API Endpoint: /api/dashboard -> sources.rainfallRecords]
  └─ Total Objek: 1.430
       ├─ curah_hujan_mm (Float > 0): 953
       └─ curah_hujan_mm = 0.0: 477 (121 nol asli + 356 NULL diubah menjadi 0.0!)
```

---

## 4. HASIL AUDIT PENGOLAHAN DATA, NULL, DAN NILAI NOL

### 4.1. Alur Pemrosesan Data End-to-End
Rantai data curah hujan berjalan melalui 5 tahapan:
1. **API Ingestion**: `RainfallDataService::syncFromApi()` memanggil 22 endpoint REST API Satu Data Bantul.
2. **Normalisasi Nilai**: `RainfallDataService::parseNumericValue()`:
   ```php
   if (in_array(strtolower($trimmed), ['n/a', 'na', '-', 'null', ''], true)) {
       return null;
   }
   $sanitized = str_replace('.', '', $trimmed); // Hapus ribuan
   $sanitized = str_replace(',', '.', $sanitized); // Koma ke desimal
   return is_numeric($sanitized) ? (float) $sanitized : null;
   ```
   *Evaluasi*: Sangat tepat. Berhasil membedakan `null` dari angka valid.
3. **Penyimpanan Database**: `FactCurahHujan::upsert()` menyimpan nilai ke tabel `fact_curah_hujan`.
4. **Analitik Backend**:
   - `getAnnualSummary()` & `getMonthlySummary()` memfilter:
     ```php
     if ($r['curah_hujan_mm'] !== null && is_numeric($r['curah_hujan_mm']))
     ```
     *Evaluasi*: Sangat tepat. Rekaman NULL tidak pernah dihitung sebagai 0, sehingga rata-rata curah hujan tahunan/bulanan kabupaten tidak terdistorsi.
5. **Penyajian API Dashboard**: `DashboardController::data()` memanggil `sanitizeRainfallRecords()`.

### 4.2. Investigasi Mendalam Sanitasi Controller (`sanitizeRainfallRecords`)
Ditemukan pada [DashboardController.php](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Http/Controllers/DashboardController.php#L328-L343):
```php
private function sanitizeRainfallRecords(array $records): array
{
    return array_map(static function (array $row): array {
        return [
            'nama_stasiun' => $row['nama_stasiun'] ?? '',
            'nama_stasiun_station' => $row['nama_stasiun_station'] ?? '',
            'tahun' => (int) ($row['tahun'] ?? 0),
            'bulan' => ($row['bulan'] !== '' && $row['bulan'] !== null) ? (int) (float) $row['bulan'] : null,
            'jenis_periode' => $row['jenis_periode'] ?? 'BULANAN',
            'curah_hujan_mm' => is_numeric($row['curah_hujan_mm'] ?? null) ? (float) $row['curah_hujan_mm'] : 0.0,
            'status_data' => $row['status_data'] ?? 'tetap',
            'status_standardisasi' => $row['status_standardisasi'] ?? 'BERHASIL_DIUBAH_NUMERIK',
            'status_integrasi_stasiun' => $row['status_integrasi_stasiun'] ?? 'MATCHED',
        ];
    }, $records);
}
```
**Temuan**: Pernyataan `is_numeric($row['curah_hujan_mm'] ?? null) ? (float) $row['curah_hujan_mm'] : 0.0` menyebabkan nilai database yang bernilai `NULL` (sebanyak 356 rekaman) dikonversi paksa menjadi angka desimal `0.0`.

### 4.3. Evaluasi Dampak Per Komponen Dashboard

| Komponen / Fitur | Lokasi Kode | Terdampak? | Deskripsi Dampak Faktual |
|---|---|:---:|---|
| **KPI Ringkasan Beranda** | `DashboardController::data` / `RainfallDataService` | **TIDAK** | KPI curah hujan rata-rata kabupaten dihitung di backend dari `analytics.annual` yang secara eksplisit memfilter rekaman `curah_hujan_mm !== null`. |
| **Interpolasi IDW 75 Kalurahan** | `RainfallInterpolationService::generateInterpolation` | **TIDAK** | Layanan interpolasi membaca langsung dari model database/snapshot mentah melalui `$this->rainfallDataService->getRainfallRecords()`, bukan dari controller, sehingga nilai NULL tetap dilewati saat menghitung bobot IDW. |
| **Grafik Tren Curah Hujan Beranda** | `HomeView.vue` (L912–L929) | **SEBAGIAN** | Jika stasiun tunggal dipilih (`selectedStation`), fungsi memeriksa `rec.curah_hujan_mm != null`. Karena di controller sudah menjadi `0.0`, kondisi ini selalu bernilai true. Grafik menampilkan titik di angka 0 alih-alih memutus garis (*gap*). |
| **Fitur Perbandingan Stasiun** | `RainfallView.vue` (L506–L528) | **YA (DISTORSI)** | Pada perbandingan stasiun interaktif, fungsi menghitung: `const sum = stationYearRecs.reduce((a, b) => a + Number(b.curah_hujan_mm \|\| 0), 0); return Number((sum / stationYearRecs.length).toFixed(1));`. Jika sebuah stasiun hanya beroperasi 5 bulan (7 bulan NULL), data NULL dihitung sebagai 0 dan pembagi tetap 12. Hal ini **mendeflasi rata-rata tahunan stasiun tersebut**. |
| **Tabel Catatan Mentah** | `RainfallView.vue` / `DataSourcesView.vue` | **YA** | Pengguna melihat angka `0,0 mm` untuk periode data yang sebenarnya tidak dilaporkan oleh instansi teknis. |

---

## 5. HASIL PEMERIKSAAN EMPAT LAYER PETA GEOSPASIAL

Audit memeriksa keempat layer secara terpisah berdasarkan sumber, skema atribut, proses parsing, dan integrasi toponimi wilayah:

### 1. Layer Curah Hujan Kalurahan (`/api/geospatial/layers/rainfall`)
- **Sumber Data**: Dihitung dari 22 indikator API Satu Data Bantul melalui kalkulasi spasial `RainfallInterpolationService`.
- **Format & Fitur**: GeoJSON `FeatureCollection`, 75 Poligon Kalurahan, EPSG:4326.
- **Atribut Kunci**: `wilayah`, `kalurahan`, `kecamatan`, `curah_hujan_mm`, `kategori_curah_hujan`, `jarak_stasiun_km`, `tahun`, `status_data`, `sumber`, `metode`, `disclaimer`.
- **Audit Metodologi**: Menggunakan algoritma *Inverse Distance Weighting* (IDW Power 2) dari stasiun aktif terdekat ke centroid poligon kalurahan.
- **Transparansi**: Layer ini menyertakan atribut `status_data: 'ESTIMASI_SPASIAL_TIDAK_RESMI'` dan `disclaimer: 'Data estimasi spasial ini merupakan hasil kalkulasi IDW dan bukan merupakan observasi stasiun cuaca resmi'`.
- **Status**: **SESUAI DENGAN METODOLOGI TERDOKUMENTASI**.

### 2. Layer Risiko Banjir (`/api/geospatial/layers/risk`)
- **Sumber Data**: OGC WFS Geoportal Bantul (`typeName=geonode:trisk_banjir`).
- **Format & Fitur**: GeoJSON `FeatureCollection`, 249 Poligon Mikro-Zona, EPSG:4326.
- **Atribut Kunci**: `ogc_fid`, `desa` (atau `desa_23`), `kecamatan`, `trisk`, `skor_trisk`, `ta_ban`, `skorta_ban`, `ipt`, `skor_ipt`, `iker_ban`, `skoriker`, `tkap`, `skor_tkap`, `luas`.
- **Grain Data**: Poligon zona mikro hidrologi (bukan batas administrasi kalurahan). Satu kalurahan dapat memuat 1 hingga 8 zona poligon risiko dengan kelas berbeda (Rendah, Sedang, Tinggi).
- **Normalisasi Nama**: Atribut `desa` memuat 3 perbedaan penulisan spasi: `Karang Tengah`, `Kebon Agung`, dan `Sumber Agung`. Berhasil diselaraskan ke master wilayah melalui fungsi normalisasi alfanumerik `normKey()`.
- **Status**: **SESUAI (VALID TERTAMPILKAN)**.

### 3. Layer Permukiman Rawan Banjir (`/api/geospatial/layers/settlement`)
- **Sumber Data**: OGC WFS Geoportal DPUPKP (`typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`).
- **Format & Fitur**: GeoJSON `FeatureCollection`, 75 Poligon Kalurahan, EPSG:4326.
- **Atribut Kunci**: `wilayah`, `namobj`, `tahun_2016` s.d. `tahun_2024`.
- **Kelengkapan Deret Waktu**:
  - Tahun 2016 s.d. 2023: Lengkap 100% untuk seluruh 75 Kalurahan.
  - Tahun 2024: Lengkap untuk 13 Kapanewon; sementara 4 Kapanewon (*Dlingo, Piyungan, Pleret, Sedayu*) berstatus *pending* karena menunggu survei lapangan DPUPKP.
- **Penanganan Sistem**: Frontend menampilkan badge informatif *"Menunggu survei lapangan dinas teknis DPUPKP"* tanpa terjadi galat aplikasi.
- **Status**: **SESUAI**.

### 4. Layer Stasiun Hujan (`/api/geospatial/layers/stations`)
- **Sumber Data**: OGC WFS Geoportal Bantul (`typename=geonode:poshujan_pt_5k`) & PostgreSQL `dim_stasiun`.
- **Format & Fitur**: GeoJSON `FeatureCollection`, 9 Titik Geometris (`Point`), EPSG:4326.
- **Atribut Kunci**: `namobj`, `nama_stasiun`, `fcode`, `kdstrl`, `tdpl`, `coordinates [lng, lat]`.
- **Keterbatasan Spasial**: Hanya 9 stasiun yang terdaftar. Koordinat stasiun:
  1. *Stasiun Gandok*: Lat -7.85898, Lng 110.37551
  2. *Stasiun Nyemengan*: Lat -7.84390, Lng 110.34602
  3. *Stasiun Kota Gede*: Lat -7.82126, Lng 110.42306
  4. *Stasiun Piyungan*: Lat -7.83373, Lng 110.47154
  5. *Stasiun Dlingo*: Lat -7.88782, Lng 110.46414
  6. *Stasiun Gedongan*: Lat -7.95394, Lng 110.26761
  7. *Stasiun Sedayu*: Lat -7.84721, Lng 110.24920
  8. *Stasiun Barongan*: Lat -7.90908, Lng 110.37329
  9. *Stasiun Pundong*: Lat -7.95818, Lng 110.34345
- **Status**: **SESUAI SEBAGIAN (TERBATAS 9 TITIK DARI 22 INDIKATOR)**.

---

## 6. EVALUASI FITUR ANALISIS RISIKO BERDASARKAN STASIUN

Audit ini secara khusus mengevaluasi kelayakan usulan fitur untuk: **"Mengidentifikasi wilayah dengan risiko banjir tertinggi berdasarkan data curah hujan dan stasiun"**.

### 6.1. Relasi Spasial Stasiun ke Kalurahan
- **Metode yang Ada**: Jarak Euclidean/Haversine dari stasiun ke centroid poligon kalurahan (dihitung pada `RainfallInterpolationService::calculateIdw`).
- **Keterbatasan**: Centroid poligon kalurahan hanya merepresentasikan titik tengah geometris, bukan konsentrasi permukiman penduduk atau titik elevasi terendah tempat genangan berkumpul.
- **Kebutuhan Data Tambahan**: Titik representatif permukiman (*population-weighted centroid*) atau batas Daerah Aliran Sungai mikro (*sub-catchment boundaries*).

### 6.2. Relasi Stasiun ke Poligon Risiko Banjir
- **Metode yang Memungkinkan**: *Spatial Point-in-Polygon Overlay* antara 9 titik stasiun dengan 249 poligon mikro-zona risiko banjir BPBD.
- **Temuan Hasil Pemetaan Spasial**:
  - Titik stasiun cuaca umumnya ditempatkan di kantor dinas, kantor kapanewon, atau pekarangan pengamat yang aman dari banjir (*flood-free zone*), bukan di alur sungai atau cekungan banjir.
  - Mengambil skor risiko banjir dari poligon tempat stasiun berdiri akan menghasilkan kesimpulan yang bias, karena stasiun cuaca sengaja dipasang pada lokasi yang tidak mudah terendam.

### 6.3. Analisis Hubungan Curah Hujan vs Risiko Banjir & Fallacy Hidrologi

```
┌────────────────────────────────────────────────────────────────────────┐
│                      DINAMIKA DAS DAERAH BANTUL                        │
│                                                                        │
│  [HULU - Lereng Merapi / Perbukitan Dlingo]                           │
│  • Curah Hujan: SANGAT TINGGI                                          │
│  • Kemiringan Lereng: Curam                                            │
│  • Risiko Genangan Banjir Lokal: RENDAH (Air langsung mengalir)        │
│                                                                        │
│                              │                                         │
│                              ▼ Aliran Sungai (Opak, Progo, Oyo)        │
│                                                                        │
│  [HILIR - Dataran Rendah Pundong, Kretek, Sanden, Srandakan]           │
│  • Curah Hujan Lokal: SEDANG / NORMAL                                  │
│  • Elevasi: 0 - 25 mdpl, Morfologi Cekungan                            │
│  • Risiko Genangan Banjir: SANGAT TINGGI (Kiriman Debit Limpasan Hulu) │
└────────────────────────────────────────────────────────────────────────┘
```

#### Bahaya *Hydrological / Ecological Fallacy*:
1. **Kekeliruan Asumsi Kausalitas Langsung**: Menyimpulkan bahwa wilayah dengan curah hujan tertinggi di stasiun pengamat otomatis menjadi wilayah dengan risiko banjir tertinggi adalah **keliru secara ilmu hidrologi**.
2. **Karakteristik Banjir Bantul**: Sebagian besar banjir genangan di Kabupaten Bantul merupakan **banjir luapan sungai kiriman (*fluvial flood*)** dari hulu DAS Kali Opak, Kali Progo, dan Kali Oyo, bukan semata-mata akibat curah hujan lokal di kalurahan tersebut (*pluvial flood*).
3. **Komponen Skor Risiko BPBD**: Skor risiko banjir BPBD (`trisk`) adalah indeks komposit multi-faktor yang memadukan bahaya tata air (`ta_ban`), keterpaparan penggunaan lahan (`ipt`), kerentanan sosial-ekonomi penduduk (`iker_ban`), dan kapasitas penanggulangan bencana (`tkap`). Curah hujan hanyalah pemicu (*trigger*), bukan penentu tunggal tingkat risiko.

#### Rekomendasi Fitur Analisis yang Benar dan Bertanggung Jawab:
- **TETAPKAN PENDEKATAN KOMPARASI MULTI-SEKTORAL**: Dashboard harus menampilkan data curah hujan dan data risiko banjir secara **berdampingan (*juxtaposed*)** untuk memberikan konteks situasional, bukan mengabungkannya menjadi model prediksi kausalitas sederhana.
- **FOKUS PADA RISIKO GENANGAN LOKAL**: Jika ingin menghubungkan curah hujan stasiun dengan risiko, batasi interpretasi pada **potensi genangan permukaan lokal (*urban drainage pooling*)**, dengan menyertakan catatan metodologis (*disclaimer*) yang tegas.
- **SYARAT JIKA INGIN MEMBANGUN MODEL PREDIKSI FLOOD RISK**: Memerlukan data tambahan berupa:
  1. *Digital Elevation Model* (DEM) resolusi tinggi (LiDAR/InSAR).
  2. Data hidrometri tinggi muka air sungai (*river water level sensor*).
  3. Peta batas hidrologis Daerah Aliran Sungai (DAS) dan jaringan drainase primer/sekunder.

---

## 7. DAFTAR TEMUAN BERDASARKAN PRIORITAS

Berikut adalah inventarisasi temuan audit teknis yang dikelompokkan secara ketat:

### 1. PRIORITAS TINGGI (HIGH)

#### Temuan H-1: Preservasi Nilai NULL Berubah Menjadi 0.0 di Controller
- **File / Fungsi Terkait**: `app/Http/Controllers/DashboardController.php`, fungsi `sanitizeRainfallRecords()` (Baris 337).
- **Bukti Teknis**:  
  `'curah_hujan_mm' => is_numeric($row['curah_hujan_mm'] ?? null) ? (float) $row['curah_hujan_mm'] : 0.0`
- **Dampak Dashboard**: 356 rekaman yang di basis data bernilai `NULL` (data belum tersedia / stasiun tidak melapor) dikirim ke frontend sebagai `0.0`. Pada `RainfallView.vue` (L516–L517), perhitungan rata-rata stasiun membagi dengan 12 bulan meskipun ada bulan yang kosong, mendeflasi rata-rata curah hujan stasiun.
- **Rekomendasi Perbaikan**: Pertahankan nilai `null` asli dari model database:
  ```php
  'curah_hujan_mm' => ($row['curah_hujan_mm'] !== null && is_numeric($row['curah_hujan_mm'])) 
      ? (float) $row['curah_hujan_mm'] 
      : null,
  ```

#### Temuan H-2: 13 Indikator API Belum Memiliki Geometri Titik Spasial
- **File / Fungsi Terkait**: `app/Services/RainfallStationService.php`, `app/Models/DimStasiun.php`, layer WFS `geonode:poshujan_pt_5k`.
- **Bukti Teknis**: WFS Geoportal dan tabel `dim_stasiun` hanya memuat 9 stasiun. Empat stasiun DPUPKP (*Ringinharjo, Ngetal, Ngestiharjo, Karangploso*) dan 9 Pos Hujan BPP BMKG tidak memiliki koordinat lat/lng.
- **Dampak Dashboard**: Data curah hujan dari 13 indikator ini tidak dapat dimunculkan pada peta stasiun Leaflet dan tidak dapat dimanfaatkan dalam interpolasi IDW 75 kalurahan.
- **Rekomendasi Perbaikan**: Lakukan pengadaan koordinat lintang/bujur untuk 13 lokasi tersebut dan masukkan ke tabel master `dim_stasiun`.

---

### 2. PRIORITAS SEDANG (MEDIUM)

#### Temuan M-1: Sepuluh Rekaman Anomali '0,00' dengan Status 'tidakada'
- **File / Fungsi Terkait**: `app/Services/RainfallDataService.php`, fungsi `parseNumericValue()`.
- **Bukti Teknis**: Query menemukan 10 rekaman tahunan (9 Pos Hujan BPP tahun 2023 dan Stasiun Sedayu tahun 2025) memiliki teks `'0,00'` namun metadata `status = 'tidakada'`. Fungsi parsing mengonversinya menjadi angka desimal `0.0`.
- **Dampak Dashboard**: Menghasilkan nilai 0 mm pada tahun 2023 untuk BPP BMKG padahal status aslinya adalah data belum dilaporkan oleh instansi terkait.
- **Rekomendasi Perbaikan**: Tambahkan pengecekan silang atribut `status_data` pada `parsePayloadToDbRecords()`. Jika `status_data === 'tidakada'`, simpan `curah_hujan_mm` sebagai `null` meskipun teksnya berisi `'0,00'`.

#### Temuan M-2: Keterbatasan Data Permukiman Rawan Tahun 2024 pada 4 Kapanewon
- **File / Fungsi Terkait**: `storage/app/geospatial/settlement_kalurahan_2023.geojson`, `resources/js/pages/AnalyticsView.vue`.
- **Bukti Teknis**: Kolom `tahun_2024` bernilai 0 / kosong untuk Kapanewon Dlingo, Piyungan, Pleret, dan Sedayu.
- **Dampak Dashboard**: Tampilan analitik menunjukkan status pending survei dinas untuk wilayah-wilayah tersebut.
- **Rekomendasi Perbaikan**: Koordinasikan pembaruan layer berkala ke DPUPKP Bidang Perumahan dan Permukiman setelah survei teknis selesai.

---

### 3. PRIORITAS RENDAH (LOW)

#### Temuan L-1: Penyeragaman Format Satuan API ('Mm' vs 'mm')
- **File / Fungsi Terkait**: `storage/app/rainfall_api_json/*.json`.
- **Bukti Teknis**: DPUPKP mengirim satuan `'Mm'`, sedangkan BMKG mengirim satuan `'mm'`.
- **Dampak Dashboard**: Tidak ada dampak fungsional karena backend menyimpan nilai murni dalam milimeter, namun inkonsisten pada label metadata mentah.
- **Rekomendasi Perbaikan**: Terapkan fungsi `strtolower($data_unit)` pada proses ingest data.

#### Temuan L-2: Variasi Spasi Toponimi pada Sumber WFS Risiko Banjir
- **File / Fungsi Terkait**: Layer WFS `geonode:trisk_banjir`.
- **Bukti Teknis**: Atribut desa memuat `Karang Tengah`, `Kebon Agung`, dan `Sumber Agung`.
- **Dampak Dashboard**: Tidak ada dampak error karena sistem telah memiliki fungsi `normKey()`.
- **Rekomendasi Perbaikan**: Koordinasikan dengan pengelola GIS BPBD Bantul untuk standardisasi ejaan toponimi sesuai Kepmendagri.

---

## 8. REKOMENDASI PERBAIKAN DAN URUTAN IMPLEMENTASI

Rencana tindakan implementasi disusun dalam 3 fase terstruktur:

```mermaid
flowchart TD
    subgraph Fase_1 ["FASE 1: Integritas Data & Sanitasi NULL (Prioritas Segera)"]
        F1A["Perbaiki DashboardController::sanitizeRainfallRecords<br/>(Pertahankan NULL pada curah_hujan_mm)"]
        F1B["Update Perhitungan Rata-rata di RainfallView.vue<br/>(Abaikan data NULL dari pembagi length)"]
        F1C["Penyelarasan Logika Parsing Status 'tidakada'<br/>(Jika status tidakada, tetapkan sebagai NULL)"]
    end

    subgraph Fase_2 ["FASE 2: Pengayaan Geospasial Stasiun (Prioritas Menengah)"]
        F2A["Survei/Input Koordinat 13 Stasiun Tambahan<br/>(4 DPUPKP + 9 BMKG ke dim_stasiun)"]
        F2B["Perluas Cakupan Stasiun di RainfallInterpolationService<br/>(Tingkatkan stasiun IDW dari 9 menjadi 22 titik)"]
        F2C["Regenerasi Layer rainfall_kalurahan.geojson"]
    end

    subgraph Fase_3 ["FASE 3: Penyempurnaan Analitik & UI (Prioritas Lanjutan)"]
        F3A["Penyempurnaan Visualisasi Chart.js (spanGaps: true)<br/>(Garis terputus untuk periode data kosong)"]
        F3B["Pembaruan Layer Permukiman 2024 Pasca-Survei DPUPKP"]
    end

    Fase_1 --> Fase_2
    Fase_2 --> Fase_3
```

### Urutan Implementasi Teknis yang Disarankan:
1. **Langkah 1 (Fase 1 - Cepat & Mandiri)**:
   - Edit [DashboardController.php](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Http/Controllers/DashboardController.php#L337) agar rekaman dengan nilai `NULL` tidak diubah menjadi `0.0`.
   - Sesuaikan fungsi agregasi di [RainfallView.vue](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/pages/RainfallView.vue#L515-L518) agar hanya menghitung rekaman numerik yang valid dalam perhitungan rata-rata.
2. **Langkah 2 (Fase 1 - Logika Parsing)**:
   - Sesuaikan `RainfallDataService::parsePayloadToDbRecords()` agar rekaman dengan `status = 'tidakada'` secara otomatis disimpan sebagai `null` di database meskipun bernilai `'0,00'`.
3. **Langkah 3 (Fase 2 - Koordinasi Lintas Sektor)**:
   - Hubungi kontak teknis DPUPKP dan BMKG untuk mendapatkan koordinat 13 stasiun/pos hujan.
   - Perbarui seeder/tabel `dim_stasiun` dan daftarkan ke dalam keyword matcher `RainfallInterpolationService`.

---

## 9. KESIMPULAN KESIAPAN SISTEM

Berdasarkan seluruh hasil audit teknis mendalam yang telah dilaksanakan:

1. **Kesiapan Basis Data & Backend**:
   - Skema basis data PostgreSQL (`fact_curah_hujan`, `fact_risiko_banjir`, `fact_permukiman_rawan`, `dim_kalurahan`, `dim_kapanewon`) berada dalam kondisi **SANGAT BAIK DAN KONSISTEN**.
   - Mekanisme sinkronisasi *On-First-Open* berjalan aman dengan dukungan cache dan failover snapshot atomik.
2. **Kesiapan Geospasial**:
   - Seluruh 75 Kalurahan dan 17 Kapanewon telah terpetakan secara lengkap.
   - Layer risiko banjir, permukiman rawan, dan estimasi curah hujan IDW dapat dirender dengan stabil di peta Leaflet.
3. **Kelayakan Analitik**:
   - Arsitektur analitik saat ini telah mematuhi kaidah ilmiah yang ketat dengan menghindari klaim kausalitas semu antara stasiun hujan dan risiko banjir.
4. **Kelayakan Operasional**:
   - Sistem dinyatakan **LAYAK OPERASIONAL** untuk lingkungan peninjauan dan produksi bertahap, dengan catatan temuan Fase 1 (perbaikan sanitasi NULL di controller) segera diterapkan pada siklus implementasi berikutnya.
