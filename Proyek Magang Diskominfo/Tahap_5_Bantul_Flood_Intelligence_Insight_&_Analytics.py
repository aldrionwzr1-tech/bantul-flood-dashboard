#!/usr/bin/env python
"""Locally executable Python export of Tahap_5_Bantul_Flood_Intelligence_Insight_&_Analytics.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

#
# # BANTUL FLOOD INTELLIGENCE
# ## Tahap 5 — Insight & Analytics FINAL
#
# Notebook ini mengubah output EDA menjadi insight analitis dan tabel siap dashboard.
#
# **Prinsip:** fakta → interpretasi → implikasi → keterbatasan.
#
# - Tidak melakukan prediksi banjir.
# - Tidak menggunakan TOPSIS.
# - Tidak membuat ranking prioritas buatan.
# - Curah hujan tidak dipaksakan menjadi skor administratif.
# - *Area of Attention* hanya digunakan bila relasi wilayah risiko–permukiman valid.
#
# 1. SETUP + AUTO-DETECTION PATH
from pathlib import Path
import pandas as pd
import numpy as np
import re
import warnings
import matplotlib.pyplot as plt
from IPython.display import display

warnings.filterwarnings("ignore")
pd.set_option("display.max_columns", 100)
pd.set_option("display.width", 180)


REQUIRED = [
    "eda_rainfall_annual.csv",
    "eda_rainfall_monthly.csv",
    "eda_rainfall_station.csv",
    "eda_risk_kapanewon.csv",
    "eda_risk_class_distribution.csv",
    "eda_settlement_kapanewon_trend.csv",
    "eda_settlement_kalurahan_trend.csv",
    "eda_settlement_year_quality.csv",
    "eda_risk_settlement_spearman_yearly.csv",
    "eda_spatial_summary.csv",
]


def find_eda_folder():
    roots = [Path(__file__).resolve().parent]
    candidates = []
    for root in roots:
        if not root.exists():
            continue
        try:
            for p in root.rglob("eda_rainfall_annual.csv"):
                folder = p.parent
                score = sum((folder / f).exists() for f in REQUIRED)
                candidates.append((score, folder))
        except Exception:
            continue
    return (
        sorted(candidates, key=lambda x: x[0], reverse=True)[0][1]
        if candidates
        else None
    )


EDA_DIR = find_eda_folder()

if EDA_DIR is not None:
    INSIGHT_DIR = EDA_DIR.parent / "Insight_Analytics"
else:
    INSIGHT_DIR = Path.cwd() / "Insight_Analytics"

INSIGHT_DIR.mkdir(parents=True, exist_ok=True)

print("EDA_DIR     :", EDA_DIR)
print("INSIGHT_DIR :", INSIGHT_DIR)

# 2. LOAD EDA OUTPUT
data = {}

if EDA_DIR is not None:
    for filename in REQUIRED:
        path = EDA_DIR / filename
        if path.exists():
            try:
                data[Path(filename).stem] = pd.read_csv(
                    path, encoding="utf-8-sig", low_memory=False
                )
            except Exception as e:
                print("Gagal membaca", filename, ":", e)

for name, df in data.items():
    print(f"{name:<45} {len(df):>6} baris x {len(df.columns):>3} kolom")

INPUT_READY = all(Path(f).stem in data for f in REQUIRED)
print("\nINPUT_READY =", INPUT_READY)

# 3. ALIAS DATASET
annual = data.get("eda_rainfall_annual", pd.DataFrame()).copy()
monthly = data.get("eda_rainfall_monthly", pd.DataFrame()).copy()
station = data.get("eda_rainfall_station", pd.DataFrame()).copy()
risk = data.get("eda_risk_kapanewon", pd.DataFrame()).copy()
risk_class = data.get("eda_risk_class_distribution", pd.DataFrame()).copy()
sett_kap = data.get("eda_settlement_kapanewon_trend", pd.DataFrame()).copy()
sett_kal = data.get("eda_settlement_kalurahan_trend", pd.DataFrame()).copy()
sett_quality = data.get("eda_settlement_year_quality", pd.DataFrame()).copy()
rel = data.get("eda_risk_settlement_spearman_yearly", pd.DataFrame()).copy()
spatial = data.get("eda_spatial_summary", pd.DataFrame()).copy()


def num(df, col):
    if col not in df.columns:
        return pd.Series(np.nan, index=df.index)
    return pd.to_numeric(df[col], errors="coerce")


print("Dataset EDA siap digunakan.")

#
# # 4. RAINFALL INTELLIGENCE
#
# Analisis:
# - pola tahunan,
# - pola bulanan,
# - variasi antarstasiun.
#
# Curah hujan diposisikan sebagai **konteks hidrometeorologi**, bukan prediksi banjir.
#
# 4A. RAINFALL TAHUNAN
rainfall_annual_insight = pd.DataFrame()

if not annual.empty and {"tahun", "mean_mm"}.issubset(annual.columns):
    annual["tahun"] = pd.to_numeric(annual["tahun"], errors="coerce")
    annual["mean_mm"] = num(annual, "mean_mm")
    annual["median_mm"] = num(annual, "median_mm")
    annual["std_mm"] = num(annual, "std_mm")
    annual = annual.dropna(subset=["tahun", "mean_mm"]).sort_values("tahun")

    rainfall_annual_insight = annual[["tahun", "mean_mm", "median_mm", "std_mm"]].copy()
    rainfall_annual_insight.columns = ["tahun", "rata_rata_mm", "median_mm", "std_mm"]
    rainfall_annual_insight["perubahan_vs_tahun_sebelumnya_pct"] = (
        rainfall_annual_insight["rata_rata_mm"].pct_change() * 100
    )

display(rainfall_annual_insight)

if not rainfall_annual_insight.empty:
    wet = rainfall_annual_insight.loc[rainfall_annual_insight["rata_rata_mm"].idxmax()]
    dry = rainfall_annual_insight.loc[rainfall_annual_insight["rata_rata_mm"].idxmin()]
    print(
        f"Insight: rata-rata tahunan tertinggi {int(wet.tahun)} = {wet.rata_rata_mm:.2f} mm."
    )
    print(
        f"Insight: rata-rata tahunan terendah {int(dry.tahun)} = {dry.rata_rata_mm:.2f} mm."
    )

# 4B. RAINFALL BULANAN
rainfall_monthly_insight = pd.DataFrame()

if not monthly.empty and {"bulan", "mean_mm"}.issubset(monthly.columns):
    monthly["bulan"] = pd.to_numeric(monthly["bulan"], errors="coerce")
    monthly["mean_mm"] = num(monthly, "mean_mm")
    monthly["median_mm"] = num(monthly, "median_mm")
    monthly["max_mm"] = num(monthly, "max_mm")
    monthly = monthly.dropna(subset=["bulan", "mean_mm"]).sort_values("bulan")

    month_names = {
        1: "Januari",
        2: "Februari",
        3: "Maret",
        4: "April",
        5: "Mei",
        6: "Juni",
        7: "Juli",
        8: "Agustus",
        9: "September",
        10: "Oktober",
        11: "November",
        12: "Desember",
    }

    rainfall_monthly_insight = monthly.copy()
    rainfall_monthly_insight["nama_bulan"] = (
        rainfall_monthly_insight["bulan"].astype(int).map(month_names)
    )

display(rainfall_monthly_insight)

if not rainfall_monthly_insight.empty:
    wet = rainfall_monthly_insight.loc[rainfall_monthly_insight["mean_mm"].idxmax()]
    dry = rainfall_monthly_insight.loc[rainfall_monthly_insight["mean_mm"].idxmin()]
    print(f"Insight: rata-rata tertinggi {wet.nama_bulan} = {wet.mean_mm:.2f} mm.")
    print(f"Insight: rata-rata terendah {dry.nama_bulan} = {dry.mean_mm:.2f} mm.")

# 4C. VARIASI ANTAR STASIUN
station_insight = pd.DataFrame()

if not station.empty and {"nama_stasiun", "mean_mm"}.issubset(station.columns):
    for c in ["mean_mm", "median_mm", "max_mm", "std_mm", "jumlah_record"]:
        if c in station.columns:
            station[c] = num(station, c)

    station_insight = (
        station.dropna(subset=["mean_mm"])
        .sort_values("mean_mm", ascending=False)
        .copy()
    )

display(station_insight)

if not station_insight.empty:
    high = station_insight.iloc[0]
    low = station_insight.iloc[-1]
    print(
        f"Insight: variasi antarstasiun terlihat; "
        f"mean tertinggi {high.nama_stasiun}, terendah {low.nama_stasiun}."
    )
    print(
        "Catatan: variasi stasiun tidak otomatis berarti variasi risiko banjir administratif."
    )

#
# # 5. FLOOD RISK INTELLIGENCE
#
# Skor risiko digunakan sebagai **indikator deskriptif dari dataset sumber**.
#
# Tidak dibuat skor prioritas baru.
#
# 5A. RISIKO PER KAPANEWON
risk_insight = pd.DataFrame()

if not risk.empty:
    name_col = next(
        (c for c in ["kapanewon_eda", "kapanewon", "kecamatan"] if c in risk.columns),
        None,
    )
    score_col = next(
        (
            c
            for c in ["risk_score_eda", "skor_trisk_mean", "skor_trisk"]
            if c in risk.columns
        ),
        None,
    )

    if name_col and score_col:
        risk_insight = risk[[name_col, score_col]].copy()
        risk_insight.columns = ["kapanewon", "skor_risiko_deskriptif"]
        risk_insight["skor_risiko_deskriptif"] = num(
            risk_insight, "skor_risiko_deskriptif"
        )
        risk_insight = risk_insight.dropna(
            subset=["skor_risiko_deskriptif"]
        ).sort_values("skor_risiko_deskriptif", ascending=False)

display(risk_insight)

if not risk_insight.empty:
    high = risk_insight.iloc[0]
    low = risk_insight.iloc[-1]
    print(
        f"Insight deskriptif: {high.kapanewon} memiliki skor ringkasan "
        f"tertinggi ({high.skor_risiko_deskriptif:.2f})."
    )
    print(
        f"Skor ringkasan terendah: {low.kapanewon} ({low.skor_risiko_deskriptif:.2f})."
    )

# 5B. DISTRIBUSI KELAS RISIKO
risk_class_insight = risk_class.copy()

if not risk_class_insight.empty:
    class_col = next(
        (
            c
            for c in ["trisk", "kelas", "kelas_risiko"]
            if c in risk_class_insight.columns
        ),
        None,
    )
    count_col = next(
        (
            c
            for c in ["jumlah_record", "count", "jumlah"]
            if c in risk_class_insight.columns
        ),
        None,
    )

    if class_col and count_col:
        risk_class_insight["jumlah_record"] = num(risk_class_insight, count_col)
        risk_class_insight = (
            risk_class_insight.groupby(class_col)["jumlah_record"]
            .sum()
            .reset_index()
            .sort_values("jumlah_record", ascending=False)
        )

display(risk_class_insight)

#
# # 6. VULNERABLE SETTLEMENT INTELLIGENCE
#
# Periode utama 2020–2023 digunakan untuk membaca tren.
# Data 2024 ditampilkan sebagai **review kelengkapan**, bukan dipaksakan sebagai tren penuh.
#
# 6A. TREN PERMUKIMAN KAPANEWON
settlement_insight = pd.DataFrame()

if not sett_kap.empty and {"tahun", "total_nilai"}.issubset(sett_kap.columns):
    settlement_insight = sett_kap.copy()
    settlement_insight["tahun"] = pd.to_numeric(
        settlement_insight["tahun"], errors="coerce"
    )
    settlement_insight["total_nilai"] = num(settlement_insight, "total_nilai")
    settlement_insight = settlement_insight.dropna(
        subset=["tahun", "total_nilai"]
    ).sort_values("tahun")

    settlement_insight["perubahan_vs_tahun_sebelumnya_pct"] = (
        settlement_insight["total_nilai"].pct_change() * 100
    )

display(settlement_insight)

if not settlement_insight.empty:
    first = settlement_insight.iloc[0]
    last = settlement_insight.iloc[-1]
    print(
        f"Periode {int(first.tahun)}–{int(last.tahun)}: "
        f"{first.total_nilai:.2f} → {last.total_nilai:.2f}."
    )

# 6B. KELENGKAPAN DATA PERMUKIMAN
settlement_completeness = sett_quality.copy()

if not settlement_completeness.empty:
    settlement_completeness["tahun"] = pd.to_numeric(
        settlement_completeness["tahun"], errors="coerce"
    )
    for c in ["jumlah_record", "nilai_valid", "nilai_missing", "valid_pct"]:
        if c in settlement_completeness.columns:
            settlement_completeness[c] = num(settlement_completeness, c)

display(settlement_completeness)

if not settlement_completeness.empty:
    row2024 = settlement_completeness[settlement_completeness["tahun"] == 2024]
    if not row2024.empty:
        print("Review kelengkapan 2024:")
        display(row2024)
        print("2024 tidak digunakan sebagai tren penuh bila belum lengkap.")

#
# # 7. FLOOD EXPOSURE / AREA OF ATTENTION
#
# Konsep:
# **risiko banjir + paparan permukiman** pada unit Kapanewon.
#
# Kategori *Area of Attention* hanya menunjukkan kombinasi indikator relatif terhadap median dataset pada tahun referensi. Ini **bukan probabilitas banjir, bukan prediksi, dan bukan prioritas resmi**.
#
# 7A. CARI DETAIL SETTLEMENT UNTUK JOIN WILAYAH
sett_detail = pd.DataFrame()

if EDA_DIR is not None:
    candidates = [
        EDA_DIR / "settlement_kapanewon_eda.csv",
        EDA_DIR.parent / "settlement_kapanewon_eda.csv",
    ]
    for p in candidates:
        if p.exists():
            try:
                sett_detail = pd.read_csv(p, encoding="utf-8-sig", low_memory=False)
                print("Detail settlement:", p)
                break
            except Exception:
                pass

print("Detail tersedia:", not sett_detail.empty)

# 7B. BENTUK AREA OF ATTENTION JIKA JOIN WILAYAH VALID
exposure_detail = pd.DataFrame()

if not risk_insight.empty and not sett_detail.empty:
    wilayah_col = next(
        (
            c
            for c in [
                "wilayah_eda",
                "key_wilayah",
                "key_kapanewon",
                "wilayah",
                "kapanewon",
            ]
            if c in sett_detail.columns
        ),
        None,
    )
    year_col = next(
        (c for c in ["tahun_eda", "tahun", "year"] if c in sett_detail.columns), None
    )
    value_col = next(
        (
            c
            for c in ["nilai_eda", "luas_permukiman_raw", "luas_permukiman", "value"]
            if c in sett_detail.columns
        ),
        None,
    )

    if wilayah_col and year_col and value_col:
        s = sett_detail.copy()
        s["kapanewon"] = s[wilayah_col].astype("string").str.strip()
        s["tahun"] = pd.to_numeric(s[year_col], errors="coerce")
        s["nilai_permukiman"] = pd.to_numeric(s[value_col], errors="coerce")

        s = s[s["tahun"].between(2020, 2023, inclusive="both")].dropna(
            subset=["kapanewon", "tahun", "nilai_permukiman"]
        )

        if not s.empty:
            latest_year = int(s["tahun"].max())
            s = s[s["tahun"] == latest_year]

            r = risk_insight.copy()
            r["join_key"] = r["kapanewon"].astype("string").str.strip().str.lower()
            s["join_key"] = s["kapanewon"].astype("string").str.strip().str.lower()

            s = s.groupby("join_key", as_index=False)["nilai_permukiman"].sum()

            exposure_detail = r.merge(s, on="join_key", how="inner")
            exposure_detail["tahun_referensi"] = latest_year

            med_risk = exposure_detail["skor_risiko_deskriptif"].median()
            med_sett = exposure_detail["nilai_permukiman"].median()

            exposure_detail["status_risiko_relatif"] = np.where(
                exposure_detail["skor_risiko_deskriptif"] >= med_risk,
                "Di atas/sama dengan median",
                "Di bawah median",
            )
            exposure_detail["status_paparan_relatif"] = np.where(
                exposure_detail["nilai_permukiman"] >= med_sett,
                "Di atas/sama dengan median",
                "Di bawah median",
            )

            exposure_detail["status_area"] = np.select(
                [
                    (exposure_detail["skor_risiko_deskriptif"] >= med_risk)
                    & (exposure_detail["nilai_permukiman"] >= med_sett),
                    exposure_detail["skor_risiko_deskriptif"] >= med_risk,
                    exposure_detail["nilai_permukiman"] >= med_sett,
                ],
                [
                    "Area of Attention",
                    "Risiko relatif tinggi",
                    "Paparan permukiman relatif tinggi",
                ],
                default="Indikator relatif lebih rendah",
            )

display(exposure_detail)

if not exposure_detail.empty:
    print("Area of Attention berhasil dibentuk tanpa bobot/TOPSIS.")
else:
    print("Area of Attention belum dibentuk karena join wilayah belum tersedia/valid.")

#
# # 8. INSIGHT MATRIX
#
# Setiap insight dipisahkan menjadi:
# - **Fakta:** apa yang terlihat dari data.
# - **Interpretasi:** arti analitis yang wajar.
# - **Implikasi:** kegunaan untuk monitoring/dashboard.
# - **Keterbatasan:** apa yang tidak boleh disimpulkan.
#
# 8. GENERATE INSIGHT MATRIX
rows = []

if not rainfall_annual_insight.empty:
    wet = rainfall_annual_insight.loc[rainfall_annual_insight["rata_rata_mm"].idxmax()]
    rows.append(
        {
            "domain": "Rainfall Intelligence",
            "fakta": f"Rata-rata tahunan tertinggi terjadi pada {int(wet.tahun)} ({wet.rata_rata_mm:.2f} mm).",
            "interpretasi": "Terdapat variasi curah hujan antar tahun.",
            "implikasi": "Dapat digunakan sebagai konteks monitoring hidrometeorologi.",
            "keterbatasan": "Bukan prediksi kejadian banjir.",
        }
    )

if not rainfall_monthly_insight.empty:
    wet = rainfall_monthly_insight.loc[rainfall_monthly_insight["mean_mm"].idxmax()]
    dry = rainfall_monthly_insight.loc[rainfall_monthly_insight["mean_mm"].idxmin()]
    rows.append(
        {
            "domain": "Rainfall Intelligence",
            "fakta": f"Bulan tertinggi {wet.nama_bulan}; terendah {dry.nama_bulan}.",
            "interpretasi": "Pola curah hujan berbeda antar bulan.",
            "implikasi": "Dapat mendukung pemantauan periode dengan curah hujan relatif tinggi.",
            "keterbatasan": "Pola hujan tidak sama dengan probabilitas banjir.",
        }
    )

if not risk_insight.empty:
    high = risk_insight.iloc[0]
    rows.append(
        {
            "domain": "Flood Risk Intelligence",
            "fakta": f"{high.kapanewon} memiliki skor risiko ringkasan tertinggi ({high.skor_risiko_deskriptif:.2f}).",
            "interpretasi": "Dataset risiko menunjukkan variasi antar Kapanewon.",
            "implikasi": "Dapat digunakan untuk drill-down dan monitoring wilayah.",
            "keterbatasan": "Bukan skor prioritas baru dan bukan prediksi.",
        }
    )

if not settlement_insight.empty:
    first = settlement_insight.iloc[0]
    last = settlement_insight.iloc[-1]
    rows.append(
        {
            "domain": "Vulnerable Settlement",
            "fakta": f"Total nilai berubah dari {first.total_nilai:.2f} ({int(first.tahun)}) menjadi {last.total_nilai:.2f} ({int(last.tahun)}).",
            "interpretasi": "Besaran paparan permukiman berubah pada periode observasi.",
            "implikasi": "Dapat dipantau sebagai indikator konteks kerentanan.",
            "keterbatasan": "Kelengkapan data 2024 harus diperhatikan.",
        }
    )

if not exposure_detail.empty:
    n = int((exposure_detail["status_area"] == "Area of Attention").sum())
    year = int(exposure_detail["tahun_referensi"].max())
    rows.append(
        {
            "domain": "Flood Exposure",
            "fakta": f"{n} Kapanewon memenuhi kedua indikator relatif pada tahun referensi {year}.",
            "interpretasi": "Wilayah tersebut memiliki kombinasi indikator risiko dan paparan relatif lebih tinggi dalam dataset.",
            "implikasi": "Dapat ditampilkan sebagai Area of Attention pada dashboard.",
            "keterbatasan": "Bukan probabilitas banjir atau prioritas resmi.",
        }
    )

insight_matrix = pd.DataFrame(rows)
display(insight_matrix)

#
# # 9. DASHBOARD-READY ANALYTICS
#
dashboard_tables = {
    "dashboard_rainfall_annual": rainfall_annual_insight,
    "dashboard_rainfall_monthly": rainfall_monthly_insight,
    "dashboard_rainfall_station": station_insight,
    "dashboard_risk_kapanewon": risk_insight,
    "dashboard_risk_class": risk_class_insight,
    "dashboard_settlement_trend": settlement_insight,
    "dashboard_settlement_completeness": settlement_completeness,
    "dashboard_exposure_area_attention": exposure_detail,
    "dashboard_insight_matrix": insight_matrix,
}

for name, df in dashboard_tables.items():
    print(f"{name:<42} {len(df):>6} rows")

# 10. FINAL INSIGHT QUALITY GATE
checks = {
    "Input EDA ditemukan": INPUT_READY,
    "Rainfall annual tersedia": not rainfall_annual_insight.empty,
    "Rainfall monthly tersedia": not rainfall_monthly_insight.empty,
    "Station insight tersedia": not station_insight.empty,
    "Risk insight tersedia": not risk_insight.empty,
    "Settlement insight tersedia": not settlement_insight.empty,
    "Insight matrix tersedia": not insight_matrix.empty,
    "Tidak menggunakan TOPSIS": True,
    "Tidak melakukan prediksi banjir": True,
}

insight_quality = pd.DataFrame(
    [{"pemeriksaan": k, "status": bool(v)} for k, v in checks.items()]
)

display(insight_quality)

INSIGHT_PASS = bool(insight_quality["status"].all())

print("\n" + "=" * 100)
print(
    "FINAL INSIGHT & ANALYTICS STATUS:",
    "INSIGHT SELESAI — SIAP KE DASHBOARD" if INSIGHT_PASS else "INSIGHT PERLU REVIEW",
)
print("=" * 100)

# 11. EXPORT CSV + EXCEL
for name, df in dashboard_tables.items():
    try:
        df.to_csv(INSIGHT_DIR / f"{name}.csv", index=False, encoding="utf-8-sig")
    except Exception as e:
        print("Gagal export", name, ":", e)

try:
    insight_matrix.to_csv(
        INSIGHT_DIR / "insight_matrix.csv", index=False, encoding="utf-8-sig"
    )
    insight_quality.to_csv(
        INSIGHT_DIR / "insight_quality_gate.csv", index=False, encoding="utf-8-sig"
    )
except Exception as e:
    print("Gagal export matrix/gate:", e)

excel_path = INSIGHT_DIR / "Bantul_Flood_Intelligence_Insight_Analytics_FINAL.xlsx"

try:
    with pd.ExcelWriter(excel_path, engine="openpyxl") as writer:
        for name, df in dashboard_tables.items():
            if isinstance(df, pd.DataFrame):
                sheet = re.sub(r"[^A-Za-z0-9_]", "_", name)[:31]
                df.to_excel(writer, sheet_name=sheet, index=False)
        insight_matrix.to_excel(writer, sheet_name="Insight_Matrix", index=False)
        insight_quality.to_excel(writer, sheet_name="Quality_Gate", index=False)
    print("Excel berhasil:", excel_path)
except Exception as e:
    print("Excel belum berhasil:", e)

print("Folder output:", INSIGHT_DIR)

# 12. RINGKASAN TAHAP 5
print("=" * 100)
print("BANTUL FLOOD INTELLIGENCE — INSIGHT & ANALYTICS")
print("=" * 100)
print("STATUS:", "PASS" if INSIGHT_PASS else "REVIEW")

print("\nKomponen:")
print("1. Rainfall Intelligence")
print("2. Flood Risk Intelligence")
print("3. Vulnerable Settlement Intelligence")
print("4. Flood Exposure / Area of Attention jika relasi wilayah valid")
print("5. Insight Matrix")
print("6. Dashboard-ready tables")

print("\nBatasan:")
print("- Analisis bergantung pada ketersediaan dan kelengkapan data yang tersedia.")
print("- Beberapa periode atau variabel masih memiliki data yang kosong.")
print(
    "- Data berasal dari beberapa sumber sehingga terdapat perbedaan struktur dan format."
)
print(
    "- Penggabungan antar dataset dilakukan hanya apabila identitas wilayah dapat disesuaikan."
)
print("- Tidak seluruh dataset memiliki informasi spasial yang lengkap.")
print("- Hasil analisis menggambarkan kondisi berdasarkan periode data yang tersedia.")
print(
    "- Hasil analisis digunakan sebagai informasi pendukung untuk monitoring dan perencanaan."
)
print(
    "- Hasil analisis tidak dimaksudkan sebagai kepastian mengenai kejadian banjir di masa mendatang."
)
