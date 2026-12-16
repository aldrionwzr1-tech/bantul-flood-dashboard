# LAPORAN AUDIT — PENELUSURAN ALUR PENGAMBILAN API DAN INTEGRASI EMPAT LAYER

**Proyek:** Bantul Flood Intelligence Dashboard  
**Direktori:** `D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard`  
**Tanggal Audit:** 1 Desember 2026  
**Metode:** READ-ONLY Audit (Penelusuran Kode Aktual, Query PostgreSQL, Pengujian Endpoint Laravel, dan Verifikasi *Live HTTP Request* ke API Eksternal)

---

## 1. RINGKASAN HASIL AUDIT

Audit ini menelusuri alur data secara *end-to-end* mulai dari **sumber API eksternal** hingga **rendering layer peta Leaflet di frontend** untuk keempat layer dashboard (**Curah Hujan**, **Risiko Banjir**, **Permukiman Rawan Banjir**, dan **Stasiun Hujan**).

### Kesimpulan Utama:
1. **Aksesibilitas API Eksternal (*Live Proof* 1 Desember 2026)**:
   - Seluruh **22 endpoint REST API Satu Data Bantul** (`data.bantulkab.go.id`) merespons **HTTP 200 OK** (`22/22` sukses, `1.430` nilai total) dan 100% nilainya identik secara numerik dengan tabel `fact_curah_hujan` serta snapshot lokal `storage/app/rainfall_api_json/*.json`.
   - Seluruh **4 endpoint OGC WFS GeoServer Geoportal Bantul** (`geoportal.bantulkab.go.id`) merespons **HTTP 200 OK** dengan CRS resmi `urn:ogc:def:crs:EPSG::4326` (`249` zona risiko, `75` kalurahan permukiman, `17` kapanewon permukiman, `9` titik stasiun hujan).
2. **Perbedaan Mekanisme Pengambilan Aktual (Live API vs Database Lokal)**:
   - **Curah Hujan**: Diperbarui dari API eksternal secara terkontrol melalui mekanisme *on-first-open* (`AppCycleSyncService` → `SyncRainfallJob` → `RainfallDataService::syncFromApi()`), terakhir sinkron sukses penuh pada `2026-11-16 04:49:46–04:50:18`. Namun endpoint peta `/api/geospatial/layers/rainfall` membaca berkas statis `storage/app/geospatial/rainfall_kalurahan.geojson` hasil regenerasi `RainfallInterpolationService`, bukan query langsung ke tabel DB.
   - **Tiga Layer WFS (Risiko Banjir, Permukiman Rawan, Stasiun Hujan)**: Kode *live WFS HTTP fetcher* tersedia di masing-masing service, **tetapi saat runtime normal tidak pernah memanggil GeoServer** karena prioritas 1 membaca tabel PostgreSQL (`fact_risiko_banjir`, `dim_kalurahan`/`fact_permukiman_rawan`, `dim_stasiun`) yang diisi dari berkas lokal melalui `php artisan bantul:import-geospatial`, dan belum terdapat job sinkronisasi otomatis berkala/on-first-open untuk layer WFS.
3. **Temuan Inkonsistensi Kritis/Menengah**:
   - **High**: Pada `HomeView.vue` popup Layer Risiko Banjir (`L524`), kolom `luas` (`16878.3351618` pada `ogc_fid=1`, bersatuan $m^2$) ditampilkan langsung berlabel **`ha`** (`16878.3351618 ha`), padahal `AnalyticsView.vue` (`L285`) membagi nilai yang sama dengan `10.000` untuk mendapatkan hektare.
   - **High**: Perbedaan data `tahun_2024` pada **18 Kalurahan** (milik 4 kapanewon pending) antara **Live WFS** (`tahun_2024 = 0`) vs **PostgreSQL/snapshot lokal** (`tahun_2024 = 12`).
   - **Medium**: Hanya **9 dari 22 indikator curah hujan** yang dipakai pada `RainfallInterpolationService` (`L110-120`) dan `getStationSummary()` (`L1468-1478`) karena keterbatasan `9` titik pada WFS `poshujan_pt_5k`.
   - **Medium**: `FloodRiskService::fetchFromDatabase()` tidak menyertakan `feature['id']` atau `properties.risk_record_id`, sehingga tooltip/popup peta Risiko Banjir menampilkan literal `Zona RISK (...)`. Selain itu, popup Layer Curah Hujan (`HomeView.vue` `L471`) melakukan *hardcode* `VALIDATED_API`, menutupi atribut asli `ESTIMASI_SPASIAL_TIDAK_RESMI`.

---

## 2. TABEL SUMBER API DAN URL LENGKAP EMPAT LAYER

Konfigurasi resmi terpusat di [config/bantul.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/config/bantul.php#L5-L43):

| Layer | Sumber Data | URL Lengkap / Pola Endpoint | Parameter Request | Format & CRS | Autentikasi | Timeout & Cache TTL |
|---|---|---|---|---|---|---|
| **1. Curah Hujan** | REST API Satu Data Bantul (`13` DPUPKP + `9` BMKG) | `https://data.bantulkab.go.id/api/indikator/{id_data}?instansi_code={code}`<br>• DPUPKP (`instansi_code=10300`): `1.03.0008` s.d. `1.03.0020`<br>• BMKG (`instansi_code=20243`): `9.29.0002` s.d. `9.29.0010` | Path `{id_data}`, query `instansi_code` | JSON kustom (`status`, `data.result[]`) | Tidak ada (publik, `User-Agent`, `withoutVerifying()`) | `timeout=30s`, `retry(2, 500)`, Cache TTL `3600s` |
| **2. Risiko Banjir** | OGC WFS GeoServer Geoportal Bantul | `https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=geonode:trisk_banjir&outputFormat=application/json&srsName=EPSG:4326` | `service=WFS`, `version=1.0.0`, `request=GetFeature`, `typeName=geonode:trisk_banjir`, `outputFormat=application/json`, `srsName=EPSG:4326` | GeoJSON `FeatureCollection` (`MultiPolygon`), `EPSG:4326` | Tidak ada (publik, `withoutVerifying()`) | `timeout=30s`, `retry(2, 500)`, Cache TTL `3600s` |
| **3. Permukiman Rawan Banjir** | OGC WFS GeoServer Statistik Bantul | • Kalurahan: `https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan&outputFormat=application/json&srsName=EPSG:4326`<br>• Kapanewon: `https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon&outputFormat=application/json&srsName=EPSG:4326` | `service=WFS`, `version=1.0.0`, `request=GetFeature`, `typeName=stk_Luas_...`, `outputFormat=application/json`, `srsName=EPSG:4326` | GeoJSON `FeatureCollection` (`MultiPolygon`), `EPSG:4326` | Tidak ada (publik, `withoutVerifying()`) | `timeout=30s`, `retry(2, 500)`, Cache TTL `3600s` |
| **4. Stasiun Hujan** | OGC WFS GeoServer Geoportal Bantul | `https://geoportal.bantulkab.go.id/geoserver/ows?outputFormat=json&request=GetFeature&service=WFS&srs=EPSG%3A4326&srsName=EPSG%3A4326&typename=geonode%3Aposhujan_pt_5k&version=1.0.0` | `service=WFS`, `version=1.0.0`, `request=GetFeature`, `typename=geonode:poshujan_pt_5k`, `outputFormat=json`, `srs=EPSG:4326`, `srsName=EPSG:4326` | GeoJSON `FeatureCollection` (`Point`), `EPSG:4326` | Tidak ada (publik, `withoutVerifying()`) | `timeout=30s`, `retry(2, 500)`, Cache TTL `3600s` |

---

## 3. LOKASI PEMANGGILAN API: FILE, FUNGSI, BARIS KODE

Seluruh pemanggilan HTTP eksternal menggunakan Laravel `Illuminate\Support\Facades\Http` (`Http::...->get(...)`):

| Komponen | Berkas | Fungsi | Baris Kode HTTP Request | Header / Opsi Penting | Penanganan Error & Fallback |
|---|---|---|---|---|---|
| **Curah Hujan (Sync)** | [RainfallDataService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/RainfallDataService.php#L202-L214) | `syncFromApi()` | L202–L214 | `Http::timeout($timeout)->acceptJson()->withHeaders(['User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)'])->retry(2, 500, throw: false)->withoutVerifying()->get($url, ['instansi_code' => $instansiCode])` | Validasi `validateQualityGate()`, log ke `api_sync_logs`, pertahankan snapshot lama & DB jika HTTP/validasi gagal |
| **Curah Hujan (Dry-run CLI)** | [SyncSatuDataRainfallCommand.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Console/Commands/SyncSatuDataRainfallCommand.php) | `runDryRun()` | Helper HTTP CLI | `Http::get(...)` | Tidak menulis ke DB/storage |
| **Risiko Banjir (WFS)** | [FloodRiskService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/FloodRiskService.php#L209-L220) | `fetchFromApi()` | L213–L220 | `Http::withoutVerifying()->timeout($this->timeout)->retry(2, 500, throw: false)->withHeaders(['Accept' => 'application/json', 'User-Agent' => ...])->get($url)` | Dipanggil hanya bila DB (`fact_risiko_banjir`) & cache kosong; fallback ke `storage/app/geospatial/risk_flood_zones.geojson` |
| **Permukiman Rawan (WFS)** | [VulnerableSettlementService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/VulnerableSettlementService.php#L370-L379) | `fetchFromApi()` | L372–L379 | `Http::withoutVerifying()->timeout($this->timeout)->retry(2, 500, throw: false)->withHeaders(['Accept' => 'application/json', 'User-Agent' => ...])->get($url)` | Dipanggil hanya bila DB (`dim_kalurahan`/`dim_kapanewon`) & cache kosong; fallback ke `settlement_*_2023.geojson` |
| **Stasiun Hujan (WFS)** | [RainfallStationService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/RainfallStationService.php#L238-L247) | `fetchFromApi()` | L240–L247 | `Http::withoutVerifying()->timeout($this->timeout)->retry(2, 500, throw: false)->withHeaders(['Accept' => 'application/json', 'User-Agent' => ...])->get($url)` | Dipanggil hanya bila DB (`dim_stasiun`) & cache kosong; fallback ke `storage/app/geospatial/rainfall_stations.geojson` |

---

## 4. ALUR PENGAMBILAN DATA END-TO-END MASING-MASING LAYER

### A. Layer 1 — Curah Hujan (Satu Data Bantul + Interpolasi IDW)
1. **Trigger On-First-Open**: `GET /api/dashboard` → [DashboardController::data()](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Http/Controllers/DashboardController.php) → `AppCycleSyncService::checkAndTriggerOnFirstOpen()` (`L186-L260`) → atomic lock `bantul_api_sync_lock` (180s) → dispatch `SyncRainfallJob` secara non-blocking (`L280`).
2. **HTTP Request & Parsing**: `SyncRainfallJob::handle()` (`L58`) → `RainfallDataService::syncFromApi()` (`L138-L464`) melakukan loop terhadap `22` indikator → `validateQualityGate()` (`L646-L796`) → `parsePayloadToDbRecords()` (`L1014-L1084`) memetakan periode (`TAHUNAN` bulan=0, `BULANAN` bulan=1..12) dan `parseNumericValue()`.
3. **Penyimpanan & Snapshot**: Upsert transaksi ke PostgreSQL `fact_curah_hujan` (`1.430` baris), lalu penulisan atomik ke `storage/app/rainfall_api_json/*.json` (`22` berkas) dan pencatatan ke `api_sync_logs`.
4. **Interpolasi IDW**: Jika minimal 1 indikator tersinkronkan, `SyncRainfallJob` (`L65-L71`) menjalankan `RainfallInterpolationService::generateInterpolation()` (`L39-L338`):
   - Mengambil koordinat `9` stasiun dari `RainfallStationService::getStationsTabular()`.
   - Mengambil rekaman curah hujan tahun target terbaru (`2025`) **hanya untuk 9 stasiun terpetakan** (`$targetStationsMap`, `L110-L120`).
   - Menghitung IDW Power 2 ke centroid `75` Kalurahan dan `17` Kapanewon → menulis `fact_curah_hujan_interpolasi` (`92` baris) dan file `storage/app/geospatial/rainfall_kalurahan.geojson` (`75` fitur).
5. **Endpoint Laravel**: `GET /api/geospatial/layers/rainfall` ([routes/api.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/routes/api.php#L9)) → `DashboardController::layer('rainfall')` (`L241-L252`) → `RainfallDataService::getRainfallLayerGeoJsonString()` (`L1832-L1860`) **membaca berkas statis `storage/app/geospatial/rainfall_kalurahan.geojson`**.
6. **Frontend & Leaflet**: `HomeView.vue` (`L431`) → `useDashboardData::loadLayerData('rainfall')` (`L51-L66`) → `dashboardApi::fetchGeospatialLayer('rainfall')` (`L112`, `fetch('/api/geospatial/layers/rainfall')`) → `L.geoJSON(rainfallData)` (`HomeView.vue` `L441-L485`).

### B. Layer 2 — Risiko Banjir (`geonode:trisk_banjir`)
1. **Sumber & Ingestion Aktual**: Endpoint WFS `geoportal.bantulkab.go.id` didefinisikan di `config/bantul.php` (`L5-L8`) dan `FloodRiskService::__construct()`. Namun pada instalasi berjalan, tabel PostgreSQL `fact_risiko_banjir` (`249` baris) diisi dari berkas lokal `risk_flood_zones.geojson` melalui `ImportGeospatialCommand::importRisikoBanjir()` (`bantul:import-geospatial`).
2. **Service Runtime**: `FloodRiskService::getGeoJson()` (`L55-L110`) menjalankan **Prioritas 1** `fetchFromDatabase()` (`L115-L180`) yang membaca `FactRisikoBanjir` + `ST_AsEWKT(geom)` (`ParsesGeospatialEwkt`), mengonversi EWKT menjadi GeoJSON `MultiPolygon`. Karena DB berisi `249` baris, `fetchFromApi()` (`L209-L240`) dan cache WFS tidak pernah terpanggil saat runtime normal.
3. **Normalisasi Nama**: `FloodRiskService::transformToRiskRecords()` (`L307-L310`) dan frontend `normKey()` (`formatters.js` `L16-L20`) menghapus spasi & lowercase sehingga variasi `Karang Tengah`, `Kebon Agung`, `Sumber Agung` cocok 100% (`249/249 MATCHED`).
4. **Endpoint & Frontend**: `GET /api/geospatial/layers/risk` → `DashboardController::layer('risk')` (`L202-L213`) → `FloodRiskService::getRiskGeoJsonString()` (`L564-L569`) → `HomeView.vue` (`L432`) → `dashboardApi::fetchGeospatialLayer('risk')` (`L112`) → `L.geoJSON(riskData)` (`HomeView.vue` `L488-L541`).

### C. Layer 3 — Permukiman Rawan Banjir (`stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan`)
1. **Sumber & Ingestion Aktual**: Konfigurasi WFS Kalurahan (`75` fitur) dan Kapanewon (`17` fitur) ada di `config/bantul.php` (`L9-L16`). Pada DB berjalan, `dim_kalurahan` (`75`), `dim_kapanewon` (`17`), dan `fact_permukiman_rawan` (`828` baris = `75×9 + 17×9`) diisi oleh `ImportGeospatialCommand` dari `settlement_kalurahan_2023.geojson` dan `settlement_kapanewon_2023.geojson`.
2. **Service Runtime**: `VulnerableSettlementService::getKalurahanGeoJson()` (`L75-L130`) memprioritaskan `fetchKalurahanFromDatabase()` (`L228-L294`), menggabungkan geometri `dim_kalurahan` (`ST_AsEWKT`) dan nilai `tahun_2016..tahun_2024` dari `fact_permukiman_rawan`. `fetchFromApi()` (`L370-L399`) hanya menjadi prioritas 3 jika DB & cache kosong.
3. **Endpoint & Frontend**:
   - Endpoint layer: `GET /api/geospatial/layers/settlement` → `DashboardController::layer('settlement')` (`L215-L226`) → `VulnerableSettlementService::getSettlementLayerGeoJsonString()` (`L747-L752`).
   - Konsumen frontend: `HomeView.vue` (`L433`) memanggil `loadLayerData('settlement')` (mengirim `geospatial.value?.kalurahan` sebagai `fallbackData`, lalu melakukan `fetch('/api/geospatial/layers/settlement')` karena hanya `stations` yang punya shortcut di `dashboardApi.js` `L104`) → `L.geoJSON(settleData)` (`L545-L591`). `AnalyticsView.vue` (`L1026`) juga memanggil `loadLayerData('settlement')`.

### D. Layer 4 — Stasiun Hujan (`geonode:poshujan_pt_5k`)
1. **Sumber & Ingestion Aktual**: Konfigurasi WFS ada di `config/bantul.php` (`L17-L20`). Pada DB berjalan, `dim_stasiun` (`9` titik) diisi oleh `ImportGeospatialCommand::importStasiun()` dari `rainfall_stations.geojson`.
2. **Service Runtime**: `RainfallStationService::getStationsGeoJson()` (`L71-L127`) memprioritaskan `fetchStationsFromDatabase()` (`L164-L223`), membaca `dim_stasiun` (`Point`, EPSG:4326).
3. **Endpoint & Frontend (Penting!)**:
   - Backend menyediakan `GET /api/geospatial/layers/stations` (`DashboardController::layer('stations')`, `L228-L239`), **DAN** juga menyematkan `geospatial.stations` langsung ke respons `/api/dashboard` (`DashboardController::data()`, `L134`).
   - Di frontend, `useDashboardData.js` (`L52-L54`) meneruskan `geospatial.value?.stations` sebagai `fallbackData` ke `fetchGeospatialLayer('stations', fallback)`. Karena `dashboardApi.js` (`L104-L107`) memiliki shortcut:
     ```javascript
     if (layerKey === 'stations' && fallbackData?.features?.length) {
       layerGeoJsonCache[layerKey] = fallbackData;
       return fallbackData;
     }
     ```
     maka **kedua komponen (`HomeView.vue` `L434` dan `GeospatialView.vue` `L304`) menggunakan data yang tertanam di `/api/dashboard` tanpa memanggil endpoint `/api/geospatial/layers/stations`** saat muat normal.

---

## 5. HASIL VERIFIKASI REQUEST DAN RESPONS API

Pengujian *read-only* langsung terhadap seluruh endpoint eksternal dilakukan pada **1 Desember 2026** (keluar dari sandbox jaringan terisolasi):

### 5.1. Hasil Probe Live API Eksternal
| Sumber / Endpoint | Status HTTP | Latensi | Jumlah Data / Fitur | CRS / Format | Kesesuaian vs Snapshot Lokal |
|---|---:|---:|---|---|---|
| **Satu Data (`1.03.0008`–`1.03.0020`, 13 DPUPKP)** | `200 OK` (13/13) | 1.086–1.546 ms | `13 × 65 = 845` nilai | JSON `status=success`, `data.result[13]` | 100% nilai numerik identik (hanya `1.03.0013` tahun 2023 beda kapitalisasi `"tetap"` vs `"Tetap"`) |
| **Satu Data (`9.29.0002`–`9.29.0010`, 9 BMKG)** | `200 OK` (9/9) | 1.213–1.414 ms | `9 × 65 = 585` nilai | JSON `status=success`, `data.result[13]` | 100% nilai numerik identik (4 indikator beda kapitalisasi `"Tetap"` vs `"tetap"`) |
| **WFS `geonode:trisk_banjir`** | `200 OK` | 1.085,2 ms | `249` fitur (`MultiPolygon`) | `urn:ogc:def:crs:EPSG::4326` | `0` perbedaan atribut `trisk` & `desa` vs `risk_flood_zones.geojson` |
| **WFS `stk_Luas_..._kalurahan`** | `200 OK` | 1.697,0 ms | `75` fitur (`MultiPolygon`) | `urn:ogc:def:crs:EPSG::4326` | `0` diff utk `2016–2023`; **18 diff di `tahun_2024`** (`0` di live vs `12` di lokal) |
| **WFS `stk_Luas_..._kapanewon`** | `200 OK` | 1.042,7 ms | `17` fitur (`MultiPolygon`) | `urn:ogc:def:crs:EPSG::4326` | `0` diff pada seluruh tahun `2016–2024` (`4` kapanewon missing di 2024) |
| **WFS `geonode:poshujan_pt_5k`** | `200 OK` | 248,0 ms | `9` fitur (`Point`) | `urn:ogc:def:crs:EPSG::4326` | `0` perbedaan titik; lokal menambah properti `nama_stasiun` hasil normalisasi |

### 5.2. Bukti Pengujian Endpoint Internal Laravel & Log Sinkronisasi
- **[HISTORIS]** **`api_sync_logs` (PostgreSQL)**: Total `264` log; siklus sukses penuh terakhir pada `2026-11-16 04:49:46–04:50:18` mencatat `22/22` indikator `HTTP 200`, `sync_status=SUCCESS`, `rec=65`, `fallback_used=0`. Angka ini adalah snapshot historis (1 Des 2026) dan **tidak** mencerminkan jumlah log terkini; jangan dipakai sebagai nilai aktual.
- **`DashboardController::layer($key)`**: Seluruh 4 endpoint (`/api/geospatial/layers/rainfall`, `/risk`, `/settlement`, `/stations`) mengembalikan `HTTP 200` dengan `75`, `249`, `75`, dan `9` fitur.
- **`DashboardController::data()` (`/api/dashboard`)**: `meta.sourceStatus` seluruhnya berstatus `DATABASE` (`is_fallback: false`).

---

## 6. PERBANDINGAN DATA SUMBER, BACKEND, DATABASE, DAN FRONTEND

| Parameter Audit | Sumber Eksternal (Live API/WFS) | Backend Service / Endpoint | Database PostgreSQL | Frontend Leaflet (`HomeView.vue` / `GeospatialView.vue`) | Status Konsistensi |
|---|---|---|---|---|---|
| **Jumlah Dataset Curah Hujan** | `22` indikator (`1.430` nilai) | `1.430` rekaman (`/api/dashboard`), **9 stasiun** dipakai IDW | `fact_curah_hujan`: `1.430`; `fact_curah_hujan_interpolasi`: `92` | Grafik & tabel: `22` stasiun; Peta layer 1: `75` poligon IDW dari `9` stasiun | **SESUAI SEBAGIAN** (13 indikator tidak terpetakan ke IDW) |
| **Status/NULL/Nol Curah Hujan** | `953` positif, `111` nol (`tetap`), `366` `tidakada` (`356` NA + `10` `'0,00'`) | Pasca Tahap 1: `366` `null`, `111` `0.0`, `953` positif | `fact_curah_hujan`: `356` NULL, `121` `0.00` (10 berstatus `tidakada` tertangani di query service) | `RainfallView.vue` memisahkan `null` ("Tidak tersedia") vs `0,0` | **SESUAI** (Pasca Tahap 1) |
| **Fitur Layer Risiko Banjir** | `249` `MultiPolygon` (`EPSG:4326`), `luas` dalam **$m^2$** | `249` fitur, **tanpa** `feature.id` dan **tanpa** `risk_record_id` | `fact_risiko_banjir`: `249` baris | `249` poligon terender; popup menulis `RISK` dan salah satuan **`ha`** untuk `luas` ($m^2$) | **TIDAK SESUAI (Atribut & Satuan Popup)** |
| **Fitur Layer Permukiman Rawan** | `75` Kalurahan (`EPSG:4326`); `tahun_2024=0` pada 44 kalurahan (termasuk 18 di 4 kapanewon pending) | `75` fitur dari DB (`fcode` menjadi `''`) | `dim_kalurahan`: `75`, `fact_permukiman_rawan`: `828` (18 kalurahan 2024 bernilai `12`) | `75` poligon terender; `fcode` fallback `'BA03080040'` | **TIDAK SESUAI (18 nilai 2024: `12` lokal vs `0` live WFS)** |
| **Fitur Layer Stasiun Hujan** | `9` `Point` (`EPSG:4326`), prop `namobj` | `/api/geospatial/layers/stations`: `9` `Point` (`namobj` + `nama_stasiun`) | `dim_stasiun`: `9` titik | `9` marker; membaca dari `geospatial.stations` di `/api/dashboard` (bypass endpoint layer) | **SESUAI (Dengan Bypass Endpoint)** |

---

## 7. TEMUAN KESALAHAN ATAU KETIDAKSESUAIAN BERDASARKAN PRIORITAS

### HIGH — Kesalahan Satuan Luas pada Popup Layer Risiko Banjir
- **Lokasi**: [HomeView.vue](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/resources/js/pages/HomeView.vue#L524) (`L513, L524`) dan [FloodRiskService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/FloodRiskService.php#L156).
- **Bukti**: Pada `fact_risiko_banjir` (`ogc_fid=1`, Ngestiharjo), `luas = 16878.3351618` (satuan meter persegi/$m^2$, terbukti pada `AnalyticsView.vue` `L285` yang membagi `luas / 10000` menjadi `ha`). Namun `HomeView.vue` `L524` langsung mencetak `${luas} ha` (`16878.3351618 ha`).
- **Dampak**: Pembacaan luas zona risiko banjir pada popup peta Beranda meleset **10.000 kali lipat**.

### HIGH — Divergensi Data Tahun 2024 pada 18 Kalurahan Layer Permukiman (`12` vs `0`)
- **Lokasi**: PostgreSQL `fact_permukiman_rawan`, `storage/app/geospatial/settlement_kalurahan_2023.geojson`, dan ketiadaan mekanisme sinkronisasi WFS di [VulnerableSettlementService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/VulnerableSettlementService.php#L83-L96).
- **Bukti**: Live WFS `stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan` mengembalikan `tahun_2024 = 0` untuk `18` kalurahan di Kapanewon Sedayu, Pleret, Dlingo, dan Piyungan, sedangkan berkas lokal & DB `fact_permukiman_rawan` mengembalikan `12`.
- **Dampak**: Data tahun 2024 tingkat kalurahan yang disajikan backend/DB tidak identik dengan sumber WFS resmi saat ini, dan belum ada sinkronisasi WFS otomatis.

### MEDIUM — Hilangnya ID Zona (`risk_record_id`) pada GeoJSON Layer Risiko & Hardcode Status pada Layer Curah Hujan
- **Lokasi**:
  1. `FloodRiskService::fetchFromDatabase()` (`L135-L158`) tidak menyertakan `'id'` maupun `'risk_record_id'`, sehingga `HomeView.vue` (`L509`) jatuh ke fallback `'RISK'`.
  2. `HomeView.vue` (`L471`) menulis statis `VALIDATED_API` pada popup Layer 1, sementara `rainfall_kalurahan.geojson` (`RainfallInterpolationService.php` `L223`) menetapkan `status_data = 'ESTIMASI_SPASIAL_TIDAK_RESMI'`.
  3. `HomeView.vue` (`L443`) memakai fallback `|| 2200` bila `curah_hujan_mm` kosong/0.

### MEDIUM — 13 dari 22 Indikator Curah Hujan Belum Terintegrasi ke Layer Spasial & IDW
- **Lokasi**: [RainfallInterpolationService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/RainfallInterpolationService.php#L110-L120), [RainfallDataService.php](file:///D:/Proyek%20Magang%20Diskominfo/05_ANALYSIS/Dashboard/bantul-flood-dashboard/app/Services/RainfallDataService.php#L1468-L1478), WFS `geonode:poshujan_pt_5k`.
- **Bukti**: WFS `poshujan_pt_5k` hanya memuat 9 titik; 4 stasiun DPUPKP (*Ringinharjo, Ngetal, Ngestiharjo, Karangploso*) dan 9 Pos Hujan BPP BMKG diabaikan dalam perhitungan IDW dan `getStationSummary()`.

### LOW — Bypass Endpoint `/api/geospatial/layers/stations`, Pembacaan File Statis Layer Rainfall, dan Hilangnya `fcode` DB
- **Lokasi**:
  1. `dashboardApi.js` (`L104-L107`) melewati fetch `/api/geospatial/layers/stations` karena `geospatial.stations` sudah dikirim dalam `/api/dashboard`.
  2. `RainfallDataService::getRainfallLayerGeoJsonString()` (`L1834-L1836`) membaca berkas statis `rainfall_kalurahan.geojson` alih-alih membangun dari `fact_curah_hujan_interpolasi` bila terjadi desinkronisasi DB vs file.
  3. `VulnerableSettlementService::fetchKalurahanFromDatabase()` (`L271`) mengosongkan `fcode` (`''`), meskipun `HomeView.vue` memiliki fallback `'BA03080040'`.

---

## 8. REKOMENDASI PERBAIKAN DAN URUTAN IMPLEMENTASI

1. **Prioritas 1 (Integritas Popup & Metadata GeoJSON)**:
   - Konversi `luas / 10000` (2 desimal `ha`) pada popup Layer Risiko Banjir di `HomeView.vue` (`L524`).
   - Tambahkan `'id' => 'trisk_banjir.' . $row->ogc_fid` dan `'risk_record_id' => sprintf('RISK_%04d', $row->ogc_fid)` di `FloodRiskService::fetchFromDatabase()`.
   - Tampilkan atribut `p.status_data` & `p.metode` dinamis pada popup Layer 1 di `HomeView.vue` (`L471`) agar status `ESTIMASI_SPASIAL_TIDAK_RESMI` tampil jujur sesuai standar metodologi.
2. **Prioritas 2 (Keselarasan Sumber WFS vs PostgreSQL)**:
   - Verifikasi ke DPUPKP/BPBD Bantul terkait angka `12` vs `0` pada `tahun_2024` untuk 18 kalurahan di 4 kapanewon, lalu mutakhirkan `fact_permukiman_rawan` dan snapshot lokal melalui command resmi agar sinkron dengan WFS resmi.
   - Tambahkan mekanisme sinkronisasi WFS opsional/terpisah (tanpa mengganggu `on-first-open` Satu Data) serta preservasi kolom `fcode` pada `VulnerableSettlementService::fetchKalurahanFromDatabase()`.
3. **Prioritas 3 (Tahap 2 — Kelengkapan Geometri 22 Indikator & Regenerasi IDW)**:
   - Lengkapi koordinat `dim_stasiun` untuk 4 stasiun DPUPKP + 9 Pos Hujan BPP BMKG dari dinas terkait, lalu jalankan ulang `bantul:interpolate-rainfall` dengan pasca-perbaikan Tahap 1 agar `fact_curah_hujan_interpolasi` dan `rainfall_kalurahan.geojson` merefleksikan perbaikan data 2025.

---

## 9. KESIMPULAN KESIAPAN INTEGRASI EMPAT LAYER

- **Kesiapan API Eksternal**: **SIAP & AKTIF** — Seluruh 22 endpoint REST Satu Data dan 4 endpoint OGC WFS Geoportal terbukti dapat diakses (`HTTP 200 OK`) dengan format payload dan CRS `EPSG:4326` yang valid.
- **Kesiapan Arsitektur 4 Layer**: **SIAP OPERASIONAL DENGAN CATATAN** — Alur independen per layer (Service → Controller → `dashboardApi.js` → Leaflet) bekerja konsisten tanpa pencampuran paksa antar-grain, tetapi memerlukan perbaikan **konversi satuan luas $m^2 \to ha$**, **penambahan `risk_record_id` pada popup Risiko**, **penyelarasan status `tahun_2024` Permukiman vs Live WFS**, dan **penambahan koordinat 13 stasiun tersisa** pada tahap implementasi selanjutnya.
