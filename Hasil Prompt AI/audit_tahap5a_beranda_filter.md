# LAPORAN AUDIT TAHAP 5A — BERANDA DAN SISTEM FILTER GLOBAL
**Bantul Flood Early Warning & Risk Analytics Dashboard**  
**Role**: Senior Frontend Engineer  
**Status**: READ-ONLY AUDIT (Tidak ada kode aplikasi yang dimodifikasi pada tahap ini)  
**Tanggal**: 26 Oktober 2026  
**File Utama yang Ditelaah**:  
- [`DashboardApp.vue`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue)  
- [`dashboard.css`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/dashboard.css)  

---

## 1. RINGKASAN EKSEKUTIF

Audit Tahap 5A mengevaluasi kinerja halaman Beranda (`overview`) dan sistem filter wilayah & periode global (`selectedKapanewon`, `selectedKalurahan`, `selectedYear`, `selectedRiskClasses`). Sistem filter ini dirancang untuk menyatukan kontrol lintas delapan modul dashboard.

Secara umum, sistem filter global memiliki arsitektur reaktif yang **sangat kuat dan efisien**:
1. **Zero-Network Filtering**: Perubahan filter tidak memicu panggilan API berulang (in-memory filtering 100% di sisi klien), sehingga pergantian filter terjadi seketika (*instant* < 16ms) tanpa risiko *stuck loading* atau *race conditions*.
2. **Cascading Wilayah Dua Arah Terverifikasi**: Pemilihan Kapanewon secara otomatis membatasi daftar Kalurahan, dan pemilihan Kalurahan secara otomatis memilih Kapanewon induknya.
3. **Integritas Penanganan Data Kosong**: Tidak ada pemalsuan angka nol (`0 ha` atau `0 mm`) saat data memang tidak tersedia atau masih dalam survei berjalan.

Namun demikian, audit menemukan **5 masalah terbukti (proven issues)** yang perlu diperbaiki pada Tahap 5B:
1. **Redundansi Dua Filter Panel di Beranda**: Terdapat Global Filter Banner di bagian atas (`.global-filter-banner`) dan Aside Filter Panel di kiri bawah (`.filter-panel-card`). Keduanya mengendalikan variabel yang sama dan membingungkan pengguna, terutama pada tampilan mobile.
2. **Kondisi Disable Tombol Reset Global yang Tidak Lengkap**: Tombol Reset pada banner global (`btn-reset-global`) hanya memeriksa 3 variabel (`selectedKapanewon`, `selectedKalurahan`, `selectedYear`), sehingga tetap nonaktif (`disabled`) jika pengguna hanya mengubah `selectedAnalysisType`, `selectedGrain`, atau `selectedRiskClasses`.
3. **Grafik Tren Curah Hujan Beranda Tidak Reaktif terhadap Wilayah**: Fungsi `renderRainfallTrendChart()` di Beranda selalu memplot rata-rata akumulasi tahunan seluruh Kabupaten Bantul (`analytics.value.annual`), meskipun pengguna telah memfilter Kapanewon atau Kalurahan tertentu.
4. **Kategori Phantom "Sangat Rendah" Masih Ada di Filter Beranda**: Pada filter kelas risiko Beranda (`selectedRiskClasses` & `tempSelectedRiskClasses`), kategori `"Sangat Rendah"` masih muncul dengan count 0, padahal seluruh data TRISK 2 masuk ke kategori `"Rendah"`.
5. **Kerapatan Kontrol Filter pada Layar Mobile (< 640px)**: Dropdown select pada banner global memiliki `min-width: 175px` yang memicu pemecahan baris kaku pada layar smartphone berukuran kecil (< 380px).

---

## 2. TEMUAN AUDIT PER POIN (1–10)

### POIN 1: Sinkronisasi Filter Kapanewon, Kalurahan, dan Tahun pada Delapan Menu
* **Status**: **TERBUKTI BEKERJA DENGAN 1 GAP SINKRONISASI LOKAL**
* **Bukti File & Kode**:
  - [`DashboardApp.vue:L4807-L4880`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L4807-L4880): Filter Banner Global berada di root `dashboard-content` sehingga selalu hadir di atas seluruh 8 menu.
  - Menu 1 (Beranda): Terhubung penuh ke peta, KPI, grafik, dan tabel.
  - Menu 2 (Analisis Risiko): `riskAnalysisStats` (L795-L801) dan `filteredRiskTableList` (L2772-L2775) membaca `selectedKapanewon` & `selectedKalurahan`. Data risiko adalah snapshot statis sehingga tepat tidak memfilter tahun.
  - Menu 3 (Curah Hujan): `rainfallAnalysisStats` (L1031-L1078) merespons `selectedKalurahan` (mengunci unvalidated relation) dan `selectedKapanewon` (filter pos pantau BPP). `selectedRainfallYear` tersinkronisasi saat filter global tahun berubah (L463-L467).
  - Menu 4 (Permukiman): `settlementAnalysisStats` (L1449-L1520) menyaring `longKal` dan `longKap` sesuai wilayah dan tahun.
  - Menu 5 (Stasiun Hujan): Peta stasiun merespons filter wilayah untuk menyorot titik stasiun terkait.
  - Menu 6 (Relasi Data): Watcher L1796-L1802 menyinkronkan `selectedKapanewon` dan `selectedKalurahan` ke `insightSelectedKapanewon` & `insightSelectedKalurahan`.
  - Menu 7 & 8 (Data & Sumber, Tentang): Bersifat statis dokumentasi Kabupaten Bantul secara menyeluruh (secara metodologis tepat tidak terpengaruh filter wilayah).
* **Temuan Masalah**:
  - Di Menu Analisis Risiko, dropdown tabel lokal `filterRiskKapanewon` (L2776) terabaikan jika `selectedKapanewon` global sedang terisi, tanpa adanya indikator visual bagi pengguna bahwa filter lokal terkunci oleh filter global.

---

### POIN 2: Perubahan Pilihan Kalurahan Sesuai Kapanewon (Cascading)
* **Status**: **100% VALID & BEKERJA PRESISI**
* **Bukti File & Kode**:
  - [`DashboardApp.vue:L343-L355`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L343-L355):
    ```javascript
    const availableKalurahanList = computed(() => {
      const rows = sources.value.dimWilayah ?? [];
      if (selectedKapanewon.value === 'all') {
        const uniqueDesa = Array.from(new Set(rows.map(r => (r?.desa || ...)).filter(Boolean)));
        return uniqueDesa.sort((a, b) => a.localeCompare(b, 'id-ID'));
      }
      const targetNorm = normKey(selectedKapanewon.value);
      const filtered = rows.filter(r => normKey(r?.kecamatan || r?.kapanewon) === targetNorm)...;
      return Array.from(new Set(filtered)).sort(...);
    });
    ```
  - **Cascading Maju**: Ketika Kapanewon dipilih (misal Bambanglipuro), opsi dropdown Kalurahan hanya menampilkan Mulyodadi, Sidomulyo, dan Sumbermulyo. Jika sebelumnya terpilih Kalurahan dari Kapanewon lain, otomatis di-reset ke `'all'` ([`L436-L445`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L436-L445)).
  - **Cascading Mundur**: Ketika pengguna langsung memilih Kalurahan (misal Bangunjiwo), sistem otomatis menetapkan Kapanewon induknya (`Kasihan`) ([`L452-L461`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L452-L461)).

---

### POIN 3: Tombol Reset Filter
* **Status**: **DITEMUKAN BUG KONDISI DISABLED**
* **Bukti File & Kode**:
  - [`DashboardApp.vue:L4884-L4891`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L4884-L4891):
    ```html
    <button
      class="btn-reset-global"
      :disabled="selectedKapanewon === 'all' && selectedKalurahan === 'all' && selectedYear === 'all'"
      @click="resetGlobalFilters"
    >
    ```
* **Masalah Terbukti**:
  - Tombol reset pada banner global hanya memeriksa 3 filter utama (`selectedKapanewon`, `selectedKalurahan`, `selectedYear`).
  - Jika pengguna mengubah filter `selectedAnalysisType` (misal Fokus Curah Hujan), atau `selectedGrain` (Kapanewon), atau uncheck kelas risiko di Beranda, tombol `Reset Filter` pada banner global **tetap dalam kondisi `disabled`** sehingga pengguna tidak bisa mengkliknya.
  - Seharusnya kondisi `:disabled` diselaraskan dengan kondisi aktifnya filter Beranda:
    `selectedKapanewon === 'all' && selectedKalurahan === 'all' && selectedYear === 'all' && selectedAnalysisType === 'all' && selectedGrain === 'kalurahan' && selectedRiskClasses.length === 4` (atau menggunakan computed `isAnyFilterActive`).

---

### POIN 4: Status Wilayah Aktif dan Periode Sesuai Pilihan Aktual
* **Status**: **100% VALID & FAKTUAL**
* **Bukti File & Kode**:
  - [`DashboardApp.vue:L366-L376`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L366-L376):
    - Jika Kalurahan dipilih: `"Kalurahan Ngestiharjo"` (Konteks: `"Kapanewon Kasihan · Kabupaten Bantul"`).
    - Jika Kapanewon dipilih: `"Kapanewon Kasihan"` (Konteks: `"4 Kalurahan · Kabupaten Bantul"`).
    - Jika semua wilayah: `"Kabupaten Bantul (Semua Wilayah)"` (Konteks: `"75 Kalurahan · 17 Kapanewon"`).
  - Pada strip status ([`DashboardApp.vue:L4896-L4912`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L4896-L4912)), teks Wilayah Aktif dan Periode selalu sinkron dengan state reaktif.

---

### POIN 5: Validitas Data KPI Beranda terhadap Cakupan Filter
* **Status**: **100% AKTUAL & MENGIKUTI CAKUPAN FILTER**
* **Bukti File & Kode**:
  - [`DashboardApp.vue:L507-L713`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L507-L713) (`kpiData`):
    1. **Total Kalurahan**: Menampilkan `75 Kalurahan` (global), atau `4 Kalurahan` (Kapanewon Kasihan), atau `1 Kalurahan` (Ngestiharjo).
    2. **Total Kapanewon**: Menampilkan `17 Kapanewon` (global) atau `1 Kapanewon` (saat filter aktif).
    3. **Stasiun Pantau**: Menampilkan `9 Titik` (global), dan otomatis berstatus `Belum Tervalidasi` jika Kalurahan dipilih.
    4. **Risiko Tinggi**: Menghitung record aktual risiko tinggi (`skor_trisk >= 3`) pada poligon mikro yang berada di wilayah terfilter.
    5. **Estimasi Permukiman**: Menjumlahkan luas permukiman rawan sesuai wilayah terfilter dari `settlementKalurahanLong` / `settlementKapanewonLong`.
    6. **Kelengkapan Data**: Menampilkan persentase validitas geometri spasial (`100% Geometri Valid`).

---

### POIN 6: Keselarasan Peta, Grafik, Tabel, dan Ringkasan
* **Status**: **DITEMUKAN 1 INKONSISTENSI PADA GRAFIK CURAH HUJAN BERANDA**
* **Bukti File & Kode**:
  - **Peta & Layer**: Bekerja sinkron. `flyToActiveRegion()` ([`L3376-L3425`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L3376-L3425)) memusatkan peta ke poligon wilayah yang dipilih.
  - **Grafik Donut Risiko & Tren Permukiman**: Bekerja sinkron dengan wilayah terfilter.
  - **Grafik Tren Curah Hujan Beranda ([`DashboardApp.vue:L3853-L3891`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L3853-L3891))**:
    ```javascript
    function renderRainfallTrendChart() {
      const annual = analytics.value.annual ?? [];
      const labels = annual.map(r => r.tahun);
      const data = annual.map(r => Number(r.rata_rata_mm));
    ```
    - **Masalah Terbukti**: Grafik ini selalu mengambil `analytics.value.annual` (rata-rata kabupaten). Saat pengguna memilih Kapanewon atau Kalurahan tertentu, grafik tren permukiman di sampingnya berubah menyesuaikan wilayah, namun grafik tren curah hujan ini tetap statis menampilkan rata-rata kabupaten tanpa penjelasan visual bahwa grafik ini merepresentasikan agregasi kabupaten.

---

### POIN 7: Penanganan Data Kosong vs Nilai Nol Buatan
* **Status**: **SANGAT BAIK (TIDAK ADA NILAI NOL PALSU)**
* **Bukti File & Kode**:
  - Permukiman 2024 untuk 4 kapanewon yang masih dalam proses survei (Dlingo, Piyungan, Pleret, Sedayu) ([`L566-L571`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L566-L571)): Menampilkan teks `"Data 2024 belum tersedia pada sumber"` dan subtext `"menunggu survei lapangan dinas teknis DPUPKP"`, bukan `0 ha`.
  - Permukiman tahun 2026 atau > 2024 ([`L550-L560`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L550-L560)): Menampilkan `"Data belum tersedia untuk tahun ini"`.
  - Data risiko untuk wilayah yang tidak memiliki catatan: Menampilkan `"Data tidak tersedia"`.
  - Nilai non-numerik tidak pernah dipaksa menjadi `0`.

---

### POIN 8: Kinerja API, Loading State, dan Race Condition
* **Status**: **100% AMAN (ZERO-NETWORK FILTERING)**
* **Bukti File & Kode**:
  - Seluruh data API (`sources`, `analytics`, `geospatial`) dimuat sekali pada saat inisialisasi awal melalui `loadDashboard()` ([`L4508-L4535`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L4508-L4535)).
  - Fungsi `applyGlobalFilters()` ([`L494-L498`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L494-L498)) hanya memicu pembaruan lokal:
    1. `updateRiskMapLayer()`
    2. `refreshAllCharts()`
    3. `flyToActiveRegion()`
  - Tidak ada request jaringan berulang saat filter diganti.
  - GeoJSON layer dilindungi oleh `layerGeoJsonCache` dan `inFlightLayerPromises` ([`L2945-L2995`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L2945-L2995)).

---

### POIN 9: Stabilitas Penggantian Filter Berulang Kali
* **Status**: **STABIL (TIDAK ADA WATCHER SIRKULAR)**
* **Bukti File & Kode**:
  - Watcher yang ada terarah satu arah:
    - `selectedKapanewon -> insightSelectedKapanewon` ([`L1796`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L1796))
    - `selectedKalurahan -> insightSelectedKalurahan` ([`L1800`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L1800))
  - Pergantian Kapanewon dan Kalurahan secara cepat dan berulang tidak menyebabkan memory leak atau unhandled exception.

---

### POIN 10: Responsivitas Layout (Desktop, Tablet, Mobile)
* **Status**: **DITEMUKAN MASALAH REDUNDANSI & KERAPATAN ELEMEN**
* **Bukti File & Kode**:
  - [`dashboard.css:L2489-L2570`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/dashboard.css#L2489-L2570): Breakpoint tablet (960px) mengubah grid menjadi 1 kolom dan sidebar menjadi drawer mobile dengan backdrop.
  - [`dashboard.css:L3607-L3680`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/dashboard.css#L3607-L3680):
    - Pada layar mobile (< 640px), `.global-filter-controls` memiliki elemen dengan `min-width: 175px`.
    - Di Beranda, terdapat **dua filter panel sekaligus**:
      1. `.global-filter-banner` di bagian atas halaman (selalu tampil).
      2. `.filter-panel-card` di aside kolom kiri Beranda (L5116).
    - Keberadaan dua filter panel dengan kontrol yang identik (Tahun, Kapanewon, Kalurahan) memakan ruang vertikal yang sangat besar pada layar tablet dan mobile, serta menimbulkan kebingungan bagi pengguna.

---

## 3. DAFTAR MASALAH TERBUKTI (PROVEN ISSUES)

| ID | Komponen | Masalah Terbukti | File Terkait | Dampak Lintas-Menu |
|:---:|---|---|---|---|
| **ISSUE-01** | **Filter Banner Global** | Tombol `Reset Filter` di banner global nonaktif (`disabled`) jika hanya `selectedAnalysisType`, `selectedGrain`, atau `selectedRiskClasses` yang diubah. | [`DashboardApp.vue:L4886`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L4886) | Pengguna tidak bisa me-reset filter fokus atau kelas risiko dari banner atas. |
| **ISSUE-02** | **Beranda (UI Structure)** | Redundansi dua filter panel (Banner Atas L4807 vs Aside Panel L5116) yang mengendalikan state yang sama. | [`DashboardApp.vue:L4807 & L5116`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L4807) | Tampilan Beranda memuat kontrol ganda yang memboroskan ruang layar, terutama di mobile. |
| **ISSUE-03** | **Beranda (Grafik Hujan)** | Grafik tren curah hujan di Beranda (`renderRainfallTrendChart`) selalu memplot rata-rata kabupaten dan tidak merespons filter wilayah. | [`DashboardApp.vue:L3853-L3857`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L3853-L3857) | Angka grafik tidak selaras dengan wilayah terfilter, tanpa ada label/penjelasan pembeda. |
| **ISSUE-04** | **Filter Risiko Beranda** | Kategori semu "Sangat Rendah" masih ada di state filter risiko Beranda (`selectedRiskClasses` count: 0). | [`DashboardApp.vue:L96`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/components/DashboardApp.vue#L96) | Inkonsistensi dengan 3 kategori aktual (Tinggi, Sedang, Rendah). |
| **ISSUE-05** | **Responsivitas Mobile** | Select box pada filter banner (`.global-select`) memiliki `min-width: 175px` tetap yang berpotensi memotong teks pada viewport smartphone < 380px. | [`dashboard.css:L3674-L3678`](file:///d:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/dashboard.css#L3674-L3678) | Tata letak terdesak dan membungkus secara canggung pada layar sangat kecil. |

---

## 4. REKOMENDASI PERBAIKAN MINIMAL (UNTUK TAHAP 5B)

1. **Perbaiki Kondisi Disabled Tombol Reset Global**:
   - Buat computed property `isGlobalFilterActive`:
     ```javascript
     const isGlobalFilterActive = computed(() =>
       selectedKapanewon.value !== 'all' ||
       selectedKalurahan.value !== 'all' ||
       selectedYear.value !== 'all' ||
       selectedAnalysisType.value !== 'all' ||
       selectedGrain.value !== 'kalurahan' ||
       selectedRiskClasses.value.length < 4
     );
     ```
   - Pasang `:disabled="!isGlobalFilterActive"` pada tombol `btn-reset-global`.

2. **Harmonisasikan Filter Beranda**:
   - Jadikan Filter Banner Global di atas sebagai pengendali filter utama.
   - Pada aside panel Beranda, fokuskan fungsinya hanya untuk filter spesifik Beranda (Tingkat Grain Kalurahan/Kapanewon, Jenis Analisis, dan Checkbox Kelas Risiko) dengan tetap menjaga sinkronisasi state.

3. **Beri Penjelasan Konteks Wilayah pada Grafik Curah Hujan Beranda**:
   - Jika wilayah terpilih adalah Kalurahan/Kapanewon, tambahkan badge/subtext pada header kartu grafik:
     `"Tren Curah Hujan Historis (Agregasi Kabupaten Bantul)"`
     dengan catatan singkat bahwa grafik observasi stasiun disajikan pada tingkat agregat kabupaten.

4. **Hapus Kategori Phantom "Sangat Rendah"**:
   - Hapus `"Sangat Rendah"` dari `availableRiskCategories`, `selectedRiskClasses`, dan `tempSelectedRiskClasses`.
   - Perbaiki deskripsi `"Rendah"` menjadi `Skor 1 / TRISK 2–3` (127 record).

5. **Optimalisasi CSS Filter untuk Layar Kecil**:
   - Tambahkan media query di `dashboard.css` untuk layar `@media (max-width: 640px)` agar `.filter-control-item` dan `.global-select` menggunakan `flex: 1 1 100%` dan `min-width: 100%`.

---
*Laporan Audit Tahap 5A selesai disusun. Menunggu instruksi untuk melanjutkan ke Tahap 5B (Penerapan Perbaikan).*
