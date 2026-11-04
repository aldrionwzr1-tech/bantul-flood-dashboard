# Laporan TAHAP 5B — Perbaikan Beranda & Filter Global

## Ringkasan Eksekusi

| Item | Hasil |
|------|-------|
| `npm run build` | ✅ passed — 682ms, tanpa error/warning |
| `php artisan test` | ✅ 70 tests, 1759 assertions, 0 failures |
| File diubah | `DashboardApp.vue`, `dashboard.css` |

---

## ISSUE-01 — Reset Button Tidak Merespons Filter Non-Lokasi

**Masalah:** `:disabled` hanya memeriksa `selectedKapanewon`, `selectedKalurahan`, `selectedYear`. Filter `selectedAnalysisType`, `selectedGrain`, dan `selectedRiskClasses` tidak terdeteksi.

**Perbaikan:**
- Tambah computed `isGlobalFilterActive` yang memeriksa **semua 6 parameter filter**.
- Update `:disabled="!isGlobalFilterActive"` pada `.btn-reset-global` (top bar) **dan** `.btn-reset-filter-beranda` (sidebar Beranda).
- Logika reset dalam `resetGlobalFilters` kini memulihkan `selectedAnalysisType`, `selectedGrain`, dan `selectedRiskClasses` ke nilai awal.

```javascript
const isGlobalFilterActive = computed(() => {
  return selectedKapanewon.value !== 'all' ||
    selectedKalurahan.value !== 'all' ||
    selectedYear.value !== 'all' ||
    selectedAnalysisType.value !== 'all' ||
    selectedGrain.value !== 'kalurahan' ||
    selectedRiskClasses.value.length < 3;
});
```

---

## ISSUE-02 — Kategori "Sangat Rendah" Tidak Eksis di Data Aktual

**Masalah:** `availableRiskCategories` mendaftarkan 4 kategori termasuk "Sangat Rendah" dengan `count: 0`. Kelas ini tidak pernah ada di dataset — TRISK 2 termasuk kelas **Rendah** (skor 1), menjadikan total 3 kelas saja (Tinggi: 107, Sedang: 15, Rendah: 127).

**Perbaikan (konsisten di seluruh codebase):**

| Lokasi | Perubahan |
|--------|-----------|
| `selectedRiskClasses` & `tempSelectedRiskClasses` | `['Tinggi', 'Sedang', 'Rendah']` |
| `availableRiskCategories` | hapus entry Sangat Rendah; update `scoreDesc` Rendah → `'Skor 1 / TRISK 2–3'` |
| `riskCategoryCounts` computed | hapus key `Sangat Rendah`, default ke `Rendah` |
| `riskFilterSummary` computed | `len === 3 → 'Semua Kelas (3)'` |
| `riskBreakdown` computed | hapus `sangatRendah`, default `else` → `rendah` |
| `kpiData` risk filter | `length < 3`, default `kat = 'Rendah'` |
| `filteredRiskTable` | `length < 3` |
| `updateRiskMapLayer` | default `kat = 'Rendah'` |
| `renderDonutChart` | 3 label + 3 warna |
| Template dropdown trigger | `< 3` |
| Template filter badge & legend | `< 3`, hapus entry Sangat Rendah |
| Template donut legend | hapus baris Sgt Rendah |
| Template chip threshold | `< 3` |
| `resetRiskClassesFilter`, `selectAllTempRiskClasses`, `removeChip`, `resetGlobalFilters` | `['Tinggi', 'Sedang', 'Rendah']` |

---

## ISSUE-03 — Beranda Rainfall Trend Chart Agnostik Wilayah & Station

**Masalah:** `renderRainfallTrendChart()` selalu menggunakan `analytics.value.annual` (agregasi Kabupaten), mengabaikan `selectedStation`.

**Perbaikan:**
- Refaktor `renderRainfallTrendChart()` agar mendukung mode **per stasiun** (cari record TAHUNAN/sum BULANAN) dan **rata-rata 9 stasiun** (gunakan `analytics.annual`).
- Subtitle chart card di Beranda sekarang dinamis: `"Stasiun X · 2021–2025 (mm)"` atau `"Rata-rata 9 Stasiun · Agregasi Kabupaten Bantul · 2021–2025 (mm)"`.
- Footer chart card juga dinamis sesuai mode yang aktif.

---

## ISSUE-04 — Insight Cards Beranda Menggunakan Angka Hardcoded

**Masalah:** Ketiga kartu "Temuan Utama" berisi angka literal yang tidak berubah mengikuti data API.

**Perbaikan:**  
Kartu sekarang di-bind ke computed properties yang sudah ada:
- Curah hujan tertinggi → `annualStats.peakYear`, `annualStats.peakVal`, `annualStats.meanVal`
- Puncak musim hujan → `monthlyPeakStats.peakMonth`, `monthlyPeakStats.peakVal`, `monthlyPeakStats.minMonth`, `monthlyPeakStats.minVal`
- Konsentrasi risiko → `riskAnalysisStats.topRecordKapanewon`, `riskAnalysisStats.topMeanKapanewon`

---

## ISSUE-05 — Mobile Layout Wrapping

**Masalah:** `.global-select` memiliki `min-width: 175px` yang menyebabkan overflow/wrapping pada layar < 640px.

**Perbaikan:** Tambah `@media (max-width: 640px)` di [`dashboard.css`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/dashboard.css):
- `.global-filter-controls` → column layout
- `.filter-control-item` → full width
- `.global-select` → `width: 100%; min-width: unset`
- `.btn-reset-global` → full width + center align

---

## Perubahan yang Tidak Dilakukan (Dipertahankan)

| Item | Alasan |
|------|--------|
| `isRegionFiltered` | Tetap digunakan untuk banner konteks wilayah — sudah tepat |
| `selectedKalurahan` cascade | Cascading Kapanewon→Kalurahan sudah berfungsi benar sejak awal |
| KPI card values | Sudah dihitung dari data aktual, bukan hardcoded |
| Layout, warna, navigasi | Tidak ada perubahan visual destructive |
| Backend API | Tidak disentuh — murni perubahan frontend |

---

## Status Sisa Keterbatasan (Diakui, Tidak Dapat Diperbaiki Frontend)

> [!NOTE]
> - Stasiun → Kalurahan: hubungan spasial belum divalidasi secara resmi; pesan kosong ditampilkan ketika `selectedKalurahan !== 'all'` di chart curah hujan Beranda.
> - Data risiko banjir bersifat snapshot statis (tanpa dimensi waktu); filter tahun tidak diterapkan pada menu Analisis Risiko.
> - Data permukiman 2024 untuk Dlingo, Piyungan, Pleret, Sedayu belum tersedia; pesan "belum tersedia" ditampilkan.
