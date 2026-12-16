# Adapter Portal Rainfall (Data 2026) — Status & Prasyarat

**Status: NONAKTIF / NOT_READY** (per 11 Desember 2026)

Dokumen ini mencatat implementasi adapter data curah hujan dari halaman statistik Satu Data Bantul. Adapter **tidak diaktifkan** dan **belum diverifikasi** terhadap 22 indikator.

---

## 1. Sumber Data

| Aspek | Keterangan |
|---|---|
| Sumber pelengkap | `https://data.bantulkab.go.id/search/detail?data_id={id_data}&ryear={tahun-2}+-+{tahun}` |
| Jenis | **Portal HTML**, bukan API resmi. Halaman dirender server-side (`dataFromPHP` + tabel HTML). |
| API resmi | `GET https://data.bantulkab.go.id/api/indikator/{id_data}?instansi_code={kode}` |
| Bukti API resmi | Pada audit 11 Des 2026, 22/22 indikator hanya mengembalikan 2021–2025 (65 nilai = 5 tahun x 13 periode). API resmi **belum terbukti** menyediakan 2026. |
| Bukti portal | Halaman statistik menampilkan kolom 2026 (Januari–Oktober terisi, November–Desember `n/a`). |

Data portal adalah **pelengkap**. Seluruh tahun portal selalu berstatus **PARTIAL** dan tidak pernah dianggap tahun penuh.

---

## 2. Implementasi

| Lapisan | File |
|---|---|
| Parser | `app/Services/PortalRainfallService.php` |
| Fetch, kalibrasi, persist | `app/Services/PortalRainfallImportService.php` |
| Baca untuk API | `app/Services/PortalRainfallDataService.php` |
| Command | `app/Console/Commands/FetchPortalRainfallCommand.php` (`bantul:fetch-portal-rainfall`) |
| Model | `app/Models/PortalRainfallFetch.php`, `app/Models/PortalRainfallValue.php` |
| Migrasi | `database/migrations/2026_12_11_000002_create_portal_rainfall_tables.php` (belum diterapkan ke PostgreSQL produksi) |
| API | `sources.portalRainfall` pada `GET /api/dashboard` |
| Metadata | Entri `portal_html` pada `meta.dataSources` |
| Frontend | `resources/js/utils/periodMetadata.js`, `dataSourceMetadata.js`, `pages/RainfallView.vue`, `pages/DataSourcesView.vue` |
| Konfigurasi | `config/bantul.php`: `portal_rainfall_enabled` (default **false**) |

---

## 3. Empat Prasyarat Aktivasi (Semua Belum Terpenuhi)

1. **Izin penggunaan halaman portal** — belum terkonfirmasi.
2. **Verifikasi read-only 22 indikator** (HTTP, struktur `dataFromPHP`, 12 bulan, pemetaan tahun, status, missing, kalibrasi 2024/2025) — status P14F: **NOT_CHECKED 22/22**.
3. **Persetujuan migrasi PostgreSQL** untuk `portal_rainfall_fetches` dan `portal_rainfall_values` — tabel **belum ada** di database `bantul_flood`.
4. **Persetujuan aktivasi fitur** — `portal_rainfall_enabled` tetap `false`; tidak ada kunci di `.env`.

Selama keempatnya belum terpenuhi, adapter harus tetap nonaktif.

---

## 4. Larangan Penggunaan

- Data portal **tidak boleh** dimasukkan ke `fact_curah_hujan` atau tabel resmi lainnya.
- Data portal **tidak boleh** dipakai untuk perhitungan IDW/interpolasi.
- Data portal **tidak boleh** dipakai untuk statistik tahunan resmi, puncak tahunan, atau agregasi data API utama.
- Tahun portal **tidak boleh** ditandai `FULL`.
- Satu-satunya penyajian yang diizinkan (bila kelak diaktifkan) adalah payload terpisah `sources.portalRainfall` dengan label **“Portal HTML (bukan API resmi)”**.

---

## 5. Prosedur Penghentian Bila API Resmi Menyediakan 2026

1. Verifikasi `/api/indikator/{id}?instansi_code=...` mengembalikan 2026 untuk indikator yang relevan; catat bukti di `api_sync_logs`.
2. Set `portal_rainfall_enabled=false`.
3. Hentikan seluruh fetch portal (`bantul:fetch-portal-rainfall` tidak dijalankan lagi).
4. Pertahankan arsip data portal dan bandingkan dengan data resmi.
5. Rencanakan pelepasan adapter (kode, migrasi, fixture, test, config, panel frontend) setelah satu periode stabil.
6. Bila tabel portal pernah dibuat di PostgreSQL, drop tabel hanya setelah persetujuan terpisah.

---

## 6. Retensi

| Aset | Retensi |
|---|---|
| Kode adapter | Sampai pemicu pelepasan terpenuhi; tetap nonaktif. |
| Migrasi & model | Sama; jangan terapkan ke PostgreSQL sebelum disetujui. |
| Fixture HTML & test | Pertahankan sebagai bukti isolasi. |
| Tabel PostgreSQL | Belum dibuat; jangan buat sampai aktivasi disetujui. |

---

## 7. Referensi Pengujian

- `tests/Unit/PortalRainfallParserTest.php`
- `tests/Feature/PortalRainfallTablesTest.php`
- `tests/Feature/PortalRainfallFetchCommandTest.php`
- `tests/Feature/PortalRainfallDashboardTest.php`
- `tests/test_5_3p14e_portal_rainfall.mjs`
