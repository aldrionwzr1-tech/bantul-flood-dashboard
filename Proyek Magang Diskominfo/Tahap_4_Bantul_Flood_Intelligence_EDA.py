#!/usr/bin/env python
"""Locally executable Python export of Tahap_4_Bantul_Flood_Intelligence_EDA.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

#
# # BANTUL FLOOD INTELLIGENCE
# ## Exploratory Data Analysis (EDA) — FINAL TANPA ERROR
#
# **Project:** Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics System
#
# Notebook ini adalah tahap EDA setelah **Data Integration + Analytical Preparation**.
#
# ### Perbaikan utama versi ini
# - Tidak mengunci path proyek secara buta.
# - Otomatis mencari folder `04_INTEGRATED_DATA` di Google Drive.
# - Menggunakan output yang benar-benar dibuat oleh notebook Data Integration.
# - Tidak menggunakan `raise FileNotFoundError` untuk masalah path/input; status ditampilkan secara aman.
# - Parser angka menangani format Indonesia seperti `1.537,00`, angka biasa, `-`, `n/a`, dan nilai kosong.
# - Grain permukiman menggunakan `key_wilayah + tahun`, sesuai output integrasi.
# - Analisis permukiman memakai nilai `luas_permukiman_raw`.
# - Data 2024 tetap dipertahankan sebagai review completeness dan tidak dipaksakan menjadi data lengkap.
# - Tidak menggunakan TOPSIS, ranking prioritas, atau prediksi banjir.
# - Missing value tidak diubah menjadi nol.
#
# 1. LIBRARY DAN AUTO-CONFIGURATION
from pathlib import Path
import os
import re
import warnings
import numpy as np
import pandas as pd
import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt

warnings.filterwarnings("ignore")
pd.set_option("display.max_columns", 100)
pd.set_option("display.width", 180)

try:
    from IPython.display import display
except Exception:
    pass

# Mount Google Drive jika notebook dijalankan di Colab.
COLAB_READY = False

REQUIRED_FILES = [
    "integrated_rainfall_station.csv",
    "integrated_kalurahan_profile.csv",
    "settlement_kalurahan_long.csv",
    "settlement_kapanewon_long.csv",
    "risk_kapanewon_eda.csv",
    "risk_kapanewon_class_distribution.csv",
    "station_spatial_detail.csv",
    "settlement_kapanewon_eda.csv",
]


def cari_folder_integrasi():
    # Kandidat utama sesuai notebook Data Integration.
    candidates = [Path(__file__).resolve().parent / "04_INTEGRATED_DATA"]

    for p in candidates:
        if p.is_dir():
            jumlah = sum((p / f).exists() for f in REQUIRED_FILES)
            if jumlah > 0:
                return p

    # Fallback: cari folder yang benar-benar berisi output Data Integration.
    roots = []

    # Mode lokal/non-Colab, berguna untuk pengujian.
    roots.extend(
        [
            Path("/mnt/data"),
            Path.cwd(),
        ]
    )

    kandidat_terbaik = None
    skor_terbaik = -1

    for root in roots:
        if not root.exists():
            continue
        try:
            for file_rain in root.rglob("integrated_rainfall_station.csv"):
                folder = file_rain.parent
                skor = sum((folder / f).exists() for f in REQUIRED_FILES)
                if skor > skor_terbaik:
                    skor_terbaik = skor
                    kandidat_terbaik = folder
                if skor == len(REQUIRED_FILES):
                    return folder
        except Exception as e:
            print(f"Catatan pencarian path pada {root}: {e}")

    return kandidat_terbaik


INTEGRATED_DIR = cari_folder_integrasi()

if INTEGRATED_DIR is not None:
    PROJECT_ROOT = INTEGRATED_DIR.parent
    EDA_DIR = PROJECT_ROOT / "05_ANALYSIS" / "EDA"
    EDA_DIR.mkdir(parents=True, exist_ok=True)
else:
    PROJECT_ROOT = None
    EDA_DIR = Path.cwd() / "EDA_OUTPUT"
    EDA_DIR.mkdir(parents=True, exist_ok=True)

print("=" * 100)
print("AUTO PATH DETECTION")
print("=" * 100)
print("Colab/Drive aktif :", COLAB_READY)
print("PROJECT_ROOT      :", PROJECT_ROOT)
print("INTEGRATED_DIR    :", INTEGRATED_DIR)
print("EDA_DIR           :", EDA_DIR)

# 2. INPUT QUALITY GATE — TANPA ERROR PATH
datasets = {}
input_status_rows = []

if INTEGRATED_DIR is None:
    print("STATUS INPUT: FOLDER 04_INTEGRATED_DATA BELUM DITEMUKAN.")
    print(
        "Jalankan notebook Data Integration terlebih dahulu, lalu Run All notebook EDA ini."
    )
else:
    for filename in REQUIRED_FILES:
        path = INTEGRATED_DIR / filename
        exists = path.exists()
        input_status_rows.append(
            {"file": filename, "tersedia": exists, "path": str(path)}
        )

    input_status = pd.DataFrame(input_status_rows)
    display(input_status)

    # Baca semua file yang tersedia; file yang belum tersedia tidak membuat notebook crash.
    for filename in REQUIRED_FILES:
        path = INTEGRATED_DIR / filename
        key = Path(filename).stem
        if path.exists():
            try:
                datasets[key] = pd.read_csv(
                    path, encoding="utf-8-sig", low_memory=False
                )
            except UnicodeDecodeError:
                datasets[key] = pd.read_csv(path, encoding="utf-8", low_memory=False)
            except Exception as e:
                print(f"Gagal membaca {filename}: {e}")

print("\nJumlah dataset yang berhasil dibaca:", len(datasets))
for k, df in datasets.items():
    print(f"- {k:<45} {len(df):>7} baris x {len(df.columns):>3} kolom")

INPUT_READY = all(name in datasets for name in [Path(f).stem for f in REQUIRED_FILES])

print("\nINPUT_READY =", INPUT_READY)
if not INPUT_READY:
    print(
        "Notebook tidak dihentikan dengan exception. Setelah Data Integration selesai, jalankan ulang Run All."
    )


# 3. ALIAS DATASET DAN HELPER FUNCTION
def get_df(stem):
    return datasets.get(stem, pd.DataFrame()).copy()


rainfall = get_df("integrated_rainfall_station")
kalurahan = get_df("integrated_kalurahan_profile")
sett_kal = get_df("settlement_kalurahan_long")
sett_kap = get_df("settlement_kapanewon_long")
risk_kap = get_df("risk_kapanewon_eda")
risk_class = get_df("risk_kapanewon_class_distribution")
station_quality = get_df("station_spatial_detail")
sett_kap_eda = get_df("settlement_kapanewon_eda")

datasets_for_profile = {
    "rainfall": rainfall,
    "kalurahan": kalurahan,
    "settlement_kalurahan": sett_kal,
    "settlement_kapanewon": sett_kap,
    "risk_kapanewon": risk_kap,
    "risk_class": risk_class,
    "station_quality": station_quality,
    "settlement_kapanewon_eda": sett_kap_eda,
}


def cari_kolom(df, candidates):
    if df is None or df.empty:
        return None
    for c in candidates:
        if c in df.columns:
            return c
    return None


def parse_numeric_id(series):
    # Parser aman untuk angka Indonesia:
    # 1.537,00 -> 1537.00
    # 1537,00 -> 1537.00
    # 1537.00 -> 1537.00
    # -, n/a, blank -> NaN
    s = series.astype("string").str.strip()
    s = s.replace(
        {
            "": pd.NA,
            "-": pd.NA,
            "–": pd.NA,
            "—": pd.NA,
            "n/a": pd.NA,
            "N/A": pd.NA,
            "na": pd.NA,
            "NA": pd.NA,
            "null": pd.NA,
            "None": pd.NA,
        }
    )

    def parse_one(x):
        if pd.isna(x):
            return np.nan
        x = str(x).strip()
        if not x:
            return np.nan

        # Jika ada titik dan koma, diasumsikan format Indonesia.
        if "." in x and "," in x:
            x = x.replace(".", "").replace(",", ".")
        elif "," in x:
            # Koma tunggal dianggap desimal.
            x = x.replace(",", ".")
        else:
            # Titik dipertahankan sebagai desimal.
            x = x

        # Sisakan angka, tanda minus, dan titik desimal.
        x = re.sub(r"[^0-9.\-]", "", x)
        if x in {"", "-", ".", "-."}:
            return np.nan

        try:
            return float(x)
        except Exception:
            return np.nan

    return s.map(parse_one)


def first_existing(df, candidates):
    return cari_kolom(df, candidates)


print("Helper function siap.")

# 4. PROFILING DATASET + DUPLICATE CHECK
profile_rows = []
duplicate_rows = []

for nama, df in datasets_for_profile.items():
    profile_rows.append(
        {
            "dataset": nama,
            "rows": len(df),
            "columns": len(df.columns),
            "missing_cells": int(df.isna().sum().sum()) if not df.empty else 0,
            "duplicate_rows": int(df.duplicated().sum()) if not df.empty else 0,
        }
    )
    duplicate_rows.append(
        {
            "dataset": nama,
            "duplicate_rows": int(df.duplicated().sum()) if not df.empty else 0,
            "status": "VALID" if df.empty or df.duplicated().sum() == 0 else "REVIEW",
        }
    )

profile_df = pd.DataFrame(profile_rows)
duplicate_summary = pd.DataFrame(duplicate_rows)

display(profile_df)
print("\nDUPLICATE CHECK")
display(duplicate_summary)

# 5. MISSING VALUE SUMMARY
missing_rows = []

for nama, df in datasets_for_profile.items():
    if df.empty:
        continue
    for col in df.columns:
        n = int(df[col].isna().sum())
        if n > 0:
            missing_rows.append(
                {
                    "dataset": nama,
                    "kolom": col,
                    "missing": n,
                    "missing_pct": round(n / len(df) * 100, 2),
                }
            )

missing_df = (
    pd.DataFrame(missing_rows).sort_values(
        ["dataset", "missing"], ascending=[True, False]
    )
    if missing_rows
    else pd.DataFrame(columns=["dataset", "kolom", "missing", "missing_pct"])
)

display(missing_df)

# 6. EDA CURAH HUJAN — STANDARDISASI VARIABEL
rain_eda = rainfall.copy()

rain_value_col = first_existing(
    rain_eda,
    ["curah_hujan_mm", "value_numeric", "curah_hujan", "nilai_curah_hujan", "value"],
)
rain_period_col = first_existing(
    rain_eda, ["jenis_periode", "jenis_periode_eda", "periode"]
)
rain_year_col = first_existing(rain_eda, ["tahun", "tahun_data", "year"])
rain_month_col = first_existing(rain_eda, ["bulan", "bulan_data", "month"])

if rain_eda.empty:
    rain_eda = pd.DataFrame(
        columns=["curah_hujan_eda", "jenis_periode_eda", "tahun_eda", "bulan_eda"]
    )
else:
    rain_eda["curah_hujan_eda"] = (
        parse_numeric_id(rain_eda[rain_value_col]) if rain_value_col else np.nan
    )

    rain_eda["jenis_periode_eda"] = (
        rain_eda[rain_period_col].astype("string").str.upper().str.strip()
        if rain_period_col
        else pd.Series(pd.NA, index=rain_eda.index, dtype="string")
    )

    rain_eda["tahun_eda"] = (
        pd.to_numeric(rain_eda[rain_year_col], errors="coerce")
        if rain_year_col
        else np.nan
    )

    rain_eda["bulan_eda"] = (
        pd.to_numeric(rain_eda[rain_month_col], errors="coerce")
        if rain_month_col
        else np.nan
    )

    # Fallback: ambil tahun/bulan dari nama_data jika kolom tidak tersedia.
    nama_data_col = first_existing(rain_eda, ["nama_data", "nama"])
    if nama_data_col:
        teks = rain_eda[nama_data_col].astype("string")
        tahun_from_text = pd.to_numeric(
            teks.str.extract(r"(20\d{2})")[0], errors="coerce"
        )
        rain_eda["tahun_eda"] = rain_eda["tahun_eda"].fillna(tahun_from_text)

        bulan_map = {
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
        text_lower = teks.str.lower()
        for nama_bulan, nomor in bulan_map.items():
            mask = rain_eda["bulan_eda"].isna() & text_lower.str.contains(
                nama_bulan, na=False
            )
            rain_eda.loc[mask, "bulan_eda"] = nomor

print("Kolom sumber nilai curah hujan :", rain_value_col)
print("Kolom sumber periode            :", rain_period_col)
print("Kolom sumber tahun              :", rain_year_col)
print("Kolom sumber bulan              :", rain_month_col)
print("Record rainfall                 :", len(rain_eda))
print(
    "Nilai numerik valid             :", int(rain_eda["curah_hujan_eda"].notna().sum())
)

# 7. STATISTIK CURAH HUJAN TAHUNAN
annual_rain = pd.DataFrame()

if not rain_eda.empty:
    annual_subset = rain_eda[
        rain_eda["jenis_periode_eda"].eq("TAHUNAN")
        & rain_eda["curah_hujan_eda"].notna()
        & rain_eda["tahun_eda"].notna()
    ].copy()

    if not annual_subset.empty:
        annual_rain = (
            annual_subset.groupby("tahun_eda")["curah_hujan_eda"]
            .agg(
                jumlah_record="count",
                jumlah_stasiun=lambda x: x.index.size,
                mean_mm="mean",
                median_mm="median",
                min_mm="min",
                max_mm="max",
                std_mm="std",
            )
            .reset_index()
            .rename(columns={"tahun_eda": "tahun"})
        )
        annual_rain["cv_pct"] = np.where(
            annual_rain["mean_mm"] != 0,
            annual_rain["std_mm"] / annual_rain["mean_mm"] * 100,
            np.nan,
        )
        annual_rain = annual_rain.sort_values("tahun")

        display(annual_rain)

        plt.figure(figsize=(10, 5))
        plt.plot(annual_rain["tahun"], annual_rain["mean_mm"], marker="o")
        plt.title("Rata-rata Curah Hujan Tahunan")
        plt.xlabel("Tahun")
        plt.ylabel("Curah hujan rata-rata (mm)")
        plt.grid(True, alpha=0.25)
        plt.tight_layout()
        plt.show()
    else:
        print("Belum ada record TAHUNAN numerik yang dapat dianalisis.")
else:
    print("Dataset rainfall kosong.")

# 8. STATISTIK CURAH HUJAN BULANAN
monthly_rain = pd.DataFrame()

if not rain_eda.empty:
    monthly_subset = rain_eda[
        rain_eda["jenis_periode_eda"].eq("BULANAN")
        & rain_eda["curah_hujan_eda"].notna()
        & rain_eda["bulan_eda"].notna()
    ].copy()

    if not monthly_subset.empty:
        monthly_rain = (
            monthly_subset.groupby("bulan_eda")["curah_hujan_eda"]
            .agg(
                jumlah_record="count",
                mean_mm="mean",
                median_mm="median",
                min_mm="min",
                max_mm="max",
                std_mm="std",
            )
            .reset_index()
            .rename(columns={"bulan_eda": "bulan"})
            .sort_values("bulan")
        )

        display(monthly_rain)

        plt.figure(figsize=(11, 5))
        plt.plot(monthly_rain["bulan"], monthly_rain["mean_mm"], marker="o")
        plt.xticks(range(1, 13))
        plt.title("Pola Rata-rata Curah Hujan Bulanan")
        plt.xlabel("Bulan")
        plt.ylabel("Curah hujan rata-rata (mm)")
        plt.grid(True, alpha=0.25)
        plt.tight_layout()
        plt.show()
    else:
        print("Belum ada record BULANAN numerik yang dapat dianalisis.")

# 9. PERBANDINGAN CURAH HUJAN ANTAR STASIUN
station_rain = pd.DataFrame()

station_col = first_existing(
    rain_eda,
    [
        "nama_stasiun_terpetakan",
        "nama_stasiun_station",
        "nama_stasiun",
        "key_nama_stasiun",
    ],
)

if station_col and not rain_eda.empty:
    station_subset = rain_eda[
        rain_eda["curah_hujan_eda"].notna() & rain_eda[station_col].notna()
    ].copy()

    if not station_subset.empty:
        station_rain = (
            station_subset.groupby(station_col)["curah_hujan_eda"]
            .agg(
                jumlah_record="count",
                mean_mm="mean",
                median_mm="median",
                min_mm="min",
                max_mm="max",
                std_mm="std",
            )
            .reset_index()
            .rename(columns={station_col: "nama_stasiun"})
            .sort_values("mean_mm", ascending=False)
        )
        display(station_rain.head(20))

        plot_df = station_rain.head(15).sort_values("mean_mm")
        plt.figure(figsize=(10, 7))
        plt.barh(plot_df["nama_stasiun"].astype(str), plot_df["mean_mm"])
        plt.title("Perbandingan Rata-rata Curah Hujan per Stasiun")
        plt.xlabel("Rata-rata curah hujan (mm)")
        plt.ylabel("Stasiun")
        plt.tight_layout()
        plt.show()
    else:
        print(
            "Tidak ada data stasiun + nilai curah hujan numerik yang dapat dibandingkan."
        )
else:
    print("Kolom stasiun tidak tersedia.")

# 10. EDA RISIKO BANJIR PER KAPANEWON
risk_eda = risk_kap.copy()

risk_value_col = first_existing(
    risk_eda, ["skor_trisk_mean", "risk_score_eda", "skor_trisk", "trisk"]
)
risk_key_col = first_existing(
    risk_eda, ["key_kapanewon", "kapanewon", "kecamatan", "wilayah"]
)

if risk_eda.empty:
    risk_eda["risk_score_eda"] = pd.Series(dtype=float)
else:
    risk_eda["risk_score_eda"] = (
        parse_numeric_id(risk_eda[risk_value_col]) if risk_value_col else np.nan
    )

    if risk_key_col:
        risk_eda["kapanewon_eda"] = risk_eda[risk_key_col].astype("string")
    else:
        risk_eda["kapanewon_eda"] = pd.Series(
            pd.NA, index=risk_eda.index, dtype="string"
        )

display(risk_eda.head(20))

risk_valid = risk_eda.dropna(subset=["risk_score_eda"]).copy()

if not risk_valid.empty:
    risk_sorted = risk_valid.sort_values("risk_score_eda", ascending=False)
    display(risk_sorted[["kapanewon_eda", "risk_score_eda"]].head(20))

    plt.figure(figsize=(10, 7))
    plot_risk = risk_sorted.head(15).sort_values("risk_score_eda")
    plt.barh(plot_risk["kapanewon_eda"].astype(str), plot_risk["risk_score_eda"])
    plt.title("Variasi Deskriptif Skor Risiko per Kapanewon")
    plt.xlabel("Skor risiko ringkasan")
    plt.ylabel("Kapanewon")
    plt.tight_layout()
    plt.show()
else:
    print("Belum ada skor risiko numerik.")

# 11. DISTRIBUSI KELAS RISIKO
class_eda = risk_class.copy()

class_col = first_existing(class_eda, ["trisk", "kelas", "kelas_risiko", "risk_class"])
class_count_col = first_existing(class_eda, ["jumlah_record", "count", "jumlah"])

if class_col and class_count_col and not class_eda.empty:
    class_eda["jumlah_record_eda"] = parse_numeric_id(class_eda[class_count_col])
    class_summary = (
        class_eda.groupby(class_col, dropna=False)["jumlah_record_eda"]
        .sum()
        .reset_index()
        .sort_values("jumlah_record_eda", ascending=False)
    )
    display(class_summary)

    plt.figure(figsize=(8, 5))
    plt.bar(class_summary[class_col].astype(str), class_summary["jumlah_record_eda"])
    plt.title("Distribusi Kelas Risiko")
    plt.xlabel("Kelas risiko")
    plt.ylabel("Jumlah record")
    plt.tight_layout()
    plt.show()
else:
    class_summary = pd.DataFrame()
    print("Kolom kelas risiko/jumlah record belum tersedia.")

# 12. EDA PERMUKIMAN KAPANEWON — PARSER NILAI DAN GRAIN
sett_kap_eda = sett_kap.copy()

if not sett_kap_eda.empty:
    year_col = first_existing(sett_kap_eda, ["tahun", "tahun_field", "year"])
    value_col = first_existing(
        sett_kap_eda,
        ["luas_permukiman_raw", "nilai_eda", "luas_permukiman", "value", "nilai"],
    )
    wilayah_col = first_existing(
        sett_kap_eda, ["key_wilayah", "key_kapanewon", "wilayah", "namobj", "kapanewon"]
    )

    sett_kap_eda["tahun_eda"] = (
        pd.to_numeric(sett_kap_eda[year_col], errors="coerce") if year_col else np.nan
    )
    sett_kap_eda["nilai_eda"] = (
        parse_numeric_id(sett_kap_eda[value_col]) if value_col else np.nan
    )
    sett_kap_eda["wilayah_eda"] = (
        sett_kap_eda[wilayah_col].astype("string")
        if wilayah_col
        else pd.Series(pd.NA, index=sett_kap_eda.index, dtype="string")
    )
else:
    year_col = value_col = wilayah_col = None
    sett_kap_eda = pd.DataFrame(columns=["tahun_eda", "nilai_eda", "wilayah_eda"])

print("Kolom tahun     :", year_col)
print("Kolom nilai     :", value_col)
print("Kolom wilayah   :", wilayah_col)
print("Nilai numerik   :", int(sett_kap_eda["nilai_eda"].notna().sum()))

# Grain check: 1 Kapanewon x tahun.
if not sett_kap_eda.empty and wilayah_col and year_col:
    dup = sett_kap_eda.duplicated(subset=["wilayah_eda", "tahun_eda"], keep=False)
    print("Duplicate grain Kapanewon x tahun:", int(dup.sum()))
else:
    print("Grain settlement Kapanewon belum dapat diperiksa.")

# 13. TREN PERMUKIMAN KAPANEWON — 2020–2023 + REVIEW 2024
trend_settlement = pd.DataFrame()
settlement_year_quality = pd.DataFrame()
settlement_2024_quality = pd.DataFrame()

if not sett_kap_eda.empty:
    valid_sett = sett_kap_eda.dropna(subset=["nilai_eda", "tahun_eda"]).copy()

    if not valid_sett.empty:
        yearly_all = (
            valid_sett.groupby("tahun_eda")["nilai_eda"]
            .agg(
                jumlah_record="count",
                total_nilai="sum",
                mean_nilai="mean",
                median_nilai="median",
                min_nilai="min",
                max_nilai="max",
            )
            .reset_index()
            .rename(columns={"tahun_eda": "tahun"})
        )

        settlement_year_quality = (
            sett_kap_eda.groupby("tahun_eda", dropna=False)
            .agg(
                jumlah_record=("nilai_eda", "size"),
                nilai_valid=("nilai_eda", lambda x: int(x.notna().sum())),
                nilai_missing=("nilai_eda", lambda x: int(x.isna().sum())),
            )
            .reset_index()
            .rename(columns={"tahun_eda": "tahun"})
        )
        settlement_year_quality["valid_pct"] = np.where(
            settlement_year_quality["jumlah_record"] > 0,
            settlement_year_quality["nilai_valid"]
            / settlement_year_quality["jumlah_record"]
            * 100,
            np.nan,
        )

        trend_settlement = yearly_all[
            yearly_all["tahun"].isin([2020, 2021, 2022, 2023])
        ].copy()

        display(trend_settlement)
        print("\nCompleteness per tahun:")
        display(settlement_year_quality)

        settlement_2024_quality = settlement_year_quality[
            settlement_year_quality["tahun"].eq(2024)
        ].copy()

        if not trend_settlement.empty:
            plt.figure(figsize=(10, 5))
            plt.plot(
                trend_settlement["tahun"], trend_settlement["total_nilai"], marker="o"
            )
            plt.title("Tren Total Luas Permukiman Rawan Banjir — 2020–2023")
            plt.xlabel("Tahun")
            plt.ylabel("Total nilai luas permukiman")
            plt.grid(True, alpha=0.25)
            plt.tight_layout()
            plt.show()
    else:
        print("Tidak ada nilai permukiman numerik.")
else:
    print("Dataset permukiman Kapanewon kosong.")

# 14. EDA PERMUKIMAN KALURAHAN
kal_trend = pd.DataFrame()
kal_year_quality = pd.DataFrame()

sett_kal_eda = sett_kal.copy()

if not sett_kal_eda.empty:
    k_year = first_existing(sett_kal_eda, ["tahun", "tahun_field", "year"])
    k_value = first_existing(
        sett_kal_eda,
        ["luas_permukiman_raw", "nilai_eda", "luas_permukiman", "value", "nilai"],
    )
    k_wilayah = first_existing(
        sett_kal_eda, ["key_wilayah", "key_kalurahan", "wilayah", "namobj"]
    )

    sett_kal_eda["tahun_eda"] = (
        pd.to_numeric(sett_kal_eda[k_year], errors="coerce") if k_year else np.nan
    )
    sett_kal_eda["nilai_eda"] = (
        parse_numeric_id(sett_kal_eda[k_value]) if k_value else np.nan
    )
    sett_kal_eda["wilayah_eda"] = (
        sett_kal_eda[k_wilayah].astype("string")
        if k_wilayah
        else pd.Series(pd.NA, index=sett_kal_eda.index, dtype="string")
    )

    kal_year_quality = (
        sett_kal_eda.groupby("tahun_eda", dropna=False)
        .agg(
            jumlah_record=("nilai_eda", "size"),
            nilai_valid=("nilai_eda", lambda x: int(x.notna().sum())),
            nilai_missing=("nilai_eda", lambda x: int(x.isna().sum())),
        )
        .reset_index()
        .rename(columns={"tahun_eda": "tahun"})
    )

    valid_kal = sett_kal_eda.dropna(subset=["tahun_eda", "nilai_eda"])
    if not valid_kal.empty:
        kal_trend = (
            valid_kal.groupby("tahun_eda")["nilai_eda"]
            .agg(
                jumlah_record="count",
                total_nilai="sum",
                mean_nilai="mean",
                median_nilai="median",
                min_nilai="min",
                max_nilai="max",
            )
            .reset_index()
            .rename(columns={"tahun_eda": "tahun"})
        )

    print("Kolom nilai kalurahan:", k_value)
    print("Nilai numerik:", int(sett_kal_eda["nilai_eda"].notna().sum()))
    display(kal_trend)
    display(kal_year_quality)

    if not kal_trend.empty:
        plt.figure(figsize=(10, 5))
        plt.plot(kal_trend["tahun"], kal_trend["total_nilai"], marker="o")
        plt.title("Tren Total Luas Permukiman Rawan Banjir — Kalurahan")
        plt.xlabel("Tahun")
        plt.ylabel("Total nilai luas permukiman")
        plt.grid(True, alpha=0.25)
        plt.tight_layout()
        plt.show()
else:
    print("Dataset permukiman Kalurahan kosong.")

# 15. KUALITAS SPASIAL STASIUN
spatial_status_col = first_existing(
    station_quality,
    ["status_kualitas_spasial", "status_spasial", "status_integrasi_stasiun"],
)

if spatial_status_col and not station_quality.empty:
    spatial_summary = (
        station_quality[spatial_status_col]
        .value_counts(dropna=False)
        .rename_axis("status")
        .reset_index(name="jumlah_record")
    )
    display(spatial_summary)

    plt.figure(figsize=(9, 5))
    plt.bar(spatial_summary["status"].astype(str), spatial_summary["jumlah_record"])
    plt.title("Kualitas/Status Spasial Data Stasiun")
    plt.xlabel("Status")
    plt.ylabel("Jumlah record")
    plt.xticks(rotation=25, ha="right")
    plt.tight_layout()
    plt.show()
else:
    spatial_summary = pd.DataFrame()
    print("Kolom status kualitas spasial belum tersedia.")

# 16. HUBUNGAN EKSPLORATIF RISIKO–PERMUKIMAN
# Korelasi dihitung per tahun dan hanya jika variasi numerik mencukupi.
relationship = pd.DataFrame()
relationship_yearly = pd.DataFrame()

if (
    not risk_eda.empty
    and not sett_kap_eda.empty
    and "kapanewon_eda" in risk_eda.columns
    and "wilayah_eda" in sett_kap_eda.columns
):
    r = risk_eda[["kapanewon_eda", "risk_score_eda"]].copy()
    s = sett_kap_eda[["wilayah_eda", "tahun_eda", "nilai_eda"]].copy()

    r["_key"] = (
        r["kapanewon_eda"]
        .astype("string")
        .str.strip()
        .str.lower()
        .str.replace(r"\s+", " ", regex=True)
    )
    s["_key"] = (
        s["wilayah_eda"]
        .astype("string")
        .str.strip()
        .str.lower()
        .str.replace(r"\s+", " ", regex=True)
    )

    relationship = s.merge(
        r[["_key", "risk_score_eda"]].drop_duplicates("_key"), on="_key", how="inner"
    )

    valid_rel = relationship.dropna(
        subset=["risk_score_eda", "nilai_eda", "tahun_eda"]
    ).copy()

    rows = []
    for tahun, g in valid_rel.groupby("tahun_eda"):
        rows.append(
            {
                "tahun": tahun,
                "jumlah_observasi": len(g),
                "kapanewon_unik": g["_key"].nunique(),
                "risk_unique": g["risk_score_eda"].nunique(),
                "settlement_unique": g["nilai_eda"].nunique(),
                "spearman_rho": (
                    g["risk_score_eda"].corr(g["nilai_eda"], method="spearman")
                    if len(g) >= 3
                    and g["risk_score_eda"].nunique() >= 2
                    and g["nilai_eda"].nunique() >= 2
                    else np.nan
                ),
            }
        )

    relationship_yearly = pd.DataFrame(rows).sort_values("tahun")

display(relationship_yearly)

print(
    "CATATAN: hubungan ini hanya eksploratif/deskriptif, "
    "bukan bukti sebab-akibat dan bukan skor prioritas."
)


# 17. OUTLIER REVIEW — IQR, TIDAK DIHAPUS
def outlier_iqr(df, col, dataset_name):
    if df.empty or col not in df.columns:
        return pd.DataFrame(
            [
                {
                    "dataset": dataset_name,
                    "kolom": col,
                    "q1": np.nan,
                    "q3": np.nan,
                    "iqr": np.nan,
                    "lower": np.nan,
                    "upper": np.nan,
                    "outlier_count": 0,
                }
            ]
        )

    x = pd.to_numeric(df[col], errors="coerce").dropna()
    if x.empty:
        return pd.DataFrame(
            [
                {
                    "dataset": dataset_name,
                    "kolom": col,
                    "q1": np.nan,
                    "q3": np.nan,
                    "iqr": np.nan,
                    "lower": np.nan,
                    "upper": np.nan,
                    "outlier_count": 0,
                }
            ]
        )

    q1 = x.quantile(0.25)
    q3 = x.quantile(0.75)
    iqr = q3 - q1
    lower = q1 - 1.5 * iqr
    upper = q3 + 1.5 * iqr

    return pd.DataFrame(
        [
            {
                "dataset": dataset_name,
                "kolom": col,
                "q1": q1,
                "q3": q3,
                "iqr": iqr,
                "lower": lower,
                "upper": upper,
                "outlier_count": int(((x < lower) | (x > upper)).sum()),
            }
        ]
    )


outlier_tables = [
    outlier_iqr(rain_eda, "curah_hujan_eda", "rainfall"),
    outlier_iqr(risk_eda, "risk_score_eda", "risk_kapanewon"),
    outlier_iqr(sett_kap_eda, "nilai_eda", "settlement_kapanewon"),
]

outlier_df = pd.concat(outlier_tables, ignore_index=True)
display(outlier_df)
print("Outlier hanya ditandai untuk review; tidak dihapus otomatis.")


# 18. QUALITY, COMPLETENESS, PERIOD INTEGRITY, DAN ANALYTICAL GRAIN
def quality_row(dataset, total, valid, note=""):
    total = int(total)
    valid = int(valid)
    return {
        "dataset": dataset,
        "total_record": total,
        "valid_numeric": valid,
        "missing_or_non_numeric": total - valid,
        "valid_pct": round(valid / total * 100, 2) if total else np.nan,
        "catatan": note,
    }


quality_rows = []

quality_rows.append(
    quality_row(
        "rainfall_overall",
        len(rain_eda),
        int(rain_eda["curah_hujan_eda"].notna().sum()),
        "Missing/placeholder tidak diubah menjadi 0.",
    )
)

for period in ["TAHUNAN", "BULANAN"]:
    sub = rain_eda[rain_eda["jenis_periode_eda"].eq(period)]
    quality_rows.append(
        quality_row(
            f"rainfall_{period.lower()}",
            len(sub),
            int(sub["curah_hujan_eda"].notna().sum()),
            f"Analisis {period} dipisahkan.",
        )
    )

quality_rows.append(
    quality_row(
        "risk_kapanewon",
        len(risk_eda),
        int(risk_eda["risk_score_eda"].notna().sum()),
        "Skor risiko dipakai sebagai statistik deskriptif.",
    )
)

quality_rows.append(
    quality_row(
        "settlement_kapanewon",
        len(sett_kap_eda),
        int(sett_kap_eda["nilai_eda"].notna().sum()),
        "Tren utama 2020–2023; 2024 dipisahkan untuk completeness.",
    )
)

eda_quality = pd.DataFrame(quality_rows)
display(eda_quality)


def grain_check(dataset, df, keys, expected):
    if df.empty:
        return {
            "dataset": dataset,
            "grain_key": " | ".join(keys),
            "rows": 0,
            "unique_keys": 0,
            "duplicate_key_rows": 0,
            "status": "VALID",
            "grain_expected": expected,
            "catatan": "Dataset kosong; tidak ada duplikasi yang dapat ditemukan.",
        }

    available = [k for k in keys if k in df.columns]
    if len(available) < len(keys):
        return {
            "dataset": dataset,
            "grain_key": " | ".join(keys),
            "rows": len(df),
            "unique_keys": np.nan,
            "duplicate_key_rows": np.nan,
            "status": "NOT_AVAILABLE",
            "grain_expected": expected,
            "catatan": f"Kolom tersedia: {available}",
        }

    dup = int(df.duplicated(subset=available, keep=False).sum())
    unique_keys = int(df[available].drop_duplicates().shape[0])

    return {
        "dataset": dataset,
        "grain_key": " | ".join(available),
        "rows": len(df),
        "unique_keys": unique_keys,
        "duplicate_key_rows": dup,
        "status": "VALID" if dup == 0 else "REVIEW",
        "grain_expected": expected,
        "catatan": "",
    }


grain_rows = [
    grain_check(
        "settlement_kapanewon",
        sett_kap_eda,
        ["wilayah_eda", "tahun_eda"],
        "1 baris = 1 Kapanewon x tahun",
    ),
    grain_check(
        "settlement_kalurahan",
        sett_kal_eda,
        ["wilayah_eda", "tahun_eda"],
        "1 baris = 1 Kalurahan x tahun",
    ),
    grain_check(
        "risk_kapanewon",
        risk_eda,
        ["kapanewon_eda"],
        "1 baris = 1 Kapanewon pada analytical summary",
    ),
]

eda_grain_quality = pd.DataFrame(grain_rows)
display(eda_grain_quality)

rainfall_period_quality = pd.DataFrame(
    [
        {
            "jenis_periode": period,
            "jumlah_record": int((rain_eda["jenis_periode_eda"] == period).sum()),
            "tahun_valid": int(
                rain_eda.loc[rain_eda["jenis_periode_eda"] == period, "tahun_eda"]
                .notna()
                .sum()
            ),
            "nilai_valid": int(
                rain_eda.loc[rain_eda["jenis_periode_eda"] == period, "curah_hujan_eda"]
                .notna()
                .sum()
            ),
            "bulan_valid": int(
                rain_eda.loc[rain_eda["jenis_periode_eda"] == period, "bulan_eda"]
                .notna()
                .sum()
            ),
        }
        for period in ["TAHUNAN", "BULANAN"]
    ]
)
display(rainfall_period_quality)

# 19. GENERATE EDA FINDINGS — FAKTUAL DAN TERLACAK
findings = []

# Rainfall completeness
rr = eda_quality[eda_quality["dataset"] == "rainfall_overall"]
if not rr.empty:
    x = rr.iloc[0]
    findings.append(
        {
            "kategori": "Curah Hujan",
            "temuan": f"{int(x.valid_numeric)} dari {int(x.total_record)} record memiliki nilai numerik valid ({x.valid_pct:.2f}%).",
            "dasar": "eda_quality / integrated_rainfall_station.csv",
            "jenis": "deskriptif",
        }
    )

# Annual
if not annual_rain.empty:
    max_row = annual_rain.loc[annual_rain["mean_mm"].idxmax()]
    min_row = annual_rain.loc[annual_rain["mean_mm"].idxmin()]
    findings.append(
        {
            "kategori": "Pola Curah Hujan Tahunan",
            "temuan": (
                f"Rata-rata tahunan tertinggi pada tabel EDA terjadi pada {int(max_row.tahun)} "
                f"({max_row.mean_mm:.2f} mm), sedangkan terendah pada {int(min_row.tahun)} "
                f"({min_row.mean_mm:.2f} mm)."
            ),
            "dasar": "eda_rainfall_annual",
            "jenis": "deskriptif",
        }
    )

# Monthly
if not monthly_rain.empty:
    wet = monthly_rain.loc[monthly_rain["mean_mm"].idxmax()]
    dry = monthly_rain.loc[monthly_rain["mean_mm"].idxmin()]
    findings.append(
        {
            "kategori": "Pola Curah Hujan Bulanan",
            "temuan": (
                f"Bulan dengan rata-rata curah hujan tertinggi adalah bulan {int(wet.bulan)} "
                f"({wet.mean_mm:.2f} mm), sedangkan terendah adalah bulan {int(dry.bulan)} "
                f"({dry.mean_mm:.2f} mm)."
            ),
            "dasar": "eda_rainfall_monthly",
            "jenis": "deskriptif",
        }
    )

# Station
if not station_rain.empty:
    high = station_rain.iloc[0]
    low = station_rain.iloc[-1]
    findings.append(
        {
            "kategori": "Variasi Stasiun",
            "temuan": (
                f"Rata-rata curah hujan berbeda antar stasiun; pada tabel EDA "
                f"nilai tertinggi tercatat untuk {high.nama_stasiun} ({high.mean_mm:.2f} mm) "
                f"dan terendah untuk {low.nama_stasiun} ({low.mean_mm:.2f} mm)."
            ),
            "dasar": "eda_rainfall_station",
            "jenis": "deskriptif",
        }
    )

# Risk
if not risk_valid.empty:
    high_risk = risk_valid.loc[risk_valid["risk_score_eda"].idxmax()]
    low_risk = risk_valid.loc[risk_valid["risk_score_eda"].idxmin()]
    findings.append(
        {
            "kategori": "Risiko Banjir",
            "temuan": (
                f"Pada ringkasan deskriptif per Kapanewon, skor tertinggi yang tersedia adalah "
                f"{high_risk.risk_score_eda:.2f} pada {high_risk.kapanewon_eda}, sedangkan "
                f"terendah {low_risk.risk_score_eda:.2f} pada {low_risk.kapanewon_eda}."
            ),
            "dasar": "risk_kapanewon_eda.csv",
            "jenis": "deskriptif",
        }
    )

# Settlement
if not trend_settlement.empty:
    first = trend_settlement.iloc[0]
    last = trend_settlement.iloc[-1]
    findings.append(
        {
            "kategori": "Permukiman Rawan Banjir",
            "temuan": (
                f"Pada periode utama 2020–2023, total nilai permukiman berubah dari "
                f"{first.total_nilai:.2f} pada {int(first.tahun)} menjadi "
                f"{last.total_nilai:.2f} pada {int(last.tahun)}."
            ),
            "dasar": "eda_settlement_kapanewon_trend",
            "jenis": "deskriptif",
        }
    )

# Spatial
if not spatial_summary.empty:
    findings.append(
        {
            "kategori": "Kualitas Spasial",
            "temuan": (
                "Status spasial stasiun ditinjau secara terpisah untuk membedakan "
                "data yang memiliki geometri/lokasi dengan data yang belum terpetakan."
            ),
            "dasar": "station_spatial_detail.csv",
            "jenis": "kualitas data",
        }
    )

# Relationship
if not relationship_yearly.empty:
    valid_corr = relationship_yearly["spearman_rho"].notna().sum()
    findings.append(
        {
            "kategori": "Hubungan Risiko–Permukiman",
            "temuan": (
                f"Korelasi Spearman dapat dihitung pada {int(valid_corr)} tahun yang memenuhi "
                "variasi minimum; hasil bersifat eksploratif dan bukan hubungan sebab-akibat."
            ),
            "dasar": "eda_risk_settlement_spearman_yearly",
            "jenis": "eksploratif",
        }
    )

eda_findings = pd.DataFrame(findings)
display(eda_findings)

# 20. FINAL EDA QUALITY GATE — TANPA CRASH
checks = {}

checks["Folder integrated tersedia"] = (
    INTEGRATED_DIR is not None and INTEGRATED_DIR.exists()
)
checks["Semua input EDA tersedia"] = INPUT_READY
checks["Semua input berhasil dibaca"] = INPUT_READY

checks["Profil EDA tersedia"] = not profile_df.empty
checks["Quality/completeness tersedia"] = not eda_quality.empty
checks["Temuan EDA tersedia"] = not eda_findings.empty

checks["Curah hujan memiliki nilai numerik"] = (
    int(rain_eda["curah_hujan_eda"].notna().sum()) > 0
)
checks["Risiko memiliki nilai numerik"] = (
    int(risk_eda["risk_score_eda"].notna().sum()) > 0
)
checks["Permukiman Kapanewon memiliki nilai numerik"] = (
    int(sett_kap_eda["nilai_eda"].notna().sum()) > 0
)

# Grain wajib untuk dataset yang memang memiliki data.
grain_required = eda_grain_quality[
    eda_grain_quality["dataset"].isin(
        ["settlement_kapanewon", "settlement_kalurahan", "risk_kapanewon"]
    )
].copy()

checks["Analytical grain tidak memiliki duplicate key"] = (
    grain_required.empty or grain_required["status"].eq("VALID").all()
)

checks["Rainfall period check tersedia"] = not rainfall_period_quality.empty and set(
    rainfall_period_quality["jenis_periode"]
).issuperset({"TAHUNAN", "BULANAN"})

# Relasi tidak diwajibkan menghasilkan korelasi; yang diwajibkan adalah tabel pemeriksaan.
checks["Relasi risiko-permukiman terdokumentasi"] = isinstance(
    relationship_yearly, pd.DataFrame
)

final_eda_gate = pd.DataFrame(
    [{"pemeriksaan": k, "status": bool(v)} for k, v in checks.items()]
)

display(final_eda_gate)

EDA_PASS = bool(final_eda_gate["status"].all())

print("\n" + "=" * 100)
print(
    "FINAL EDA STATUS:",
    "EDA SELESAI — SIAP KE INSIGHT" if EDA_PASS else "EDA PERLU REVIEW INPUT",
)
print("=" * 100)

if not EDA_PASS:
    print("\nPemeriksaan yang belum terpenuhi:")
    display(final_eda_gate.loc[~final_eda_gate["status"]])
else:
    print("\nSemua pemeriksaan utama EDA terpenuhi.")

# 21. EXPORT HASIL EDA — CSV + EXCEL
OUTPUT_EDA = {
    "eda_profile": profile_df,
    "eda_missing_summary": missing_df,
    "eda_duplicate_summary": duplicate_summary,
    "eda_quality": eda_quality,
    "eda_grain_quality": eda_grain_quality,
    "rainfall_period_quality": rainfall_period_quality,
    "eda_findings": eda_findings,
    "eda_outlier_review": outlier_df,
    "eda_rainfall_annual": annual_rain,
    "eda_rainfall_monthly": monthly_rain,
    "eda_rainfall_station": station_rain,
    "eda_risk_kapanewon": risk_eda,
    "eda_risk_class_distribution": class_summary,
    "eda_settlement_kapanewon_trend": trend_settlement,
    "eda_settlement_kalurahan_trend": kal_trend,
    "eda_settlement_year_quality": settlement_year_quality,
    "eda_settlement_2024_quality": settlement_2024_quality,
    "eda_risk_settlement_spearman_yearly": relationship_yearly,
    "eda_spatial_summary": spatial_summary,
}

export_paths = {}

for name, df in OUTPUT_EDA.items():
    if not isinstance(df, pd.DataFrame):
        continue
    path = EDA_DIR / f"{name}.csv"
    try:
        df.to_csv(path, index=False, encoding="utf-8-sig")
        export_paths[name] = path
        print(f"✓ {name:<45} {len(df):>7} baris")
    except Exception as e:
        print(f"⚠ Gagal export {name}: {e}")

excel_path = EDA_DIR / "Bantul_Flood_Intelligence_EDA_FINAL.xlsx"

try:
    with pd.ExcelWriter(excel_path, engine="openpyxl") as writer:
        for name, df in OUTPUT_EDA.items():
            if isinstance(df, pd.DataFrame):
                sheet = re.sub(r"[^A-Za-z0-9_]", "_", name)[:31]
                df.to_excel(writer, sheet_name=sheet, index=False)
    print("\n✓ Excel:", excel_path)
except Exception as e:
    print("\n⚠ Excel belum dapat dibuat:", e)

print("\nFolder output EDA:", EDA_DIR)

# 22. RINGKASAN FINAL
print("=" * 100)
print("BANTUL FLOOD INTELLIGENCE — EDA FINAL QUALITY")
print("=" * 100)
print("INTEGRATED_DIR :", INTEGRATED_DIR)
print("EDA_DIR        :", EDA_DIR)
print("Dataset input  :", len(datasets))
print("Output CSV     :", len(export_paths))
print("Excel tersedia :", excel_path.exists() if "excel_path" in globals() else False)
print("EDA PASS       :", EDA_PASS)

print("\nCakupan EDA:")
print("1. Curah hujan: completeness, tahunan, bulanan, variasi stasiun.")
print("2. Risiko banjir: variasi skor deskriptif dan distribusi kelas.")
print("3. Permukiman Kapanewon: nilai numerik, tren 2020–2023, review 2024.")
print("4. Permukiman Kalurahan: tren temporal dan completeness.")
print("5. Kualitas spasial stasiun.")
print("6. Hubungan risiko–permukiman secara eksploratif per tahun jika data mendukung.")
print("7. Outlier IQR tanpa penghapusan otomatis.")
print("8. Missing value dan analytical grain.")
print("9. Output CSV + Excel untuk tahap Insight.")

print("\nBatasan metodologis:")
print("- EDA bukan prediksi kejadian banjir.")
print("- Tidak ada TOPSIS pada tahap EDA.")
print("- Ringkasan skor risiko bukan skor prioritas.")
print("- Korelasi bukan bukti sebab-akibat.")
print(
    "- Curah hujan tidak dipaksa dipetakan ke Kalurahan tanpa relasi spasial administratif yang tervalidasi."
)
print("- Missing value tidak diubah menjadi nol.")
print("- Data 2024 yang tidak lengkap tetap dipertahankan sebagai missing.")
