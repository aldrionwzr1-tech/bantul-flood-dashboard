# LAMPIRAN LAPORAN KPTI

Sesuai ketentuan **Bab VI (Sistematika Laporan)** dan **Lampiran A–E** pada *Draf Buku Panduan KPTI Program Studi S1 Informatika Universitas Ahmad Dahlan*, berikut kelengkapan lampiran yang disiapkan:

---

## Lampiran 1 — Format Logbook (Sesuai Lampiran A Panduan KPTI)
- **Ketentuan:** Diisi per minggu, **ditulis tangan**, diparaf Pembimbing Lapangan / Dosen Pembimbing setiap kegiatan, diparaf Dosen Pengampu Kelas per minggu, dengan jumlah bimbingan minimal **4x sebelum UTS (Minggu 4–7)** dan **3x setelah UTS (Minggu 8–10)**.
- **Bahan Isian Terverifikasi:** Gunakan pemetaan aktivitas pada `documentation_laporan_kpti/13_pemetaan_aktivitas_magang.md` beserta catatan bimbingan aktual mahasiswa.

## Lampiran 2 — Halaman Judul & Halaman Pengesahan (Lampiran B & C)
- Disusun mengikuti format `00_Halaman_Awal.md` (Calibri 14 pt / 12 pt) dan dicetak untuk ditandatangani Pembimbing, Penguji, dan Kaprodi S1 Informatika.

## Lampiran 3 — Pembagian Tugas & Kontribusi Individual (Wajib untuk Proyek Berkelompok, Bab 5.3)
- Merujuk pada `documentation_laporan_kpti/12_pemetaan_kontribusi_individu.md`.
- **Format Tabel yang Dilampirkan:**
  - Kolom: `No | Nama Mahasiswa | NIM | Peran Utama | Rincian Kontribusi Teknis & Non-Teknis | Bukti Commit / Artefak`.
  - *(Lengkapi pemisahan tugas pasti antara Haikal, Aldrion, dan Aldi sesuai konfirmasi dari `14_informasi_yang_masih_dibutuhkan.md`.)*

## Lampiran 4 — Tautan Source Code / Repository & Bukti Validasi Sistem
- **Repository GitHub:** `https://github.com/aldrionwzr1-tech/bantul-flood-dashboard` (Branch: `feature/iteration-2-polish`).
- **Bukti Validasi Sistem:**
  - `docs/TESTING_AND_VERIFICATION.md` (Baseline 70/70 PHPUnit).
  - Hasil pengujian aktual sesi audit (`documentation_laporan_kpti/09_dokumentasi_pengujian.md`): `npm run build` (1.907 modul, 841 ms), 5 suite `.mjs` frontend (193 PASS, 0 FAIL), dan `php artisan test --compact` (118/172 passed; 46 error driver SQLite lokal).

## Lampiran 5 — Draf Konten Poster Ukuran A3 (Sesuai Lampiran D Panduan KPTI)
Poster disusun **1 per kelompok/karya** berukuran **A3** dengan 10 elemen wajib:
1. **Judul Proyek:** *Bantul Flood Intelligence: Platform Analitik dan Pemetaan Geospasial Kebencanaan Hidrometeorologi Kabupaten Bantul*.
2. **Tim Pelaksana Proyek:** Haikal (`[NIM]`), Aldrion (`[NIM]`), Aldi (`[NIM]`) — Prodi S1 Informatika UAD, Mitra: Diskominfo Kabupaten Bantul.
3. **Latar Belakang:** Fragmentasi data curah hujan, risiko banjir, dan permukiman rawan banjir pada 75 Kalurahan & 17 Kapanewon serta risiko gangguan API eksternal.
4. **Tujuan:** Mengintegrasikan data Satu Data Bantul dan Geoportal WFS ke dalam dashboard analitik dan peta interaktif yang andal.
5. **Gambaran Produk:** Aplikasi web Laravel 13 + Vue 3 SPA + PostgreSQL/PostGIS + Leaflet + Chart.js.
6. **Fitur Produk:** 6 modul halaman (*Beranda, Risiko Banjir, Curah Hujan, Peta Geospasial, Analisis Data, Sumber Data*), peta 4 layer, filter *cascading*, *dark mode*, interpolasi IDW, dan *two-tier resilience*.
7. **Tahapan Pengembangan:** Pipeline 7 tahap (Collection, Validation & Standardization, Integration, EDA, Insight & Analytics, Geospatial Intelligence, Dashboard Development).
8. **Cara Kerja:** API Satu Data & WFS Geoportal → Pipeline/Sync Job (atomic lock) → PostgreSQL/PostGIS + Snapshot Fallback → REST API Laravel → Vue 3 SPA.
9. **Kesimpulan:** Sistem terintegrasi penuh untuk 75/75 Kalurahan & 17/17 Kapanewon; 193 uji frontend lulus 100%.
10. **Acknowledgement:** Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul & Program Studi S1 Informatika FTI Universitas Ahmad Dahlan.

## Lampiran 6 — Konsep Video Teaser 3–5 Menit (Sesuai Lampiran E Panduan KPTI)
- **Ketentuan Wajib:** Durasi **3–5 menit**, format **landscape**, terdapat **identitas prodi & logo UAD**, **identitas tim pelaksana**, **narasi audio penjelasan**, serta merupakan **hasil rekaman/taping langsung demonstrasi aplikasi (bukan slideshow foto)**.
- **Alur Adegan yang Disarankan:**
  - `00:00–00:30` Intro (Logo UAD, Prodi S1 Informatika, Judul Proyek, Tim & Mitra Diskominfo Bantul).
  - `00:30–01:15` Latar belakang masalah & sumber data (Satu Data Bantul + Geoportal WFS).
  - `01:15–03:30` *Screen recording* demonstrasi langsung 6 halaman dashboard (*Beranda*, filter wilayah, peta 4 layer Leaflet, *Risiko Banjir*, *Curah Hujan*, *Geospasial*, *Analisis Data*, *Sumber Data* & *dark mode*).
  - `03:30–04:15` Penjelasan singkat arsitektur (Laravel 13, Vue 3, PostGIS, *two-tier resilience*, pengujian) dan penutup.
