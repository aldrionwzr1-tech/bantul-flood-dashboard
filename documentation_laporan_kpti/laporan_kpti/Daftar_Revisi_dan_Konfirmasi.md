# DAFTAR REVISI DAN HAL YANG MASIH PERLU DIKONFIRMASI

Sebelum laporan dikonsultasikan dan disahkan oleh Dosen Pembimbing, lengkapi dan konfirmasikan poin-poin berikut:

---

## 1. Konfirmasi Format Penulisan ke Program Studi (Bab 6.2 Draf Panduan KPTI)
- [ ] **Margin, spasi antarbaris, ukuran kertas, dan gaya sitasi (APA / IEEE):** Draf Buku Panduan KPTI secara eksplisit memberi catatan *"Perlu dikonfirmasi — disarankan disesuaikan dengan pedoman skripsi/tugas akhir Program Studi agar konsisten."* Jangan menetapkan sendiri tanpa konfirmasi ke koordinator KPTI / dosen pembimbing.
- [ ] **Pejabat Kaprodi S1 Informatika:** Pastikan nama dan NIPM Kaprodi yang tercantum pada Lembar Pengesahan sesuai pejabat aktif tahun 2026.

## 2. Kelengkapan Data Identitas & Kontribusi Individual
- [ ] Isi `[NAMA LENGKAP MAHASISWA]`, `[NIM MAHASISWA]`, `[NAMA DOSEN PEMBIMBING]`, `[NAMA PEMBIMBING LAPANGAN]`, `[NAMA PENGUJI]`, serta tanggal resmi mulai–selesai magang (pastikan memenuhi syarat durasi minimal **3 bulan efektif** untuk skema Magang Industri).
- [ ] Lengkapi **2.1 Profil Instansi** pada `BAB_II_Tinjauan_Umum.md` dengan alamat lengkap, visi–misi resmi, dan bidang penempatan di Diskominfo Kabupaten Bantul.
- [ ] Lengkapi **4.7 Kontribusi Individu** pada `BAB_IV_Hasil_dan_Pembahasan.md` dan **Lampiran 3** dengan pemisahan peran pasti antara **Haikal**, **Aldrion**, dan **Aldi** (termasuk siapa pemilik NIM `2300018162` pada akun `Project PBO`).

## 3. Kelengkapan Screenshot Aplikasi & Gambar
- [ ] Ambil tangkapan layar aktual dari dashboard yang sedang berjalan (`php artisan serve` + `npm run build` terbaru) untuk mengisi **Gambar 4.1 s.d. Gambar 4.6** pada `BAB_IV_Hasil_dan_Pembahasan.md`.
- [ ] Sisipkan **Gambar 4.7, 4.8, dan 4.9** dari berkas yang sudah tersedia di `05_ANALYSIS/Geospatial/` ke dokumen Word akhir.
- [ ] Sisipkan **Logo Universitas Ahmad Dahlan** pada Halaman Judul (`00_Halaman_Awal.md`).

## 4. Verifikasi Pengujian & Pembuatan DOCX
- [ ] **Konversi ke DOCX:** Karena `python-docx` dan `pandoc` belum terpasang di lingkungan saat ini, buka atau konversi file `LAPORAN_KPTI_LENGKAP.md` menggunakan Microsoft Word atau `pandoc LAPORAN_KPTI_LENGKAP.md -o Laporan_KPTI.docx` setelah seluruh placeholder diisi.
- [ ] **(Opsional Disarankan) Re-run PHPUnit Penuh:** Aktifkan ekstensi `pdo_sqlite` pada `php.ini` (atau jalankan di container Docker PostgreSQL/PostGIS) agar 172 test pada `php artisan test` dapat tercatat lulus penuh tanpa error driver.
- [ ] **Luaran Pendukung:** Buat desain **Poster A3** dan rekam **Video Teaser 3–5 menit** mengikuti draf pada `Lampiran_KPTI.md`.
