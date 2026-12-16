# Dokumentasi Fallback & Ketahanan Layanan (Resilience)
**Bantul Flood Intelligence**

Sistem dirancang dengan arsitektur toleransi kegagalan (*fault-tolerant architecture*) untuk menjamin dashboard tetap dapat diakses oleh publik dan pemangku kepentingan meskipun server sumber eksternal mengalami gangguan.

---

## 1. Strategi Dua Tingkat (Two-Tier Resilience Pattern)

Untuk setiap sumber data eksternal, sistem menerapkan arsitektur pertahanan berlapis:

```
[Permintaan Klien]
        │
        ▼
┌──────────────────┐       Hit
│ Cache Aplikasi   ├───────────────► [Kembalikan Data Cepat]
└────────┬─────────┘
         │ Miss
         ▼
┌──────────────────┐       Sukses
│ Panggilan Live   ├───────────────► [Simpan ke Cache & Kembalikan Data]
│ API (WFS / REST) │
└────────┬─────────┘
         │ Gagal / Timeout
         ▼
┌──────────────────┐       Tersedia
│ Fallback Lokal   ├───────────────► [Log Peringatan & Kembalikan Data Fallback]
│ Terverifikasi    │
└────────┬─────────┘
         │ Rusak / Kosong
         ▼
┌──────────────────┐
│ HTTP 503 Respon  │
│ Pesan Jelas      │
└──────────────────┘
```

---

## 2. Implementasi per Komponen Layanan

### 2.1 Risiko Banjir (`FloodRiskService`)
1. **Tier 1 (Cache):** Cache memory (`geoserver_wfs_risk_geojson`) selama 3.600 detik (1 jam).
2. **Tier 2 (Live WFS API):** Request HTTP ke `https://geoportal.bantulkab.go.id/geoserver/ows` dengan timeout 30 detik dan 2x retry.
3. **Tier 3 (Fallback Lokal):**
   - Jalur kandidat 1: `storage/app/geospatial/risk_flood_zones.geojson`
   - Jalur kandidat 2: `05_ANALYSIS/Geospatial/risk_flood_zones.geojson`
   - Jalur kandidat 3: `01_RAW_DATA/Geoportal_WFS/risk.geojson`
   - Fallback divalidasi harus merupakan GeoJSON `FeatureCollection` yang valid sebelum dikembalikan ke runtime.

### 2.2 Permukiman Rawan (`VulnerableSettlementService`)
1. **Tier 1 (Cache):** `geoserver_wfs_settlement_kalurahan_geojson` dan `geoserver_wfs_settlement_kapanewon_geojson`.
2. **Tier 2 (Live WFS API):** Request ke endpoint statistik Geoportal.
3. **Tier 3 (Fallback Lokal):**
   - Kalurahan: `storage/app/geospatial/settlement_kalurahan_2023.geojson`
   - Kapanewon: `storage/app/geospatial/settlement_kapanewon_2023.geojson`

### 2.3 Stasiun Curah Hujan Spasial (`RainfallStationService`)
1. **Tier 1 (Cache):** `geoserver_wfs_rainfall_stations_geojson`.
2. **Tier 2 (Live WFS API):** Request WFS ke `geonode:poshujan_pt_5k` dengan validasi bounding box wilayah Kabupaten Bantul.
3. **Tier 3 (Fallback Lokal):** `storage/app/geospatial/rainfall_stations.geojson`.

### 2.4 Curah Hujan Historis (`RainfallDataService`)
1. **Tier 1 (Dynamic Calculation):** Dihitung secara dinamis dari file snapshot JSON mentah hasil sinkronisasi API Satu Data Bantul (`storage/app/rainfall_api_json/*.json`).
2. **Tier 2 (Secondary Fallback):** Jika direktori snapshot kosong, sistem membaca file ringkasan pra-hitung `rainfall_annual_summary.json`, `rainfall_monthly_summary.json`, dan `rainfall_station_summary.json`.
3. **Atomic Writing & Fallback Retention pada Sinkronisasi:**
   - Perintah `php artisan bantul:sync-rainfall` mengunduh data baru ke berkas `.tmp`.
   - File lama hanya digantikan jika berkas baru terbukti valid (`validatePayload`).
   - Jika endpoint Satu Data Bantul gagal merespons, snapshot lokal yang sudah ada **tetap dipertahankan** sehingga dashboard tidak kehilangan data historis.

### 2.5 Portal HTML Satu Data (pelengkap 2026) — **NONAKTIF**

1. **Status:** adapter tersedia di kode, tetapi `portal_rainfall_enabled=false` secara default dan **belum diaktifkan**.
2. **Sumber:** halaman statistik Satu Data Bantul (`/search/detail?data_id=...&ryear=...`), **bukan API resmi**.
3. **Penyimpanan:** tabel terpisah `portal_rainfall_fetches` dan `portal_rainfall_values` (belum dibuat di PostgreSQL produksi). Adapter **tidak menulis** ke `fact_curah_hujan`.
4. **Penyajian:** hanya melalui `sources.portalRainfall` pada `/api/dashboard`, berlabel **“Portal HTML (bukan API resmi)”** dan selalu berstatus **PARTIAL**.
5. **Batasan:**
   - Tidak dipakai untuk IDW/interpolasi maupun statistik tahunan resmi.
   - Tidak menimpa data API resmi.
   - Hanya fetch dengan struktur VALID dan kalibrasi PASS yang disajikan.
   - Bila tabel belum tersedia, API mengembalikan status `TABLE_UNAVAILABLE` tanpa error.
6. **Prasyarat aktivasi dan prosedur penghentian:** lihat [`PORTAL_RAINFALL_ADAPTER.md`](../05_ANALYSIS/Dashboard/bantul-flood-dashboard/docs/PORTAL_RAINFALL_ADAPTER.md).
