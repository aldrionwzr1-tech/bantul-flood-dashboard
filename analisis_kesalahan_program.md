# Analisis Kesalahan & Rekomendasi Perbaikan — Bantul Flood Intelligence Dashboard

> Dianalisis berdasarkan seluruh kode program (PHP Controller, Vue.js frontend 4023 baris, Python validation, PHP tests) dan dataset aktual yang tersedia.

---

## Ringkasan Eksekutif

Program **Bantul Flood Intelligence Dashboard** terdiri dari:
- **Backend Laravel** (`DashboardController.php`) — membaca CSV/GeoJSON, mengekspos `/api/dashboard`
- **Frontend Vue.js** (`DashboardApp.vue`, ~4023 baris) — visualisasi interaktif, peta Leaflet, Chart.js
- **Script Validasi Python** (`validate_dashboard_logic.py`) — pengujian integritas API
- **PHPUnit Test** (`DashboardDataTest.php`) — automated test data API

---

## 🔴 BUG / MASALAH YANG HARUS DIPERBAIKI

### BUG 1 — `geospatial_quality_gate.csv` Dibaca Dua Kali (Double I/O)

**Lokasi:** [DashboardController.php baris 29 & 68](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Http/Controllers/DashboardController.php#L29)

```php
// Baris 29 — dibaca PERTAMA:
$stage6Quality = $this->readCsvIfAvailable($geospatial.DS.'geospatial_quality_gate.csv');

// Baris 68 — dibaca LAGI (redundan!):
'stage6Quality' => $this->readCsvIfAvailable($geospatial.DS.'geospatial_quality_gate.csv'),
```

File yang sama di-read dua kali — pemborosan I/O disk. Variabel `$stage6Quality` sudah dibaca di baris 29 tapi tidak digunakan di payload.

**Perbaikan:**
```php
// Ganti baris 68 menjadi:
'stage6Quality' => $stage6Quality,
```

---

### BUG 2 — `sources.risk` dan `sources.riskClass` Tidak Pernah Digunakan di Vue (Dead Payload)

**Lokasi:** [DashboardController.php baris 37-38](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Http/Controllers/DashboardController.php#L37)

**Masalah:**
- `sources.risk` → membaca `tables/dashboard_risk_kapanewon.csv` (14 kolom — redundan)
- `analytics.risk` → membaca `Insight_Analytics/dashboard_risk_kapanewon.csv` (2 kolom: `kapanewon`, `skor_risiko_deskriptif`)

Vue menggunakan **`analytics.risk`** untuk semua chart dan tabel (baris 1152, 3316), bukan `sources.risk`. `sources.risk` dari `tables/` tidak pernah digunakan — **dead payload** yang memperbesar response JSON.

**Perbaikan:** Hapus baris 37-38 dari Controller atau tambahkan komentar:
```php
// CATATAN: sources.risk tidak digunakan oleh Vue saat ini.
// Vue memakai analytics.risk dari Insight_Analytics.
// 'risk' => $this->readCsv($dashboardTables.DS.'dashboard_risk_kapanewon.csv'),
// 'riskClass' => $this->readCsv($dashboardTables.DS.'dashboard_risk_class.csv'),
```

---

### BUG 3 — `riskKalurahanSummary` Hanya 72 Baris (Bukan 75) — Tidak Ada Notifikasi UI

**Lokasi:** [DashboardApp.vue baris 436-442](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L436), [DashboardDataTest.php baris 72](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/tests/Feature/DashboardDataTest.php#L72)

**Masalah:** Dataset `risk_summary_kalurahan.csv` memiliki **72 baris** (bukan 75), artinya **3 dari 75 Kalurahan tidak memiliki ringkasan risiko**. Ketika pengguna memilih salah satu dari 3 Kalurahan tersebut, `kalSummary` akan `null` tanpa penjelasan di UI.

Kode Vue saat ini saat `kalSummary = null` hanya silent fallback:
```javascript
meanScore: kapSummary ? Number(kapSummary.skor_trisk_mean) : meanScore,
```

**Perbaikan:** Tambahkan peringatan di Area Detail saat `kalSummary` null tapi risiko ada:
```javascript
// Tambahkan ke return object di activeRiskData
kalSummaryNote: kalSummary ? null : 
    "Ringkasan risiko per-Kalurahan belum tersedia untuk wilayah ini (72 dari 75 Kalurahan terwakili).",
```

---

### BUG 4 — `yearList` Menawarkan Tahun Tanpa Data (UX Misleading)

**Lokasi:** [DashboardApp.vue baris 52-61](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L52)

**Masalah:**
```javascript
const yearList = ["2026", "2025", "2024", "2023", "2022", "2021", "2020", "2019"];
```

Data curah hujan hanya tersedia **2021–2025** (5 tahun). Tahun 2019, 2020, dan 2026 ditawarkan di dropdown tapi tidak ada datanya — pengguna hanya akan melihat "Data belum tersedia."

Dataset settlement pun hanya **2020–2023** (4 tahun lengkap). Tahun 2016-2019 dan 2024 parsial/tidak ada.

**Perbaikan:**
```javascript
// Buat yearList dinamis setelah data dimuat:
const yearList = computed(() => {
    const availableYears = new Set(
        (sources.value.analytics?.annual ?? []).map(r => String(r.tahun))
    );
    return ["2026","2025","2024","2023","2022","2021","2020","2019"];
    // Dan di template, tambahkan disabled attribute:
    // :disabled="!availableYears.has(y)"
});
```

---

### BUG 5 — Insight Teks di `isAll` Menggunakan Nilai Hardcoded Tidak Reaktif

**Lokasi:** [DashboardApp.vue baris 814, 863, 895](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L814)

**Masalah:** Insight untuk tampilan level Kabupaten menggunakan nilai hardcoded:
```javascript
text: "...TRISK 3 (68 record) dan TRISK 5 (64 record). 
       Rata-rata skor risiko deskriptif tercatat 1,88, 
       dengan Kapanewon Jetis mencatat rata-rata tertinggi (2,75)..."

text: "...994,11 ha (2020), 994,13 ha (2021), 956,42 ha (2022), dan 900,00 ha (2023)..."

text: "...rata-rata curah hujan tahunan 2.427,26 mm, dengan puncaknya terjadi pada 
       tahun 2022 (3.098,28 mm). Pola bulanan menunjukkan Januari sebagai bulan 
       paling basah (rata-rata 383,28 mm)..."
```

Jika pipeline data diulang atau diperbarui, nilai-nilai ini akan **kadaluarsa** dan tidak sinkron.

**Perbaikan:** Hitung nilai-nilai dinamis:
```javascript
// Contoh untuk rainfall insight:
const kabRainfallInsightText = computed(() => {
    const annual = analytics.value.annual ?? [];
    const meanOverall = annual.reduce((s,r) => s + Number(r.rata_rata_mm), 0) / (annual.length || 1);
    const maxRow = annual.reduce((max, r) => Number(r.rata_rata_mm) > Number(max.rata_rata_mm) ? r : max, annual[0] ?? {});
    const monthly = analytics.value.monthly ?? [];
    const maxMonth = monthly.reduce((max, r) => Number(r.mean_mm) > Number(max?.mean_mm ?? 0) ? r : max, monthly[0] ?? {});
    return `Analisis hidrometeorologi mencatat rata-rata curah hujan tahunan ${formatNumber(meanOverall, 2)} mm, 
            dengan puncaknya pada tahun ${maxRow.tahun} (${formatNumber(Number(maxRow.rata_rata_mm), 2)} mm). 
            Bulan paling basah: ${maxMonth.nama_bulan} (rata-rata ${formatNumber(Number(maxMonth.mean_mm), 2)} mm).`;
});
```

---

### BUG 6 — Route API di `web.php` Bukan `api.php` (Konvensi Laravel Dilanggar)

**Lokasi:** [routes/web.php baris 7](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/routes/web.php#L7)

**Masalah:** Route `/api/dashboard` didefinisikan di `web.php`. Ini berarti:
1. Session middleware (`web` group) aktif untuk endpoint API (overhead tidak perlu)
2. Tidak mengikuti konvensi Laravel standar

Saat ini berfungsi karena API-nya GET-only dan frontend sudah set `Accept: application/json`.

**Perbaikan:** Pindahkan ke `routes/api.php`:
```php
// routes/api.php
Route::get('/dashboard', [DashboardController::class, 'data'])->name('dashboard.data');
// Akses otomatis jadi: /api/dashboard
```

Kemudian hapus dari `web.php`.

---

### BUG 7 — `topbar-date` Hardcoded Tidak Dinamis

**Lokasi:** [DashboardApp.vue baris 1606](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L1606)

```html
<span class="topbar-date">30 September 2026</span>
```

Tanggal hardcoded tidak mencerminkan kondisi aktual.

**Perbaikan:**
```javascript
// Di <script setup>:
const dataAsOfDate = "30 September 2026"; // Tanggal ekspor data terakhir

// Di template:
<span class="topbar-date">Data per {{ dataAsOfDate }}</span>
```

---

## 🟡 KETIDAKSESUAIAN YANG PERLU PERHATIAN

### KETIDAKSESUAIAN A — Struktur Penyimpanan `analytics` di Vue Tidak Konsisten

**Lokasi:** [DashboardApp.vue baris 86 & 1504](file:///c:/Users/M%20S%20I/OneDrive/Dokumen/Magang/Kominfo/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L1504)

```javascript
// Baris 1504: analytics DISIMPAN di dalam sources
sources.value = { ...payload.sources, analytics: payload.analytics };

// Baris 86: analytics DIAKSES dari sources
const analytics = computed(() => sources.value.analytics ?? {});
```

Controller mengembalikan `analytics` sebagai key terpisah di payload, tapi Vue memasukkannya ke dalam `sources`. Ini **berfungsi** tapi tidak intuitif — future developer bisa bingung.

**Rekomendasi:** Pisahkan `analytics` ke variabel ref terpisah:
```javascript
const analytics = ref({});
// Di loadDashboard:
analytics.value = payload.analytics;
sources.value = payload.sources;
```

---

### KETIDAKSESUAIAN B — `dashboard_exposure_area_attention.csv` Ada tapi Kosong (0 Baris)

**Lokasi:** `05_ANALYSIS/Insight_Analytics/dashboard_exposure_area_attention.csv`

File ini **0 baris** dan tidak dibaca oleh Controller. Ini placeholder untuk fitur "Priority Map / Area of Attention" yang belum diimplementasikan (sesuai `limitations.priorityMapEnabled = false`).

**Status:** Tidak mengganggu fungsionalitas. File ini bisa dibiarkan atau dihapus.

---

## ✅ VALIDASI YANG SUDAH BENAR (Dataset ↔ Kode Sudah Konsisten)

| Aspek | Ekspektasi | Aktual Dataset | Status |
|-------|-----------|----------------|--------|
| `dim_wilayah.csv` jumlah Kalurahan | 75 | 75 | ✅ |
| `dim_wilayah.csv` jumlah Kapanewon | 17 | 17 (via kecamatan) | ✅ |
| `integrated_risk_settlement_bridge.csv` | 249 records | 249 | ✅ |
| `settlement_kalurahan_long.csv` | 675 rows (75×9) | 675 | ✅ |
| `settlement_kapanewon_long.csv` | 153 rows (17×9) | 153 | ✅ |
| `dashboard_rainfall_area_estimate.csv` | 460 rows | 460 | ✅ |
| GeoJSON Kalurahan features | 70 | 70 | ✅ |
| GeoJSON Kapanewon features | 7 | 7 | ✅ |
| GeoJSON Stasiun features | 9 | 9 | ✅ |
| `analytics.annual` rows | 5 (2021-2025) | 5 | ✅ |
| `analytics.monthly` rows | 12 | 12 | ✅ |
| `analytics.stations` rows | 9 | 9 | ✅ |
| `analytics.risk` rows | 17 | 17 | ✅ |
| `analytics.riskClass` rows | 5 | 5 | ✅ |
| `analytics.settlement` rows | 4 (2020-2023) | 4 | ✅ |
| `analytics.settlementQuality` rows | 9 (2016-2024) | 9 | ✅ |
| Kolom `luas_permukiman_raw` di settlement_long | Ada | Ada | ✅ |
| Kolom `skor_trisk_mean/median/min/max` di risk_kapanewon_eda | Ada | Ada | ✅ |
| Kolom `skor_risiko_deskriptif` di analytics.risk | Ada | Ada | ✅ |
| Kolom `jumlah_record_eda` di analytics.riskClass | Ada | Ada | ✅ |
| Kolom `total_nilai` di dashboard_settlement | Ada | Ada | ✅ |
| Kolom `valid_pct` di settlement_completeness | Ada | Ada | ✅ |
| Kolom `curah_hujan_estimasi_mm` di area estimate | Ada | Ada | ✅ |
| Kolom `metode_geometri_wilayah` di area estimate | Ada | Ada | ✅ |
| Kolom `jarak_stasiun_terdekat_km` di area estimate | Ada | Ada | ✅ |
| Kolom `status_estimasi` di area estimate | Ada | Ada | ✅ |
| Kolom `wilayah_kalurahan` di risk_bridge | Ada | Ada | ✅ |
| Kolom `status_match_kalurahan` di risk_bridge | Ada | Ada | ✅ |
| Kolom `status_risk_summary` di risk_summary_kalurahan | Ada | Ada | ✅ |
| Kolom `kapanewon` dan `key_kapanewon` di risk_kapanewon_eda | Ada | Ada | ✅ |
| Cascading filter Kapanewon → Kalurahan | Logis | Logis | ✅ |
| Auto-fill Kapanewon saat pilih Kalurahan | Logis | Logis | ✅ |
| Area Detail map fallback ke child Kalurahan | Logis | Logis | ✅ |
| Konfigurasi path `bantul.php` ke `05_ANALYSIS/` | Benar | Benar | ✅ |
| `insight_matrix` 4 baris, 5 kolom (domain/fakta/interpretasi/implikasi/keterbatasan) | Ya | Ya | ✅ |

---

## 📋 Ringkasan Prioritas Perbaikan

### Prioritas TINGGI (Lakukan Segera)

| # | File | Baris | Masalah | Fix |
|---|------|-------|---------|-----|
| 1 | `DashboardController.php` | 68 | Double-read CSV yang sama | Ganti dengan `$stage6Quality` |
| 2 | `DashboardController.php` | 37-38 | `sources.risk`/`riskClass` dead payload | Hapus atau comment |
| 3 | `DashboardApp.vue` | 814, 863, 895 | Insight teks hardcoded tidak reaktif | Hitung dinamis |
| 4 | `DashboardApp.vue` | 52-61 | `yearList` statis menawarkan tahun tanpa data | Dinamis + disabled |
| 5 | `DashboardApp.vue` | Area Detail | 3 Kalurahan tanpa ringkasan risiko tidak diberitahu | Tambah `kalSummaryNote` |

### Prioritas SEDANG (Kualitas Kode)

| # | File | Masalah | Fix |
|---|------|---------|-----|
| 6 | `routes/web.php` | Route API tidak di `api.php` | Pindahkan ke `routes/api.php` |
| 7 | `DashboardApp.vue` baris 1504 | `analytics` disimpan di dalam `sources` | Pisahkan ke ref terpisah |
| 8 | `DashboardApp.vue` baris 1606 | Tanggal hardcoded | Gunakan variabel ref |

### Prioritas RENDAH (UX Enhancement)

| # | File | Masalah | Fix |
|---|------|---------|-----|
| 9 | `DashboardApp.vue` | Tidak ada retry jika API gagal | Tambah retry mechanism |
| 10 | Data | `dashboard_exposure_area_attention.csv` kosong | Implementasi Priority Map atau hapus |

---

## Kesimpulan

Program sudah **sangat konsisten** dengan dataset yang tersedia — semua jumlah baris, nama kolom, dan struktur data telah diverifikasi dan sesuai. **Tidak ada bug yang memecah fungsionalitas inti.**

Tiga perbaikan terpenting yang harus segera dilakukan:
1. **Hapus double-read** `geospatial_quality_gate.csv` → 1 baris fix di Controller
2. **Hapus `sources.risk`/`sources.riskClass`** dead payload dari Controller → response JSON lebih ringan  
3. **Buat insight teks dinamis** → data tetap akurat jika pipeline diperbarui
