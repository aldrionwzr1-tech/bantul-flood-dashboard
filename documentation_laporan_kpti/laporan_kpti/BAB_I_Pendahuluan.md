# BAB I — PENDAHULUAN

## 1.1 Latar Belakang

Perkembangan kebutuhan tata kelola pemerintahan berbasis data (*data-driven governance*) menuntut lulusan Program Studi S1 Informatika tidak hanya menguasai konsep teoretis di ruang kuliah, tetapi juga mampu menerapkan rekayasa perangkat lunak dan pengolahan data pada permasalahan nyata di lingkungan kerja. Melalui mata kuliah Kerja Praktik Teknologi Informasi (KPTI) pada Kurikulum 2026 Universitas Ahmad Dahlan (UAD), mahasiswa diberi kesempatan untuk mengimplementasikan kompetensi teknis tersebut dalam proyek nyata di instansi mitra, sekaligus melatih kemampuan pemecahan masalah, kolaborasi tim, dan pertanggungjawaban akademik melalui karya yang terdokumentasi.

Pelaksanaan KPTI pada skema Magang Industri dilakukan di Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul. Sebagai instansi pengelola infrastruktur teknologi informasi, portal Satu Data Bantul, dan Geoportal Kabupaten Bantul, Diskominfo memiliki peran strategis dalam menyediakan keterbukaan data lintas sektor. Salah satu domain data krusial bagi Pemerintah Kabupaten Bantul adalah data kebencanaan hidrometeorologi, khususnya curah hujan, zona tingkat risiko banjir, sebaran stasiun pemantau hujan, serta luas kawasan permukiman rawan banjir pada 75 Kalurahan dan 17 Kapanewon.

Meskipun berbagai dataset kebencanaan tersebut telah tersedia pada portal resmi pemerintah daerah—yaitu REST API Satu Data Bantul untuk data deret waktu curah hujan dan GeoServer *Web Feature Service* (WFS) Geoportal Bantul untuk data spasial—pengelolaannya di lapangan masih menghadapi sejumlah tantangan teknis. Data tersimpan secara terpisah pada beberapa layanan dan format (REST API JSON, GeoServer WFS, serta berkas Excel historis), terdapat variasi penulisan nama Kalurahan dan Kapanewon antar-dataset yang menghambat penggabungan relasional, serta terdapat ketergantungan pada stabilitas koneksi API eksternal yang berisiko mengalami *timeout*. Selain itu, penyebaran 9 titik stasiun pengamatan hujan spasial belum dilengkapi estimasi curah hujan wilayah pada level 75 Kalurahan, sementara sebagian data sektoral memiliki nilai kosong (*missing values*) atau kelengkapan tahun berjalan yang belum seragam.

Berdasarkan permasalahan tersebut, dikembangkan sistem **Bantul Flood Intelligence**, sebuah platform analitik, pemetaan geospasial, dan pemantauan kebencanaan hidrometeorologi Kabupaten Bantul. Sistem ini memadukan *pipeline* rekayasa data 7 tahap berbasis Python dengan aplikasi web dashboard modern berbasis Laravel 13, Vue 3, Leaflet, Chart.js, dan PostgreSQL/PostGIS. Melalui sistem ini, data multidomain yang sebelumnya terfragmentasi diintegrasikan dengan standar kejujuran data (pencegahan *double-counting*, penanganan nilai kosong tanpa konversi nol buatan, dan *fallback* snapshot lokal) sehingga siap dimanfaatkan untuk pemantauan wilayah oleh Diskominfo Kabupaten Bantul.

---

## 1.2 Tujuan

Pelaksanaan Kerja Praktik Teknologi Informasi (KPTI) dan pengembangan sistem **Bantul Flood Intelligence** memiliki tujuan sebagai berikut:

1. **Tujuan Pelaksanaan KPTI (Akademik & Profesional):**
   - Menerapkan pengetahuan informatika—meliputi rekayasa data, pengembangan aplikasi web *full-stack*, basis data spasial, serta pengujian perangkat lunak—pada kebutuhan nyata di Diskominfo Kabupaten Bantul.
   - Melatih kemampuan kolaborasi tim, manajemen proyek teknologi informasi, serta penyusunan dokumentasi teknis dan laporan akademik yang dapat dipertanggungjawabkan.
   - Menghasilkan karya nyata (*capstone*) beserta luaran wajib KPTI berupa laporan individual, poster, dan video demonstrasi sistem.

2. **Tujuan Pengembangan Sistem:**
   - Mengintegrasikan data curah hujan historis (2021–2025), 249 zona poligon risiko banjir, sebaran 9 stasiun hujan spasial, dan data permukiman rawan banjir pada 75 Kalurahan dan 17 Kapanewon ke dalam satu platform terpusat.
   - Menyediakan antarmuka dashboard analitik dan peta geospasial interaktif untuk mempermudah pemantauan kondisi hidrometeorologi dan kerawanan wilayah Kabupaten Bantul.
   - Menjamin keandalan ketersediaan data melalui mekanisme ketahanan berlapis (*two-tier resilience*), sinkronisasi otomatis terjadwal maupun *on-first-open*, validasi kualitas snapshot, serta penyimpanan terstruktur di PostgreSQL/PostGIS.

---

## 1.3 Ruang Lingkup

Untuk menjaga fokus pengerjaan proyek dan kejelasan batasan tanggung jawab individual sesuai ketentuan pelaporan KPTI, ruang lingkup pekerjaan ditetapkan sebagai berikut:

1. **Ruang Lingkup Wilayah dan Data:**
   - Cakupan geografis meliputi seluruh wilayah administratif Kabupaten Bantul yang terdiri atas **17 Kapanewon** dan **75 Kalurahan** dengan sistem proyeksi koordinat standar `EPSG:4326` (WGS 84).
   - Data yang diolah meliputi 22 indikator curah hujan Satu Data Bantul (periode historis 2021–2025), 249 zona poligon tingkat risiko banjir (`geonode:trisk_banjir`), 9 titik stasiun/pos hujan spasial (`geonode:poshujan_pt_5k`), serta luas permukiman rawan banjir tingkat Kalurahan dan Kapanewon (periode tren konsisten 2020–2023 dan status kelengkapan berjalan 2024).
   - Sistem bersifat **analitik deskriptif-historis dan monitoring**, bukan sistem prediksi kejadian banjir maupun sistem peringatan dini *real-time*.

2. **Ruang Lingkup Teknologi dan Fitur:**
   - *Pipeline* pengolahan data menggunakan Python (`pandas`, `geopandas`, `shapely`, `requests`, `sqlalchemy`) melalui 7 tahap terstruktur.
   - Aplikasi web dikembangkan menggunakan **Laravel 13** (PHP `^8.3`), **Blade**, **Vue 3** (`^3.5.43`), **Vite** (`^8.0.0`), **Leaflet** (`^1.9.4`), **Chart.js** (`^4.5.1`), serta **PostgreSQL 16 + PostGIS 3.4** melalui Docker Compose.
   - Fitur utama dashboard terorganisasi ke dalam 6 modul halaman: **Beranda**, **Risiko Banjir**, **Curah Hujan**, **Peta Geospasial**, **Analisis Data**, dan **Sumber Data**, dilengkapi filter global *cascading*, *dark mode*, interpolasi curah hujan *Inverse Distance Weighting* (IDW), serta pengujian otomatis backend dan frontend.

3. **Ruang Lingkup Tanggung Jawab Individual Mahasiswa:**
   - Proyek **Bantul Flood Intelligence** dikembangkan oleh tim beranggotakan tiga mahasiswa (Haikal, Aldrion, dan Aldi) pada periode `[TANGGAL MULAI] – [TANGGAL SELESAI]`.
   - Laporan KPTI ini disusun secara individual oleh **`[NAMA MAHASISWA]`** (`NIM: [NIM MAHASISWA]`) dengan fokus kontribusi pribadi pada: `[SEBUTKAN PERAN SPESIFIK ANDA — misalnya: perancangan dan redesign UI/UX frontend Vue 3, implementasi peta Leaflet & grafik Chart.js, optimasi performa loading, serta penyusunan dokumentasi pengujian]` *(sesuaikan setelah konfirmasi dari dokumen 14_informasi_yang_masih_dibutuhkan.md)*.
