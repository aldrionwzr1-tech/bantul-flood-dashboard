# Bantul Flood Intelligence

Aplikasi dashboard Laravel 13 + Vue 3 untuk analitik curah hujan, risiko banjir, permukiman rentan, geospasial, insight, dan kualitas data. Aplikasi membaca hasil Tahap 5–7 secara read-only; sumber CSV dan GeoJSON tidak diubah.

## Menjalankan

Kebutuhan: PHP 8.3+, Composer, dan Node.js.

```powershell
composer install
npm install
npm run build
php artisan serve
```

Buka `http://127.0.0.1:8000`. Untuk pengembangan aset, jalankan `npm run dev` pada terminal kedua.

Secara default, folder analisis di-resolve dari root Laravel ke `../../` (`05_ANALYSIS`). Path dapat diatur melalui `BANTUL_ANALYSIS_ROOT` pada `.env` jika aplikasi dipindahkan. Endpoint `/api/dashboard` hanya membuka berkas sumber yang terdaftar di controller.

## Batasan Data

- Stasiun hujan: 9/9 geometri valid.
- Settlement Kalurahan: PARTIAL 70/75; settlement Kapanewon: PARTIAL 7/17.
- Lima belas geometri settlement yang terpotong tidak direkonstruksi.
- Geometri risiko tetap digunakan sebagai analisis atribut; layer peta dinonaktifkan karena CRS belum terkonfirmasi.
- Priority Map dan prediksi banjir tidak disediakan.
- Nilai settlement yang tidak tersedia tidak dianggap nol; tahun 2024 hanya ditampilkan sebagai pemeriksaan kelengkapan.
