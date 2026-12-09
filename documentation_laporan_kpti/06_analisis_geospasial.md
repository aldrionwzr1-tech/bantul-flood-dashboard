# 06 — Audit Analisis Geospasial Bantul Flood Intelligence

Dokumen ini merangkum hasil pemeriksaan aspek geospasial meliputi format geometri, sistem koordinat, penyajian GeoJSON, layer peta Leaflet, serta relasi data spasial dan non-spasial.

---

## 1. Format Geometri dan Sistem Koordinat (CRS)

- **Sistem Koordinat Standar:** Seluruh data spasial dikonfirmasi dan diseragamkan menggunakan **`EPSG:4326` (WGS 84)** (dibuktikan pada `FloodRiskService::getWfsUrlWithCrs()`, `config/bantul.php:19`, `DashboardController::getLayersMetadata()`, dan `docs/DATA_QUALITY_AND_GIS_LIMITATIONS.md`).
- **Tipe Geometri per Layer:**
  1. **Risiko Banjir (`risk`):** `MultiPolygon` (249 fitur zona poligon dari `geonode:trisk_banjir`).
  2. **Permukiman Rawan Banjir (`settlement`):** `MultiPolygon` (75 fitur Kalurahan tervalidasi 100% dari `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`).
  3. **Curah Hujan Wilayah (`rainfall`):** `MultiPolygon` (75 poligon Kalurahan yang diisi estimasi curah hujan tahunan hasil interpolasi spasial).
  4. **Stasiun / Pos Hujan (`stations`):** `Point` (9 titik koordinat resmi dari `geonode:poshujan_pt_5k`).
- **Penyimpanan & Konversi PostGIS EWKT:**
  - Di database PostgreSQL/PostGIS (`migrations/2026_11_05_*`), geometri disimpan pada kolom spasial `geom`.
  - Trait `App\Services\Concerns\ParsesGeospatialEwkt` mengeksekusi `ST_AsEWKT(geom) as geom_ewkt` ketika driver database adalah `pgsql`, lalu metode `ewktToGeometry()` mengonversi string `SRID=4326;MULTIPOLYGON(...)` / `POINT(...)` menjadi array geometri GeoJSON standar (`{ type, coordinates }`).

---

## 2. Penyajian GeoJSON dan Endpoint API Spasial

- **Endpoint Metadata:** `GET /api/geospatial/layers` (`DashboardController::layers()`).
- **Endpoint Layer GeoJSON:** `GET /api/geospatial/layers/{layer}` (`DashboardController::layer()`), dengan `{layer}` ∈ `{rainfall, risk, settlement, stations}`.
- **Header & Caching:** Mengembalikan `Content-Type: application/geo+json` dan `Cache-Control: public, max-age=3600`.
- **Optimalisasi Klien (`dashboardApi.js`):** `fetchGeospatialLayer()` menyimpan hasil di *in-memory cache* (`layerGeoJsonCache`) dan menggunakan *in-flight promise deduplication* (`inFlightLayerPromises`) agar tidak mengunduh ulang GeoJSON yang sama.

---

## 3. Implementasi Peta Interaktif Leaflet di Frontend

Peta dibangun menggunakan **Leaflet `^1.9.4`** dengan *basemap* OpenStreetMap (`https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png`) pada tiga halaman Vue:

1. **Peta Utama 4 Layer (`resources/js/pages/HomeView.vue:414-596`):**
   - Menginisialisasi `mainMap = L.map(...)` dan me-render 4 layer `L.geoJSON(...)`: `rainfallLayerGroup`, `riskLayerGroup`, `settlementLayerGroup`, dan `stationLayerGroup`.
   - Visibilitas ke-4 layer dikendalikan secara reaktif oleh composable `useMapLayers.js` (`activeLayers`: `rainfall: true`, `risk: true`, `settlement: false`, `stations: true`) dan tersinkronisasi dengan filter global `selectedAnalysisType` serta `selectedKapanewon`/`selectedKalurahan`/`selectedRiskClasses`.
2. **Peta Sebaran Stasiun (`resources/js/pages/GeospatialView.vue:289-307`):**
   - Menginisialisasi `stationMiniMap` dan `mapStationMiniLayer` untuk memvisualisasikan sebaran 9 titik stasiun hujan resmi beserta popup detailnya.
3. **Peta Relasi Analitik (`resources/js/pages/AnalyticsView.vue:1008-1029`):**
   - Menginisialisasi `relationMap` dan `relationGeoJsonLayer` untuk menampilkan konteks spasial dalam analisis lintas variabel.

---

## 4. Relasi Data Spasial dan Non-Spasial

- **Poligon Administrasi ↔ Atribut Risiko & Permukiman:** Setiap fitur GeoJSON poligon membawa properti wilayah (`kalurahan` / `namobj`, `kapanewon`) yang dicocokkan menggunakan fungsi normalisasi `normKey()` (`resources/js/utils/formatters.js`) terhadap data tabular `sources` dari `/api/dashboard`.
- **Titik Stasiun Spasial ↔ Deret Waktu Curah Hujan:** 9 titik `Point` pada `stations` dihubungkan ke data observasi curah hujan bulanan/tahunan (`stationSummary`) melalui nama stasiun yang telah distandardisasi, sekaligus menjadi titik input bagi `RainfallInterpolationService` untuk memetakan estimasi curah hujan ke poligon 75 Kalurahan.
