#!/usr/bin/env python
"""Locally executable Python export of Tahap_1_Bantul_Flood_Intelligence_Data_Collection_Understanding.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

#
# # BANTUL FLOOD INTELLIGENCE
# ## Data Collection & Data Understanding — FINAL
#
# **Project:** Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics
#
# Notebook ini merupakan notebook final untuk dua tahap awal:
# 1. **Data Collection** — mengambil dan menyimpan 22 dataset curah hujan dari API Sedata Sebantul sebagai raw JSON.
# 2. **Data Understanding** — memahami karakteristik 22 JSON curah hujan dan 4 dataset XLS pendukung sebelum masuk ke Data Validation & Standardisasi.
#
# ### Prinsip
# - Raw data tidak diubah.
# - Tidak melakukan imputasi.
# - Tidak mengubah missing menjadi 0.
# - Tidak menghapus duplikasi otomatis.
# - Tidak melakukan scoring prioritas.
# - Tidak melakukan JOIN/integrasi final.
# - Tidak membuat kesimpulan analitis yang belum didukung data.
# - Data Understanding dinyatakan **FINAL hanya jika Final Quality Gate lulus**.
#
# ============================================================
# 1. GOOGLE DRIVE & IMPORT
# ============================================================


from pathlib import Path
import os
import json
import time
import hashlib
import re
from datetime import datetime

import requests
import pandas as pd
import numpy as np
from IPython.display import display

print("Library dan Google Drive siap digunakan.")

# ============================================================
# 2. STRUKTUR PROYEK
# ============================================================

PROJECT_ROOT = Path(__file__).resolve().parent

DATASET_DIR = PROJECT_ROOT / "Dataset"

RAW_DIR = PROJECT_ROOT / "01_RAW_DATA"
JSON_DIR = RAW_DIR / "Curah_Hujan_JSON"

ANALYSIS_DIR = PROJECT_ROOT / "03_ANALYSIS" / "Data_Understanding"

RAW_DIR.mkdir(parents=True, exist_ok=True)
JSON_DIR.mkdir(parents=True, exist_ok=True)
ANALYSIS_DIR.mkdir(parents=True, exist_ok=True)

print("PROJECT ROOT :", PROJECT_ROOT)
print("DATASET      :", DATASET_DIR)
print("RAW JSON     :", JSON_DIR)
print("ANALYSIS     :", ANALYSIS_DIR)

# ============================================================
# 3. KONFIGURASI 22 DATASET CURAH HUJAN
# ============================================================

BASE_URL = "https://data.bantulkab.go.id/api/indikator"
REFRESH_RAW_DATA = os.environ.get("BANTUL_REFRESH_RAW_DATA") == "1"

DATA_CURAH_HUJAN = {
    "Stasiun Pemantau": {
        "instansi_code": "10300",
        "id_data": [
            "1.03.0008",
            "1.03.0009",
            "1.03.0010",
            "1.03.0011",
            "1.03.0012",
            "1.03.0013",
            "1.03.0014",
            "1.03.0015",
            "1.03.0016",
            "1.03.0017",
            "1.03.0018",
            "1.03.0019",
            "1.03.0020",
        ],
    },
    "Pos Hujan BPP": {
        "instansi_code": "20243",
        "id_data": [
            "9.29.0002",
            "9.29.0003",
            "9.29.0004",
            "9.29.0005",
            "9.29.0006",
            "9.29.0007",
            "9.29.0008",
            "9.29.0009",
            "9.29.0010",
        ],
    },
}

EXPECTED_IDS = [
    id_data
    for konfigurasi in DATA_CURAH_HUJAN.values()
    for id_data in konfigurasi["id_data"]
]

print("Total dataset curah hujan yang diharapkan:", len(EXPECTED_IDS))

#
# ## Tahap 1 — Data Collection
#
# Data diambil langsung dari endpoint API Sedata Sebantul menggunakan `id_data` dan `instansi_code` yang telah ditentukan.
#
# File JSON disimpan ke:
#
# `01_RAW_DATA/Curah_Hujan_JSON/`
#
# Dengan penamaan:
#
# `1_03_0008.json`, ..., `9_29_0010.json`
#
# Raw JSON dipertahankan sebagai bukti data yang diterima dari API.
#
# ============================================================
# 4. FUNGSI PENGAMBILAN API
# ============================================================


def ambil_data(id_data, instansi_code, kelompok):

    url = f"{BASE_URL}/{id_data}"

    params = {"instansi_code": instansi_code}

    try:
        response = requests.get(url, params=params, timeout=30)

        print(f"{id_data:<12} | {kelompok:<20} | HTTP {response.status_code}")

        if response.status_code == 200:
            return response.json()

        print("  Response:", response.text[:300])
        return None

    except Exception as e:
        print(f"  Gagal: {e}")
        return None


# ============================================================
# 5. PENGAMBILAN 22 DATASET
# ============================================================

hasil_pengambilan = []

for kelompok, konfigurasi in DATA_CURAH_HUJAN.items():
    instansi_code = konfigurasi["instansi_code"]

    for id_data in konfigurasi["id_data"]:
        file_output = JSON_DIR / (f"{id_data.replace('.', '_')}.json")

        if file_output.exists() and not REFRESH_RAW_DATA:
            with open(file_output, "r", encoding="utf-8") as file:
                hasil = json.load(file)
            sumber_data = "RAW_LOKAL"
            print(f"{id_data:<12} | menggunakan raw lokal tanpa menimpa")
        else:
            hasil = ambil_data(id_data, instansi_code, kelompok)
            sumber_data = "API"

        if hasil is not None:
            if sumber_data == "API":
                with open(file_output, "w", encoding="utf-8") as file:
                    json.dump(hasil, file, ensure_ascii=False, indent=4)

            hasil_pengambilan.append(
                {
                    "id_data": id_data,
                    "kelompok": kelompok,
                    "instansi_code": instansi_code,
                    "status": "BERHASIL",
                    "sumber_data": sumber_data,
                    "file": file_output.name,
                    "ukuran_byte": file_output.stat().st_size,
                    "waktu_pengambilan": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
                }
            )

        else:
            hasil_pengambilan.append(
                {
                    "id_data": id_data,
                    "kelompok": kelompok,
                    "instansi_code": instansi_code,
                    "status": "GAGAL",
                    "sumber_data": sumber_data,
                    "file": None,
                    "ukuran_byte": None,
                    "waktu_pengambilan": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
                }
            )

        time.sleep(0.5)

hasil_pengambilan_df = pd.DataFrame(hasil_pengambilan)

display(hasil_pengambilan_df)

# ============================================================
# 6. DATA COLLECTION QUALITY GATE
# ============================================================

collection_check = []

for id_data in EXPECTED_IDS:
    file_json = JSON_DIR / (f"{id_data.replace('.', '_')}.json")

    tersedia = file_json.exists()
    valid_json = False

    if tersedia:
        try:
            with open(file_json, "r", encoding="utf-8") as f:
                json.load(f)
            valid_json = True
        except Exception:
            valid_json = False

    collection_check.append(
        {
            "ID Data": id_data,
            "File": file_json.name,
            "Tersedia": tersedia,
            "JSON Valid": valid_json,
            "Ukuran Byte": file_json.stat().st_size if tersedia else None,
        }
    )

collection_check_df = pd.DataFrame(collection_check)

display(collection_check_df)

jumlah_file = int(collection_check_df["Tersedia"].sum())
jumlah_valid = int(collection_check_df["JSON Valid"].sum())

print(f"File tersedia : {jumlah_file}/{len(EXPECTED_IDS)}")
print(f"JSON valid    : {jumlah_valid}/{len(EXPECTED_IDS)}")

#
# ### Keputusan Data Collection
#
# Data Collection hanya dianggap **LULUS** apabila:
# - 22/22 file tersedia; dan
# - 22/22 file dapat dibaca sebagai JSON.
#
# Jika belum 22/22, notebook tetap dapat digunakan untuk diagnosis, tetapi **Data Understanding belum boleh dinyatakan FINAL**.
#
# ============================================================
# 6B. DATA COLLECTION API/WFS GEOPORTAL KABUPATEN BANTUL (PRIMARY)
# ============================================================

wfs_available = False
wfs_results = {}
try:
    from geoportal_wfs_collector import GeoportalWFSClient

    wfs_client = GeoportalWFSClient(project_root=PROJECT_ROOT)
    wfs_results = wfs_client.collect_all(force_refresh=False)
    wfs_available = True
    print("✓ Koleksi WFS Geoportal Bantul (API_PRIMARY) berhasil dijalankan.")
except Exception as e:
    print(f"ℹ Koleksi WFS Geoportal terkendala ({e}); pipeline akan menggunakan FALLBACK_EXCEL.")

# ============================================================
# 7. FILE XLS PENDUKUNG (FALLBACK & VALIDATION_ONLY)
# ============================================================

FILES_XLS = {
    "Permukiman Kalurahan": DATASET_DIR / "Permukiman Rawan Banjir – Kalurahan.xls",
    "Permukiman Kapanewon": DATASET_DIR / "Permukiman Rawan Banjir – Kapanewon.xls",
    "Sebaran Stasiun": DATASET_DIR / "Sebaran Stasiun Pemantau Curah Hujan.xls",
    "Tingkat Risiko Banjir": DATASET_DIR / "Tingkat Risiko Banjir.xls",
}

status_xls = []

for nama, path in FILES_XLS.items():
    source_status = "VALIDATION_ONLY" if wfs_available else "FALLBACK_EXCEL"
    status_xls.append(
        {
            "Dataset": nama,
            "File": path.name,
            "Status Sumber": source_status,
            "Tersedia": path.exists(),
            "Ukuran Byte": path.stat().st_size if path.exists() else None,
        }
    )

status_xls_df = pd.DataFrame(status_xls)

display(status_xls_df)

# ============================================================
# 8. BACA DATASET (PRIORITAS API_PRIMARY DENGAN FALLBACK_EXCEL)
# ============================================================

dataset_xls = {}

wfs_key_mapping = {
    "Permukiman Kalurahan": "settlement_kalurahan",
    "Permukiman Kapanewon": "settlement_kapanewon",
    "Sebaran Stasiun": "stations",
    "Tingkat Risiko Banjir": "risk",
}

for nama, path in FILES_XLS.items():
    loaded_from_wfs = False
    if wfs_available:
        try:
            wkey = wfs_key_mapping.get(nama)
            if wkey:
                df_wfs = wfs_client.load_as_dataframe(wkey)
                dataset_xls[nama] = df_wfs
                loaded_from_wfs = True
        except Exception as e:
            print(f"Gagal memuat WFS untuk {nama}: {e}, beralih ke Excel.")

    if not loaded_from_wfs and path.exists():
        dataset_xls[nama] = pd.read_excel(path)

ukuran_xls = pd.DataFrame(
    [
        {
            "Dataset": nama,
            "Sumber": "API_PRIMARY (WFS)" if wfs_available else "FALLBACK_EXCEL",
            "Baris": df.shape[0],
            "Kolom": df.shape[1],
            "Duplikasi Full Row": int(df.duplicated().sum()),
        }
        for nama, df in dataset_xls.items()
    ]
)

display(ukuran_xls)

#
# ## Tahap 2 — Data Understanding
#
# Tahap ini memahami data yang benar-benar diterima tanpa mengubah raw data.
#
# ============================================================
# 9. PROFIL KOLOM XLS
# ============================================================

profil_xls_rows = []

for nama, df in dataset_xls.items():
    for col in df.columns:
        profil_xls_rows.append(
            {
                "Dataset": nama,
                "Kolom": col,
                "Tipe Data": str(df[col].dtype),
                "Jumlah Data": int(df[col].notna().sum()),
                "Jumlah Missing": int(df[col].isna().sum()),
                "Missing (%)": round(df[col].isna().mean() * 100, 2),
                "Jumlah Unik": int(df[col].nunique(dropna=True)),
            }
        )

profil_xls = pd.DataFrame(profil_xls_rows)

display(profil_xls)

# ============================================================
# 10. STATISTIK NUMERIK XLS
# ============================================================

statistik_xls_rows = []

for nama, df in dataset_xls.items():
    numeric = df.select_dtypes(include="number")

    for col in numeric.columns:
        s = numeric[col].dropna()

        statistik_xls_rows.append(
            {
                "Dataset": nama,
                "Kolom": col,
                "Count": len(s),
                "Min": s.min() if len(s) else None,
                "Max": s.max() if len(s) else None,
                "Mean": s.mean() if len(s) else None,
                "Median": s.median() if len(s) else None,
                "Std": s.std() if len(s) > 1 else None,
            }
        )

statistik_xls = pd.DataFrame(statistik_xls_rows)

display(statistik_xls)

# ============================================================
# 11. DUPLIKASI
# ============================================================

duplikasi_xls = pd.DataFrame(
    [
        {
            "Dataset": nama,
            "Jumlah Baris": len(df),
            "Full Row Duplicate": int(df.duplicated().sum()),
        }
        for nama, df in dataset_xls.items()
    ]
)

display(duplikasi_xls)

# ============================================================
# 12. PERIODE DATA PERMUKIMAN
# ============================================================

periode_rows = []

for nama in ["Permukiman Kalurahan", "Permukiman Kapanewon"]:
    if nama not in dataset_xls:
        continue

    df = dataset_xls[nama]

    year_cols = [c for c in df.columns if re.fullmatch(r"tahun_\d{4}", str(c))]

    for col in year_cols:
        periode_rows.append(
            {
                "Dataset": nama,
                "Tahun": int(str(col).split("_")[1]),
                "Jumlah Terisi": int(df[col].notna().sum()),
                "Jumlah Missing": int(df[col].isna().sum()),
                "Jumlah Unik": int(df[col].nunique(dropna=True)),
            }
        )

periode = pd.DataFrame(periode_rows)

display(periode)

# ============================================================
# 13. DATA SPASIAL
# ============================================================

spasial_rows = []

for nama, df in dataset_xls.items():
    geom_cols = [
        c for c in df.columns if "geom" in c.lower() or "geometry" in c.lower()
    ]

    for col in geom_cols:
        values = df[col].dropna().astype(str)

        geometry_type = "Tidak teridentifikasi"

        if len(values):
            sample = values.iloc[0].upper()

            if "MULTIPOLYGON" in sample:
                geometry_type = "MULTIPOLYGON"

            elif "POLYGON" in sample:
                geometry_type = "POLYGON"

            elif "POINT" in sample:
                geometry_type = "POINT"

        spasial_rows.append(
            {
                "Dataset": nama,
                "Kolom Geometry": col,
                "Jumlah Geometry": len(values),
                "Tipe Geometry Contoh": geometry_type,
            }
        )

spasial = pd.DataFrame(spasial_rows)

display(spasial)

# ============================================================
# 14. GRAIN DATASET RISIKO BANJIR
# ============================================================

grain_rows = []

if "Tingkat Risiko Banjir" in dataset_xls:
    df = dataset_xls["Tingkat Risiko Banjir"]

    kandidat = ["kode_desa", "desa", "kode_kec", "kecamatan"]

    for col in kandidat:
        if col in df.columns:
            jumlah_unik = df[col].nunique(dropna=True)

            grain_rows.append(
                {
                    "Dataset": "Tingkat Risiko Banjir",
                    "Kolom": col,
                    "Jumlah Baris": len(df),
                    "Jumlah Unik": int(jumlah_unik),
                    "Rasio Unik": round(jumlah_unik / len(df), 4),
                }
            )

grain_risiko = pd.DataFrame(grain_rows)

display(grain_risiko)

#
# ### Catatan Grain Risiko Banjir
#
# Jika jumlah baris tidak sama dengan jumlah wilayah unik, hal tersebut **tidak langsung dianggap duplikasi**.
#
# Sebelum agregasi atau JOIN, perlu dipahami mengapa satu wilayah dapat memiliki beberapa record.
#
# ============================================================
# 15. PROFIL REKURSIF JSON
# ============================================================


def find_record_lists(obj, path="root"):

    found = []

    if isinstance(obj, list):
        if obj and all(isinstance(item, dict) for item in obj):
            fields = sorted(set().union(*[item.keys() for item in obj]))

            found.append((len(obj), path, fields, obj))

        for i, item in enumerate(obj[:20]):
            found.extend(find_record_lists(item, f"{path}[{i}]"))

    elif isinstance(obj, dict):
        for key, value in obj.items():
            found.extend(find_record_lists(value, f"{path}.{key}"))

    return found


def get_largest_record_list(obj):

    candidates = find_record_lists(obj)

    if not candidates:
        return None

    return max(candidates, key=lambda x: x[0])


# ============================================================
# 16. PROFIL 22 JSON
# ============================================================

profil_json_rows = []
json_records = {}

for id_data in EXPECTED_IDS:
    file_json = JSON_DIR / (f"{id_data.replace('.', '_')}.json")

    kelompok = "Stasiun Pemantau" if id_data.startswith("1.03") else "Pos Hujan BPP"

    if not file_json.exists():
        profil_json_rows.append(
            {
                "ID Data": id_data,
                "Kelompok": kelompok,
                "Status": "FILE TIDAK DITEMUKAN",
                "Jumlah Record": None,
                "Jumlah Field": None,
                "Path Record": None,
                "Field": None,
            }
        )

        continue

    try:
        with open(file_json, "r", encoding="utf-8") as f:
            raw = json.load(f)

        record_info = get_largest_record_list(raw)

        if record_info is None:
            profil_json_rows.append(
                {
                    "ID Data": id_data,
                    "Kelompok": kelompok,
                    "Status": "STRUKTUR RECORD TIDAK TERIDENTIFIKASI",
                    "Jumlah Record": None,
                    "Jumlah Field": None,
                    "Path Record": None,
                    "Field": None,
                }
            )

        else:
            jumlah_record, path_record, fields, records = record_info

            json_records[id_data] = records

            profil_json_rows.append(
                {
                    "ID Data": id_data,
                    "Kelompok": kelompok,
                    "Status": "OK",
                    "Jumlah Record": jumlah_record,
                    "Jumlah Field": len(fields),
                    "Path Record": path_record,
                    "Field": ", ".join(map(str, fields)),
                }
            )

    except Exception as e:
        profil_json_rows.append(
            {
                "ID Data": id_data,
                "Kelompok": kelompok,
                "Status": f"ERROR: {type(e).__name__}",
                "Jumlah Record": None,
                "Jumlah Field": None,
                "Path Record": None,
                "Field": str(e),
            }
        )

profil_json = pd.DataFrame(profil_json_rows)

display(profil_json)

# ============================================================
# 17. KONSISTENSI FIELD JSON
# ============================================================

field_json_rows = []

for id_data, records in json_records.items():
    record_field_sets = [
        set(record.keys()) for record in records if isinstance(record, dict)
    ]

    if record_field_sets:
        union_fields = sorted(set().union(*record_field_sets))

        common_fields = sorted(set.intersection(*record_field_sets))

    else:
        union_fields = []
        common_fields = []

    field_json_rows.append(
        {
            "ID Data": id_data,
            "Jumlah Record": len(records),
            "Jumlah Field Union": len(union_fields),
            "Jumlah Field Common": len(common_fields),
            "Field Common": ", ".join(common_fields),
            "Field Union": ", ".join(union_fields),
        }
    )

field_json = pd.DataFrame(field_json_rows)

if field_json.empty:
    field_json = pd.DataFrame(
        [
            {
                "ID Data": "-",
                "Jumlah Record": 0,
                "Jumlah Field Union": 0,
                "Jumlah Field Common": 0,
                "Field Common": "Belum tersedia",
                "Field Union": "Belum tersedia",
            }
        ]
    )

display(field_json)

# ============================================================
# 18. KANDIDAT FIELD CURAH HUJAN
# ============================================================

KEYWORDS = [
    "curah",
    "hujan",
    "rain",
    "mm",
    "nilai",
    "value",
    "bulan",
    "tahun",
    "periode",
    "stasiun",
    "pos",
]

candidate_rows = []
quality_rows = []

for id_data, records in json_records.items():
    all_fields = sorted(
        set().union(*[record.keys() for record in records if isinstance(record, dict)])
    )

    candidates = [
        field
        for field in all_fields
        if any(keyword in str(field).lower() for keyword in KEYWORDS)
    ]

    for field in candidates:
        values = pd.Series([record.get(field) for record in records])

        numeric = pd.to_numeric(values, errors="coerce")

        candidate_rows.append({"ID Data": id_data, "Field Kandidat": field})

        quality_rows.append(
            {
                "ID Data": id_data,
                "Field": field,
                "Jumlah Record": len(values),
                "Missing": int(values.isna().sum()),
                "Non-Numeric": int(values.notna().sum() - numeric.notna().sum()),
                "Min Numeric": numeric.min(),
                "Max Numeric": numeric.max(),
                "Zero": int((numeric == 0).sum()),
                "Negatif": int((numeric < 0).sum()),
            }
        )

field_kandidat = pd.DataFrame(candidate_rows)

kualitas_hujan = pd.DataFrame(quality_rows)

if field_kandidat.empty:
    field_kandidat = pd.DataFrame(
        [{"ID Data": "-", "Field Kandidat": "Tidak ditemukan"}]
    )

if kualitas_hujan.empty:
    kualitas_hujan = pd.DataFrame(
        [
            {
                "ID Data": "-",
                "Field": "Tidak ditemukan",
                "Jumlah Record": 0,
                "Missing": 0,
                "Non-Numeric": 0,
                "Min Numeric": None,
                "Max Numeric": None,
                "Zero": 0,
                "Negatif": 0,
            }
        ]
    )

display(field_kandidat)
display(kualitas_hujan)

# ============================================================
# 19. KANDIDAT KEY INTEGRASI
# ============================================================

key_keywords = ["kode", "id", "desa", "wilayah", "namobj", "stasiun", "pos"]

key_rows = []

for nama, df in dataset_xls.items():
    for col in df.columns:
        if any(keyword in str(col).lower() for keyword in key_keywords):
            jumlah_unik = df[col].nunique(dropna=True)

            key_rows.append(
                {
                    "Dataset": nama,
                    "Kolom Kandidat": col,
                    "Jumlah Baris": len(df),
                    "Jumlah Unik": int(jumlah_unik),
                    "Rasio Unik": round(jumlah_unik / len(df), 4),
                }
            )

kandidat_key = pd.DataFrame(key_rows)

display(kandidat_key)

# ============================================================
# 20. CHECKSUM RAW DATA
# ============================================================


def sha256_file(path):

    sha = hashlib.sha256()

    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            sha.update(chunk)

    return sha.hexdigest()


checksum_rows = []

for nama, path in FILES_XLS.items():
    if path.exists():
        checksum_rows.append(
            {
                "Jenis": "XLS",
                "Sumber": nama,
                "File": path.name,
                "SHA256": sha256_file(path),
                "Ukuran Byte": path.stat().st_size,
            }
        )


for id_data in EXPECTED_IDS:
    path = JSON_DIR / (f"{id_data.replace('.', '_')}.json")

    if path.exists():
        checksum_rows.append(
            {
                "Jenis": "JSON",
                "Sumber": id_data,
                "File": path.name,
                "SHA256": sha256_file(path),
                "Ukuran Byte": path.stat().st_size,
            }
        )

checksum_raw = pd.DataFrame(checksum_rows)

display(checksum_raw)

# ============================================================
# 21. TEMUAN DATA UNDERSTANDING
# ============================================================

temuan_rows = []

json_ok = int((profil_json["Status"] == "OK").sum())

if json_ok == 22:
    temuan_rows.append(
        {
            "Aspek": "Ketersediaan dan struktur JSON",
            "Temuan": "22/22 dataset JSON berhasil dibaca "
            "dan memiliki struktur record.",
            "Status": "LULUS",
            "Tindak Lanjut": "Dapat masuk pemeriksaan validasi dan standardisasi.",
        }
    )

else:
    temuan_rows.append(
        {
            "Aspek": "Ketersediaan dan struktur JSON",
            "Temuan": f"{json_ok}/22 dataset JSON berhasil dibaca.",
            "Status": "BELUM LULUS",
            "Tindak Lanjut": "Perbaiki Data Collection sebelum "
            "menyatakan Data Understanding final.",
        }
    )


if "Tingkat Risiko Banjir" in dataset_xls:
    df = dataset_xls["Tingkat Risiko Banjir"]

    if "kode_desa" in df.columns:
        unique_desa = df["kode_desa"].nunique(dropna=True)

        temuan_rows.append(
            {
                "Aspek": "Grain Tingkat Risiko Banjir",
                "Temuan": f"{len(df)} baris dan {unique_desa} kode_desa unik.",
                "Status": "PERLU VALIDASI",
                "Tindak Lanjut": "Pahami alasan satu wilayah "
                "memiliki beberapa record sebelum "
                "JOIN/agregasi.",
            }
        )


if not periode.empty:
    p2024 = periode[
        (periode["Dataset"] == "Permukiman Kapanewon") & (periode["Tahun"] == 2024)
    ]

    if not p2024.empty:
        missing_2024 = int(p2024.iloc[0]["Jumlah Missing"])

        if missing_2024 > 0:
            temuan_rows.append(
                {
                    "Aspek": "Permukiman Kapanewon 2024",
                    "Temuan": f"{missing_2024} record tidak memiliki nilai 2024.",
                    "Status": "PERLU VALIDASI",
                    "Tindak Lanjut": "Jangan mengubah missing "
                    "menjadi 0 tanpa aturan sumber.",
                }
            )


temuan_df = pd.DataFrame(temuan_rows)

display(temuan_df)

# ============================================================
# 22. FINAL QUALITY GATE
# ============================================================

checks = {
    "4 dataset XLS tersedia": int(status_xls_df["Tersedia"].sum()) == 4,
    "22 file JSON tersedia": jumlah_file == 22,
    "22 file JSON valid": jumlah_valid == 22,
    "22 JSON berhasil diprofilkan": json_ok == 22,
    "Profil XLS tersedia": not profil_xls.empty,
    "Periode berhasil diperiksa": not periode.empty,
    "Data spasial berhasil diperiksa": not spasial.empty,
    "Grain risiko diperiksa": not grain_risiko.empty,
    "Kandidat key tersedia": not kandidat_key.empty,
    "Temuan Data Understanding tersedia": not temuan_df.empty,
}

final_check = pd.DataFrame(
    [{"Pemeriksaan": key, "Lulus": value} for key, value in checks.items()]
)

FINAL_STATUS = bool(final_check["Lulus"].all())

final_check["Status Akhir"] = FINAL_STATUS

display(final_check)

print("=" * 70)

if FINAL_STATUS:
    print("DATA UNDERSTANDING FINAL")

    print("Semua quality gate lulus.")

    print("Tahap berikutnya: Data Validation & Standardisasi.")

else:
    print("DATA UNDERSTANDING BELUM FINAL")

    print("Selesaikan pemeriksaan yang bernilai FALSE terlebih dahulu.")

print("=" * 70)

# ============================================================
# 23. EXPORT EXCEL FINAL
# ============================================================

output_file = ANALYSIS_DIR / "Data_Understanding_Bantul_Flood_Intelligence_FINAL.xlsx"

sheets = {
    "01_Data Collection": hasil_pengambilan_df,
    "02_Check Collection": collection_check_df,
    "03_Status XLS": status_xls_df,
    "04_Ukuran XLS": ukuran_xls,
    "05_Profil XLS": profil_xls,
    "06_Statistik XLS": statistik_xls,
    "07_Duplikasi": duplikasi_xls,
    "08_Periode": periode,
    "09_Spasial": spasial,
    "10_Grain Risiko": grain_risiko,
    "11_Profil 22 JSON": profil_json,
    "12_Field JSON": field_json,
    "13_Field Kandidat": field_kandidat,
    "14_Kualitas Curah Hujan": kualitas_hujan,
    "15_Kandidat Key": kandidat_key,
    "16_Checksum Raw": checksum_raw,
    "17_Temuan": temuan_df,
    "18_Final Check": final_check,
}


with pd.ExcelWriter(output_file, engine="openpyxl") as writer:
    for sheet_name, df in sheets.items():
        if df is None or df.empty:
            df = pd.DataFrame([{"Status": "Tidak ada hasil untuk ditampilkan"}])

        df.to_excel(writer, sheet_name=sheet_name[:31], index=False)


print("Excel berhasil dibuat:")

print(output_file)

#
# # Kriteria Final
#
# Data Understanding **belum boleh dinyatakan final** apabila 22 JSON belum berhasil diambil dan dipahami.
#
# Jika `18_Final Check` seluruhnya `TRUE`, maka proyek dapat dilanjutkan ke:
#
# > **Data Validation & Standardisasi**
#
# Bukan langsung ke scoring atau dashboard.
#
# Tahap berikutnya akan menggunakan hasil Data Understanding ini untuk menetapkan:
# - aturan validasi;
# - standardisasi nama wilayah/stasiun;
# - standardisasi tipe data;
# - penanganan missing berdasarkan aturan sumber;
# - pemeriksaan konsistensi periode;
# - penentuan key integrasi;
# - dokumentasi data yang tidak dapat digabungkan.
#
# **Raw data tetap dipertahankan dan tidak diubah.**
#
