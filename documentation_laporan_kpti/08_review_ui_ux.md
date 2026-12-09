# 08 — Review UI/UX Aplikasi Bantul Flood Intelligence

Evaluasi berikut didasarkan pada pemeriksaan langsung komponen layout (`DashboardLayout.vue`, `Navbar.vue`, `Sidebar.vue`), halaman Vue (`pages/*.vue`), konfigurasi tipografi (`dashboard.blade.php`), dan stylesheet (`05_ANALYSIS/Dashboard/dashboard.css`).

---

## 1. Tata Letak dan Navigasi
- **Layout Shell (`DashboardLayout.vue`, `Sidebar.vue`, `Navbar.vue`):** Menggunakan pola *dashboard* klasik dua kolom: *sidebar* tetap di sisi kiri (berlatar wallpaper Wisata Bantul dengan overlay biru dongker/navy dan logo resmi Kabupaten Bantul) serta area konten utama dengan *top header* (`Navbar.vue`) di bagian atas.
- **Navigasi:** 6 menu utama (*Beranda*, *Risiko Banjir*, *Curah Hujan*, *Peta Geospasial*, *Analisis Data*, *Sumber Data*) dilengkapi ikon konsisten dari `@lucide/vue` dan *breadcrumb* dinamis (`Bantul Flood / <ActiveTitle>`) di `Navbar.vue:58-62`.
- **Kontrol Kontekstual:** Dropdown filter cepat (*Tahun Analisis* dan *Wilayah Fokus 17 Kapanewon*) serta indikator status *geometri valid* hanya ditampilkan di header saat berada di `overview` (`v-if="activeView === 'overview'"`), sehingga halaman lain tetap bersih dari kontrol yang tidak relevan.

## 2. Konsistensi Desain, Warna, dan Dark Mode
- **Desain & Warna:** Menggunakan palet warna pemerintah/analitik berbasis biru navy (`#0B1F3A` pada `meta theme-color` di `dashboard.blade.php:6`), aksen biru (`#2563EB`), serta pengkodean warna risiko yang seragam di peta, badge, dan grafik (dikelola melalui `riskCalculators.js`: `getRiskColor`, `getRiskStrokeColor`, `getRiskBadgeClass`).
- **Dark Mode:** Tombol pengalih tema terang/gelap (`theme-toggle-btn` dengan ikon `Sun`/`Moon`) selalu tersedia di `Navbar.vue:108-116` dan dikelola terpusat oleh `useTheme.js`. Warna teks pada canvas Chart.js (`centerTextPlugin` di `useChartManager.js:19-25`) ikut menyesuaikan secara otomatis (`#F8FAFC` / `#94A3B8` saat dark mode vs `#0F172A` / `#64748B` saat light mode).

## 3. Tipografi
- `resources/views/dashboard.blade.php:11` memuat 4 keluarga font Google: **Inter**, **Plus Jakarta Sans**, **Poppins**, dan **Sora** (misalnya `Sora` digunakan untuk angka KPI/center-text grafik dan `Plus Jakarta Sans` untuk label UI).

## 4. Responsivitas
- `Navbar.vue:55-57` menyediakan tombol menu mobile (`mobile-menu-btn`) untuk membuka/menutup *sidebar drawer* pada layar kecil.
- `05_ANALYSIS/Dashboard/dashboard.css` memiliki **10 aturan `@media`** yang mencakup:
  - Lebar layar: `1280px`, `1200px`, `1024px`, `960px`, `768px`, dan `640px`.
  - Tinggi layar: `820px` dan `680px`.
  - Aksesibilitas gerak: `@media (prefers-reduced-motion: reduce)` pada baris 2910.

## 5. Hierarki Informasi, Kemudahan Penggunaan, dan Keterbacaan
- **Hierarki Informasi:** Setiap halaman diawali `PageHero.vue` untuk konteks halaman, diikuti kartu KPI ringkasan di atas, lalu visualisasi grafik/peta, dan tabel detail di bagian bawah.
- **Keterbacaan Grafik & Peta:**
  - Grafik curah hujan memutus garis (`spanGaps: false`) untuk data kosong agar pengguna tidak salah menafsirkan kekosongan data sebagai angka `0`.
  - Peta Leaflet menggunakan susunan `pane` bertingkat (`rainfallPane` < `settlementPane` [420] < `riskPane` [430] < `stationsPane` [450], terverifikasi di `test_stage_7e3b3_integration.mjs`) sehingga titik stasiun selalu berada di atas dan zona risiko tidak tertutup oleh layer permukiman.
  - Format angka mengikuti lokal Indonesia (koma desimal, titik ribuan via `formatNumber()`).
