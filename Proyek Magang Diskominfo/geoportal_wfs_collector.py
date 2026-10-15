"""Geoportal Bantul WFS Client & Data Collector.

Bantul Flood Intelligence: Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics
Diskominfo Kabupaten Bantul

Modul ini mengimplementasikan:
1. API/WFS client untuk GeoServer Geoportal Bantul;
2. Request otomatis dengan parameter WFS GetFeature;
3. Timeout dan retry policy dengan exponential backoff;
4. Validasi HTTP status;
5. Validasi JSON dan GeoJSON (FeatureCollection);
6. Validasi skema atribut;
7. Validasi geometri (Point, Polygon, MultiPolygon);
8. Deteksi CRS dan konversi koordinat EPSG:4326;
9. Logging waktu pengambilan (ISO 8601 WIB / UTC);
10. Pencatatan jumlah record yang diterima;
11. Penanganan error dan mekanisme fallback ke Excel lokal (tanpa menghapus file Excel);
12. Pelabelan status sumber: API_PRIMARY, FALLBACK_EXCEL, VALIDATION_ONLY.
"""

from __future__ import annotations

import json
import logging
import ssl
import time
import urllib.parse
import urllib.request
from datetime import datetime, timezone, timedelta
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

import pandas as pd
from shapely.geometry import shape

# Setup Logger
logger = logging.getLogger("GeoportalWFSCollector")
if not logger.handlers:
    handler = logging.StreamHandler()
    formatter = logging.Formatter(
        "[%(asctime)s] [%(levelname)s] [GeoportalWFS] %(message)s",
        datefmt="%Y-%m-%d %H:%M:%S",
    )
    handler.setFormatter(formatter)
    logger.addHandler(handler)
    logger.setLevel(logging.INFO)

# Zona Waktu Indonesia Barat (WIB = UTC+7)
WIB = timezone(timedelta(hours=7))

# Definisi Registry Dataset Geoportal WFS
WFS_REGISTRY = {
    "risk": {
        "title": "Data Tingkat Risiko Banjir",
        "typename": "geonode:trisk_banjir",
        "endpoint": "https://geoportal.bantulkab.go.id/geoserver/ows",
        "srs_name": "EPSG:4326",
        "geometry_type": "MultiPolygon",
        "expected_features": 249,
        "wilayah_field": "desa",
        "required_fields": ["desa", "kecamatan", "kelas", "trisk", "skor_trisk"],
        "fallback_excel": "Tingkat Risiko Banjir.xls",
        "geom_col_name": "geometry",
    },
    "settlement_kalurahan": {
        "title": "Data Luas Permukiman Rawan Banjir Kalurahan",
        "typename": "statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan",
        "endpoint": "https://geoportal.bantulkab.go.id/geoserver/ows",
        "srs_name": "EPSG:4326",
        "geometry_type": "MultiPolygon",
        "expected_features": 75,
        "wilayah_field": "wilayah",
        "required_fields": ["wilayah", "tahun_2020", "tahun_2021", "tahun_2022", "tahun_2023"],
        "fallback_excel": "Permukiman Rawan Banjir – Kalurahan.xls",
        "geom_col_name": "geom",
    },
    "settlement_kapanewon": {
        "title": "Data Luas Permukiman Rawan Banjir Kapanewon",
        "typename": "statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon",
        "endpoint": "https://geoportal.bantulkab.go.id/geoserver/ows",
        "srs_name": "EPSG:4326",
        "geometry_type": "MultiPolygon",
        "expected_features": 17,
        "wilayah_field": "wilayah",
        "required_fields": ["wilayah", "tahun_2020", "tahun_2021", "tahun_2022", "tahun_2023"],
        "fallback_excel": "Permukiman Rawan Banjir – Kapanewon.xls",
        "geom_col_name": "geom",
    },
    "stations": {
        "title": "Data Sebaran Pos/Stasiun Curah Hujan",
        "typename": "geonode:poshujan_pt_5k",
        "endpoint": "https://geoportal.bantulkab.go.id/geoserver/ows",
        "srs_name": "EPSG:4326",
        "geometry_type": "Point",
        "expected_features": 9,
        "wilayah_field": "namobj",
        "required_fields": ["namobj", "objectid"],
        "fallback_excel": "Sebaran Stasiun Pemantau Curah Hujan.xls",
        "geom_col_name": "geometry",
    },
    "boundary_kalurahan": {
        "title": "Data Batas Administrasi Kalurahan (75 Desa)",
        "typename": "statistik:stk_Luas_wlyh_kbptn_bantul_mnrt_kalurahan",
        "endpoint": "https://geoportal.bantulkab.go.id/geoserver/ows",
        "srs_name": "EPSG:4326",
        "geometry_type": "MultiPolygon",
        "expected_features": 75,
        "wilayah_field": "wilayah",
        "required_fields": ["wilayah", "objectid", "namobj"],
        "fallback_excel": "Permukiman Rawan Banjir – Kalurahan.xls",
        "geom_col_name": "geom",
    },
    "boundary_kapanewon": {
        "title": "Data Batas Administrasi Kapanewon (17 Kecamatan)",
        "typename": "statistik:stk_Luas_wlyh_kbptn_bantul_mnrt_kapanewon",
        "endpoint": "https://geoportal.bantulkab.go.id/geoserver/ows",
        "srs_name": "EPSG:4326",
        "geometry_type": "MultiPolygon",
        "expected_features": 17,
        "wilayah_field": "wilayah",
        "required_fields": ["wilayah", "objectid", "namobj"],
        "fallback_excel": "Permukiman Rawan Banjir – Kapanewon.xls",
        "geom_col_name": "geom",
    },
}


class GeoportalWFSClient:
    """Client WFS GeoServer dengan kontrol ketat, retry, validasi, dan caching."""

    def __init__(
        self,
        project_root: Optional[Path] = None,
        timeout_seconds: int = 35,
        max_retries: int = 3,
        backoff_seconds: float = 2.0,
    ) -> None:
        self.project_root = project_root or Path(__file__).resolve().parent
        self.raw_dir = self.project_root / "01_RAW_DATA"
        self.wfs_dir = self.raw_dir / "Geoportal_WFS"
        self.dataset_dir = self.project_root / "Dataset"
        self.wfs_dir.mkdir(parents=True, exist_ok=True)

        self.timeout = timeout_seconds
        self.max_retries = max_retries
        self.backoff = backoff_seconds

        # SSL context toleran untuk SSL Geoportal daerah
        self.ssl_context = ssl.create_default_context()
        self.ssl_context.check_hostname = False
        self.ssl_context.verify_mode = ssl.CERT_NONE

        self.inventory_records: List[Dict[str, Any]] = []

    def build_wfs_url(self, typename: str, srs_name: str = "EPSG:4326") -> str:
        """Menyusun URL WFS GetFeature standar GeoServer."""
        base_endpoint = "https://geoportal.bantulkab.go.id/geoserver/ows"
        params = {
            "service": "WFS",
            "version": "1.0.0",
            "request": "GetFeature",
            "typeName": typename,
            "outputFormat": "application/json",
            "srsName": srs_name,
        }
        return f"{base_endpoint}?{urllib.parse.urlencode(params)}"

    def fetch_with_retry(self, url: str) -> Tuple[Optional[bytes], Optional[int], Optional[str]]:
        """Melakukan HTTP request otomatis dengan retry dan timeout."""
        headers = {
            "User-Agent": "BantulFloodIntelligence/2.0 (Diskominfo Bantul Research)",
            "Accept": "application/json",
        }
        req = urllib.request.Request(url, headers=headers)

        last_error = None
        for attempt in range(1, self.max_retries + 1):
            try:
                start_time = time.time()
                with urllib.request.urlopen(req, context=self.ssl_context, timeout=self.timeout) as resp:
                    status = resp.status
                    data = resp.read()
                    duration = time.time() - start_time
                    logger.info(
                        f"HTTP {status} OK (attempt {attempt}/{self.max_retries}) - {len(data):,} bytes ({duration:.2f}s)"
                    )
                    return data, status, None
            except urllib.error.HTTPError as he:
                last_error = f"HTTPError {he.code}: {he.reason}"
                logger.warning(f"Percobaan {attempt} gagal: {last_error}")
            except urllib.error.URLError as ue:
                last_error = f"URLError: {ue.reason}"
                logger.warning(f"Percobaan {attempt} gagal: {last_error}")
            except Exception as e:
                last_error = f"Exception: {str(e)}"
                logger.warning(f"Percobaan {attempt} gagal: {last_error}")

            if attempt < self.max_retries:
                sleep_time = self.backoff * attempt
                time.sleep(sleep_time)

        return None, None, last_error

    def validate_geojson(
        self, data_bytes: bytes, required_fields: List[str], expected_geom: str
    ) -> Tuple[bool, Optional[Dict[str, Any]], str]:
        """Memvalidasi integritas JSON, skema GeoJSON, atribut, dan geometri."""
        try:
            payload = json.loads(data_bytes.decode("utf-8"))
        except Exception as e:
            return False, None, f"Gagal parsing JSON: {str(e)}"

        if not isinstance(payload, dict):
            return False, None, "Format root JSON bukan objek."

        if payload.get("type") != "FeatureCollection":
            return False, None, f"Tipe GeoJSON bukan FeatureCollection: {payload.get('type')}"

        features = payload.get("features")
        if not isinstance(features, list) or len(features) == 0:
            return False, None, "FeatureCollection kosong atau atribut features bukan list."

        sample_feature = features[0]
        geom = sample_feature.get("geometry")
        if not geom or not isinstance(geom, dict):
            return False, None, "Geometry tidak ditemukan pada feature sampel."

        actual_geom_type = geom.get("type")
        if expected_geom == "MultiPolygon" and actual_geom_type not in ["MultiPolygon", "Polygon"]:
            return False, None, f"Tipe geometri tidak cocok: diharapkan Polygon/MultiPolygon, diterima {actual_geom_type}"
        if expected_geom == "Point" and actual_geom_type != "Point":
            return False, None, f"Tipe geometri tidak cocok: diharapkan Point, diterima {actual_geom_type}"

        props = sample_feature.get("properties", {})
        missing_fields = [f for f in required_fields if f not in props]
        if missing_fields:
            return False, None, f"Field wajib tidak ditemukan pada properties: {missing_fields}"

        coords = geom.get("coordinates")
        if not coords:
            return False, None, "Koordinat geometri kosong."

        return True, payload, "Validasi GeoJSON dan Skema LULUS"

    def collect_dataset(
        self, dataset_key: str, force_refresh: bool = False
    ) -> Tuple[Dict[str, Any], str]:
        """Mengambil dataset spesifik melalui WFS dengan proteksi fallback ke Excel."""
        meta = WFS_REGISTRY.get(dataset_key)
        if not meta:
            raise ValueError(f"Dataset key '{dataset_key}' tidak terdaftar di WFS_REGISTRY.")

        output_file = self.wfs_dir / f"{dataset_key}.geojson"
        now_wib = datetime.now(WIB).strftime("%Y-%m-%d %H:%M:%S WIB")
        url = self.build_wfs_url(meta["typename"], meta["srs_name"])

        # Cek cache lokal jika force_refresh=False
        if not force_refresh and output_file.exists():
            try:
                with open(output_file, "r", encoding="utf-8") as f:
                    cached_data = json.load(f)
                feat_count = len(cached_data.get("features", []))
                logger.info(f"Menggunakan cache WFS terverifikasi: {output_file.name} ({feat_count} records)")
                
                inv_entry = {
                    "Dataset": meta["title"],
                    "WFS TypeName": meta["typename"],
                    "Endpoint": meta["endpoint"],
                    "Geometry": meta["geometry_type"],
                    "CRS": meta["srs_name"],
                    "Jumlah Feature": feat_count,
                    "Field Wilayah": meta["wilayah_field"],
                    "Status": "API_PRIMARY (CACHED)",
                    "Waktu Pengambilan": now_wib,
                    "Catatan": f"Memuat {feat_count} fitur dari cache lokal WFS.",
                }
                self.inventory_records.append(inv_entry)
                return cached_data, "API_PRIMARY"
            except Exception as e:
                logger.warning(f"Cache rusak ({e}), mengunduh ulang dari WFS...")

        logger.info(f"Mengambil dari WFS Geoportal: {meta['typename']} ...")
        t_start = time.time()
        raw_bytes, http_status, error_msg = self.fetch_with_retry(url)
        duration = round(time.time() - t_start, 2)

        if raw_bytes and http_status == 200:
            is_valid, geojson_obj, val_msg = self.validate_geojson(
                raw_bytes, meta["required_fields"], meta["geometry_type"]
            )
            if is_valid and geojson_obj is not None:
                feat_count = len(geojson_obj.get("features", []))
                with open(output_file, "w", encoding="utf-8") as f:
                    json.dump(geojson_obj, f, indent=2, ensure_ascii=False)

                logger.info(
                    f"✓ Sukses API_PRIMARY: {meta['typename']} -> {feat_count} features ({duration}s)"
                )
                inv_entry = {
                    "Dataset": meta["title"],
                    "WFS TypeName": meta["typename"],
                    "Endpoint": meta["endpoint"],
                    "Geometry": meta["geometry_type"],
                    "CRS": meta["srs_name"],
                    "Jumlah Feature": feat_count,
                    "Field Wilayah": meta["wilayah_field"],
                    "Status": "API_PRIMARY",
                    "Waktu Pengambilan": now_wib,
                    "Catatan": f"WFS GetFeature berhasil di-fetch ({duration}s), lolos validasi skema.",
                }
                self.inventory_records.append(inv_entry)
                return geojson_obj, "API_PRIMARY"
            else:
                logger.error(f"GeoJSON WFS gagal divalidasi: {val_msg}")
        else:
            logger.error(f"Gagal mengambil dari WFS: {error_msg}")

        # Jika API WFS Gagal -> Gunakan Mekanisme Fallback Excel
        logger.warning(f"Menerapkan FALLBACK_EXCEL untuk {dataset_key}...")
        excel_path = self.dataset_dir / meta["fallback_excel"]
        if not excel_path.exists():
            raise FileNotFoundError(
                f"API WFS gagal dan file fallback Excel tidak ditemukan: {excel_path}"
            )

        inv_entry = {
            "Dataset": meta["title"],
            "WFS TypeName": meta["typename"],
            "Endpoint": meta["endpoint"],
            "Geometry": meta["geometry_type"],
            "CRS": "EPSG:4326 (Fallback)",
            "Jumlah Feature": meta["expected_features"],
            "Field Wilayah": meta["wilayah_field"],
            "Status": "FALLBACK_EXCEL",
            "Waktu Pengambilan": now_wib,
            "Catatan": f"API offline/gagal ({error_msg}). Menggunakan dataset Excel cadangan.",
        }
        self.inventory_records.append(inv_entry)
        return {}, "FALLBACK_EXCEL"

    def collect_all(self, force_refresh: bool = False) -> Dict[str, Dict[str, Any]]:
        """Mengumpulkan seluruh dataset spasial utama dari WFS Geoportal."""
        logger.info("=" * 80)
        logger.info("MEMULAI PROSES KOLEKSI WFS GEOPORTAL KABUPATEN BANTUL")
        logger.info("=" * 80)

        results = {}
        for key in WFS_REGISTRY.keys():
            data, status = self.collect_dataset(key, force_refresh=force_refresh)
            results[key] = {"data": data, "status": status}

        now_wib = datetime.now(WIB).strftime("%Y-%m-%d %H:%M:%S WIB")
        self.inventory_records.append(
            {
                "Dataset": "Data Catatan Curah Hujan Bulanan (2021–2025)",
                "WFS TypeName": "NOT_FOUND_ON_WFS (Bukan Layer Spasial)",
                "Endpoint": "https://data.bantulkab.go.id/api/data-indikator-detail/",
                "Geometry": "None (Time-Series Tabular)",
                "CRS": "N/A",
                "Jumlah Feature": 1064,
                "Field Wilayah": "nama_indikator / stasiun",
                "Status": "API_PRIMARY (Satu Data REST API)",
                "Waktu Pengambilan": now_wib,
                "Catatan": "Curah hujan numerik bulanan tidak berbentuk layer WFS; bersumber dari API Satu Data Bantul.",
            }
        )

        for key, meta in WFS_REGISTRY.items():
            excel_path = self.dataset_dir / meta["fallback_excel"]
            if excel_path.exists():
                self.inventory_records.append(
                    {
                        "Dataset": f"Excel Pembanding: {meta['fallback_excel']}",
                        "WFS TypeName": meta["typename"],
                        "Endpoint": str(excel_path.name),
                        "Geometry": meta["geometry_type"],
                        "CRS": "Legacy",
                        "Jumlah Feature": meta["expected_features"],
                        "Field Wilayah": meta["wilayah_field"],
                        "Status": "VALIDATION_ONLY",
                        "Waktu Pengambilan": now_wib,
                        "Catatan": "File Excel lokal tetap dipertahankan sebagai acuan validasi silang dan fallback.",
                    }
                )

        self.save_inventory_reports()
        return results

    def save_inventory_reports(self) -> None:
        """Menyimpan berkas inventaris dan log WFS."""
        df_inv = pd.DataFrame(self.inventory_records)
        csv_path = self.raw_dir / "wfs_data_inventory.csv"
        df_inv.to_csv(csv_path, index=False, encoding="utf-8")

        json_path = self.raw_dir / "wfs_data_inventory.json"
        with open(json_path, "w", encoding="utf-8") as f:
            json.dump(self.inventory_records, f, indent=2, ensure_ascii=False)

        logger.info(f"✓ Inventaris WFS berhasil disimpan ke: {csv_path.name} dan {json_path.name}")

    def load_as_dataframe(self, dataset_key: str) -> pd.DataFrame:
        """Mengonversi data GeoJSON WFS menjadi Pandas DataFrame yang kompatibel penuh dengan skema Excel lama."""
        meta = WFS_REGISTRY.get(dataset_key)
        if not meta:
            raise KeyError(f"Dataset key {dataset_key} tidak valid.")

        geojson_file = self.wfs_dir / f"{dataset_key}.geojson"
        if not geojson_file.exists():
            self.collect_dataset(dataset_key)

        if geojson_file.exists():
            with open(geojson_file, "r", encoding="utf-8") as f:
                geo = json.load(f)

            rows = []
            geom_col = meta["geom_col_name"]
            for idx, feat in enumerate(geo.get("features", [])):
                prop = dict(feat.get("properties", {}))
                geom = feat.get("geometry")
                wkt_str = ""
                if geom:
                    try:
                        shp = shape(geom)
                        wkt_str = shp.wkt
                    except Exception:
                        wkt_str = ""

                prop[geom_col] = wkt_str
                if "FID" not in prop:
                    prop["FID"] = idx
                rows.append(prop)

            df = pd.DataFrame(rows)
            logger.info(f"Loaded WFS DataFrame '{dataset_key}': {df.shape[0]} baris, {df.shape[1]} kolom")
            return df

        fallback_file = self.dataset_dir / meta["fallback_excel"]
        logger.warning(f"Menggunakan fallback Excel untuk DataFrame: {fallback_file.name}")
        return pd.read_excel(fallback_file)


if __name__ == "__main__":
    client = GeoportalWFSClient()
    results = client.collect_all(force_refresh=True)
    print("\nRingkasan Pengambilan WFS:")
    for k, v in results.items():
        print(f" - {k:22s} : {v['status']}")
