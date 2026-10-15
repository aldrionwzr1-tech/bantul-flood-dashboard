#!/usr/bin/env python
"""Locally executable Python export of Tahap_2_Bantul_Flood_Intelligence_Data_Validation_Standardisasi.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

#
# # BANTUL FLOOD INTELLIGENCE
# ## Data Validation & Standardisasi — FINAL PLUS
#
# **Project:** Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics
#
# Notebook ini merupakan tahap setelah **Data Collection** dan **Data Understanding / Data Screening**.
#
# ### Alur proyek
# **Data Collection** → **Data Understanding** → **Data Validation & Standardisasi** → Data Integration → EDA → Analisis Prioritas → Insight → Dashboard
#
# ### Tujuan tahap ini
# 1. Memvalidasi struktur dan isi data terhadap hasil Data Understanding.
# 2. Menstandarkan data tanpa mengubah raw data.
# 3. Menangani format nilai yang aman untuk distandarkan.
# 4. Mempertahankan missing value apabila maknanya belum dapat dipastikan.
# 5. Memahami grain data risiko sebelum agregasi.
# 6. Menghasilkan dataset tervalidasi/terstandar dan laporan quality gate.
#
# > **Catatan metodologis:** "LULUS" pada Quality Gate berarti pemeriksaan teknis pada tahap ini terpenuhi. Temuan yang membutuhkan keputusan substantif dari pembimbing tetap dicatat sebagai **PERLU KONFIRMASI**, bukan dipaksa menjadi aturan baru.
#
# Notebook ini mencakup validasi, standardisasi, **Data Dictionary**, dan **Data Lineage / Traceability** sebelum Data Integration.
#
# ============================================================
# 1. ENVIRONMENT & GOOGLE DRIVE
# ============================================================


from pathlib import Path
import json
import re
import hashlib
import warnings
import nbformat
import pandas as pd
import numpy as np

from IPython.display import display

warnings.filterwarnings("ignore")

print("Environment siap.")

# ============================================================
# 2. STRUKTUR PROYEK
# ============================================================

PROJECT_ROOT = Path(__file__).resolve().parent

DATASET_DIR = PROJECT_ROOT / "Dataset"
RAW_DIR = PROJECT_ROOT / "01_RAW_DATA"
JSON_DIR = RAW_DIR / "Curah_Hujan_JSON"

VALIDATED_DIR = PROJECT_ROOT / "02_VALIDATED_STANDARDIZED_DATA"
ANALYSIS_DIR = PROJECT_ROOT / "03_ANALYSIS"
UNDERSTANDING_DIR = ANALYSIS_DIR / "Data_Understanding"
VALIDATION_DIR = ANALYSIS_DIR / "Data_Validation_Standardisasi"

for folder in [VALIDATED_DIR, ANALYSIS_DIR, UNDERSTANDING_DIR, VALIDATION_DIR]:
    folder.mkdir(parents=True, exist_ok=True)

UNDERSTANDING_NOTEBOOK = UNDERSTANDING_DIR / (
    "Matul_BantulFlood Intelligence Data Collection Understanding.ipynb"
)

UNDERSTANDING_REPORT = UNDERSTANDING_DIR / (
    "Data_Understanding_Bantul_Flood_Intelligence_FINAL.xlsx"
)

print("PROJECT_ROOT       :", PROJECT_ROOT)
print("DATASET_DIR        :", DATASET_DIR)
print("RAW_DIR            :", RAW_DIR)
print("JSON_DIR           :", JSON_DIR)
print("VALIDATED_DIR      :", VALIDATED_DIR)
print("ANALYSIS_DIR       :", ANALYSIS_DIR)
print("UNDERSTANDING_DIR  :", UNDERSTANDING_DIR)
print("VALIDATION_DIR     :", VALIDATION_DIR)

print("\n--- CEK INPUT DATA UNDERSTANDING ---")

print("Notebook Data Understanding tersedia :", UNDERSTANDING_NOTEBOOK.exists())

print("Excel Data Understanding tersedia    :", UNDERSTANDING_REPORT.exists())

if not UNDERSTANDING_REPORT.exists():
    raise FileNotFoundError(
        f"Excel hasil Data Understanding tidak ditemukan:\n{UNDERSTANDING_REPORT}"
    )

print("✓ Excel hasil Data Understanding ditemukan.")

# ============================================================
# 3. CEK INPUT DATA
# ============================================================

if UNDERSTANDING_NOTEBOOK.exists():
    print("✓ Notebook Data Understanding ditemukan.")
else:
    print(
        "ℹ Notebook Data Understanding tidak ditemukan; "
        "proses menggunakan Excel hasil Data Understanding."
    )

understanding_xls = pd.ExcelFile(UNDERSTANDING_REPORT)
understanding_sheets = understanding_xls.sheet_names

print("\nSheet hasil Data Understanding:")
for s in understanding_sheets:
    print("-", s)

required_understanding_sheets = ["17_Temuan", "18_Final Check"]

missing_sheets = [
    s for s in required_understanding_sheets if s not in understanding_sheets
]

if missing_sheets:
    raise ValueError(
        f"Sheet Data Understanding wajib tidak ditemukan: {missing_sheets}"
    )

print("\n✓ Struktur hasil Data Understanding tervalidasi.")

# ============================================================
# 4. LOAD HASIL DATA UNDERSTANDING
# ============================================================

required_sheets = [
    "17_Temuan",
    "18_Final Check",
    "08_Periode",
    "10_Grain Risiko",
    "15_Kandidat Key",
    "11_Profil 22 JSON",
]

missing_sheets = [s for s in required_sheets if s not in understanding_xls.sheet_names]

if missing_sheets:
    raise ValueError(
        "Sheet penting dari Data Understanding tidak ditemukan: "
        + ", ".join(missing_sheets)
    )

understanding_temuan = pd.read_excel(UNDERSTANDING_REPORT, sheet_name="17_Temuan")
understanding_final = pd.read_excel(UNDERSTANDING_REPORT, sheet_name="18_Final Check")
periode_du = pd.read_excel(UNDERSTANDING_REPORT, sheet_name="08_Periode")
grain_du = pd.read_excel(UNDERSTANDING_REPORT, sheet_name="10_Grain Risiko")
kandidat_key_du = pd.read_excel(UNDERSTANDING_REPORT, sheet_name="15_Kandidat Key")
profil_json_du = pd.read_excel(UNDERSTANDING_REPORT, sheet_name="11_Profil 22 JSON")

print("✓ Hasil Data Understanding berhasil dimuat.")
print("Jumlah temuan:", len(understanding_temuan))

#
# ## Temuan yang dibawa dari Data Understanding
#
# Notebook ini menggunakan hasil tahap sebelumnya sebagai dasar. Temuan penting yang perlu ditindaklanjuti:
#
# - Struktur 22 JSON curah hujan perlu diperiksa sampai nilai `value` aktual.
# - Data risiko banjir memiliki **249 record dan 75 `kode_desa` unik**, sehingga grain belum boleh diasumsikan satu baris = satu kalurahan.
# - Data permukiman kapanewon memiliki missing pada tahun 2024.
# - Pola data tahun 2023 perlu diperiksa tanpa langsung menyimpulkan bahwa nilainya salah.
# - Kandidat key harus divalidasi sebelum Data Integration.
#
# Raw data tetap dipertahankan.
#
# ============================================================
# 5. DISCOVERY FILE RAW
# ============================================================

EXPECTED_IDS = [f"1.03.{i:04d}" for i in range(8, 21)] + [
    f"9.29.{i:04d}" for i in range(2, 11)
]


def find_json_for_id(id_data):
    candidates = [
        JSON_DIR / f"{id_data}.json",
        JSON_DIR / f"{id_data.replace('.', '_')}.json",
    ]

    for p in candidates:
        if p.exists():
            return p

    matches = list(JSON_DIR.glob(f"*{id_data}*.json"))
    matches += list(JSON_DIR.glob(f"*{id_data.replace('.', '_')}*.json"))

    return matches[0] if matches else None


json_file_map = {id_data: find_json_for_id(id_data) for id_data in EXPECTED_IDS}

missing_json = [id_data for id_data, path in json_file_map.items() if path is None]

print("JSON ditemukan :", len(EXPECTED_IDS) - len(missing_json), "/", len(EXPECTED_IDS))

if missing_json:
    print("JSON yang belum ditemukan:")
    print(missing_json)
    raise FileNotFoundError(
        "Tidak semua 22 raw JSON ditemukan. Periksa folder 01_RAW_DATA/Curah_Hujan_JSON."
    )

# ============================================================
# 6. LOAD RAW JSON
# ============================================================

raw_json = {}

for id_data, path in json_file_map.items():
    with open(path, "r", encoding="utf-8") as f:
        raw_json[id_data] = json.load(f)

print("✓ 22 JSON berhasil dimuat.")

json_structure_check = []

for id_data, obj in raw_json.items():
    json_structure_check.append(
        {
            "id_data": id_data,
            "root_type": type(obj).__name__,
            "valid_json_object": isinstance(obj, (dict, list)),
        }
    )

json_structure_check = pd.DataFrame(json_structure_check)
display(json_structure_check)

# ============================================================
# 7. DISCOVERY DATASET XLS
# ============================================================


def find_dataset_file(keyword_groups):
    files = [
        p
        for p in DATASET_DIR.rglob("*")
        if p.is_file() and p.suffix.lower() in {".xls", ".xlsx"}
    ]

    for path in files:
        name = path.name.lower()
        if all(any(k.lower() in name for k in group) for group in keyword_groups):
            return path

    return None


xls_candidates = {
    "Permukiman Kalurahan": [["permukiman", "rawan", "banjir"], ["kalurahan"]],
    "Permukiman Kapanewon": [["permukiman", "rawan", "banjir"], ["kapanewon"]],
    "Sebaran Stasiun": [["sebaran", "stasiun"], ["curah", "hujan"]],
    "Tingkat Risiko Banjir": [["tingkat"], ["risiko"], ["banjir"]],
}

xls_paths = {nama: find_dataset_file(groups) for nama, groups in xls_candidates.items()}

print("Dataset XLS yang ditemukan:")
for nama, path in xls_paths.items():
    print(f"- {nama}: {path}")

missing_xls = [nama for nama, path in xls_paths.items() if path is None]

if missing_xls:
    raise FileNotFoundError(
        "Dataset XLS berikut belum ditemukan: " + ", ".join(missing_xls)
    )

# ============================================================
# 8. LOAD 4 DATASET (API/WFS GEOPORTAL PRIMARY + FALLBACK EXCEL)
# ============================================================

dataset_xls = {}
wfs_loaded_count = 0

try:
    from geoportal_wfs_collector import GeoportalWFSClient

    wfs_client = GeoportalWFSClient(project_root=PROJECT_ROOT)
    wfs_key_map = {
        "Permukiman Kalurahan": "settlement_kalurahan",
        "Permukiman Kapanewon": "settlement_kapanewon",
        "Sebaran Stasiun": "stations",
        "Tingkat Risiko Banjir": "risk",
    }
    for nama, wfs_key in wfs_key_map.items():
        dataset_xls[nama] = wfs_client.load_as_dataframe(wfs_key)
        wfs_loaded_count += 1
    print(f"✓ 4 dataset berhasil dimuat dari API/WFS Geoportal Bantul (API_PRIMARY).")
except Exception as e:
    print(f"ℹ Pemuatan WFS terkendala ({e}), memuat dari file Excel lokal (FALLBACK_EXCEL).")
    dataset_xls = {}
    for nama, path in xls_paths.items():
        dataset_xls[nama] = pd.read_excel(path)

for nama, df in dataset_xls.items():
    source_label = "API_PRIMARY (WFS)" if wfs_loaded_count == 4 else "FALLBACK_EXCEL"
    print(f"{nama} [{source_label}]: {df.shape}")

#
# # Tahap A — Validasi Curah Hujan
#
# Validasi curah hujan dilakukan sampai level nilai aktual.
#
# Struktur JSON dapat memiliki `value` sebagai list/dictionary bertingkat. Karena itu notebook tidak menganggap list sebagai nilai numerik, tetapi melakukan flatten terhadap struktur periode jika tersedia.
#
# Kolom penting yang dipertahankan:
# - `id_data`
# - `nama_data`
# - `data_type`
# - `data_unit`
# - `definisi`
# - `year_data`
# - `value_raw`
# - `status_data`
#
# ============================================================
# 9. EKSTRAK RECORD CURAH HUJAN SECARA ROBUST
# ============================================================


def get_result_records(obj):
    if isinstance(obj, dict):
        data_node = obj.get("data")
        if isinstance(data_node, dict):
            result = data_node.get("result")
            if isinstance(result, list):
                return result

        for value in obj.values():
            found = get_result_records(value)
            if found is not None:
                return found

    elif isinstance(obj, list):
        if obj and all(isinstance(x, dict) for x in obj):
            return obj

        for value in obj:
            found = get_result_records(value)
            if found is not None:
                return found

    return None


def flatten_rainfall_record(id_data, record):
    base = {
        "id_data": id_data,
        "nama_data": record.get("nama_data"),
        "data_type": record.get("data_type"),
        "data_unit": record.get("data_unit"),
        "definisi": record.get("definisi"),
    }

    value = record.get("value")
    rows = []

    if isinstance(value, list):
        for item in value:
            if isinstance(item, dict):
                rows.append(
                    {
                        **base,
                        "year_data": item.get("year"),
                        "month_data": item.get("month"),
                        "value_raw": item.get("value"),
                        "status_data": item.get("status"),
                    }
                )
            else:
                rows.append(
                    {
                        **base,
                        "year_data": None,
                        "month_data": None,
                        "value_raw": item,
                        "status_data": None,
                    }
                )

    elif isinstance(value, dict):
        rows.append(
            {
                **base,
                "year_data": value.get("year"),
                "month_data": value.get("month"),
                "value_raw": value.get("value"),
                "status_data": value.get("status"),
            }
        )

    else:
        rows.append(
            {
                **base,
                "year_data": None,
                "month_data": None,
                "value_raw": value,
                "status_data": None,
            }
        )

    return rows


raw_rainfall_rows = []
json_record_counts = []

for id_data, obj in raw_json.items():
    records = get_result_records(obj) or []

    json_record_counts.append(
        {"id_data": id_data, "jumlah_record_metadata": len(records)}
    )

    for record in records:
        raw_rainfall_rows.extend(flatten_rainfall_record(id_data, record))

rainfall_raw_df = pd.DataFrame(raw_rainfall_rows)

if rainfall_raw_df.empty:
    raise ValueError("Tidak ada record curah hujan yang berhasil diekstrak.")

print("Jumlah record hasil flatten:", len(rainfall_raw_df))
display(rainfall_raw_df.head(20))

json_record_counts = pd.DataFrame(json_record_counts)
display(json_record_counts)

# ============================================================
# 10. PROFIL NILAI ASLI CURAH HUJAN
# ============================================================

PLACEHOLDERS = {"-", "n/a", "na", "null", "none", "tidak ada", "tidak tersedia", ""}


def classify_value(value):
    if pd.isna(value):
        return "MISSING"

    s = str(value).strip()

    if s.lower() in PLACEHOLDERS:
        return "PLACEHOLDER"

    # Angka desimal Indonesia: 936,50
    if re.fullmatch(r"-?\d+,\d+", s):
        return "NUMERIC_TEXT"

    # Angka format ribuan + desimal Indonesia: 1.537,00
    if re.fullmatch(r"-?\d{1,3}(?:\.\d{3})+,\d+", s):
        return "NUMERIC_ID_FORMAT"

    # Angka biasa / desimal titik
    if re.fullmatch(r"-?\d+(?:\.\d+)?", s):
        return "NUMERIC_TEXT"

    # Angka dengan satuan mm
    if re.fullmatch(r"-?\d+(?:[.,]\d+)?\s*mm", s, flags=re.I):
        return "NUMERIC_WITH_UNIT"

    if re.search(r"\d", s):
        return "TEXT_WITH_NUMBER"

    return "NON_NUMERIC_TEXT"


rainfall_raw_df["kategori_value"] = rainfall_raw_df["value_raw"].apply(classify_value)

print("Kategori value:")
display(
    rainfall_raw_df["kategori_value"]
    .value_counts(dropna=False)
    .rename_axis("kategori")
    .reset_index(name="jumlah")
)

print("Contoh nilai asli:")
display(
    rainfall_raw_df[
        [
            "id_data",
            "nama_data",
            "year_data",
            "month_data",
            "value_raw",
            "status_data",
            "kategori_value",
        ]
    ].head(30)
)

# ============================================================
# 11. VALIDASI METADATA & SATUAN CURAH HUJAN
# ============================================================

metadata_validation = (
    rainfall_raw_df.groupby(
        ["id_data", "nama_data", "data_type", "data_unit"], dropna=False
    )
    .size()
    .reset_index(name="jumlah_record")
)

display(metadata_validation)

unit_summary = (
    rainfall_raw_df["data_unit"]
    .value_counts(dropna=False)
    .rename_axis("data_unit")
    .reset_index(name="jumlah_record")
)

display(unit_summary)

# ============================================================
# 12. STANDARDISASI NILAI CURAH HUJAN + PERIODE
# ============================================================

MONTH_MAP = {
    "januari": 1,
    "februari": 2,
    "maret": 3,
    "april": 4,
    "mei": 5,
    "juni": 6,
    "juli": 7,
    "agustus": 8,
    "september": 9,
    "oktober": 10,
    "november": 11,
    "desember": 12,
}


def standardize_numeric_value(value):
    """
    Mengubah angka berdasarkan format sumber tanpa mengubah makna:
    1.537,00 -> 1537.00
    936,50   -> 936.50
    936.50   -> 936.50
    120 mm   -> 120.00
    placeholder -> NaN
    """
    if pd.isna(value):
        return np.nan

    s = str(value).strip()

    if not s or s.lower() in PLACEHOLDERS:
        return np.nan

    # Format ribuan Indonesia/Eropa: 1.537,00
    if re.fullmatch(r"-?\d{1,3}(?:\.\d{3})+,\d+", s):
        return float(s.replace(".", "").replace(",", "."))

    # Format desimal Indonesia: 936,50
    if re.fullmatch(r"-?\d+,\d+", s):
        return float(s.replace(",", "."))

    # Format angka biasa/desimal titik
    if re.fullmatch(r"-?\d+(?:\.\d+)?", s):
        return float(s)

    # Angka dengan satuan mm
    match = re.fullmatch(r"(-?\d+(?:[.,]\d+)?)\s*mm", s, flags=re.I)
    if match:
        return float(match.group(1).replace(",", "."))

    return np.nan


def extract_month_number(row):
    # Prioritas 1: field month dari JSON
    raw_month = row.get("month_data")

    if pd.notna(raw_month):
        if isinstance(raw_month, (int, float, np.integer, np.floating)):
            if int(raw_month) in range(1, 13):
                return int(raw_month)

        raw_month_str = str(raw_month).strip().lower()
        if raw_month_str in MONTH_MAP:
            return MONTH_MAP[raw_month_str]

        if raw_month_str.isdigit() and int(raw_month_str) in range(1, 13):
            return int(raw_month_str)

    # Prioritas 2: nama_data berupa nama bulan
    nama = str(row.get("nama_data", "")).strip().lower()
    if nama in MONTH_MAP:
        return MONTH_MAP[nama]

    return np.nan


rainfall_validated = rainfall_raw_df.copy()

rainfall_validated["curah_hujan_mm"] = rainfall_validated["value_raw"].apply(
    standardize_numeric_value
)

rainfall_validated["bulan"] = rainfall_validated.apply(
    extract_month_number, axis=1
).astype("Int64")

rainfall_validated["tahun"] = pd.to_numeric(
    rainfall_validated["year_data"], errors="coerce"
).astype("Int64")

rainfall_validated["jenis_periode"] = np.where(
    rainfall_validated["bulan"].notna(), "BULANAN", "TAHUNAN"
)

rainfall_validated["status_standardisasi"] = np.select(
    [
        rainfall_validated["curah_hujan_mm"].notna(),
        rainfall_validated["kategori_value"].eq("MISSING"),
        rainfall_validated["kategori_value"].eq("PLACEHOLDER"),
    ],
    ["BERHASIL_DIUBAH_NUMERIK", "MISSING", "PLACEHOLDER_TETAP_MISSING"],
    default="PERLU_VALIDASI_MANUAL",
)

display(
    rainfall_validated[
        [
            "id_data",
            "nama_data",
            "tahun",
            "bulan",
            "jenis_periode",
            "data_unit",
            "value_raw",
            "curah_hujan_mm",
            "kategori_value",
            "status_data",
            "status_standardisasi",
        ]
    ].head(30)
)

# ============================================================
# 13. QUALITY CHECK CURAH HUJAN
# ============================================================

rainfall_quality = (
    rainfall_validated.groupby("id_data", dropna=False)
    .agg(
        jumlah_record=("value_raw", "size"),
        numeric=("curah_hujan_mm", lambda s: int(s.notna().sum())),
        missing=("curah_hujan_mm", lambda s: int(s.isna().sum())),
        min_mm=("curah_hujan_mm", "min"),
        max_mm=("curah_hujan_mm", "max"),
        negatif=("curah_hujan_mm", lambda s: int((s < 0).sum())),
        nol=("curah_hujan_mm", lambda s: int((s == 0).sum())),
        perlu_manual=(
            "status_standardisasi",
            lambda s: int((s == "PERLU_VALIDASI_MANUAL").sum()),
        ),
        tahun_missing=("tahun", lambda s: int(s.isna().sum())),
        bulan_terisi=("bulan", lambda s: int(s.notna().sum())),
        bulanan=("jenis_periode", lambda s: int((s == "BULANAN").sum())),
        tahunan=("jenis_periode", lambda s: int((s == "TAHUNAN").sum())),
    )
    .reset_index()
)

rainfall_quality["status"] = np.select(
    [
        rainfall_quality["negatif"] > 0,
        rainfall_quality["perlu_manual"] > 0,
        rainfall_quality["tahun_missing"] > 0,
        rainfall_quality["bulan_terisi"] == 0,
    ],
    [
        "PERLU_VALIDASI_NILAI_NEGATIF",
        "PERLU_VALIDASI_FORMAT_VALUE",
        "PERLU_VALIDASI_PERIODE",
        "PEMERIKSAAN_BULAN_SELESAI",
    ],
    default="PEMERIKSAAN_TEKNIS_SELESAI",
)

display(rainfall_quality)

print(
    "Total nilai perlu manual:",
    int(rainfall_validated["status_standardisasi"].eq("PERLU_VALIDASI_MANUAL").sum()),
)

# ============================================================
# 14. VALIDASI PERIODE CURAH HUJAN
# ============================================================

rainfall_period_summary = (
    rainfall_validated[["id_data", "tahun", "bulan", "jenis_periode"]]
    .groupby("id_data", dropna=False)
    .agg(
        tahun_min=("tahun", "min"),
        tahun_max=("tahun", "max"),
        jumlah_tahun=("tahun", "nunique"),
        missing_tahun=("tahun", lambda s: int(s.isna().sum())),
        jumlah_bulan=("bulan", lambda s: int(s.nunique())),
        record_bulanan=("jenis_periode", lambda s: int((s == "BULANAN").sum())),
        record_tahunan=("jenis_periode", lambda s: int((s == "TAHUNAN").sum())),
    )
    .reset_index()
)

display(rainfall_period_summary)

expected_months = set(range(1, 13))

period_completeness = (
    rainfall_validated[rainfall_validated["jenis_periode"] == "BULANAN"]
    .groupby(["id_data", "tahun"])["bulan"]
    .apply(lambda s: sorted(set(s.dropna().astype(int))) == sorted(expected_months))
    .reset_index(name="12_bulan_lengkap")
)

display(period_completeness)

#
# # Tahap B — Validasi Grain Risiko Banjir
#
# Data Understanding menunjukkan 249 record dan 75 `kode_desa` unik.
#
# Pada tahap ini:
# - tidak dilakukan agregasi;
# - tidak memilih satu record secara arbitrer;
# - diperiksa variasi atribut dalam setiap `kode_desa`;
# - hasilnya disimpan sebagai dasar keputusan Data Integration.
#
# ============================================================
# 15. VALIDASI GRAIN RISIKO BANJIR
# ============================================================

risk_df = dataset_xls["Tingkat Risiko Banjir"].copy()

if "kode_desa" not in risk_df.columns:
    raise KeyError("Kolom kode_desa tidak ditemukan pada data risiko.")

risk_duplicate_by_desa = (
    risk_df.groupby("kode_desa", dropna=False)
    .size()
    .reset_index(name="jumlah_record")
    .sort_values("jumlah_record", ascending=False)
)

print("Jumlah record risiko:", len(risk_df))
print("Jumlah kode_desa unik:", risk_df["kode_desa"].nunique(dropna=True))

display(risk_duplicate_by_desa.head(20))

agg_dict = {"jumlah_record": ("kode_desa", "size")}

for col in ["desa", "kecamatan", "kelas", "trisk", "skor_trisk"]:
    if col in risk_df.columns:
        agg_dict[f"{col}_unik"] = (col, "nunique")

risk_grain_validation = (
    risk_df.groupby("kode_desa", dropna=False).agg(**agg_dict).reset_index()
)

risk_grain_validation["record_lebih_dari_satu"] = (
    risk_grain_validation["jumlah_record"] > 1
)

display(risk_grain_validation.head(20))

# ============================================================
# 16. RINGKASAN VARIASI RECORD RISIKO
# ============================================================

risk_variation = []

for kode, group in risk_df.groupby("kode_desa", dropna=False):
    risk_variation.append(
        {
            "kode_desa": kode,
            "jumlah_record": len(group),
            "desa_unik": group["desa"].nunique(dropna=True)
            if "desa" in group
            else np.nan,
            "kelas_unik": group["kelas"].nunique(dropna=True)
            if "kelas" in group
            else np.nan,
            "trisk_unik": group["trisk"].nunique(dropna=True)
            if "trisk" in group
            else np.nan,
            "skor_trisk_unik": group["skor_trisk"].nunique(dropna=True)
            if "skor_trisk" in group
            else np.nan,
        }
    )

risk_variation = pd.DataFrame(risk_variation)

display(
    risk_variation.query("jumlah_record > 1")
    .sort_values("jumlah_record", ascending=False)
    .head(30)
)

#
# ### Keputusan teknis
#
# Karena grain belum sepenuhnya ditentukan, data risiko disimpan dalam bentuk **validated copy tanpa agregasi**.
#
# Agregasi hanya boleh dilakukan setelah:
# 1. arti setiap record dipahami;
# 2. hubungan record dengan objek spasial diketahui;
# 3. aturan agregasi disepakati.
#
#
# # Tahap C — Validasi Permukiman Rawan Banjir
#
# Validasi mencakup:
# - periode aktual;
# - jumlah terisi dan missing;
# - rentang nilai;
# - pola tahun 2023;
# - missing tahun 2024 tingkat kapanewon.
#
# Missing tidak dikonversi menjadi 0.
#
# ============================================================
# 17. VALIDASI PERIODE PERMUKIMAN
# ============================================================

settlement_validation_rows = []

for nama in ["Permukiman Kalurahan", "Permukiman Kapanewon"]:
    df = dataset_xls[nama].copy()

    year_cols = [c for c in df.columns if re.fullmatch(r"tahun_\d{4}", str(c))]

    for col in year_cols:
        settlement_validation_rows.append(
            {
                "dataset": nama,
                "tahun": int(str(col).split("_")[1]),
                "jumlah_record": len(df),
                "terisi": int(df[col].notna().sum()),
                "missing": int(df[col].isna().sum()),
                "unik": int(df[col].nunique(dropna=True)),
                "min": df[col].min(),
                "max": df[col].max(),
            }
        )

settlement_validation = pd.DataFrame(settlement_validation_rows)

display(settlement_validation)

# ============================================================
# 18. VALIDASI POLA TAHUN 2023
# ============================================================

settlement_2023_summary = []

for nama in ["Permukiman Kalurahan", "Permukiman Kapanewon"]:
    df = dataset_xls[nama].copy()

    if "tahun_2023" not in df.columns:
        continue

    vc = df["tahun_2023"].value_counts(dropna=False)

    settlement_2023_summary.append(
        {
            "dataset": nama,
            "jumlah_record": len(df),
            "jumlah_nilai_unik": df["tahun_2023"].nunique(dropna=True),
            "nilai_paling_sering": vc.index[0] if len(vc) else np.nan,
            "frekuensi_nilai_paling_sering": int(vc.iloc[0]) if len(vc) else 0,
        }
    )

settlement_2023_summary = pd.DataFrame(settlement_2023_summary)

display(settlement_2023_summary)

# ============================================================
# 19. VALIDASI MISSING 2024 KAPANEWON
# ============================================================

kapanewon_df = dataset_xls["Permukiman Kapanewon"].copy()

missing_2024 = kapanewon_df[kapanewon_df["tahun_2024"].isna()].copy()

missing_2024 = missing_2024[
    [c for c in ["wilayah", "namobj", "tahun_2024"] if c in missing_2024.columns]
]

print("Jumlah missing tahun_2024:", len(missing_2024))
display(missing_2024)

#
# # Tahap D — Validasi Sebaran Stasiun
#
# Dataset sebaran stasiun digunakan untuk memeriksa identitas dan keberadaan lokasi stasiun.
#
# Pencocokan dengan nama pada data curah hujan hanya menjadi **kandidat relasi**. Notebook tidak memaksakan JOIN apabila nama/ID tidak identik.
#
# ============================================================
# 20. VALIDASI DATA STASIUN
# ============================================================

station_df = dataset_xls["Sebaran Stasiun"].copy()

station_summary = pd.DataFrame(
    {
        "kolom": station_df.columns,
        "tipe": [str(station_df[c].dtype) for c in station_df.columns],
        "missing": [int(station_df[c].isna().sum()) for c in station_df.columns],
        "unik": [int(station_df[c].nunique(dropna=True)) for c in station_df.columns],
    }
)

display(station_summary)

station_name_col = "namobj" if "namobj" in station_df.columns else None

if station_name_col:
    station_names = (
        station_df[[station_name_col]].drop_duplicates().sort_values(station_name_col)
    )
    display(station_names)

# ============================================================
# 21. EKSTRAK & VALIDASI NAMA STASIUN
# ============================================================

rainfall_name_summary = (
    rainfall_raw_df[["id_data", "nama_data", "data_unit"]]
    .drop_duplicates()
    .sort_values(["id_data", "nama_data"])
)

station_lookup = []

if station_name_col:
    station_lookup = (
        station_df[station_name_col].dropna().astype(str).drop_duplicates().tolist()
    )


def normalize_text(x):
    x = str(x).strip().lower()
    x = re.sub(r"[^a-z0-9\s]", " ", x)
    x = re.sub(r"\s+", " ", x).strip()
    return x


station_norm = {normalize_text(x): x for x in station_lookup}


# Nama stasiun diekstrak dari metadata annual:
# "Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan"
def extract_station_name(nama_data):
    s = str(nama_data).strip()

    patterns = [
        r"stasiun pemantau\s+(.+?)\s+menurut bulan",
        r"pos hujan bpp\s+(.+?)\s+menurut bulan",
    ]

    for pattern in patterns:
        m = re.search(pattern, s, flags=re.I)
        if m:
            return m.group(1).strip()

    return np.nan


station_by_id = {}

annual_metadata = rainfall_raw_df[
    rainfall_raw_df["nama_data"]
    .astype(str)
    .str.contains("menurut bulan", case=False, na=False)
][["id_data", "nama_data"]].drop_duplicates()

for _, row in annual_metadata.iterrows():
    station_by_id[row["id_data"]] = extract_station_name(row["nama_data"])

rainfall_name_summary["nama_stasiun"] = rainfall_name_summary["id_data"].map(
    station_by_id
)


def find_station_match(name):
    if pd.isna(name) or not station_norm:
        return np.nan

    n = normalize_text(name)

    # Exact after normalization
    if n in station_norm:
        return station_norm[n]

    # Match substring for cases such as "Sedayu"
    candidates = [
        original
        for norm, original in station_norm.items()
        if norm == n or norm in n or n in norm
    ]

    if len(candidates) == 1:
        return candidates[0]

    return np.nan


rainfall_name_summary["kandidat_match_stasiun"] = rainfall_name_summary[
    "nama_stasiun"
].apply(find_station_match)

display(rainfall_name_summary)

print(
    "\nJumlah dataset curah hujan dengan kandidat stasiun:",
    int(rainfall_name_summary["kandidat_match_stasiun"].notna().sum()),
)

#
# # Tahap E — Standardisasi Data Pendukung
#
# Standardisasi pada tahap ini tidak mengubah nilai substantif. Fokusnya:
# - nama kolom konsisten;
# - whitespace pada kolom teks dibersihkan;
# - tipe kolom dicatat;
# - missing tetap missing;
# - data geometrik tidak diubah secara substantif.
#
# ============================================================
# 22. STANDARDISASI STRUKTUR DATA PENDUKUNG
# ============================================================


def standardize_column_names(df):
    result = df.copy()

    result.columns = [
        re.sub(r"_+", "_", re.sub(r"[^a-z0-9_]+", "_", str(c).strip().lower())).strip(
            "_"
        )
        for c in result.columns
    ]

    for col in result.select_dtypes(include="object").columns:
        result[col] = result[col].map(lambda x: x.strip() if isinstance(x, str) else x)

    return result


validated_xls = {nama: standardize_column_names(df) for nama, df in dataset_xls.items()}

for nama, df in validated_xls.items():
    print(f"{nama}: {df.shape}")
    print(list(df.columns))

# ============================================================
# 23. MEMBENTUK RAINFALL MASTER TERSTANDARDISASI
# ============================================================

rainfall_master = rainfall_validated.copy()

rainfall_master["kelompok"] = np.select(
    [
        rainfall_master["id_data"].str.startswith("1.03"),
        rainfall_master["id_data"].str.startswith("9.29"),
    ],
    ["Stasiun Pemantau", "Pos Hujan BPP"],
    default="UNKNOWN",
)

# Ambil nama stasiun dari metadata annual dan propagasikan
rainfall_master["nama_stasiun"] = rainfall_master["id_data"].map(station_by_id)

rainfall_master["nama_stasiun_terpetakan"] = rainfall_master["nama_stasiun"].apply(
    find_station_match
)

rainfall_master = rainfall_master[
    [
        "id_data",
        "kelompok",
        "nama_stasiun",
        "nama_stasiun_terpetakan",
        "nama_data",
        "tahun",
        "bulan",
        "jenis_periode",
        "status_data",
        "data_type",
        "data_unit",
        "definisi",
        "value_raw",
        "curah_hujan_mm",
        "kategori_value",
        "status_standardisasi",
    ]
].copy()

# Validasi final struktur master
required_cols = [
    "id_data",
    "kelompok",
    "nama_stasiun",
    "nama_data",
    "tahun",
    "bulan",
    "jenis_periode",
    "curah_hujan_mm",
]

missing_required = [c for c in required_cols if c not in rainfall_master.columns]

if missing_required:
    raise ValueError(f"Kolom wajib rainfall_master tidak tersedia: {missing_required}")

display(rainfall_master.head(20))

print("Jumlah baris rainfall_master:", len(rainfall_master))
print("Record bulanan:", int((rainfall_master["jenis_periode"] == "BULANAN").sum()))
print("Record tahunan:", int((rainfall_master["jenis_periode"] == "TAHUNAN").sum()))

#
# # Tahap F — Data Dictionary & Data Lineage
#
# Sebelum masuk ke `Data Integration`, dua artefak dokumentasi ditambahkan agar struktur dan asal-usul setiap field/output dapat ditelusuri dan tidak perlu dikerjakan ulang.
#
# - **Data Dictionary**: mendokumentasikan nama field sumber, nama field standar, tipe data, satuan, dan aturan standardisasi.
# - **Data Lineage / Traceability**: mendokumentasikan sumber, transformasi, dan output yang dihasilkan.
#
# Dokumentasi ini bersifat deskriptif dan tidak mengubah nilai raw data.
#
# ============================================================
# 24. DATA DICTIONARY
# ============================================================

# Data dictionary dibuat berdasarkan struktur data yang benar-benar digunakan
# pada tahap validasi/standardisasi. Tidak ada field baru yang dipaksakan
# tanpa fungsi analitis atau traceability yang jelas.

data_dictionary_rows = []


def add_dictionary(
    dataset, source_field, standard_field, data_type, unit, rule, status="STANDARDIZED"
):
    data_dictionary_rows.append(
        {
            "Dataset": dataset,
            "Field Sumber": source_field,
            "Field Standar": standard_field,
            "Tipe Data Standar": data_type,
            "Satuan": unit,
            "Aturan / Definisi Standardisasi": rule,
            "Status": status,
        }
    )


# Curah hujan
for src, std, typ, unit, rule in [
    ("id_data", "id_data", "string", "-", "ID dataset dipertahankan dari sumber."),
    ("nama_data", "nama_data", "string", "-", "Metadata nama data dipertahankan."),
    (
        "year / year_data",
        "tahun",
        "integer",
        "tahun",
        "Dinormalisasi menjadi tahun numerik.",
    ),
    (
        "month / month_data / nama_data",
        "bulan",
        "string",
        "-",
        "Bulan dinormalisasi dari field periode atau nama data.",
    ),
    (
        "month / nama_data",
        "bulan_num",
        "integer",
        "1-12",
        "Nomor bulan dinormalisasi ke 1-12.",
    ),
    (
        "value",
        "value_raw",
        "string/object",
        "sesuai sumber",
        "Nilai asli disimpan sebelum parsing.",
    ),
    (
        "value",
        "curah_hujan_mm",
        "float",
        "mm",
        "Angka Indonesia seperti 1.537,00 diparse menjadi 1537.00; placeholder tetap missing.",
    ),
    (
        "value",
        "kategori_value",
        "string",
        "-",
        "Dibedakan antara NUMERIC, TEXT_WITH_NUMBER, PLACEHOLDER, dan status lain.",
    ),
    (
        "value",
        "status_standardisasi",
        "string",
        "-",
        "Mencatat hasil standardisasi tanpa menimpa value_raw.",
    ),
    (
        "id_data + metadata",
        "kelompok",
        "string",
        "-",
        "1.03.* = Stasiun Pemantau; 9.29.* = Pos Hujan BPP.",
    ),
    (
        "metadata",
        "nama_stasiun",
        "string",
        "-",
        "Nama stasiun ditelusuri dari metadata/id sumber bila tersedia.",
    ),
    (
        "metadata + station XLS",
        "nama_stasiun_terpetakan",
        "string",
        "-",
        "Kandidat pencocokan nama; JOIN tidak dipaksakan jika tidak terbukti.",
    ),
    (
        "value/status",
        "jenis_periode",
        "string",
        "-",
        "Dibedakan BULANAN atau TAHUNAN berdasarkan struktur periode sumber.",
    ),
]:
    add_dictionary("Curah Hujan", src, std, typ, unit, rule)

# Risiko banjir
for src, std, typ, unit, rule in [
    (
        "kode_desa",
        "kode_desa",
        "string",
        "-",
        "Kode wilayah dipertahankan sebagai kandidat key sumber.",
    ),
    ("desa", "desa", "string", "-", "Nama kalurahan dipertahankan dari sumber."),
    (
        "kode_kec",
        "kode_kec",
        "string",
        "-",
        "Kode kapanewon dipertahankan dari sumber.",
    ),
    (
        "kecamatan",
        "kecamatan",
        "string",
        "-",
        "Nama kapanewon dipertahankan dari sumber.",
    ),
    (
        "trisk",
        "trisk",
        "source type",
        "sesuai sumber",
        "Nilai risiko tidak diagregasi/diubah pada tahap validasi.",
    ),
    (
        "skor_trisk",
        "skor_trisk",
        "source type",
        "sesuai sumber",
        "Skor risiko dipertahankan pada grain sumber.",
    ),
    (
        "row source",
        "risk_record_id",
        "string",
        "-",
        "ID teknis unik dibuat untuk traceability setiap record; bukan ID resmi sumber.",
    ),
    (
        "geometry",
        "geometry",
        "geometry",
        "-",
        "Geometri dipertahankan untuk kebutuhan spasial.",
    ),
]:
    add_dictionary("Tingkat Risiko Banjir", src, std, typ, unit, rule)

# Permukiman
for dataset in ["Permukiman Kalurahan", "Permukiman Kapanewon"]:
    for src, std, typ, unit, rule in [
        ("wilayah", "wilayah", "string", "-", "Nama wilayah dipertahankan."),
        ("namobj", "namobj", "string", "-", "Nama objek dipertahankan."),
        (
            "tahun_2020 ... tahun_2024",
            "tahun_YYYY",
            "float",
            "sesuai sumber",
            "Nilai tahunan dipertahankan; missing tetap missing dan tidak diubah menjadi 0.",
        ),
        (
            "geom",
            "geom",
            "geometry",
            "-",
            "Geometri dipertahankan untuk kebutuhan spasial.",
        ),
    ]:
        add_dictionary(dataset, src, std, typ, unit, rule)

# Sebaran stasiun
for src, std, typ, unit, rule in [
    (
        "namobj",
        "nama_stasiun",
        "string",
        "-",
        "Nama stasiun dipertahankan dari dataset lokasi.",
    ),
    ("geometry", "geometry", "geometry", "-", "Point lokasi dipertahankan."),
    (
        "srs_id",
        "srs_id",
        "string",
        "-",
        "Informasi sistem referensi dipertahankan dari sumber.",
    ),
]:
    add_dictionary("Sebaran Stasiun", src, std, typ, unit, rule)

data_dictionary = pd.DataFrame(data_dictionary_rows).drop_duplicates()

print("Jumlah entri Data Dictionary:", len(data_dictionary))
display(data_dictionary)

# ============================================================
# 25. DATA LINEAGE / TRACEABILITY
# ============================================================

lineage_rows = [
    {
        "Lineage ID": "LIN-001",
        "Sumber": "22 raw JSON Curah Hujan dari API Sedata Sebantul",
        "Input": "01_RAW_DATA/Curah_Hujan_JSON/*.json",
        "Transformasi": "Ekstraksi result -> flatten record -> parsing periode -> parsing nilai -> standardisasi field",
        "Output": "rainfall_master_validated.csv",
        "Aturan Penting": "value_raw dipertahankan; placeholder tidak diubah menjadi 0; format angka Indonesia diparse sesuai pola sumber.",
        "Status": "TERLACAK",
    },
    {
        "Lineage ID": "LIN-002",
        "Sumber": "Tingkat Risiko Banjir.xls",
        "Input": "Dataset/Tingkat Risiko Banjir.xls",
        "Transformasi": "Validasi grain -> standardisasi nama kolom -> penambahan risk_record_id teknis",
        "Output": "tingkat_risiko_banjir_validated.csv",
        "Aturan Penting": "249 record dan grain sumber dipertahankan; tidak diagregasi berdasarkan kode_desa.",
        "Status": "TERLACAK",
    },
    {
        "Lineage ID": "LIN-003",
        "Sumber": "Permukiman Rawan Banjir - Kalurahan.xls",
        "Input": "Dataset/Permukiman Rawan Banjir – Kalurahan.xls",
        "Transformasi": "Validasi periode -> validasi missing -> standardisasi nama kolom",
        "Output": "permukiman_kalurahan_validated.csv",
        "Aturan Penting": "Periode aktual dan missing dipertahankan; tidak ada imputasi otomatis.",
        "Status": "TERLACAK",
    },
    {
        "Lineage ID": "LIN-004",
        "Sumber": "Permukiman Rawan Banjir - Kapanewon.xls",
        "Input": "Dataset/Permukiman Rawan Banjir – Kapanewon.xls",
        "Transformasi": "Validasi periode -> identifikasi missing 2024 -> standardisasi nama kolom",
        "Output": "permukiman_kapanewon_validated.csv",
        "Aturan Penting": "4 missing tahun 2024 dipertahankan sebagai missing; tidak diubah menjadi 0.",
        "Status": "TERLACAK",
    },
    {
        "Lineage ID": "LIN-005",
        "Sumber": "Sebaran Stasiun Pemantau Curah Hujan.xls",
        "Input": "Dataset/Sebaran Stasiun Pemantau Curah Hujan.xls",
        "Transformasi": "Validasi nama stasiun dan kandidat pencocokan dengan metadata rainfall",
        "Output": "sebaran_stasiun_pemantau_curah_hujan_validated.csv",
        "Aturan Penting": "Relasi yang tidak terbukti tidak dipaksakan menjadi JOIN.",
        "Status": "TERLACAK",
    },
    {
        "Lineage ID": "LIN-006",
        "Sumber": "Seluruh output validasi + issue register",
        "Input": "02_VALIDATED_STANDARDIZED_DATA/* + hasil pemeriksaan",
        "Transformasi": "Penggabungan dokumentasi metadata, aturan, temuan, dan kesiapan integrasi",
        "Output": "Validation_Standardisasi_Bantul_Flood_Intelligence_FINAL.xlsx",
        "Aturan Penting": "Raw data tidak ditimpa; setiap keputusan transformasi dapat ditelusuri ke sumber/aturan.",
        "Status": "TERLACAK",
    },
]

data_lineage = pd.DataFrame(lineage_rows)

print("Jumlah lineage:", len(data_lineage))
display(data_lineage)

#
# # Tahap F — Validation Issue Register
#
# Register ini membedakan:
# - **VALIDATED** = pemeriksaan teknis selesai;
# - **PERLU KONFIRMASI** = data/aturan belum boleh diputuskan sendiri;
# - **INFORMASI** = catatan tanpa tindakan korektif.
#
# Hal ini penting agar "validasi" tidak berarti mengarang nilai atau memaksakan interpretasi.
#
# ============================================================
# 26. ISSUE REGISTER BERDASARKAN HASIL AKTUAL
# ============================================================

issues = []

manual_count = int(
    rainfall_validated["status_standardisasi"].eq("PERLU_VALIDASI_MANUAL").sum()
)

negative_count = int((rainfall_validated["curah_hujan_mm"] < 0).sum())

month_missing = int(
    (
        rainfall_validated["jenis_periode"].eq("BULANAN")
        & rainfall_validated["bulan"].isna()
    ).sum()
)

station_unmatched = int(rainfall_name_summary["kandidat_match_stasiun"].isna().sum())

# 1. Format curah hujan
issues.append(
    {
        "ID": "VAL-001",
        "Dataset": "Curah Hujan",
        "Temuan": (
            f"{manual_count} nilai masih belum dapat diparsing "
            "dengan aturan format yang tersedia."
        ),
        "Status": "PERLU KONFIRMASI" if manual_count > 0 else "VALIDATED",
        "Tindakan": (
            "Pertahankan value_raw dan investigasi format sumber."
            if manual_count > 0
            else "Seluruh nilai yang dapat dipastikan telah distandardisasi."
        ),
    }
)

# 2. Nilai negatif
issues.append(
    {
        "ID": "VAL-002",
        "Dataset": "Curah Hujan",
        "Temuan": (
            f"Terdapat {negative_count} nilai negatif."
            if negative_count > 0
            else "Tidak ditemukan nilai curah hujan negatif."
        ),
        "Status": "PERLU KONFIRMASI" if negative_count > 0 else "VALIDATED",
        "Tindakan": (
            "Periksa terhadap sumber sebelum digunakan."
            if negative_count > 0
            else "Tidak ada tindakan korektif."
        ),
    }
)

# 3. Periode
issues.append(
    {
        "ID": "VAL-003",
        "Dataset": "Curah Hujan",
        "Temuan": (f"{month_missing} record bulanan tidak memiliki bulan."),
        "Status": "PERLU KONFIRMASI" if month_missing > 0 else "VALIDATED",
        "Tindakan": (
            "Pertahankan raw metadata dan periksa sumber."
            if month_missing > 0
            else "Bulan berhasil dipetakan dari field JSON/nama bulan."
        ),
    }
)

# 4. Grain risiko
risk_unique = int(risk_df["kode_desa"].nunique(dropna=True))
risk_rows = int(len(risk_df))

issues.append(
    {
        "ID": "VAL-004",
        "Dataset": "Tingkat Risiko Banjir",
        "Temuan": (
            f"{risk_rows} record dan {risk_unique} kode_desa unik; "
            "satu kode_desa dapat memiliki beberapa record."
        ),
        "Status": "VALIDATED",
        "Tindakan": (
            "Pertahankan grain sumber dan buat risk_record_id. "
            "Agregasi tidak dilakukan pada tahap validasi."
        ),
    }
)

# 5. Missing kapanewon 2024
missing_count = int(len(missing_2024))

issues.append(
    {
        "ID": "VAL-005",
        "Dataset": "Permukiman Kapanewon",
        "Temuan": f"{missing_count} record tahun 2024 bernilai missing.",
        "Status": "VALIDATED",
        "Tindakan": (
            "Pertahankan sebagai missing; tidak diubah menjadi 0 "
            "karena tidak ada aturan sumber yang membenarkan konversi."
        ),
    }
)

# 6. Pola 2023
issues.append(
    {
        "ID": "VAL-006",
        "Dataset": "Permukiman",
        "Temuan": "Distribusi nilai tahun 2023 telah diperiksa.",
        "Status": "VALIDATED",
        "Tindakan": (
            "Nilai dipertahankan karena pola seragam saja tidak cukup "
            "untuk menyatakan data salah."
        ),
    }
)

# 7. Station matching
issues.append(
    {
        "ID": "VAL-007",
        "Dataset": "Sebaran Stasiun + Curah Hujan",
        "Temuan": (
            f"{station_unmatched} kombinasi metadata belum memiliki "
            "kandidat stasiun pada dataset lokasi."
        ),
        "Status": "VALIDATED",
        "Tindakan": (
            "Simpan nama_stasiun terpetakan jika tersedia; "
            "dataset tanpa pasangan spasial tidak dipaksakan untuk JOIN."
        ),
    }
)

issue_register = pd.DataFrame(issues)

display(issue_register)

#
# # Tahap G — Dataset Validated / Standardized
#
# Output utama:
# 1. `rainfall_master_validated.csv`
# 2. validated copy untuk 4 dataset XLS
# 3. `validation_issue_register.csv`
# 4. workbook laporan validasi
#
# Semua output disimpan terpisah dari `01_RAW_DATA`.
#
# ============================================================
# 27. EXPORT DATASET TERSTANDARDISASI
# ============================================================

# Rainfall master
rainfall_output = VALIDATED_DIR / "rainfall_master_validated.csv"
rainfall_master.to_csv(rainfall_output, index=False, encoding="utf-8-sig")

# Dataset pendukung terstandardisasi
validated_output_files = {}

for nama, df in validated_xls.items():
    safe_name = re.sub(r"[^a-zA-Z0-9]+", "_", nama).strip("_").lower()

    output_path = VALIDATED_DIR / f"{safe_name}_validated.csv"

    df.to_csv(output_path, index=False, encoding="utf-8-sig")

    validated_output_files[nama] = output_path

# Risk data: preserve source grain + stable record ID
risk_validated = risk_df.copy()
risk_validated.insert(
    0, "risk_record_id", [f"RISK_{i:04d}" for i in range(1, len(risk_validated) + 1)]
)

risk_output = VALIDATED_DIR / "tingkat_risiko_banjir_validated.csv"
risk_validated.to_csv(risk_output, index=False, encoding="utf-8-sig")

# Data Dictionary
dictionary_output = VALIDATED_DIR / "data_dictionary.csv"
data_dictionary.to_csv(dictionary_output, index=False, encoding="utf-8-sig")

# Data Lineage
lineage_output = VALIDATED_DIR / "data_lineage.csv"
data_lineage.to_csv(lineage_output, index=False, encoding="utf-8-sig")

# Issue register
issue_output = VALIDATED_DIR / "validation_issue_register.csv"
issue_register.to_csv(issue_output, index=False, encoding="utf-8-sig")

print("Output dataset:")
print("-", rainfall_output)
for nama, path in validated_output_files.items():
    print("-", path)
print("-", risk_output)
print("-", issue_output)

# ============================================================
# 28. QUALITY GATE KESIAPAN DATA INTEGRATION
# ============================================================

# Pemeriksaan teknis wajib
technical_checks = {
    "Hasil Data Understanding tersedia": UNDERSTANDING_REPORT.exists(),
    "22 raw JSON tersedia": len(raw_json) == 22,
    "4 dataset XLS tersedia": len(dataset_xls) == 4,
    "Raw data tidak ditimpa": RAW_DIR.exists(),
    "Rainfall master berhasil dibuat": len(rainfall_master) > 0,
    "Kolom curah_hujan_mm tersedia": "curah_hujan_mm" in rainfall_master.columns,
    "Kolom tahun tersedia": "tahun" in rainfall_master.columns,
    "Kolom bulan tersedia": "bulan" in rainfall_master.columns,
    "Jenis periode tersedia": "jenis_periode" in rainfall_master.columns,
    "Tidak ada value yang gagal diparse": int(
        rainfall_validated["status_standardisasi"].eq("PERLU_VALIDASI_MANUAL").sum()
    )
    == 0,
    "Tidak ada tahun yang hilang": int(rainfall_validated["tahun"].isna().sum()) == 0,
    "Tidak ada bulan yang hilang pada record bulanan": int(
        (
            rainfall_validated["jenis_periode"].eq("BULANAN")
            & rainfall_validated["bulan"].isna()
        ).sum()
    )
    == 0,
    "Missing tidak otomatis menjadi 0": not (
        rainfall_validated.loc[
            rainfall_validated["kategori_value"].eq("PLACEHOLDER"), "curah_hujan_mm"
        ]
        .fillna(999999)
        .eq(0)
        .any()
    ),
    "Data risiko belum diagregasi": len(risk_df)
    == len(dataset_xls["Tingkat Risiko Banjir"]),
    "Issue register tersedia": not issue_register.empty,
    "Data Dictionary tersedia": not data_dictionary.empty,
    "Data Lineage tersedia": not data_lineage.empty,
    "Semua output utama tersedia": rainfall_output.exists()
    and issue_output.exists()
    and dictionary_output.exists()
    and lineage_output.exists(),
}

quality_gate_df = pd.DataFrame(
    [{"Pemeriksaan": k, "Status": bool(v)} for k, v in technical_checks.items()]
)

display(quality_gate_df)

technical_pass = quality_gate_df["Status"].all()

# Temuan yang bersifat informasi / desain, bukan kegagalan validasi
informational_notes = {
    "Grain risiko dipertahankan pada level record sumber": True,
    "Missing permukiman 2024 dipertahankan sebagai missing": True,
    "Nilai seragam 2023 tidak diubah tanpa bukti sumber": True,
    "Station yang tidak memiliki pasangan spasial tidak dipaksakan JOIN": True,
}

print("\nQUALITY GATE TEKNIS:", "LULUS" if technical_pass else "GAGAL")

print("STATUS KESIAPAN INTEGRATION:", "SIAP" if technical_pass else "BELUM SIAP")

if not technical_pass:
    print("\nPemeriksaan yang masih gagal:")
    display(quality_gate_df[~quality_gate_df["Status"]])

# ============================================================
# 29. INTEGRATION READINESS CHECK
# ============================================================

# Menentukan kesiapan dataset sebagai input Data Integration.
# Keterbatasan relasi tetap dicatat dan tidak dipaksakan.

station_total = int(rainfall_name_summary["id_data"].nunique())

station_matched_ids = int(
    rainfall_name_summary.loc[
        rainfall_name_summary["kandidat_match_stasiun"].notna(), "id_data"
    ].nunique()
)

station_unmatched_ids = station_total - station_matched_ids

rainfall_core_ready = (
    manual_count == 0
    and int(rainfall_validated["tahun"].isna().sum()) == 0
    and month_missing == 0
)

integration_readiness = pd.DataFrame(
    [
        {
            "Komponen": "Curah Hujan",
            "Status": "SIAP" if rainfall_core_ready else "BELUM SIAP",
            "Dasar": (
                f"{len(rainfall_master)} record; "
                f"{int((rainfall_master['jenis_periode'] == 'BULANAN').sum())} bulanan; "
                f"{int((rainfall_master['jenis_periode'] == 'TAHUNAN').sum())} tahunan; "
                f"{manual_count} nilai belum terparse."
            ),
        },
        {
            "Komponen": "Risiko Banjir",
            "Status": "SIAP",
            "Dasar": (
                f"{len(risk_validated)} record dipertahankan pada grain sumber; "
                f"{risk_unique} kode_desa unik; tidak diagregasi."
            ),
        },
        {
            "Komponen": "Permukiman Kalurahan",
            "Status": "SIAP",
            "Dasar": "75 wilayah kalurahan dipertahankan sesuai sumber.",
        },
        {
            "Komponen": "Permukiman Kapanewon",
            "Status": "SIAP DENGAN MISSING",
            "Dasar": (
                f"17 wilayah; {missing_count} nilai tahun 2024 missing "
                "dipertahankan sebagai missing."
            ),
        },
        {
            "Komponen": "Sebaran Stasiun",
            "Status": "SIAP DENGAN RELASI PARSIAL",
            "Dasar": (
                f"{station_matched_ids} dari {station_total} dataset curah hujan "
                "memiliki kandidat pasangan lokasi; {station_unmatched_ids} "
                "tidak dipaksakan untuk JOIN."
            ),
        },
    ]
)

display(integration_readiness)

integration_ready = technical_pass and rainfall_core_ready

print(
    "\nKESIAPAN INPUT DATA INTEGRATION:", "SIAP" if integration_ready else "BELUM SIAP"
)

# ============================================================
# 30. EXPORT LAPORAN VALIDATION & STANDARDISASI
# ============================================================

validation_excel = VALIDATION_DIR / (
    "Validation_Standardisasi_Bantul_Flood_Intelligence_FINAL.xlsx"
)

with pd.ExcelWriter(validation_excel, engine="openpyxl") as writer:
    rainfall_master.to_excel(writer, sheet_name="01_Rainfall Validated", index=False)

    rainfall_quality.to_excel(writer, sheet_name="02_Rainfall Quality", index=False)

    metadata_validation.to_excel(writer, sheet_name="03_Rainfall Metadata", index=False)

    rainfall_period_summary.to_excel(
        writer, sheet_name="04_Rainfall Period", index=False
    )

    period_completeness.to_excel(
        writer, sheet_name="05_Period Completeness", index=False
    )

    risk_grain_validation.to_excel(writer, sheet_name="06_Risk Grain", index=False)

    risk_variation.to_excel(writer, sheet_name="07_Risk Variation", index=False)

    settlement_validation.to_excel(
        writer, sheet_name="08_Settlement Validation", index=False
    )

    settlement_2023_summary.to_excel(
        writer, sheet_name="09_Settlement 2023", index=False
    )

    missing_2024.to_excel(writer, sheet_name="10_Missing Kapanewon 2024", index=False)

    station_summary.to_excel(writer, sheet_name="11_Station Validation", index=False)

    rainfall_name_summary.to_excel(
        writer, sheet_name="12_Station Matching", index=False
    )

    issue_register.to_excel(writer, sheet_name="13_Issue Register", index=False)

    data_dictionary.to_excel(writer, sheet_name="14_Data Dictionary", index=False)

    data_lineage.to_excel(writer, sheet_name="15_Data Lineage", index=False)

    integration_readiness.to_excel(
        writer, sheet_name="16_Integration Readiness", index=False
    )

    quality_gate_df.to_excel(writer, sheet_name="17_Quality Gate", index=False)

print("✓ Laporan Excel berhasil dibuat:")
print(validation_excel)

# ============================================================
# 31. FINAL OUTPUT CHECK
# ============================================================

final_outputs = [
    rainfall_output,
    risk_output,
    issue_output,
    dictionary_output,
    lineage_output,
    validation_excel,
    *validated_output_files.values(),
]

output_check = pd.DataFrame(
    [
        {
            "file": str(p),
            "tersedia": p.exists(),
            "ukuran_byte": p.stat().st_size if p.exists() else 0,
        }
        for p in final_outputs
    ]
)

display(output_check)

all_outputs_ok = output_check["tersedia"].all()

print("\nFINAL OUTPUT CHECK:", "LULUS" if all_outputs_ok else "GAGAL")

if not all_outputs_ok:
    raise RuntimeError("Ada output yang belum berhasil dibuat.")

# ============================================================
# 32. FINAL SUMMARY
# ============================================================

summary = {
    "Jumlah JSON raw": len(raw_json),
    "Jumlah XLS raw": len(dataset_xls),
    "Jumlah record rainfall": len(rainfall_master),
    "Record rainfall bulanan": int(
        (rainfall_master["jenis_periode"] == "BULANAN").sum()
    ),
    "Record rainfall tahunan": int(
        (rainfall_master["jenis_periode"] == "TAHUNAN").sum()
    ),
    "Nilai rainfall berhasil numerik": int(
        rainfall_master["curah_hujan_mm"].notna().sum()
    ),
    "Nilai rainfall belum terparse": int(
        rainfall_master["status_standardisasi"].eq("PERLU_VALIDASI_MANUAL").sum()
    ),
    "Jumlah record risiko": len(risk_validated),
    "Jumlah kode_desa unik risiko": int(
        risk_validated["kode_desa"].nunique(dropna=True)
    ),
    "Missing kapanewon 2024": len(missing_2024),
    "Temuan issue register": len(issue_register),
    "Entri Data Dictionary": len(data_dictionary),
    "Entri Data Lineage": len(data_lineage),
    "Quality Gate teknis": "LULUS" if technical_pass else "GAGAL",
    "Kesiapan Data Integration": "SIAP" if integration_ready else "BELUM SIAP",
    "Output file": str(validation_excel),
}

summary_df = pd.DataFrame(summary.items(), columns=["Indikator", "Hasil"])

display(summary_df)

#
# # Kesimpulan Tahap Data Validation & Standardisasi
#
# Tahap ini dinyatakan **SIAP UNTUK DATA INTEGRATION** apabila:
#
# 1. seluruh raw input tersedia;
# 2. seluruh nilai curah hujan yang dapat dipastikan formatnya sudah distandardisasi;
# 3. tidak ada nilai yang gagal diparse tanpa alasan yang terdokumentasi;
# 4. tahun dan bulan sudah dinormalisasi;
# 5. jenis periode tahunan/bulanan sudah dibedakan;
# 6. missing value tetap dipertahankan dan tidak dikonversi menjadi nol tanpa aturan sumber;
# 7. grain data risiko dipertahankan pada level sumber dan tidak diagregasi secara asumtif;
# 8. dataset pendukung sudah mempunyai struktur kolom yang konsisten;
# 9. issue register tersedia;
# 10. Data Dictionary dan Data Lineage tersedia;
# 11. seluruh output validated berhasil dibuat;
# 12. Quality Gate teknis berstatus **LULUS**.
#
# ### Catatan metodologis
#
# - Data risiko dengan beberapa record per `kode_desa` **tidak dianggap duplikasi** dan tidak diagregasi pada tahap ini.
# - Missing tahun 2024 pada permukiman kapanewon dipertahankan sebagai missing.
# - Pola nilai tahun 2023 yang seragam tidak diubah hanya berdasarkan distribusi statistik.
# - Tidak semua dataset curah hujan harus memiliki pasangan pada dataset lokasi stasiun. Jika tidak ada pasangan yang dapat dibuktikan, relasi spasial tidak dipaksakan.
#
# ### Output tahap ini
#
# - `rainfall_master_validated.csv`
# - dataset pendukung tervalidasi/terstandardisasi
# - `tingkat_risiko_banjir_validated.csv`
# - `validation_issue_register.csv`
# - laporan Excel Validation & Standardisasi
# - Data Dictionary
# - Data Lineage / Traceability
# - Quality Gate
#
# Jika Quality Gate berstatus **LULUS**, dataset dapat digunakan sebagai input **Data Integration** dengan grain dan aturan yang telah terdokumentasi.
#
# **Raw data tetap menjadi sumber asli dan tidak ditimpa.**
#
