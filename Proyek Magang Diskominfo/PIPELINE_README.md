# Menjalankan Pipeline Lokal

File `.py` Tahap 1–7 adalah ekspor lokal dengan urutan proses yang sama dan menjadi entry point eksekusi pipeline. Semua skrip menggunakan folder proyek ini sebagai root, bukan path Google Drive/Colab.

## Persiapan

Gunakan Python 3.12 atau 3.13, lalu pasang dependensi dari root proyek:

```powershell
python -m pip install -r requirements.txt
```

## Menjalankan Pipeline Data

Jalankan seluruh tahap secara berurutan:

```powershell
python run_pipeline.py
```

Tahap 1 memakai JSON lokal yang sudah tersedia tanpa menimpanya. File yang belum ada diambil dari API. Untuk mengambil ulang dan menimpa raw secara eksplisit, gunakan `--refresh-raw`:

```powershell
python run_pipeline.py --refresh-raw
```

Untuk mulai dari data mentah lokal tanpa menjalankan Tahap 1:

```powershell
python run_pipeline.py --from-stage 2
```

Bisa membatasi tahap, misalnya hanya menjalankan integrasi:

```powershell
python run_pipeline.py --from-stage 3 --through-stage 3
```

Runner berhenti pada tahap pertama yang gagal. Perbaiki input/dependensi tahap tersebut sebelum melanjutkan.

## Menjalankan Web Dashboard (Laravel 13 + Vue 3)

Setelah pipeline selesai, jalankan web dashboard interaktif yang berada di `05_ANALYSIS/Dashboard/bantul-flood-dashboard`:

```powershell
cd 05_ANALYSIS\Dashboard\bantul-flood-dashboard
npm run build
php artisan serve
```

Buka `http://127.0.0.1:8000` di browser.

Untuk memvalidasi integritas logika dan data API secara otomatis:

```powershell
python validate_dashboard_logic.py
```

## Cakupan Tahun

Filter dashboard disiapkan untuk 2019–2026. Pemeriksaan terhadap 22 indikator API dan data lokal menemukan observasi curah hujan pada 2021–2025 saja; tahun 2019, 2020, dan 2026 ditampilkan sebagai belum tersedia dan tidak diisi dengan angka buatan. Perluasan rentang hanya dapat dilakukan setelah sumber menyediakan nilai untuk tahun tersebut.
