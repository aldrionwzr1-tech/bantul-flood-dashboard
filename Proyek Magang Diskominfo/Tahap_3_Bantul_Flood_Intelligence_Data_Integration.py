#!/usr/bin/env python
"""Locally executable Python export of Tahap_3_Bantul_Flood_Intelligence_Data_Integration.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

#
# # BANTUL FLOOD INTELLIGENCE
# ## Data Integration — Professional
#
# **Project:** Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics
#
# Tahap ini menggunakan **dataset hasil Validation & Standardisasi** sebagai input utama. Data raw tidak diubah dan tidak dilakukan validasi ulang dari awal.
#
# ### Tujuan
# - menyusun dataset analitik berdasarkan grain masing-masing sumber;
# - membentuk hubungan antar-entitas yang dapat dibuktikan dari data;
# - menjaga grain sumber, terutama pada data Tingkat Risiko Banjir;
# - menghasilkan dataset terintegrasi yang siap digunakan pada tahap EDA dan analisis berikutnya;
# - mencatat setiap hubungan yang berhasil, parsial, atau belum dapat digunakan.
#
# > **Catatan:** integrasi tidak berarti seluruh sumber harus dipaksa menjadi satu tabel. Jika grain atau key berbeda, data dipertahankan sebagai fact/dimension/bridge yang terhubung secara eksplisit.
#
# ============================================================
# 1. ENVIRONMENT
# ============================================================

import os
import re
import json
import hashlib
from pathlib import Path

import numpy as np
import pandas as pd
from IPython.display import display

# ============================================================
# 2. STRUKTUR PROYEK
# ============================================================
PROJECT_ROOT = Path(__file__).resolve().parent

VALIDATED_DIR = PROJECT_ROOT / "02_VALIDATED_STANDARDIZED_DATA"
ANALYSIS_DIR = PROJECT_ROOT / "03_ANALYSIS"
INTEGRATION_DIR = ANALYSIS_DIR / "Data_Integration"
INTEGRATED_DIR = PROJECT_ROOT / "04_INTEGRATED_DATA"

for folder in [INTEGRATION_DIR, INTEGRATED_DIR]:
    folder.mkdir(parents=True, exist_ok=True)

print("PROJECT_ROOT  :", PROJECT_ROOT)
print("VALIDATED_DIR :", VALIDATED_DIR)
print("INTEGRATION_DIR:", INTEGRATION_DIR)
print("INTEGRATED_DIR :", INTEGRATED_DIR)

#
# ## 3. Input yang diperlukan
#
# Data Integration menggunakan output tahap sebelumnya:
#
# 1. `rainfall_master_validated.csv`
# 2. `tingkat_risiko_banjir_validated.csv`
# 3. `permukiman_kalurahan_validated.csv`
# 4. `permukiman_kapanewon_validated.csv`
# 5. `sebaran_stasiun_validated.csv`
# 6. `data_dictionary.csv`
# 7. `data_lineage.csv`
# 8. `validation_issue_register.csv`
#
# Kelima dataset utama menjadi bahan integrasi. Tiga file dokumentasi digunakan sebagai referensi dan audit trail.
#
# ============================================================
# 4. CEK DAN LOAD INPUT VALIDATED
# ============================================================
INPUT_FILES = {
    "rainfall": VALIDATED_DIR / "rainfall_master_validated.csv",
    "risk": VALIDATED_DIR / "tingkat_risiko_banjir_validated.csv",
    "settlement_kalurahan": VALIDATED_DIR / "permukiman_kalurahan_validated.csv",
    "settlement_kapanewon": VALIDATED_DIR / "permukiman_kapanewon_validated.csv",
    "station": VALIDATED_DIR / "sebaran_stasiun_validated.csv",
    "dictionary": VALIDATED_DIR / "data_dictionary.csv",
    "lineage": VALIDATED_DIR / "data_lineage.csv",
    "issues": VALIDATED_DIR / "validation_issue_register.csv",
}

input_check = []
for name, path in INPUT_FILES.items():
    input_check.append(
        {
            "input": name,
            "path": str(path),
            "tersedia": path.exists(),
            "ukuran_byte": path.stat().st_size if path.exists() else 0,
        }
    )

input_check = pd.DataFrame(input_check)
display(input_check)

missing_inputs = input_check.loc[~input_check["tersedia"], "input"].tolist()
if missing_inputs:
    raise FileNotFoundError(
        "Input validated belum lengkap: " + ", ".join(missing_inputs)
    )

rainfall = pd.read_csv(INPUT_FILES["rainfall"], encoding="utf-8-sig")
risk = pd.read_csv(INPUT_FILES["risk"], encoding="utf-8-sig")
settlement_kalurahan = pd.read_csv(
    INPUT_FILES["settlement_kalurahan"], encoding="utf-8-sig"
)
settlement_kapanewon = pd.read_csv(
    INPUT_FILES["settlement_kapanewon"], encoding="utf-8-sig"
)
station = pd.read_csv(INPUT_FILES["station"], encoding="utf-8-sig")

data_dictionary = pd.read_csv(INPUT_FILES["dictionary"], encoding="utf-8-sig")
data_lineage = pd.read_csv(INPUT_FILES["lineage"], encoding="utf-8-sig")
issue_register = pd.read_csv(INPUT_FILES["issues"], encoding="utf-8-sig")

print("\nUkuran input:")
for name, df in {
    "rainfall": rainfall,
    "risk": risk,
    "settlement_kalurahan": settlement_kalurahan,
    "settlement_kapanewon": settlement_kapanewon,
    "station": station,
}.items():
    print(f"{name:<24} {df.shape}")

#
# ## 5. Prinsip grain sebelum integrasi
#
# | Entitas | Grain yang dipertahankan |
# |---|---|
# | Curah hujan | satu record sumber per `id_data` dan periode |
# | Risiko banjir | satu record sumber dengan `risk_record_id` |
# | Permukiman kalurahan | satu wilayah per tahun |
# | Permukiman kapanewon | satu wilayah per tahun |
# | Sebaran stasiun | satu titik per stasiun |
#
# Data risiko tidak diringkas menjadi satu baris per `kode_desa` pada tahap ini karena hasil validasi menunjukkan satu `kode_desa` dapat memiliki lebih dari satu record.
#
# ============================================================
# 6. CHECK GRAIN INPUT
# ============================================================
grain_rows = []


def add_grain(dataset, grain_description, rows, unique_rows, duplicate_rows):
    grain_rows.append(
        {
            "dataset": dataset,
            "grain": grain_description,
            "jumlah_baris": rows,
            "jumlah_unit_unik": unique_rows,
            "baris_tambahan": duplicate_rows,
            "status": "TERJAGA" if duplicate_rows == 0 else "PERLU PERHATIAN",
        }
    )


add_grain(
    "Curah Hujan",
    "id_data + tahun + bulan + jenis_periode",
    len(rainfall),
    rainfall[
        [c for c in ["id_data", "tahun", "bulan", "jenis_periode"] if c in rainfall]
    ]
    .drop_duplicates()
    .shape[0],
    len(rainfall)
    - rainfall[
        [c for c in ["id_data", "tahun", "bulan", "jenis_periode"] if c in rainfall]
    ]
    .drop_duplicates()
    .shape[0],
)
add_grain(
    "Tingkat Risiko Banjir",
    "risk_record_id",
    len(risk),
    risk["risk_record_id"].nunique() if "risk_record_id" in risk.columns else 0,
    len(risk)
    - (risk["risk_record_id"].nunique() if "risk_record_id" in risk.columns else 0),
)
add_grain(
    "Permukiman Kalurahan",
    "wilayah",
    len(settlement_kalurahan),
    settlement_kalurahan["wilayah"].nunique()
    if "wilayah" in settlement_kalurahan.columns
    else 0,
    len(settlement_kalurahan) - settlement_kalurahan["wilayah"].nunique()
    if "wilayah" in settlement_kalurahan.columns
    else len(settlement_kalurahan),
)
add_grain(
    "Permukiman Kapanewon",
    "wilayah",
    len(settlement_kapanewon),
    settlement_kapanewon["wilayah"].nunique()
    if "wilayah" in settlement_kapanewon.columns
    else 0,
    len(settlement_kapanewon) - settlement_kapanewon["wilayah"].nunique()
    if "wilayah" in settlement_kapanewon.columns
    else len(settlement_kapanewon),
)

station_name_col = (
    "namobj"
    if "namobj" in station.columns
    else ("nama_stasiun" if "nama_stasiun" in station.columns else None)
)
add_grain(
    "Sebaran Stasiun",
    "nama_stasiun",
    len(station),
    station[station_name_col].nunique() if station_name_col else 0,
    len(station) - station[station_name_col].nunique()
    if station_name_col
    else len(station),
)

grain_check = pd.DataFrame(grain_rows)
display(grain_check)


#
# ## 7. Standardisasi key untuk pencocokan
#
# Key berikut adalah **key teknis integrasi**, bukan pengganti key resmi sumber. Nilai sumber tetap dipertahankan.
#
# Pencocokan nama wilayah hanya digunakan untuk membentuk *bridge* dan harus diperiksa kembali melalui hasil match. Tidak ada nilai risiko atau luas permukiman yang diubah hanya karena proses pencocokan.
#
# ============================================================
# 8. FUNGSI NORMALISASI KEY TEKS
# ============================================================
def normalize_key(value):
    if pd.isna(value):
        return np.nan
    s = str(value).strip().lower()
    s = s.replace("–", "-").replace("—", "-")
    s = re.sub(r"[^a-z0-9\s-]", " ", s)
    s = re.sub(r"\s+", " ", s).strip()
    return s


def normalize_region(value):
    s = normalize_key(value)
    if pd.isna(s):
        return np.nan
    s = re.sub(r"^(kalurahan|kelurahan|desa)\s+", "", s)
    s = re.sub(r"^(kapanewon|kecamatan)\s+", "", s)
    return s.strip()


for df, cols in [
    (risk, ["desa", "kecamatan"]),
    (settlement_kalurahan, ["wilayah", "namobj"]),
    (settlement_kapanewon, ["wilayah", "namobj"]),
]:
    for col in cols:
        if col in df.columns:
            df[f"key_{col}"] = df[col].apply(normalize_region)

if station_name_col:
    station["key_nama_stasiun"] = station[station_name_col].apply(normalize_key)

if "nama_stasiun_terpetakan" in rainfall.columns:
    rainfall["key_nama_stasiun"] = rainfall["nama_stasiun_terpetakan"].apply(
        normalize_key
    )
else:
    rainfall["key_nama_stasiun"] = np.nan

print("✓ Key teknis berhasil dibuat tanpa menghapus field sumber.")

#
# ## 9. Integrasi Curah Hujan dengan Metadata Stasiun
#
# Relasi yang digunakan adalah `nama_stasiun_terpetakan` → nama stasiun pada dataset lokasi. Integrasi dilakukan dengan **left join**, sehingga seluruh record curah hujan tetap dipertahankan meskipun belum memiliki pasangan lokasi.
#
# Dengan cara ini, record yang belum memiliki pasangan spasial tidak hilang dan tidak dibuatkan lokasi secara asumtif.
#
# ============================================================
# 10. RAINFALL + STATION
# ============================================================
# Prinsip integritas:
# - tidak memilih baris stasiun secara arbitrer jika key stasiun ambigu;
# - hanya key yang unik yang boleh digunakan untuk JOIN;
# - rainfall unmatched tetap dipertahankan.

station_dim_raw = station.copy()

if station_name_col:
    station_dim_raw = station_dim_raw.rename(columns={station_name_col: "nama_stasiun"})

station_key_check = (
    station_dim_raw.groupby("key_nama_stasiun", dropna=False)
    .agg(
        jumlah_record=("key_nama_stasiun", "size"),
        jumlah_nama=("nama_stasiun", "nunique")
        if "nama_stasiun" in station_dim_raw.columns
        else ("key_nama_stasiun", "nunique"),
    )
    .reset_index()
)

station_key_check["status_key"] = np.where(
    station_key_check["key_nama_stasiun"].isna(),
    "MISSING_KEY",
    np.where(station_key_check["jumlah_record"].eq(1), "UNIQUE", "AMBIGU"),
)

# Hanya key unik yang dipakai sebagai lookup.
station_keys_valid = station_key_check.loc[
    station_key_check["status_key"].eq("UNIQUE"), "key_nama_stasiun"
].dropna()

station_dim = station_dim_raw[
    station_dim_raw["key_nama_stasiun"].isin(station_keys_valid)
].copy()

station_cols = [
    c
    for c in ["nama_stasiun", "key_nama_stasiun", "geometry", "geom", "srs_id"]
    if c in station_dim.columns
]
station_dim = station_dim[station_cols].copy()

rainfall_station = rainfall.merge(
    station_dim,
    on="key_nama_stasiun",
    how="left",
    suffixes=("", "_station"),
    validate="many_to_one",
)

rainfall_station["status_integrasi_stasiun"] = np.where(
    rainfall_station["nama_stasiun"].notna()
    if "nama_stasiun" in rainfall_station.columns
    else False,
    "MATCHED",
    "UNMATCHED",
)

station_match_summary = (
    rainfall_station.groupby("status_integrasi_stasiun")
    .size()
    .reset_index(name="jumlah_record")
)

display(station_key_check)
display(station_match_summary)

print("Record rainfall :", len(rainfall))
print("Record setelah join :", len(rainfall_station))
print(
    "Key stasiun ambigu yang tidak digunakan :",
    int(station_key_check["status_key"].eq("AMBIGU").sum()),
)

#
# ## 11. Integrasi Risiko Banjir dengan Referensi Kalurahan
#
# Dataset permukiman kalurahan tidak memiliki `kode_desa` pada sumber yang digunakan. Karena itu hubungan risiko → kalurahan dibentuk melalui nama wilayah yang dinormalisasi.
#
# Hasil integrasi dibuat sebagai **bridge**, bukan sebagai dasar untuk mengubah grain risiko. Bridge menunjukkan apakah suatu `risk_record_id` memiliki pasangan wilayah kalurahan yang tepat secara tekstual.
#
# ============================================================
# 12. BRIDGE RISIKO -> KALURAHAN
# ============================================================
# Bridge ini hanya menggunakan key wilayah yang tidak ambigu.
# Jika satu key wilayah dapat merujuk ke lebih dari satu entitas,
# record risiko dibiarkan UNMATCHED daripada dipasangkan secara arbitrer.

risk_bridge = risk[
    [
        c
        for c in [
            "risk_record_id",
            "kode_desa",
            "desa",
            "kode_kec",
            "kecamatan",
            "trisk",
            "skor_trisk",
        ]
        if c in risk.columns
    ]
].copy()

kal_lookup = settlement_kalurahan[
    [
        c
        for c in ["wilayah", "namobj", "key_wilayah", "key_namobj"]
        if c in settlement_kalurahan.columns
    ]
].drop_duplicates()

lookup_rows = []
for _, r in kal_lookup.iterrows():
    keys = {x for x in [r.get("key_wilayah"), r.get("key_namobj")] if pd.notna(x)}
    for key in keys:
        lookup_rows.append(
            {
                "key_region": key,
                "wilayah_kalurahan": r.get("wilayah"),
                "namobj_kalurahan": r.get("namobj"),
            }
        )

kal_lookup_long = pd.DataFrame(lookup_rows).drop_duplicates()

# Deteksi key ambigu sebelum JOIN
kal_key_check = (
    kal_lookup_long.groupby("key_region", dropna=False)
    .agg(
        jumlah_entitas=("wilayah_kalurahan", "nunique"),
        jumlah_nama=("namobj_kalurahan", "nunique"),
    )
    .reset_index()
)

kal_key_check["status_key"] = np.where(
    kal_key_check["key_region"].isna(),
    "MISSING_KEY",
    np.where(
        (kal_key_check["jumlah_entitas"] == 1) & (kal_key_check["jumlah_nama"] <= 1),
        "UNIQUE",
        "AMBIGU",
    ),
)

kal_lookup_valid = kal_lookup_long.merge(
    kal_key_check.loc[kal_key_check["status_key"].eq("UNIQUE"), ["key_region"]],
    on="key_region",
    how="inner",
).drop_duplicates("key_region")

risk_bridge["key_desa"] = risk_bridge["desa"].apply(normalize_region)

risk_bridge = risk_bridge.merge(
    kal_lookup_valid,
    left_on="key_desa",
    right_on="key_region",
    how="left",
    validate="many_to_one",
)

risk_bridge["status_match_kalurahan"] = np.where(
    risk_bridge["wilayah_kalurahan"].notna(), "MATCHED", "UNMATCHED"
)

bridge_summary = (
    risk_bridge.groupby("status_match_kalurahan")
    .size()
    .reset_index(name="jumlah_record")
)

display(kal_key_check)
display(bridge_summary)
display(risk_bridge.head(20))

print(
    "Key Kalurahan ambigu yang tidak digunakan :",
    int(kal_key_check["status_key"].eq("AMBIGU").sum()),
)


#
# ## 13. Ringkasan Risiko per Kalurahan — tanpa agregasi paksa
#
# Untuk kebutuhan analitik, dibuat ringkasan variasi saja. Nilai `trisk` atau `skor_trisk` hanya ditempatkan sebagai nilai representatif apabila seluruh record untuk wilayah tersebut memiliki satu nilai unik.
#
# Jika terdapat lebih dari satu nilai, kolom representatif dibiarkan kosong dan statusnya `MULTI_VALUE_PERLU_ATURAN`. Dengan demikian tidak ada pemilihan nilai secara arbitrer.
#
# ============================================================
# 14. RISK SUMMARY PER KALURAHAN
# ============================================================
def unique_join(series):
    vals = [str(x) for x in series.dropna().drop_duplicates().tolist()]
    return " | ".join(vals)


risk_summary = (
    risk_bridge.dropna(subset=["wilayah_kalurahan"])
    .groupby("wilayah_kalurahan", dropna=False)
    .agg(
        risk_record_count=("risk_record_id", "nunique"),
        trisk_unique=("trisk", "nunique")
        if "trisk" in risk_bridge.columns
        else ("risk_record_id", "size"),
        skor_trisk_unique=("skor_trisk", "nunique")
        if "skor_trisk" in risk_bridge.columns
        else ("risk_record_id", "size"),
        trisk_values=("trisk", unique_join)
        if "trisk" in risk_bridge.columns
        else ("risk_record_id", lambda s: ""),
        skor_trisk_values=("skor_trisk", unique_join)
        if "skor_trisk" in risk_bridge.columns
        else ("risk_record_id", lambda s: ""),
    )
    .reset_index()
)

if "trisk" in risk_bridge.columns:
    trisk_first = (
        risk_bridge.dropna(subset=["wilayah_kalurahan"])
        .groupby("wilayah_kalurahan")["trisk"]
        .first()
    )
    risk_summary["trisk_representatif"] = (
        risk_summary["wilayah_kalurahan"]
        .map(
            trisk_first.where(
                risk_summary.set_index("wilayah_kalurahan")["trisk_unique"].eq(1)
            )
        )
        .values
    )
else:
    risk_summary["trisk_representatif"] = np.nan

if "skor_trisk" in risk_bridge.columns:
    skor_first = (
        risk_bridge.dropna(subset=["wilayah_kalurahan"])
        .groupby("wilayah_kalurahan")["skor_trisk"]
        .first()
    )
    risk_summary["skor_trisk_representatif"] = (
        risk_summary["wilayah_kalurahan"]
        .map(
            skor_first.where(
                risk_summary.set_index("wilayah_kalurahan")["skor_trisk_unique"].eq(1)
            )
        )
        .values
    )
else:
    risk_summary["skor_trisk_representatif"] = np.nan

risk_summary["status_risk_summary"] = np.select(
    [
        risk_summary["risk_record_count"].eq(1),
        risk_summary["trisk_unique"].eq(1) & risk_summary["skor_trisk_unique"].eq(1),
    ],
    ["SINGLE_RECORD", "SINGLE_VALUE_MULTI_RECORD"],
    default="MULTI_VALUE_PERLU_ATURAN",
)

display(risk_summary.head(20))


#
# ## 15. Transformasi data permukiman ke format long
#
# Data sumber permukiman menggunakan kolom `tahun_2020` sampai `tahun_2024`. Untuk kebutuhan analisis temporal, format tersebut diubah menjadi satu record per wilayah-tahun.
#
# Nilai missing tetap missing. Tidak ada imputasi.
#
# ============================================================
# 16. SETTLEMENT LONG FORMAT
# ============================================================
def to_long_settlement(df, level):
    year_cols = sorted([c for c in df.columns if re.fullmatch(r"tahun_\d{4}", str(c))])

    id_cols = [
        c
        for c in [
            "wilayah",
            "namobj",
            "objectid",
            "fcode",
            "remark",
            "metadata",
            "srs_id",
        ]
        if c in df.columns
    ]

    if not year_cols:
        raise ValueError(f"Tidak ditemukan kolom tahun pada {level}")

    long_df = df[id_cols + year_cols].melt(
        id_vars=id_cols,
        value_vars=year_cols,
        var_name="tahun_field",
        value_name="luas_permukiman_raw",
    )

    long_df["tahun"] = long_df["tahun_field"].str.extract(r"(\d{4})").astype(int)
    long_df["level_wilayah"] = level
    long_df["key_wilayah"] = long_df["wilayah"].apply(normalize_region)

    # Hanya parsing format numerik; nilai yang tidak dapat diparse tetap NaN.
    long_df["luas_permukiman_raw"] = pd.to_numeric(
        long_df["luas_permukiman_raw"], errors="coerce"
    )

    return long_df


settlement_kalurahan_long = to_long_settlement(settlement_kalurahan, "KALURAHAN")
settlement_kapanewon_long = to_long_settlement(settlement_kapanewon, "KAPANEWON")

settlement_grain_check = pd.DataFrame(
    [
        {
            "dataset": "settlement_kalurahan_long",
            "expected_grain": "key_wilayah + tahun",
            "jumlah_baris": len(settlement_kalurahan_long),
            "jumlah_key_unik": settlement_kalurahan_long[["key_wilayah", "tahun"]]
            .drop_duplicates()
            .shape[0],
        },
        {
            "dataset": "settlement_kapanewon_long",
            "expected_grain": "key_wilayah + tahun",
            "jumlah_baris": len(settlement_kapanewon_long),
            "jumlah_key_unik": settlement_kapanewon_long[["key_wilayah", "tahun"]]
            .drop_duplicates()
            .shape[0],
        },
    ]
)

settlement_grain_check["status"] = np.where(
    settlement_grain_check["jumlah_baris"] == settlement_grain_check["jumlah_key_unik"],
    "VALID",
    "PERLU CEK",
)

print("Kalurahan long:", settlement_kalurahan_long.shape)
print("Kapanewon long:", settlement_kapanewon_long.shape)
display(settlement_grain_check)
display(settlement_kalurahan_long.head(10))

#
# ## 17. Integrated Kalurahan Profile
#
# Tabel ini merupakan **profil integrasi**, bukan tabel scoring. Isinya menggabungkan referensi wilayah permukiman dengan ringkasan hubungan risiko yang aman untuk ditampilkan.
#
# Jika risiko memiliki beberapa nilai berbeda pada satu kalurahan, nilai risiko representatif tidak diisi. Hal ini menjaga agar Data Integration tidak mengambil keputusan analitis sebelum metode agregasi ditetapkan.
#
# ============================================================
# 18. INTEGRATED KALURAHAN PROFILE
# ============================================================
settlement_kalurahan_profile = settlement_kalurahan.copy()
settlement_kalurahan_profile["key_wilayah"] = settlement_kalurahan_profile[
    "wilayah"
].apply(normalize_region)

risk_profile = risk_summary.rename(columns={"wilayah_kalurahan": "wilayah"})
risk_profile["key_wilayah"] = risk_profile["wilayah"].apply(normalize_region)
risk_profile = risk_profile.drop(columns=["wilayah"], errors="ignore")

integrated_kalurahan_profile = settlement_kalurahan_profile.merge(
    risk_profile, on="key_wilayah", how="left", suffixes=("", "_risk")
)

integrated_kalurahan_profile["status_integrasi_risiko"] = np.where(
    integrated_kalurahan_profile["risk_record_count"].notna(),
    integrated_kalurahan_profile["status_risk_summary"],
    "NO_MATCH",
)

display(integrated_kalurahan_profile.head(20))
print("Jumlah wilayah kalurahan:", len(integrated_kalurahan_profile))


#
# ## 19. Relationship & Coverage Check
#
# Bagian ini memastikan integrasi tidak menghilangkan record secara diam-diam. Setiap hubungan dicatat dengan jumlah input, jumlah match, jumlah unmatched, dan aturan yang digunakan.
#
# ============================================================
# 20. RELATIONSHIP COVERAGE
# ============================================================
def relationship_row(name, source_rows, matched_rows, target_rows, method, status):
    return {
        "relationship": name,
        "source_rows": int(source_rows),
        "matched_rows": int(matched_rows),
        "unmatched_rows": int(source_rows - matched_rows),
        "target_rows": int(target_rows),
        "method": method,
        "status": status,
    }


rainfall_matched = int(rainfall_station["status_integrasi_stasiun"].eq("MATCHED").sum())
risk_matched = int(risk_bridge["status_match_kalurahan"].eq("MATCHED").sum())

relationship_check = pd.DataFrame(
    [
        relationship_row(
            "Curah Hujan -> Sebaran Stasiun",
            len(rainfall_station),
            rainfall_matched,
            len(station_dim),
            "left join key_nama_stasiun; seluruh rainfall dipertahankan",
            "MATCH PARSIAL"
            if rainfall_matched < len(rainfall_station)
            else "MATCH LENGKAP",
        ),
        relationship_row(
            "Risiko Banjir -> Kalurahan",
            len(risk_bridge),
            risk_matched,
            len(settlement_kalurahan),
            "left join nama wilayah ter-normalisasi; digunakan sebagai bridge",
            "MATCH PARSIAL" if risk_matched < len(risk_bridge) else "MATCH LENGKAP",
        ),
        relationship_row(
            "Permukiman Kalurahan -> Kalurahan Profile",
            len(settlement_kalurahan),
            len(integrated_kalurahan_profile),
            len(integrated_kalurahan_profile),
            "left join key_wilayah",
            "TERINTEGRASI"
            if len(integrated_kalurahan_profile) == len(settlement_kalurahan)
            else "PERLU CEK",
        ),
    ]
)

display(relationship_check)

#
# ## 21. Pemeriksaan duplikasi setelah integrasi
#
# Jumlah baris setelah join dibandingkan dengan jumlah baris sebelum join. Kenaikan baris pada bridge risiko tidak dianggap error karena satu wilayah memang dapat memiliki beberapa `risk_record_id`. Pemeriksaan dilakukan agar kenaikan tersebut dapat dijelaskan.
#
# ============================================================
# 22. POST-INTEGRATION CHECK
# ============================================================
post_checks = []


def add_post_check(check, status, detail):
    post_checks.append({"pemeriksaan": check, "status": status, "detail": detail})


add_post_check(
    "Rainfall tidak kehilangan record",
    "LULUS" if len(rainfall_station) == len(rainfall) else "GAGAL",
    f"Input {len(rainfall)}; output {len(rainfall_station)}",
)
add_post_check(
    "Risk bridge mempertahankan risk_record_id",
    "LULUS"
    if risk_bridge["risk_record_id"].nunique() == risk["risk_record_id"].nunique()
    else "GAGAL",
    f"Input unique {risk['risk_record_id'].nunique()}; bridge unique {risk_bridge['risk_record_id'].nunique()}",
)
add_post_check(
    "Kalurahan profile mempertahankan seluruh wilayah sumber",
    "LULUS"
    if len(integrated_kalurahan_profile) == len(settlement_kalurahan)
    else "GAGAL",
    f"Input {len(settlement_kalurahan)}; output {len(integrated_kalurahan_profile)}",
)
add_post_check(
    "Missing permukiman tidak diubah menjadi nol",
    "LULUS"
    if settlement_kalurahan_long.loc[
        settlement_kalurahan_long["luas_permukiman_raw".strip()].isna(),
        "luas_permukiman_raw",
    ]
    .isna()
    .all()
    else "GAGAL",
    "Nilai missing dipertahankan sebagai NaN",
)

post_integration_check = pd.DataFrame(post_checks)
display(post_integration_check)

#
# ## 23. Dataset yang dihasilkan
#
# Output utama tahap Data Integration:
#
# - `integrated_rainfall_station.csv` — curah hujan dengan metadata lokasi stasiun jika tersedia;
# - `integrated_risk_settlement_bridge.csv` — hubungan record risiko dengan kalurahan;
# - `integrated_kalurahan_profile.csv` — profil wilayah kalurahan dan status hubungan risiko;
# - `settlement_kalurahan_long.csv` — data permukiman kalurahan format long;
# - `settlement_kapanewon_long.csv` — data permukiman kapanewon format long;
# - `dim_station.csv` — referensi lokasi stasiun;
# - `integration_relationship_check.csv` — hasil hubungan antar dataset;
# - `integration_post_check.csv` — pemeriksaan setelah integrasi.
#
# Tidak dibuat satu tabel raksasa yang mencampur semua grain karena hal tersebut dapat menggandakan record dan mengubah makna data.
#
import os

# ============================================================
# 24. EXPORT DATA INTEGRATION
# ============================================================
INTEGRATED_DIR.mkdir(parents=True, exist_ok=True)

OUTPUTS = {
    "integrated_rainfall_station": rainfall_station,
    "integrated_risk_settlement_bridge": risk_bridge,
    "integrated_kalurahan_profile": integrated_kalurahan_profile,
    "settlement_kalurahan_long": settlement_kalurahan_long,
    "settlement_kapanewon_long": settlement_kapanewon_long,
    "dim_station": station_dim,
    "risk_summary_kalurahan": risk_summary,
    "integration_relationship_check": relationship_check,
    "integration_post_check": post_integration_check,
}

output_paths = {}
for name, df in OUTPUTS.items():
    path = INTEGRATED_DIR / f"{name}.csv"
    df.to_csv(path, index=False, encoding="utf-8-sig")
    output_paths[name] = path
    print(f"✓ {name:<42} {len(df):>6} baris -> {path.name}")

#
# ## 25. Integration Data Dictionary
#
# Dokumentasi ini menjelaskan output yang dihasilkan dan grain-nya agar tahap EDA tidak salah membaca tabel.
#
# ============================================================
# 26. INTEGRATION DATA DICTIONARY
# ============================================================
integration_dictionary = pd.DataFrame(
    [
        {
            "output": "integrated_rainfall_station.csv",
            "grain": "id_data + periode rainfall",
            "fungsi": "Curah hujan dengan metadata lokasi stasiun jika tersedia",
            "catatan": "Unmatched station tetap dipertahankan",
        },
        {
            "output": "integrated_risk_settlement_bridge.csv",
            "grain": "risk_record_id",
            "fungsi": "Bridge risiko ke referensi kalurahan",
            "catatan": "Tidak mengagregasi risk_record_id",
        },
        {
            "output": "integrated_kalurahan_profile.csv",
            "grain": "satu baris per wilayah kalurahan",
            "fungsi": "Profil wilayah untuk tahap analitik",
            "catatan": "Nilai risiko representatif kosong jika multi-value",
        },
        {
            "output": "settlement_kalurahan_long.csv",
            "grain": "wilayah + tahun",
            "fungsi": "Analisis temporal exposure permukiman kalurahan",
            "catatan": "Missing tetap missing",
        },
        {
            "output": "settlement_kapanewon_long.csv",
            "grain": "wilayah + tahun",
            "fungsi": "Analisis temporal exposure permukiman kapanewon",
            "catatan": "Missing 2024 tetap missing",
        },
        {
            "output": "dim_station.csv",
            "grain": "satu baris per stasiun",
            "fungsi": "Referensi lokasi stasiun",
            "catatan": "Sumber hanya mencakup stasiun yang tersedia pada dataset lokasi",
        },
        {
            "output": "risk_summary_kalurahan.csv",
            "grain": "satu baris per kalurahan yang memiliki match risiko",
            "fungsi": "Ringkasan variasi record risiko",
            "catatan": "Bukan hasil scoring atau agregasi substantif",
        },
    ]
)

integration_dictionary.to_csv(
    INTEGRATED_DIR / "integration_data_dictionary.csv",
    index=False,
    encoding="utf-8-sig",
)
display(integration_dictionary)

#
# ## 27. Data Lineage tahap Integration
#
# Setiap output dicatat dari input validated yang digunakan dan aturan integrasinya.
#
# ============================================================
# 28. INTEGRATION LINEAGE
# ============================================================
integration_lineage = pd.DataFrame(
    [
        {
            "Lineage ID": "INT-001",
            "Input": "rainfall_master_validated.csv + sebaran_stasiun_validated.csv",
            "Output": "integrated_rainfall_station.csv",
            "Transformasi": "left join berdasarkan key_nama_stasiun",
            "Aturan": "seluruh rainfall dipertahankan; unmatched tidak dibuang",
        },
        {
            "Lineage ID": "INT-002",
            "Input": "tingkat_risiko_banjir_validated.csv + permukiman_kalurahan_validated.csv",
            "Output": "integrated_risk_settlement_bridge.csv",
            "Transformasi": "pencocokan nama wilayah ter-normalisasi",
            "Aturan": "risk_record_id dipertahankan; tidak ada agregasi paksa",
        },
        {
            "Lineage ID": "INT-003",
            "Input": "permukiman_kalurahan_validated.csv + risk_summary_kalurahan.csv",
            "Output": "integrated_kalurahan_profile.csv",
            "Transformasi": "left join key_wilayah",
            "Aturan": "profil wilayah dipertahankan; multi-value risiko diberi status",
        },
        {
            "Lineage ID": "INT-004",
            "Input": "permukiman_kalurahan_validated.csv",
            "Output": "settlement_kalurahan_long.csv",
            "Transformasi": "wide-to-long tahun_2020...tahun_2024",
            "Aturan": "missing tidak diimputasi",
        },
        {
            "Lineage ID": "INT-005",
            "Input": "permukiman_kapanewon_validated.csv",
            "Output": "settlement_kapanewon_long.csv",
            "Transformasi": "wide-to-long tahun_2020...tahun_2024",
            "Aturan": "missing 2024 tetap missing",
        },
    ]
)

integration_lineage.to_csv(
    INTEGRATED_DIR / "integration_lineage.csv", index=False, encoding="utf-8-sig"
)
display(integration_lineage)

#
# # 29. Penguatan Integrasi Wilayah dan Keterlacakan
#
# Bagian ini melengkapi integrasi awal dengan pemeriksaan yang belum dilakukan sebelumnya: bridge Risiko Banjir → Kapanewon, referensi wilayah, coverage berbasis unit wilayah, *referential integrity*, dan pemeriksaan duplikasi key setelah integrasi.
#
# Prinsip utama tetap sama: tidak mengubah grain sumber, tidak mengimputasi missing, dan tidak membuat hubungan wilayah yang tidak didukung oleh data.
#
# ============================================================
# 29A. REFERENSI WILAYAH DARI DATA RISIKO
# ============================================================
# Data risiko memiliki kode desa/kecamatan dan digunakan sebagai
# referensi administratif yang tersedia di dalam proyek.
# Tidak dibuat sebagai sumber batas spasial baru.

wilayah_ref_cols = [
    c for c in ["kode_desa", "desa", "kode_kec", "kecamatan"] if c in risk.columns
]

dim_wilayah = risk[wilayah_ref_cols].drop_duplicates().copy()

# Satu kode desa seharusnya merepresentasikan satu pasangan wilayah.
if "kode_desa" in dim_wilayah.columns:
    konflik_kode_desa = (
        dim_wilayah.groupby("kode_desa")
        .agg(
            jumlah_nama_desa=("desa", "nunique")
            if "desa" in dim_wilayah.columns
            else ("kode_desa", "size"),
            jumlah_kode_kec=("kode_kec", "nunique")
            if "kode_kec" in dim_wilayah.columns
            else ("kode_desa", "size"),
            jumlah_kecamatan=("kecamatan", "nunique")
            if "kecamatan" in dim_wilayah.columns
            else ("kode_desa", "size"),
        )
        .reset_index()
    )
    konflik_kode_desa["status"] = np.where(
        (konflik_kode_desa["jumlah_nama_desa"] <= 1)
        & (konflik_kode_desa["jumlah_kode_kec"] <= 1)
        & (konflik_kode_desa["jumlah_kecamatan"] <= 1),
        "VALID",
        "KONFLIK_REFERENSI",
    )
else:
    konflik_kode_desa = pd.DataFrame()

dim_wilayah["key_desa"] = (
    dim_wilayah["desa"].apply(normalize_region)
    if "desa" in dim_wilayah.columns
    else np.nan
)
dim_wilayah["key_kecamatan"] = (
    dim_wilayah["kecamatan"].apply(normalize_region)
    if "kecamatan" in dim_wilayah.columns
    else np.nan
)

print("Jumlah referensi wilayah:", len(dim_wilayah))
print(
    "Kode desa unik:",
    dim_wilayah["kode_desa"].nunique() if "kode_desa" in dim_wilayah.columns else 0,
)
print(
    "Kode kecamatan unik:",
    dim_wilayah["kode_kec"].nunique() if "kode_kec" in dim_wilayah.columns else 0,
)
display(dim_wilayah.head(10))

#
# # 29B. Bridge Risiko Banjir → Kapanewon
#
# Karena dataset permukiman Kapanewon tidak menyediakan `kode_kec`, hubungan dibentuk melalui nama `kecamatan` pada dataset Risiko Banjir dan `wilayah` pada dataset permukiman Kapanewon yang telah dinormalisasi. Bridge ini tidak mengubah grain `risk_record_id`.
#
# ============================================================
# 29B. BRIDGE RISIKO -> KAPANEWON
# ============================================================
# Relasi ini adalah bridge berbasis nama kecamatan yang dinormalisasi.
# Bukan kode administratif resmi dan tidak digunakan untuk membuat
# hubungan spasial baru.

risk_kapanewon_bridge = risk[
    [
        c
        for c in [
            "risk_record_id",
            "kode_desa",
            "desa",
            "kode_kec",
            "kecamatan",
            "trisk",
            "skor_trisk",
        ]
        if c in risk.columns
    ]
].copy()

risk_kapanewon_bridge["key_kecamatan"] = (
    risk_kapanewon_bridge["kecamatan"].apply(normalize_region)
    if "kecamatan" in risk_kapanewon_bridge.columns
    else np.nan
)

kap_lookup = settlement_kapanewon[
    [
        c
        for c in ["wilayah", "namobj", "key_wilayah", "key_namobj"]
        if c in settlement_kapanewon.columns
    ]
].drop_duplicates()

kap_lookup_long_rows = []
for _, r in kap_lookup.iterrows():
    keys = {x for x in [r.get("key_wilayah"), r.get("key_namobj")] if pd.notna(x)}
    for key in keys:
        kap_lookup_long_rows.append(
            {
                "key_region": key,
                "wilayah_kapanewon": r.get("wilayah"),
                "namobj_kapanewon": r.get("namobj"),
            }
        )

kap_lookup_long = pd.DataFrame(kap_lookup_long_rows).drop_duplicates()

kap_key_check = (
    kap_lookup_long.groupby("key_region", dropna=False)
    .agg(
        jumlah_entitas=("wilayah_kapanewon", "nunique"),
        jumlah_nama=("namobj_kapanewon", "nunique"),
    )
    .reset_index()
)

kap_key_check["status_key"] = np.where(
    kap_key_check["key_region"].isna(),
    "MISSING_KEY",
    np.where(
        (kap_key_check["jumlah_entitas"] == 1) & (kap_key_check["jumlah_nama"] <= 1),
        "UNIQUE",
        "AMBIGU",
    ),
)

kap_lookup_valid = kap_lookup_long.merge(
    kap_key_check.loc[kap_key_check["status_key"].eq("UNIQUE"), ["key_region"]],
    on="key_region",
    how="inner",
).drop_duplicates("key_region")

risk_kapanewon_bridge = risk_kapanewon_bridge.merge(
    kap_lookup_valid,
    left_on="key_kecamatan",
    right_on="key_region",
    how="left",
    validate="many_to_one",
)

risk_kapanewon_bridge["status_match_kapanewon"] = np.where(
    risk_kapanewon_bridge["wilayah_kapanewon"].notna(), "MATCHED", "UNMATCHED"
)

risk_kapanewon_summary = (
    risk_kapanewon_bridge.groupby("status_match_kapanewon")
    .agg(
        jumlah_record=("risk_record_id", "nunique"),
        jumlah_kode_desa=("kode_desa", "nunique")
        if "kode_desa" in risk_kapanewon_bridge.columns
        else ("risk_record_id", "nunique"),
        jumlah_kapanewon=("wilayah_kapanewon", "nunique"),
    )
    .reset_index()
)

display(kap_key_check)
display(risk_kapanewon_summary)

print(
    "Key Kapanewon ambigu yang tidak digunakan :",
    int(kap_key_check["status_key"].eq("AMBIGU").sum()),
)

#
# # 29C. Coverage Berbasis Unit Wilayah
#
# Coverage dibedakan menjadi *record coverage* dan *wilayah coverage*. Hal ini mencegah jumlah `risk_record_id` digunakan sebagai pengganti jumlah kalurahan/kapanewon.
#
# ============================================================
# 29C. COVERAGE BERBASIS UNIT WILAYAH
# ============================================================
total_kalurahan = settlement_kalurahan["key_wilayah"].nunique()
matched_kalurahan = risk_bridge.loc[
    risk_bridge["status_match_kalurahan"].eq("MATCHED"), "wilayah_kalurahan"
].nunique()

total_kapanewon = settlement_kapanewon["key_wilayah"].nunique()
matched_kapanewon = risk_kapanewon_bridge.loc[
    risk_kapanewon_bridge["status_match_kapanewon"].eq("MATCHED"), "wilayah_kapanewon"
].nunique()

risk_record_total = risk["risk_record_id"].nunique()
risk_record_matched = risk_bridge.loc[
    risk_bridge["status_match_kalurahan"].eq("MATCHED"), "risk_record_id"
].nunique()

coverage_check = pd.DataFrame(
    [
        {
            "relasi": "Risiko -> Kalurahan",
            "unit": "risk_record_id",
            "total_unit_sumber": risk_record_total,
            "matched_unit": risk_record_matched,
            "coverage_persen": round(risk_record_matched / risk_record_total * 100, 2)
            if risk_record_total
            else 0,
        },
        {
            "relasi": "Risiko -> Kalurahan",
            "unit": "kalurahan",
            "total_unit_sumber": total_kalurahan,
            "matched_unit": matched_kalurahan,
            "coverage_persen": round(matched_kalurahan / total_kalurahan * 100, 2)
            if total_kalurahan
            else 0,
        },
        {
            "relasi": "Risiko -> Kapanewon",
            "unit": "kapanewon",
            "total_unit_sumber": total_kapanewon,
            "matched_unit": matched_kapanewon,
            "coverage_persen": round(matched_kapanewon / total_kapanewon * 100, 2)
            if total_kapanewon
            else 0,
        },
        {
            "relasi": "Curah Hujan -> Stasiun",
            "unit": "rainfall_record",
            "total_unit_sumber": len(rainfall),
            "matched_unit": rainfall_matched,
            "coverage_persen": round(rainfall_matched / len(rainfall) * 100, 2)
            if len(rainfall)
            else 0,
        },
    ]
)

display(coverage_check)

#
# # 29D. Referential Integrity dan Duplicate Key
#
# Pemeriksaan ini memastikan key yang digunakan dalam hubungan tidak menghasilkan *orphan record* atau duplikasi pada tabel referensi.
#
# ============================================================
# 29D. REFERENTIAL INTEGRITY
# ============================================================
referential_checks = []


def ref_check(name, condition, detail):
    referential_checks.append(
        {
            "pemeriksaan": name,
            "status": "VALID" if bool(condition) else "PERLU CEK",
            "detail": detail,
        }
    )


ref_check(
    "risk_record_id bridge -> risk",
    risk_bridge["risk_record_id"].isin(risk["risk_record_id"]).all(),
    "Seluruh risk_record_id pada bridge berasal dari tabel risiko.",
)

ref_check(
    "risk_record_id bridge kapanewon -> risk",
    risk_kapanewon_bridge["risk_record_id"].isin(risk["risk_record_id"]).all(),
    "Seluruh risk_record_id pada bridge Kapanewon berasal dari tabel risiko.",
)

ref_check(
    "kalurahan profile -> settlement",
    integrated_kalurahan_profile["key_wilayah"]
    .isin(settlement_kalurahan["key_wilayah"])
    .all(),
    "Seluruh key wilayah profile berasal dari dataset permukiman kalurahan.",
)

duplicate_key_checks = pd.DataFrame(
    [
        {
            "dataset": "dim_station",
            "key": "key_nama_stasiun",
            "jumlah_baris": len(station_dim),
            "jumlah_key_unik": station_dim["key_nama_stasiun"].nunique()
            if "key_nama_stasiun" in station_dim.columns
            else 0,
            "status": "VALID"
            if len(station_dim) == station_dim["key_nama_stasiun"].nunique()
            else "PERLU CEK",
        },
        {
            "dataset": "integrated_kalurahan_profile",
            "key": "key_wilayah",
            "jumlah_baris": len(integrated_kalurahan_profile),
            "jumlah_key_unik": integrated_kalurahan_profile["key_wilayah"].nunique(),
            "status": "VALID"
            if len(integrated_kalurahan_profile)
            == integrated_kalurahan_profile["key_wilayah"].nunique()
            else "PERLU CEK",
        },
        {
            "dataset": "dim_wilayah",
            "key": "kode_desa",
            "jumlah_baris": len(dim_wilayah),
            "jumlah_key_unik": dim_wilayah["kode_desa"].nunique()
            if "kode_desa" in dim_wilayah.columns
            else 0,
            "status": "VALID"
            if (
                "kode_desa" in dim_wilayah.columns
                and len(dim_wilayah) == dim_wilayah["kode_desa"].nunique()
            )
            else "PERLU CEK",
        },
    ]
)

referential_integrity = pd.DataFrame(referential_checks)
display(referential_integrity)
display(duplicate_key_checks)


#
# # 29E. Pemeriksaan Kesesuaian Periode
#
# Dataset memiliki cakupan waktu yang berbeda. Pemeriksaan ini tidak memaksakan kesamaan tahun, tetapi mendokumentasikan periode aktual dan irisan waktu yang tersedia.
#
# ============================================================
# 29E. PERIOD ALIGNMENT CHECK
# ============================================================
def period_info(name, df, year_col="tahun"):
    if year_col in df.columns:
        years = pd.to_numeric(df[year_col], errors="coerce").dropna().astype(int)
        return {
            "dataset": name,
            "tahun_min": int(years.min()) if not years.empty else np.nan,
            "tahun_max": int(years.max()) if not years.empty else np.nan,
            "jumlah_tahun": int(years.nunique()),
            "tahun_tersedia": ", ".join(map(str, sorted(years.unique()))),
        }
    return {
        "dataset": name,
        "tahun_min": np.nan,
        "tahun_max": np.nan,
        "jumlah_tahun": 0,
        "tahun_tersedia": "Tidak tersedia",
    }


period_check = pd.DataFrame(
    [
        period_info("Curah Hujan", rainfall),
        period_info("Permukiman Kalurahan", settlement_kalurahan_long),
        period_info("Permukiman Kapanewon", settlement_kapanewon_long),
    ]
)

# Dataset risiko tidak dipaksakan memiliki tahun apabila sumber tidak menyediakan field tahun.
risk_year_available = "tahun" in risk.columns
period_check = pd.concat(
    [
        period_check,
        pd.DataFrame(
            [
                {
                    "dataset": "Tingkat Risiko Banjir",
                    "tahun_min": pd.to_numeric(risk["tahun"], errors="coerce").min()
                    if risk_year_available
                    else np.nan,
                    "tahun_max": pd.to_numeric(risk["tahun"], errors="coerce").max()
                    if risk_year_available
                    else np.nan,
                    "jumlah_tahun": pd.to_numeric(
                        risk["tahun"], errors="coerce"
                    ).nunique()
                    if risk_year_available
                    else 0,
                    "tahun_tersedia": "Tersedia"
                    if risk_year_available
                    else "Tidak tersedia pada field tervalidasi",
                }
            ]
        ),
    ],
    ignore_index=True,
)

rain_years = (
    set(pd.to_numeric(rainfall["tahun"], errors="coerce").dropna().astype(int))
    if "tahun" in rainfall.columns
    else set()
)
kal_years = set(settlement_kalurahan_long["tahun"].dropna().astype(int))
kap_years = set(settlement_kapanewon_long["tahun"].dropna().astype(int))

period_overlap = pd.DataFrame(
    [
        {
            "pasangan": "Curah Hujan x Permukiman Kalurahan",
            "tahun_overlap": ", ".join(map(str, sorted(rain_years & kal_years)))
            or "Tidak ada",
            "status": "ADA_IRISAN" if rain_years & kal_years else "TIDAK_ADA_IRISAN",
        },
        {
            "pasangan": "Curah Hujan x Permukiman Kapanewon",
            "tahun_overlap": ", ".join(map(str, sorted(rain_years & kap_years)))
            or "Tidak ada",
            "status": "ADA_IRISAN" if rain_years & kap_years else "TIDAK_ADA_IRISAN",
        },
    ]
)

display(period_check)
display(period_overlap)

#
# # 29F. Analytical Grain dan Integration Decision Log
#
# Sebelum EDA, grain analitik dipisahkan dari grain sumber. Integrasi tidak memaksa seluruh sumber menjadi satu tabel. Dataset utama untuk EDA dipilih berdasarkan kebutuhan analisis dan tetap menjaga tabel sumber pada grain masing-masing.
#
# ============================================================
# 29F. ANALYTICAL GRAIN & DECISION LOG
# ============================================================
analytical_grain = pd.DataFrame(
    [
        {
            "dataset_analitik": "integrated_kalurahan_profile.csv",
            "grain": "1 baris = 1 kalurahan",
            "fungsi": "Profil dasar wilayah kalurahan untuk EDA",
            "siap_eda": "YA",
        },
        {
            "dataset_analitik": "settlement_kalurahan_long.csv",
            "grain": "1 baris = 1 kalurahan x tahun",
            "fungsi": "Analisis temporal luas permukiman rawan banjir",
            "siap_eda": "YA",
        },
        {
            "dataset_analitik": "settlement_kapanewon_long.csv",
            "grain": "1 baris = 1 kapanewon x tahun",
            "fungsi": "Data sumber temporal; EDA utama menggunakan subset 2020-2023",
            "siap_eda": "YA - DENGAN FILTER PERIODE",
        },
        {
            "dataset_analitik": "integrated_rainfall_station.csv",
            "grain": "1 baris = 1 id_data x periode",
            "fungsi": "Analisis curah hujan dan keterhubungan metadata stasiun",
            "siap_eda": "YA",
        },
        {
            "dataset_analitik": "integrated_risk_settlement_bridge.csv",
            "grain": "1 baris = 1 risk_record_id",
            "fungsi": "Penelusuran record risiko ke wilayah; bukan grain agregat",
            "siap_eda": "YA - UNTUK TRACEABILITY",
        },
        {
            "dataset_analitik": "integrated_risk_kapanewon_bridge.csv",
            "grain": "1 baris = 1 risk_record_id",
            "fungsi": "Penelusuran record risiko ke kapanewon; bukan grain agregat",
            "siap_eda": "YA - UNTUK TRACEABILITY",
        },
        {
            "dataset_analitik": "risk_kapanewon_eda.csv",
            "grain": "1 baris = 1 kapanewon",
            "fungsi": "Ringkasan deskriptif risiko per kapanewon",
            "siap_eda": "YA",
        },
    ]
)

decision_log = pd.DataFrame(
    [
        [
            "INT-DEC-001",
            "Curah hujan -> stasiun",
            "LEFT JOIN",
            "Semua record rainfall dipertahankan; unmatched tidak dihapus.",
        ],
        [
            "INT-DEC-002",
            "Risiko -> kalurahan",
            "BRIDGE",
            "Tidak mengubah grain risk_record_id.",
        ],
        [
            "INT-DEC-003",
            "Risiko -> kapanewon",
            "BRIDGE",
            "Pencocokan berdasarkan nama kecamatan yang dinormalisasi; tidak dianggap kode resmi.",
        ],
        [
            "INT-DEC-004",
            "Permukiman",
            "WIDE TO LONG",
            "Kolom tahun diubah menjadi baris untuk analisis temporal.",
        ],
        ["INT-DEC-005", "Missing", "PRESERVE", "Missing tidak diubah menjadi nol."],
        [
            "INT-DEC-006",
            "Multi-value risk",
            "PRESERVE",
            "Tidak memilih nilai representatif jika terdapat lebih dari satu nilai.",
        ],
        [
            "INT-DEC-007",
            "Rainfall -> kalurahan",
            "TIDAK DIPAKSA",
            "Tidak tersedia relasi administratif langsung yang tervalidasi.",
        ],
        [
            "INT-DEC-008",
            "Analytical grain",
            "DIPISAHKAN",
            "EDA menggunakan dataset sesuai grain; tidak dibuat tabel raksasa.",
        ],
    ],
    columns=["decision_id", "relasi/isu", "keputusan", "alasan"],
)

display(analytical_grain)
display(decision_log)

#
# # 29G. Integrasi Final Sebelum EDA
#
# Cell ini menyusun ulang output final setelah seluruh pemeriksaan tambahan selesai. Data Integration dianggap siap ditutup apabila seluruh pemeriksaan teknis utama lulus. Status `MATCH PARSIAL` pada suatu relasi bukan kegagalan apabila unmatched tersebut sudah dipertahankan dan didokumentasikan.
#
# ============================================================
# 29G. FINAL OUTPUT SETELAH PENGUATAN INTEGRASI
# ============================================================
OUTPUTS_FINAL = {
    "integrated_rainfall_station": rainfall_station,
    "integrated_risk_settlement_bridge": risk_bridge,
    "integrated_risk_kapanewon_bridge": risk_kapanewon_bridge,
    "integrated_kalurahan_profile": integrated_kalurahan_profile,
    "settlement_kalurahan_long": settlement_kalurahan_long,
    "settlement_kapanewon_long": settlement_kapanewon_long,
    "dim_station": station_dim,
    "dim_wilayah": dim_wilayah,
    "risk_summary_kalurahan": risk_summary,
    "integration_relationship_check": relationship_check,
    "integration_coverage_check": coverage_check,
    "integration_referential_integrity": referential_integrity,
    "integration_duplicate_key_check": duplicate_key_checks,
    "integration_period_check": period_check,
    "integration_period_overlap": period_overlap,
    "integration_analytical_grain": analytical_grain,
    "integration_decision_log": decision_log,
    "integration_post_check": post_integration_check,
}

output_paths = {}
for name, df in OUTPUTS_FINAL.items():
    path = INTEGRATED_DIR / f"{name}.csv"
    df.to_csv(path, index=False, encoding="utf-8-sig")
    output_paths[name] = path
    print(f"✓ {name:<45} {len(df):>6} baris -> {path.name}")

# Data dictionary dan lineage akan diperbarui setelah cell berikutnya.

# ============================================================
# 29H. UPDATE DATA DICTIONARY & LINEAGE
# ============================================================
integration_dictionary_final = pd.DataFrame(
    [
        [
            "integrated_rainfall_station.csv",
            "id_data + periode",
            "Curah hujan dengan metadata stasiun",
            "LEFT JOIN; unmatched dipertahankan",
        ],
        [
            "integrated_risk_settlement_bridge.csv",
            "risk_record_id",
            "Bridge risiko -> kalurahan",
            "Bridge hanya menggunakan key wilayah unik; key ambigu tidak dipasangkan",
        ],
        [
            "integrated_risk_kapanewon_bridge.csv",
            "risk_record_id",
            "Bridge risiko -> kapanewon",
            "Nama kecamatan dinormalisasi; key ambigu tidak dipasangkan; bukan kode resmi",
        ],
        [
            "integrated_kalurahan_profile.csv",
            "1 baris per kalurahan",
            "Profil wilayah untuk EDA",
            "Tidak melakukan scoring",
        ],
        [
            "settlement_kalurahan_long.csv",
            "wilayah + tahun",
            "Analisis temporal permukiman kalurahan",
            "Missing dipertahankan",
        ],
        [
            "settlement_kapanewon_long.csv",
            "wilayah + tahun",
            "Analisis temporal permukiman kapanewon",
            "Missing dipertahankan",
        ],
        [
            "dim_station.csv",
            "1 baris per stasiun",
            "Referensi lokasi stasiun",
            "Hanya key stasiun unik digunakan untuk JOIN",
        ],
        [
            "dim_wilayah.csv",
            "kode_desa",
            "Referensi wilayah administratif yang tersedia pada data risiko",
            "Berasal dari dataset risiko",
        ],
        [
            "risk_summary_kalurahan.csv",
            "1 baris per kalurahan matched",
            "Ringkasan variasi risiko",
            "Multi-value tidak dipilih secara arbitrer",
        ],
        [
            "integration_coverage_check.csv",
            "1 baris per relasi/unit",
            "Coverage record dan wilayah",
            "Memisahkan record coverage dan wilayah coverage",
        ],
        [
            "integration_referential_integrity.csv",
            "1 baris per pemeriksaan",
            "Validasi referential integrity",
            "Mendeteksi orphan/reference issue",
        ],
        [
            "integration_duplicate_key_check.csv",
            "1 baris per dataset-key",
            "Validasi unique key setelah integrasi",
            "Mendeteksi duplikasi key",
        ],
        [
            "integration_period_check.csv",
            "1 baris per dataset",
            "Dokumentasi cakupan tahun",
            "Tidak memaksakan kesamaan periode",
        ],
        [
            "integration_period_overlap.csv",
            "1 baris per pasangan dataset",
            "Irisan periode untuk analisis",
            "Dasar pemilihan periode EDA",
        ],
        [
            "integration_analytical_grain.csv",
            "1 baris per dataset analitik",
            "Definisi grain sebelum EDA",
            "EDA mengikuti grain masing-masing",
        ],
        [
            "integration_decision_log.csv",
            "1 baris per keputusan integrasi",
            "Audit keputusan integrasi",
            "Menjelaskan alasan setiap keputusan",
        ],
    ],
    columns=["output", "grain", "fungsi", "aturan"],
)

integration_lineage_final = pd.DataFrame(
    [
        [
            "INT-001",
            "rainfall_master_validated + sebaran_stasiun_validated",
            "integrated_rainfall_station.csv",
            "LEFT JOIN key_nama_stasiun",
            "Unmatched dipertahankan; key stasiun ambigu tidak dipasangkan",
        ],
        [
            "INT-002",
            "tingkat_risiko_banjir_validated + permukiman_kalurahan_validated",
            "integrated_risk_settlement_bridge.csv",
            "Bridge nama wilayah ter-normalisasi",
            "risk_record_id dipertahankan; key ambigu tidak dipasangkan",
        ],
        [
            "INT-003",
            "tingkat_risiko_banjir_validated + permukiman_kapanewon_validated",
            "integrated_risk_kapanewon_bridge.csv",
            "Bridge nama kecamatan ter-normalisasi",
            "Tidak dianggap sebagai kode resmi",
        ],
        [
            "INT-004",
            "permukiman_kalurahan_validated",
            "settlement_kalurahan_long.csv",
            "Wide-to-long tahun",
            "Missing dipertahankan",
        ],
        [
            "INT-005",
            "permukiman_kapanewon_validated",
            "settlement_kapanewon_long.csv",
            "Wide-to-long tahun",
            "Missing dipertahankan",
        ],
        [
            "INT-006",
            "tingkat_risiko_banjir_validated",
            "dim_wilayah.csv",
            "Deduplicate referensi wilayah",
            "Sumber referensi berasal dari data risiko",
        ],
        [
            "INT-007",
            "seluruh output integrasi",
            "integration_*_check.csv",
            "Post-integration validation",
            "Tidak mengubah nilai sumber",
        ],
    ],
    columns=["lineage_id", "input", "output", "transformasi", "aturan"],
)

integration_dictionary_final.to_csv(
    INTEGRATED_DIR / "integration_data_dictionary.csv",
    index=False,
    encoding="utf-8-sig",
)
integration_lineage_final.to_csv(
    INTEGRATED_DIR / "integration_lineage.csv", index=False, encoding="utf-8-sig"
)

# Registry selalu dibuat agar pipeline dapat dilacak.
integration_registry = pd.DataFrame(
    [
        [
            "INT-001",
            "integrated_rainfall_station.csv",
            "Rainfall + station",
            "Data Integration",
        ],
        [
            "INT-002",
            "integrated_risk_settlement_bridge.csv",
            "Risk -> Kalurahan bridge",
            "Data Integration",
        ],
        [
            "INT-003",
            "integrated_risk_kapanewon_bridge.csv",
            "Risk -> Kapanewon bridge",
            "Data Integration",
        ],
        [
            "INT-004",
            "settlement_kalurahan_long.csv",
            "Settlement Kalurahan long",
            "Data Integration",
        ],
        [
            "INT-005",
            "settlement_kapanewon_long.csv",
            "Settlement Kapanewon long",
            "Data Integration",
        ],
        ["INT-006", "dim_station.csv", "Station dimension", "Data Integration"],
        [
            "INT-007",
            "dim_wilayah.csv",
            "Wilayah reference from risk",
            "Data Integration",
        ],
        [
            "EDA-PREP-001",
            "risk_kapanewon_eda.csv",
            "Risk summary per Kapanewon",
            "Analytical Preparation",
        ],
        [
            "EDA-PREP-002",
            "risk_kapanewon_class_distribution.csv",
            "Risk class distribution",
            "Analytical Preparation",
        ],
        [
            "EDA-PREP-003",
            "station_spatial_detail.csv",
            "Station spatial quality",
            "Analytical Preparation",
        ],
        [
            "EDA-PREP-004",
            "settlement_kapanewon_eda.csv",
            "Settlement EDA subset 2020-2023",
            "Analytical Preparation",
        ],
    ],
    columns=["id", "dataset", "deskripsi", "tahap"],
)

integration_registry.to_csv(
    INTEGRATED_DIR / "integration_analysis_registry.csv",
    index=False,
    encoding="utf-8-sig",
)

print("✓ Data Dictionary final diperbarui.")
print("✓ Data Lineage final diperbarui.")
print("✓ Analysis Registry final dibuat.")

#
# # 29I. Analytical Preparation Sebelum EDA
#
# Tahap ini **bukan mengulang Data Integration**. Tahap ini menutup gap yang ditemukan pada pemeriksaan integrasi agar output memiliki grain analitik yang jelas sebelum EDA.
#
# Penyesuaian yang dilakukan:
# 1. Risiko Banjir → Kapanewon: dibuat agregasi deskriptif pada grain **1 baris = 1 kapanewon** tanpa memilih kelas risiko secara arbitrer.
# 2. Curah hujan → Stasiun: status integrasi dipisahkan dari **kualitas spasial**, sehingga `MATCHED` tanpa geometry tidak dianggap sebagai stasiun spasial valid.
# 3. Permukiman Kapanewon: dibuat subset analisis **2020–2023** untuk tren/ringkasan temporal. Data asli tetap dipertahankan dan missing tidak diubah menjadi nol.
#
# Output tahap ini menjadi **analytical input untuk EDA**, sedangkan output integrasi asli tetap disimpan.
#
# ============================================================
# 29I-1. AGREGASI DESKRIPTIF RISIKO -> KAPANEWON
# ============================================================
# Tujuan: menyediakan grain analitik 1 baris = 1 kapanewon.
# Tidak memilih satu kelas risiko sebagai "representatif" secara arbitrer.

risk_kap_eda = risk_kapanewon_bridge.copy()

if "kecamatan" not in risk_kap_eda.columns:
    raise KeyError("Kolom 'kecamatan' tidak ditemukan pada risk_kapanewon_bridge.")

risk_kap_eda["key_kapanewon"] = risk_kap_eda["kecamatan"].apply(normalize_region)

if "skor_trisk" in risk_kap_eda.columns:
    risk_kap_eda["skor_trisk_numeric"] = pd.to_numeric(
        risk_kap_eda["skor_trisk"], errors="coerce"
    )
else:
    risk_kap_eda["skor_trisk_numeric"] = np.nan

risk_kapanewon_eda = (
    risk_kap_eda.dropna(subset=["key_kapanewon"])
    .groupby("key_kapanewon", as_index=False)
    .agg(
        kapanewon=("kecamatan", "first"),
        risk_record_count=("risk_record_id", "nunique"),
        kalurahan_count=("desa", "nunique")
        if "desa" in risk_kap_eda.columns
        else ("risk_record_id", "nunique"),
        skor_trisk_mean=("skor_trisk_numeric", "mean"),
        skor_trisk_median=("skor_trisk_numeric", "median"),
        skor_trisk_min=("skor_trisk_numeric", "min"),
        skor_trisk_max=("skor_trisk_numeric", "max"),
        skor_trisk_unique=("skor_trisk", "nunique")
        if "skor_trisk" in risk_kap_eda.columns
        else ("risk_record_id", "size"),
        trisk_unique=("trisk", "nunique")
        if "trisk" in risk_kap_eda.columns
        else ("risk_record_id", "size"),
    )
)

risk_kapanewon_eda["status_grain_eda"] = "READY_GRAIN_KAPANEWON"
risk_kapanewon_eda["catatan"] = (
    "Agregasi deskriptif untuk EDA; bukan bobot resmi dan bukan pemilihan kelas risiko representatif."
)

# Distribusi kelas risiko dipisahkan agar informasi multi-kelas tidak hilang.
if "trisk" in risk_kap_eda.columns:
    risk_kapanewon_class_distribution = (
        risk_kap_eda.dropna(subset=["key_kapanewon", "trisk"])
        .groupby(["key_kapanewon", "kecamatan", "trisk"], as_index=False)
        .agg(jumlah_record=("risk_record_id", "nunique"))
    )
else:
    risk_kapanewon_class_distribution = pd.DataFrame(
        columns=["key_kapanewon", "kecamatan", "trisk", "jumlah_record"]
    )

display(risk_kapanewon_eda)
display(risk_kapanewon_class_distribution.head(20))

print("Jumlah kapanewon pada grain EDA:", len(risk_kapanewon_eda))

#
# ## 29J. Kualitas Spasial Stasiun Curah Hujan
#
# `MATCHED` menunjukkan nama stasiun berhasil dicocokkan. Itu **tidak otomatis berarti geometry tersedia**.
#
# Karena itu dibuat status terpisah:
# - `MATCHED_SPATIAL` = nama cocok + geometry tersedia.
# - `MATCHED_NONSPATIAL` = nama cocok tetapi geometry kosong.
# - `UNMATCHED` = nama stasiun tidak berhasil dicocokkan.
#
# Tidak ada record yang dihapus.
#
# ============================================================
# 29J. STATION SPATIAL QUALITY
# ============================================================
station_quality = rainfall_station.copy()

geom_col = next(
    (
        c
        for c in ["geometry", "geom", "geometry_station", "geom_station"]
        if c in station_quality.columns
    ),
    None,
)

if geom_col is None:
    station_quality["geometry_tersedia"] = False
else:
    station_quality["geometry_tersedia"] = station_quality[geom_col].notna()

station_quality["status_kualitas_spasial"] = np.select(
    [
        station_quality["status_integrasi_stasiun"].eq("MATCHED")
        & station_quality["geometry_tersedia"],
        station_quality["status_integrasi_stasiun"].eq("MATCHED")
        & ~station_quality["geometry_tersedia"],
        station_quality["status_integrasi_stasiun"].eq("UNMATCHED"),
    ],
    [
        "MATCHED_SPATIAL",
        "MATCHED_NONSPATIAL",
        "UNMATCHED",
    ],
    default="PERLU_CEK",
)

station_spatial_quality = (
    station_quality.groupby(
        ["key_nama_stasiun", "status_integrasi_stasiun", "status_kualitas_spasial"],
        dropna=False,
    )
    .size()
    .reset_index(name="jumlah_record")
)

station_spatial_detail = station_quality[
    [
        c
        for c in [
            "id_data",
            "nama_data",
            "nama_stasiun_terpetakan",
            "key_nama_stasiun",
            "status_integrasi_stasiun",
            "status_kualitas_spasial",
            "geometry_tersedia",
        ]
        if c in station_quality.columns
    ]
].drop_duplicates()

display(station_spatial_quality)
display(station_spatial_detail.head(30))

print(
    "Record MATCHED tetapi geometry kosong:",
    int(station_quality["status_kualitas_spasial"].eq("MATCHED_NONSPATIAL").sum()),
)

#
# ## 29K. Periode Analisis Permukiman Kapanewon
#
# Data sumber tetap dipertahankan apa adanya. Untuk EDA temporal digunakan subset **2020–2023** karena:
# - 2016–2019 tidak memiliki nilai terisi pada dataset permukiman yang dianalisis.
# - Tahun 2024 memiliki sebagian nilai missing pada level kapanewon.
#
# Missing tidak dikonversi menjadi `0`. Tahun 2024 tetap tersedia pada output integrasi asli untuk kebutuhan dokumentasi/analisis lanjutan.
#
# ============================================================
# 29K. EDA PERIOD PREPARATION
# ============================================================
settlement_kapanewon_eda = settlement_kapanewon_long.copy()

if "tahun" not in settlement_kapanewon_eda.columns:
    raise KeyError("Kolom 'tahun' tidak ditemukan pada settlement_kapanewon_long.")

settlement_kapanewon_eda["tahun"] = pd.to_numeric(
    settlement_kapanewon_eda["tahun"], errors="coerce"
).astype("Int64")

PERIODE_EDA = [2020, 2021, 2022, 2023]

settlement_kapanewon_eda = settlement_kapanewon_eda[
    settlement_kapanewon_eda["tahun"].isin(PERIODE_EDA)
].copy()

settlement_kapanewon_eda["status_periode_eda"] = "PERIODE_UTAMA_2020_2023"
settlement_kapanewon_eda["catatan"] = (
    "Subset EDA; data integrasi asli tidak dihapus atau diubah."
)

period_summary_eda = (
    settlement_kapanewon_eda.groupby("tahun", dropna=False)
    .size()
    .reset_index(name="jumlah_record")
)

display(period_summary_eda)
print("Periode EDA permukiman kapanewon:", PERIODE_EDA)
print("Record subset EDA:", len(settlement_kapanewon_eda))

#
# ## 29L. Analytical Grain Final dan EDA Readiness
#
# Daftar `siap_eda` diperbarui agar tidak lagi menyatakan `settlement_kapanewon_long.csv` siap dipakai tanpa konteks periode dan agar `integrated_risk_kapanewon_bridge.csv` dibedakan dari tabel agregat EDA.
#
# **Prinsip:** bridge tetap digunakan untuk penelusuran, sedangkan tabel agregat digunakan ketika analisis membutuhkan grain kapanewon.
#
# ============================================================
# 29L. FINAL ANALYTICAL GRAIN & EDA READINESS
# ============================================================
analytical_grain_final = pd.DataFrame(
    [
        [
            "integrated_kalurahan_profile.csv",
            "1 baris = 1 kalurahan",
            "Profil wilayah",
            "YA",
        ],
        [
            "settlement_kalurahan_long.csv",
            "1 baris = 1 kalurahan x tahun",
            "Temporal permukiman",
            "YA",
        ],
        [
            "settlement_kapanewon_long.csv",
            "1 baris = 1 kapanewon x tahun",
            "Data sumber temporal; gunakan subset EDA 2020-2023",
            "YA - DENGAN FILTER PERIODE",
        ],
        [
            "settlement_kapanewon_eda.csv",
            "1 baris = 1 kapanewon x tahun, 2020-2023",
            "Input EDA temporal",
            "YA",
        ],
        [
            "integrated_rainfall_station.csv",
            "1 baris = 1 id_data x periode",
            "Curah hujan + metadata stasiun",
            "YA - DENGAN CEK SPASIAL",
        ],
        [
            "station_spatial_detail.csv",
            "1 baris = 1 kombinasi id_data/stasiun terpetakan",
            "Kualitas spasial stasiun",
            "YA",
        ],
        [
            "integrated_risk_settlement_bridge.csv",
            "1 baris = 1 risk_record_id",
            "Traceability risiko -> kalurahan",
            "YA - BUKAN GRAIN AGREGAT",
        ],
        [
            "integrated_risk_kapanewon_bridge.csv",
            "1 baris = 1 risk_record_id",
            "Traceability risiko -> kapanewon",
            "YA - BUKAN GRAIN AGREGAT",
        ],
        [
            "risk_kapanewon_eda.csv",
            "1 baris = 1 kapanewon",
            "Ringkasan deskriptif risiko per kapanewon",
            "YA",
        ],
        [
            "risk_kapanewon_class_distribution.csv",
            "1 baris = 1 kapanewon x kelas risiko",
            "Distribusi kelas risiko",
            "YA",
        ],
    ],
    columns=["dataset_analitik", "grain", "fungsi", "siap_eda"],
)

eda_readiness = pd.DataFrame(
    [
        ["Agregasi risiko -> kapanewon tersedia", not risk_kapanewon_eda.empty],
        [
            "Distribusi kelas risiko per kapanewon tersedia",
            not risk_kapanewon_class_distribution.empty,
        ],
        ["Kualitas spasial stasiun terdokumentasi", not station_spatial_detail.empty],
        [
            "Subset periode permukiman 2020-2023 tersedia",
            not settlement_kapanewon_eda.empty,
        ],
        ["Data asli integrasi tetap dipertahankan", True],
    ],
    columns=["pemeriksaan", "status"],
)

display(analytical_grain_final)
display(eda_readiness)

#
# ## 29M. Export Analytical Preparation
#
# Output berikut ditempatkan di `04_INTEGRATED_DATA` sebagai **analytical preparation**, bukan sebagai pengganti data raw/validated/integrated.
#
# ============================================================
# 29M. EXPORT ANALYTICAL PREPARATION
# ============================================================
EDA_PREP_OUTPUTS = {
    "risk_kapanewon_eda": risk_kapanewon_eda,
    "risk_kapanewon_class_distribution": risk_kapanewon_class_distribution,
    "station_spatial_quality": station_spatial_quality,
    "station_spatial_detail": station_spatial_detail,
    "settlement_kapanewon_eda": settlement_kapanewon_eda,
    "settlement_kapanewon_eda_period_summary": period_summary_eda,
    "integration_analytical_grain_final": analytical_grain_final,
    "integration_eda_readiness": eda_readiness,
}

eda_prep_paths = {}
for name, df in EDA_PREP_OUTPUTS.items():
    p = INTEGRATED_DIR / f"{name}.csv"
    df.to_csv(p, index=False, encoding="utf-8-sig")
    eda_prep_paths[name] = p
    print(f"✓ {name:<45} {len(df):>6} baris -> {p.name}")

# Registry analisis tambahan bersifat dokumentatif.
# Jika registry utama tersedia, gabungkan. Jika tidak tersedia, jangan
# menggagalkan proses integrasi karena output analytical preparation
# sudah tersimpan pada file CSV masing-masing.
registry_tambahan = pd.DataFrame(
    [
        [
            "EDA-PREP-001",
            "risk_kapanewon_eda.csv",
            "Grain 1 kapanewon untuk EDA deskriptif",
            "Data Integration -> EDA",
        ],
        [
            "EDA-PREP-002",
            "risk_kapanewon_class_distribution.csv",
            "Distribusi kelas risiko per kapanewon",
            "Data Integration -> EDA",
        ],
        [
            "EDA-PREP-003",
            "station_spatial_detail.csv",
            "Status kualitas spasial stasiun",
            "Data Integration -> EDA",
        ],
        [
            "EDA-PREP-004",
            "settlement_kapanewon_eda.csv",
            "Subset periode 2020-2023",
            "Data Integration -> EDA",
        ],
    ],
    columns=["id", "dataset", "deskripsi", "alur"],
)

if "analysis_link_registry" in globals() and isinstance(
    analysis_link_registry, pd.DataFrame
):
    try:
        cols = list(analysis_link_registry.columns[:4])
        if len(cols) == 4:
            registry_tambahan.columns = cols
            analysis_link_registry = pd.concat(
                [analysis_link_registry, registry_tambahan], ignore_index=True
            ).drop_duplicates()
            analysis_link_registry.to_csv(
                INTEGRATED_DIR / "analysis_link_registry.csv",
                index=False,
                encoding="utf-8-sig",
            )
            print("✓ Analysis link registry diperbarui.")
        else:
            print("Registry utama tersedia tetapi strukturnya tidak sesuai; dilewati.")
    except Exception as e:
        print("Registry tambahan dilewati:", e)
else:
    print(
        "Registry utama tidak tersedia; output analytical preparation tetap tersimpan."
    )

# ============================================================
# FINAL INTEGRATION + EDA READINESS QUALITY GATE
# ============================================================
risk_unique_input = risk["risk_record_id"].nunique()

final_checks = {
    "Semua input validated tersedia": not bool(missing_inputs),
    "Rainfall tidak kehilangan record": len(rainfall_station) == len(rainfall),
    "Risk record ID input unik": risk_unique_input == len(risk),
    "Risk record ID bridge Kalurahan terjaga": risk_bridge["risk_record_id"].nunique()
    == risk_unique_input,
    "Risk record ID bridge Kapanewon terjaga": risk_kapanewon_bridge[
        "risk_record_id"
    ].nunique()
    == risk_unique_input,
    "Seluruh wilayah Kalurahan dipertahankan": len(integrated_kalurahan_profile)
    == len(settlement_kalurahan),
    "Referential integrity lulus": referential_integrity["status"].eq("VALID").all(),
    "Unique key utama lulus": duplicate_key_checks["status"].eq("VALID").all(),
    "Coverage terdokumentasi": not coverage_check.empty,
    "Period alignment terdokumentasi": not period_check.empty
    and not period_overlap.empty,
    "Analytical grain terdokumentasi": not analytical_grain.empty,
    "Settlement grain valid": settlement_grain_check["status"].eq("VALID").all(),
    "Analytical preparation risiko Kapanewon tersedia": not risk_kapanewon_eda.empty,
    "Distribusi kelas risiko tersedia": not risk_kapanewon_class_distribution.empty,
    "Kualitas spasial stasiun terdokumentasi": not station_spatial_detail.empty,
    "Subset periode permukiman tersedia": not settlement_kapanewon_eda.empty,
    "Decision log tersedia": not decision_log.empty,
    "Analysis registry tersedia": (
        INTEGRATED_DIR / "integration_analysis_registry.csv"
    ).exists(),
    "Output CSV final tersedia": all(p.exists() for p in output_paths.values()),
    "Output analytical preparation tersedia": all(
        p.exists() for p in eda_prep_paths.values()
    ),
    "Data Dictionary final tersedia": (
        INTEGRATED_DIR / "integration_data_dictionary.csv"
    ).exists(),
    "Data Lineage final tersedia": (
        INTEGRATED_DIR / "integration_lineage.csv"
    ).exists(),
}

final_gate = pd.DataFrame(
    [{"pemeriksaan": k, "status": bool(v)} for k, v in final_checks.items()]
)

display(final_gate)

integration_pass = final_gate["status"].all()

print(
    "\nFINAL STATUS:",
    "DATA INTEGRATION SELESAI — ANALYTICAL PREPARATION SIAP — DAPAT DILANJUTKAN KE EDA"
    if integration_pass
    else "PERLU PERBAIKAN",
)

if not integration_pass:
    display(final_gate[~final_gate["status"]])

# ============================================================
# 31. EXPORT REPORT DATA INTEGRATION FINAL
# ============================================================
report_path = INTEGRATION_DIR / "Data_Integration_Bantul_Flood_Intelligence_FINAL.xlsx"

with pd.ExcelWriter(report_path, engine="openpyxl") as writer:
    input_check.to_excel(writer, sheet_name="01_Input Check", index=False)
    grain_check.to_excel(writer, sheet_name="02_Grain Check", index=False)
    station_match_summary.to_excel(writer, sheet_name="03_Station Match", index=False)
    bridge_summary.to_excel(writer, sheet_name="04_Risk Kalurahan Match", index=False)
    risk_kapanewon_summary.to_excel(
        writer, sheet_name="05_Risk Kapanewon Match", index=False
    )
    risk_summary.to_excel(writer, sheet_name="06_Risk Summary", index=False)
    relationship_check.to_excel(writer, sheet_name="07_Relationship", index=False)
    coverage_check.to_excel(writer, sheet_name="08_Coverage", index=False)
    referential_integrity.to_excel(
        writer, sheet_name="09_Referential Integrity", index=False
    )
    duplicate_key_checks.to_excel(writer, sheet_name="10_Duplicate Key", index=False)
    period_check.to_excel(writer, sheet_name="11_Period Check", index=False)
    period_overlap.to_excel(writer, sheet_name="12_Period Overlap", index=False)
    analytical_grain.to_excel(writer, sheet_name="13_Analytical Grain", index=False)
    decision_log.to_excel(writer, sheet_name="14_Decision Log", index=False)
    post_integration_check.to_excel(writer, sheet_name="15_Post Check", index=False)
    integration_dictionary_final.to_excel(
        writer, sheet_name="16_Data Dictionary", index=False
    )
    integration_lineage_final.to_excel(
        writer, sheet_name="17_Data Lineage", index=False
    )
    final_gate.to_excel(writer, sheet_name="18_Final Quality Gate", index=False)
    dim_wilayah.head(1000).to_excel(writer, sheet_name="19_Dim Wilayah", index=False)
    integrated_kalurahan_profile.head(1000).to_excel(
        writer, sheet_name="20_Kalurahan Sample", index=False
    )

print("✓ Report Data Integration final:", report_path)

# ============================================================
# 32. RINGKASAN HASIL FINAL
# ============================================================
summary = pd.DataFrame(
    [
        ["Rainfall input", len(rainfall)],
        ["Rainfall setelah integrasi stasiun", len(rainfall_station)],
        ["Rainfall matched stasiun", rainfall_matched],
        ["Risk input", len(risk)],
        ["Risk bridge Kalurahan", len(risk_bridge)],
        ["Risk bridge Kapanewon", len(risk_kapanewon_bridge)],
        ["Risk record matched Kalurahan", risk_record_matched],
        ["Kalurahan matched", matched_kalurahan],
        ["Total Kalurahan", total_kalurahan],
        ["Kapanewon matched", matched_kapanewon],
        ["Total Kapanewon", total_kapanewon],
        ["Kalurahan input", len(settlement_kalurahan)],
        ["Kapanewon input", len(settlement_kapanewon)],
        ["Station input", len(station_dim)],
        ["Key stasiun ambigu", int(station_key_check["status_key"].eq("AMBIGU").sum())],
        ["Key Kalurahan ambigu", int(kal_key_check["status_key"].eq("AMBIGU").sum())],
        ["Key Kapanewon ambigu", int(kap_key_check["status_key"].eq("AMBIGU").sum())],
        [
            "Final Quality Gate",
            "LULUS — SIAP KE EDA" if integration_pass else "PERLU PERBAIKAN",
        ],
        ["Output folder", str(INTEGRATED_DIR)],
    ],
    columns=["Indikator", "Hasil"],
)

display(summary)

print("\nData Integration final selesai.")
print(
    "Jika Final Quality Gate = LULUS — SIAP KE EDA, "
    "tahap berikutnya adalah Exploratory Data Analysis."
)

#
# # Kesimpulan Tahap Data Integration
#
# Setelah penguatan integrasi dan *analytical preparation*, pipeline memiliki dua lapisan yang jelas:
#
# 1. **Data Integration**: membangun hubungan antar sumber tanpa memaksakan seluruh dataset ke satu tabel.
# 2. **Analytical Preparation**: menyiapkan grain yang memang dibutuhkan EDA tanpa mengubah data sumber/integrasi.
#
# Penyesuaian sebelum EDA telah didokumentasikan:
# - risiko banjir pada bridge Kapanewon tetap berada pada grain `risk_record_id`, sedangkan `risk_kapanewon_eda.csv` menyediakan grain **1 kapanewon** untuk analisis deskriptif;
# - kualitas spasial stasiun dibedakan antara `MATCHED_SPATIAL`, `MATCHED_NONSPATIAL`, dan `UNMATCHED`;
# - `settlement_kapanewon_eda.csv` menggunakan periode analisis **2020–2023**, sementara data integrasi asli tetap dipertahankan;
# - Data Dictionary, Data Lineage, key checks, referential integrity, coverage, period check, dan decision log tetap menjadi bagian dari keterlacakan.
#
# **Jika seluruh Final Quality Gate berstatus `True`, Data Integration secara struktural selesai dan proyek dapat dilanjutkan ke tahap EDA.**
#
# Catatan: status tersebut tetap harus dikonfirmasi setelah notebook dijalankan pada environment/Google Drive proyek.
#
