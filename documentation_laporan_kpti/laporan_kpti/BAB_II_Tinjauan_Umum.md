# BAB II — TINJAUAN UMUM

## 2.1 Profil Instansi Diskominfo Kabupaten Bantul

Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul merupakan perangkat daerah Pemerintah Kabupaten Bantul yang menyelenggarakan urusan pemerintahan di bidang komunikasi, informatika, statistik sektoral, dan persandian. Dalam mendukung transformasi digital pemerintah daerah, Diskominfo Kabupaten Bantul mengelola berbagai layanan data terbuka dan infrastruktur digital publik, di antaranya portal **Satu Data Bantul** (`https://data.bantulkab.go.id`) sebagai pusat integrasi data indikator pembangunan dan sektoral, serta **Geoportal Kabupaten Bantul** (`https://geoportal.bantulkab.go.id`) berbasis GeoServer sebagai penyedia layanan data geospasial standar terbuka.

*(Catatan administratif: lengkapi bagian ini dengan alamat lengkap kantor, visi dan misi resmi instansi, serta bidang penempatan spesifik mahasiswa selama magang di Diskominfo Kabupaten Bantul sesuai data konfirmasi.)*

---

## 2.2 Gambaran Umum Kegiatan Magang

Kegiatan Kerja Praktik Teknologi Informasi (KPTI) dilaksanakan melalui mekanisme **Magang Industri** di Diskominfo Kabupaten Bantul selama `[DURASI MAGANG, minimal 3 bulan]` terhitung mulai `[TANGGAL MULAI]` hingga `[TANGGAL SELESAI]` di bawah arahan Pembimbing Lapangan (`[NAMA PEMBIMBING LAPANGAN]`) dan Dosen Pembimbing (`[NAMA DOSEN PEMBIMBING]`).

Selama pelaksanaan magang, tim mahasiswa (Haikal, Aldrion, dan Aldi) bekerja secara kolaboratif mengikuti alur rekayasa sistem: mulai dari inventarisasi dan pengumpulan data sektoral Kabupaten Bantul, perancangan *pipeline* validasi serta standardisasi data wilayah, perancangan basis data spasial PostgreSQL/PostGIS, pengembangan backend REST API Laravel dan antarmuka frontend Vue 3, hingga pengujian terstruktur dan evaluasi bersama instansi mitra.

---

## 2.3 Gambaran Umum Proyek Bantul Flood Intelligence

**Bantul Flood Intelligence** adalah aplikasi dashboard analitik dan pemetaan geospasial kebencanaan hidrometeorologi yang dirancang untuk menyajikan kondisi curah hujan, zona tingkat risiko banjir, sebaran stasiun pengamatan hujan, serta keterpaparan kawasan permukiman rawan banjir di seluruh 75 Kalurahan dan 17 Kapanewon Kabupaten Bantul.

Sistem ini bekerja dengan arsitektur *hybrid* yang menghubungkan *pipeline* pengolahan data historis (Python) dan aplikasi web *runtime* (Laravel 13 + Vue 3 SPA). Pada sisi *runtime*, dashboard mengonsumsi API eksternal Satu Data Bantul dan GeoServer WFS Geoportal Bantul dengan dukungan basis data PostgreSQL/PostGIS serta penyimpanan *snapshot* lokal sebagai mekanisme cadangan (*two-tier resilience*). Seluruh informasi disajikan melalui enam halaman utama (**Beranda**, **Risiko Banjir**, **Curah Hujan**, **Peta Geospasial**, **Analisis Data**, dan **Sumber Data**) yang dilengkapi filter wilayah bertingkat (*cascading filter*), visualisasi grafik dinamis, peta interaktif 4 layer, serta panel transparansi sumber dan kualitas data.

---

## 2.4 Landasan Teori

Penyusunan dan pengembangan sistem **Bantul Flood Intelligence** berpijak pada konsep dan teknologi berikut sesuai implementasi aktual pada kode program:

### 2.4.1 Sistem Informasi dan Dashboard Analitik
Sistem informasi merupakan kombinasi terstruktur dari perangkat keras, perangkat lunak, data, prosedur, dan pengguna untuk mengumpulkan, memproses, menyimpan, serta mendistribusikan informasi guna mendukung pengambilan keputusan organisasi. Dalam konteks penyajian informasi eksekutif, Few (2013) mendefinisikan *dashboard* sebagai tampilan visual dari informasi terpenting yang dibutuhkan untuk mencapai satu atau lebih tujuan, yang dikonsolidasikan pada satu layar agar dapat dipantau secara sekilas (*at-a-glance monitoring*). Prinsip ini diterapkan pada halaman **Beranda** dan 5 halaman analitik lanjutan di *Bantul Flood Intelligence* melalui pengelompokan KPI utama, grafik tren, serta kontrol filter kontekstual yang terhindar dari kepadatan informasi berlebih.

### 2.4.2 *Data Engineering*, *Dimensional Modeling*, dan *Data Analytics*
*Data engineering* mencakup proses pengumpulan, validasi, pembersihan, standardisasi, dan integrasi data mentah dari beragam sumber hingga menjadi dataset terstruktur yang siap dianalisis. Untuk mendukung kebutuhan analitik lintas dimensi wilayah dan waktu secara konsisten, sistem menerapkan pendekatan pemodelan dimensional skema bintang (*star schema*) sebagaimana dijelaskan oleh Kimball dan Ross (2013), yang memisahkan tabel dimensi (`dim_kapanewon`, `dim_kalurahan`, `dim_stasiun`) dari tabel fakta (`fact_curah_hujan`, `fact_risiko_banjir`, `fact_permukiman_rawan`, `fact_curah_hujan_interpolasi`).

Pada tahap *data analytics*, dilakukan analisis statistik deskriptif (agregasi tahunan, bulanan, per stasiun, serta evaluasi korelasi) dengan menjaga integritas pembagi statistik—yaitu mengecualikan observasi berstatus hilang (`tidakada` atau `null`) dari perhitungan rata-rata dan mencegah penghitungan ganda antar-level administratif.

### 2.4.3 *Application Programming Interface* (API) dan *Web Feature Service* (WFS)
Pertukaran data antara aplikasi dan portal data pemerintah dilakukan melalui dua standar layanan web:
1. **REST API (*Representational State Transfer*):** Digunakan untuk mengambil 22 indikator data curah hujan dari portal Satu Data Bantul dalam format JSON melalui protokol HTTP, serta menjadi antarmuka komunikasi antara backend Laravel (`/api/dashboard`, `/api/geospatial/layers/{layer}`) dan frontend Vue 3.
2. **OGC *Web Feature Service* (WFS):** Merupakan standar terbuka dari *Open Geospatial Consortium* (OGC) untuk pertukaran fitur data vektor geospasial beserta atributnya melalui web. Sistem mengonsumsi endpoint WFS GeoServer Geoportal Bantul dengan parameter proyeksi `srsName=EPSG:4326` dan format keluaran `application/json` (GeoJSON).

### 2.4.4 Sistem Informasi Geografis (SIG), Analisis Geospasial, dan Interpolasi IDW
Sistem Informasi Geografis (SIG) berfungsi mengelola, memanipulasi, menganalisis, dan memvisualisasikan data bereferensi geografis (Longley et al., 2015). Pada aplikasi ini, representasi spasial menggunakan format **GeoJSON** (`Point` untuk stasiun hujan dan `MultiPolygon` untuk zona risiko banjir serta batas administratif Kalurahan/Kapanewon) dan penyimpanan spasial **PostGIS** dengan format teks *Extended Well-Known Text* (`EWKT`) berproyeksi `EPSG:4326` (WGS 84).

Untuk mengestimasi nilai curah hujan pada 75 Kalurahan dari 9 titik stasiun pemantau resmi yang tersebar secara tidak merata, sistem mengimplementasikan metode interpolasi spasial **Inverse Distance Weighting (IDW)** berpangkat dua (*Power 2*) yang pertama kali diformulasikan oleh Shepard (1968). Metode ini menghitung nilai estimasi pada suatu titik target sebagai rata-rata terbobot dari nilai titik sampel di sekitarnya, di mana bobot berbanding terbalik dengan kuadrat jarak antara titik target dan stasiun pengamatan.

### 2.4.5 Visualisasi Data dan Teknologi Pendukung Web
Visualisasi data pada sisi klien direalisasikan menggunakan pustaka **Chart.js** (`^4.5.1`) untuk grafik garis, batang, dan *doughnut*, serta **Leaflet** (`^1.9.4`) untuk rendering peta interaktif berbasis *tile* OpenStreetMap dan layer GeoJSON bertingkat (*pane* berurutan). Arsitektur aplikasi dibangun di atas framework backend **Laravel 13** (PHP `^8.3`), template **Blade** sebagai *host* awal, framework reaktif **Vue 3** (`^3.5.43`) dengan *bundler* **Vite** (`^8.0.0`), serta basis data **PostgreSQL 16 + PostGIS 3.4** yang dijalankan di dalam container **Docker**.

---

## Daftar Pustaka Sementara (Referensi Terverifikasi Bab II)
1. Few, S. (2013). *Information Dashboard Design: Displaying Data for At-a-Glance Monitoring* (2nd ed.). Burlingame, CA: Analytics Press.
2. Kimball, R., & Ross, M. (2013). *The Data Warehouse Toolkit: The Definitive Guide to Dimensional Modeling* (3rd ed.). Indianapolis, IN: John Wiley & Sons.
3. Longley, P. A., Goodchild, M. F., Maguire, D. J., & Rhind, D. W. (2015). *Geographic Information Science and Systems* (4th ed.). Hoboken, NJ: John Wiley & Sons.
4. Shepard, D. (1968). A two-dimensional interpolation function for irregularly-spaced data. *Proceedings of the 1968 23rd ACM National Conference*, pp. 517–524. DOI: `10.1145/800186.810616`.
5. Open Geospatial Consortium (OGC). *Web Feature Service (WFS) Implementation Specification*. Tersedia pada dokumentasi resmi OGC (`https://www.ogc.org/standards/wfs`).
6. Dokumentasi Resmi Teknologi Pendukung: Laravel (`https://laravel.com/docs`), Vue.js (`https://vuejs.org/guide/`), Leaflet (`https://leafletjs.com/reference.html`), Chart.js (`https://www.chartjs.org/docs/`), dan PostGIS (`https://postgis.net/documentation/`).
