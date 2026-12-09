# BAB V — PENUTUP

## 5.1 Kesimpulan

Berdasarkan pelaksanaan Kerja Praktik Teknologi Informasi (KPTI) di Dinas Komunikasi dan Informatika (Diskominfo) Kabupaten Bantul dan hasil pengembangan sistem **Bantul Flood Intelligence**, dapat diambil beberapa kesimpulan sebagai berikut:

1. **Ketercapaian Tujuan Pengembangan Sistem:**  
   Sistem **Bantul Flood Intelligence** berhasil mengintegrasikan data multidomain kebencanaan hidrometeorologi Kabupaten Bantul—meliputi 22 indikator curah hujan historis (2021–2025) dari REST API Satu Data Bantul, 249 zona poligon risiko banjir, 9 titik stasiun hujan spasial, serta luas permukiman rawan banjir pada 75 Kalurahan dan 17 Kapanewon dari GeoServer WFS Geoportal Bantul—ke dalam satu platform analitik dan pemetaan geospasial berbasis Laravel 13, Vue 3 SPA, Leaflet, Chart.js, dan PostgreSQL 16 + PostGIS 3.4.

2. **Keandalan Pengolahan Data dan Ketahanan Sistem:**  
   Melalui *pipeline* rekayasa data 7 tahap (Python) serta layanan backend Laravel, permasalahan fragmentasi data, inkonsistensi ejaan wilayah, dan risiko gangguan API eksternal dapat diatasi menggunakan modul standardisasi wilayah, mekanisme *two-tier resilience* (database/cache/snapshot lokal), *atomic lock* pada sinkronisasi *on-first-open*, interpolasi spasial *IDW Power 2*, serta penerapan prinsip kejujuran data (pencegahan *double-counting* dan pelabelan transparan data kosong).

3. **Hasil Verifikasi dan Pengujian:**  
   Pada pengujian aktual sisi frontend, kompilasi aset produksi (`npm run build`) berhasil meng-compile 1.907 modul tanpa error, dan seluruh 5 rangkaian pengujian unit serta integrasi frontend (`.mjs`) lulus 100% (193 PASS, 0 FAIL). Pada sisi backend, *baseline* historis mencatat 70/70 test PHPUnit lulus, sedangkan eksekusi 172 test terbaru pada lingkungan lokal menunjukkan 118 test lulus dan 46 error yang disebabkan belum aktifnya ekstensi `pdo_sqlite` pada PHP mesin pengujian.

4. **Ketercapaian Tujuan Magang (KPTI):**  
   Kegiatan magang memberikan pengalaman langsung dalam menerapkan ilmu informatika—mulai dari rekayasa data, pengembangan web *full-stack*, pemodelan basis data spasial, hingga pengujian perangkat lunak—dalam kolaborasi tim di lingkungan instansi pemerintah.

---

## 5.2 Saran

Berdasarkan hasil evaluasi sistem yang telah dilakukan, beberapa saran untuk pengembangan dan pemeliharaan selanjutnya adalah sebagai berikut:

1. **Optimalisasi Lingkungan Produksi dan Pengujian (CI/CD):**  
   Mengaktifkan kompresi HTTP (GZIP atau Brotli) pada web server produksi (Nginx/Apache) untuk memperkecil ukuran payload `/api/dashboard` (~2,58 MB), serta mengaktifkan ekstensi `pdo_sqlite` / `pdo_pgsql` pada seluruh lingkungan pengembangan dan *pipeline* CI/CD agar seluruh 172 *test case* PHPUnit dapat berjalan penuh secara otomatis.
2. **Pemutakhiran Data Spasial Bersama Pengelola Geoportal:**  
   Berkoordinasi dengan pengelola Geoportal Bantul untuk melengkapi koordinat resmi (`EPSG:4326`) bagi 13 pos curah hujan Satu Data yang saat ini belum terpetakan secara spasial, serta menindaklanjuti 9 zona poligon risiko banjir yang masih berstatus *unmatched* pada pencocokan nama wilayah.
3. **Pemeliharaan Kebersihan Repositori:**  
   Membersihkan berkas cadangan sementara (`.bak`) dari repositori setelah proses migrasi penuh ke PostgreSQL/PostGIS dinyatakan stabil pada server produksi Diskominfo Kabupaten Bantul.
4. **Pengembangan Jangka Panjang:**  
   Apabila di masa mendatang tersedia infrastruktur sensor telemetri curah hujan dan tinggi muka air (TMA) *real-time*, arsitektur *queue* dan sistem peringatan (`SyncAlertService`) yang telah dibangun dapat dikembangkan lebih lanjut menjadi sistem peringatan dini (*Early Warning System*).
