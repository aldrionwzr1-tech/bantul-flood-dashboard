#!/usr/bin/env python
"""Locally executable Python export of Tahap_7_Bantul_Flood_Intelligence_Dashboard.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

#
# # TAHAP 7 — BANTUL FLOOD INTELLIGENCE
# ## Dashboard Development — FINAL SOURCE-AWARE
#
# **Project:** BANTUL FLOOD INTELLIGENCE
# **Subjudul:** Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics System
#
# ### Tujuan
# Mengubah hasil **Insight & Analytics (Tahap 5)** dan **Geospatial Intelligence (Tahap 6)** menjadi dashboard analitik yang konsisten dengan kualitas data yang benar-benar tersedia.
#
# ### Prinsip final
# - Dashboard **bukan sistem prediksi banjir**.
# - Tidak memaksakan *join* rainfall → Kalurahan/Kapanewon tanpa key spasial/admin yang tervalidasi.
# - Keterbatasan geometry/CRS dari Tahap 6 **ditampilkan sebagai data-quality limitation**, bukan dianggap sebagai error dashboard.
# - Layer geospatial hanya digunakan jika geometry valid dan CRS terbukti.
# - Layer parsial diberi label **PARTIAL**.
# - Priority Map tidak diaktifkan sampai relasi indikator tervalidasi.
#
# 01. SETUP
from pathlib import Path
import pandas as pd
import numpy as np
import json, os, re
from IPython.display import display, HTML
import plotly.express as px
import plotly.graph_objects as go
from plotly.subplots import make_subplots
import plotly.io as pio
from shapely.ops import unary_union

pio.renderers.default = None

print("Setup Tahap 7 selesai.")

# 02. GOOGLE DRIVE

# 03. DETEKSI PROJECT ROOT
PROJECT_ROOT = Path(__file__).resolve().parent
ANALYSIS_DIR = PROJECT_ROOT / "05_ANALYSIS"
EDA_DIR = ANALYSIS_DIR / "EDA"
INSIGHT_DIR = ANALYSIS_DIR / "Insight_Analytics"
GEO_DIR = ANALYSIS_DIR / "Geospatial"
DASHBOARD_DIR = ANALYSIS_DIR / "Dashboard"
DASHBOARD_DIR.mkdir(parents=True, exist_ok=True)

print("PROJECT_ROOT :", PROJECT_ROOT)
print("EDA_DIR      :", EDA_DIR)
print("GEO_DIR      :", GEO_DIR)
print("DASHBOARD_DIR:", DASHBOARD_DIR)


# 04. HELPER LOAD DATA
def baca_csv(nama):
    p = EDA_DIR / nama
    if not p.exists():
        print("REVIEW — file tidak ditemukan:", p)
        return pd.DataFrame()
    try:
        return pd.read_csv(p, encoding="utf-8-sig", low_memory=False)
    except Exception as e:
        print("REVIEW — gagal membaca", nama, ":", e)
        return pd.DataFrame()


annual = baca_csv("eda_rainfall_annual.csv")
monthly = baca_csv("eda_rainfall_monthly.csv")
station = baca_csv("eda_rainfall_station.csv")
risk = baca_csv("eda_risk_kapanewon.csv")
risk_class = baca_csv("eda_risk_class_distribution.csv")
settlement = baca_csv("eda_settlement_kapanewon_trend.csv")
settlement_completeness = baca_csv("eda_settlement_year_quality.csv")

input_status = pd.DataFrame(
    [
        {"Input": k, "Rows": len(v), "Available": not v.empty}
        for k, v in {
            "Rainfall annual": annual,
            "Rainfall monthly": monthly,
            "Rainfall station": station,
            "Risk Kapanewon": risk,
            "Risk class": risk_class,
            "Settlement": settlement,
            "Settlement completeness": settlement_completeness,
        }.items()
    ]
)
display(input_status)

# 05. DETEKSI OUTPUT GEOSPATIAL TAHAP 6 — SOURCE AWARE
# Nama file dapat berbeda antar revisi Tahap 6, sehingga digunakan alias.
GEO_ALIASES = {
    "Risk": [
        "risk_flood.geojson",
        "risk_flood_PARTIAL.geojson",
        "tingkat_risiko_banjir.geojson",
    ],
    "Kalurahan 2023": [
        "settlement_kalurahan_2023.geojson",
        "settlement_kalurahan_2023_PARTIAL.geojson",
    ],
    "Kapanewon 2023": [
        "settlement_kapanewon_2023.geojson",
        "settlement_kapanewon_2023_PARTIAL.geojson",
    ],
    "Stasiun": ["rainfall_stations.geojson", "stasiun_hujan.geojson"],
}


def cari_alias(names):
    for n in names:
        p = GEO_DIR / n
        if p.exists():
            return p
    return None


geo_inventory = []
for label, names in GEO_ALIASES.items():
    p = cari_alias(names)
    geo_inventory.append(
        {
            "Layer": label,
            "File": p.name if p else None,
            "Available": bool(p),
            "Size_KB": round(p.stat().st_size / 1024, 2) if p else None,
        }
    )

geo_inventory_df = pd.DataFrame(geo_inventory)
display(geo_inventory_df)

# Peta interaktif Tahap 6
MAP_CANDIDATES = ["Bantul_Flood_Intelligence_Geospatial_Map.html"]
MAP_PATH = next((GEO_DIR / n for n in MAP_CANDIDATES if (GEO_DIR / n).exists()), None)
print("Peta interaktif Tahap 6:", MAP_PATH if MAP_PATH else "belum tersedia")

# 06. BACA GEOJSON DAN VERIFIKASI — LAYER TERVALIDASI + KONTRAK STATUS TAHAP 6
try:
    import geopandas as gpd
except ImportError:
    raise ImportError("GeoPandas diperlukan untuk verifikasi geospatial Tahap 7.")

stage6_status_path = GEO_DIR / "geospatial_quality_gate.csv"
if stage6_status_path.exists():
    stage6_status_frame = pd.read_csv(stage6_status_path, encoding="utf-8-sig")
else:
    stage6_status_frame = pd.DataFrame()

stage6_contract = (
    stage6_status_frame.iloc[0].to_dict() if not stage6_status_frame.empty else {}
)
stage6_status = str(stage6_contract.get("status", "NOT_AVAILABLE"))
risk_map_status = str(stage6_contract.get("risk_map_status", "NOT_AVAILABLE"))
risk_geometry_valid_count = int(
    float(stage6_contract.get("risk_geometry_valid_count", 0) or 0)
)
risk_crs_proven = (
    str(stage6_contract.get("risk_crs_proven", "False")).strip().lower() == "true"
)

geo_qc_rows = []
geo_data = {}

for _, r in geo_inventory_df.iterrows():
    label, fname = r["Layer"], r["File"]
    if label == "Risk":
        geo_qc_rows.append(
            {
                "Layer": label,
                "Available": False,
                "Records": risk_geometry_valid_count,
                "Geometry_Valid": risk_geometry_valid_count,
                "CRS": "CRS proven" if risk_crs_proven else "UNPROVEN",
                "Status": risk_map_status,
            }
        )
        continue
    if not fname:
        geo_qc_rows.append(
            {
                "Layer": label,
                "Available": False,
                "Records": 0,
                "Geometry_Valid": 0,
                "CRS": "",
                "Status": "NOT_AVAILABLE",
            }
        )
        continue
    p = GEO_DIR / fname
    try:
        gdf = gpd.read_file(p)
        geo_data[label] = gdf
        valid = int(
            (
                gdf.geometry.notna() & ~gdf.geometry.is_empty & gdf.geometry.is_valid
            ).sum()
        )
        crs_text = str(gdf.crs) if gdf.crs else ""
        complete = len(gdf) == valid
        status = "PASS" if valid > 0 and crs_text else "REVIEW"
        if "PARTIAL" in fname.upper() or not complete:
            status = "PARTIAL" if status == "PASS" else "REVIEW"
        geo_qc_rows.append(
            {
                "Layer": label,
                "Available": True,
                "Records": len(gdf),
                "Geometry_Valid": valid,
                "CRS": crs_text,
                "Status": status,
            }
        )
    except Exception as e:
        geo_qc_rows.append(
            {
                "Layer": label,
                "Available": True,
                "Records": 0,
                "Geometry_Valid": 0,
                "CRS": "",
                "Status": "REVIEW: " + str(e)[:100],
            }
        )

geo_qc = pd.DataFrame(geo_qc_rows)
geo_qc["Stage6_Status"] = stage6_status
display(geo_qc)


# 06B. ESTIMASI CURAH HUJAN WILAYAH — IDW PADA TITIK REPRESENTATIF
def normalize_region_key(value):
    return re.sub(r"\s+", "", str(value or "")).casefold()


def build_area_rainfall_estimates():
    integrated_dir = PROJECT_ROOT / "04_INTEGRATED_DATA"
    rainfall_path = integrated_dir / "integrated_rainfall_station.csv"
    wilayah_path = integrated_dir / "dim_wilayah.csv"
    station_layer = geo_data.get("Stasiun")
    kalurahan_layer = geo_data.get("Kalurahan 2023")

    if not rainfall_path.is_file() or not wilayah_path.is_file():
        raise FileNotFoundError(
            "Input estimasi curah hujan wilayah tidak lengkap: integrated rainfall/dim wilayah."
        )
    if station_layer is None or kalurahan_layer is None:
        raise ValueError(
            "Estimasi curah hujan wilayah memerlukan layer stasiun dan poligon Kalurahan Tahap 6."
        )
    if station_layer.crs is None or kalurahan_layer.crs is None:
        raise ValueError("CRS stasiun dan Kalurahan harus tersedia untuk estimasi IDW.")

    metric_crs = "EPSG:32749"
    station_metric = station_layer.to_crs(metric_crs)
    station_name_col = (
        "namobj" if "namobj" in station_metric.columns else "nama_stasiun"
    )
    station_coordinates = {
        normalize_region_key(row[station_name_col]): (row.geometry.x, row.geometry.y)
        for _, row in station_metric.iterrows()
        if row.geometry is not None and not row.geometry.is_empty
    }

    rainfall = pd.read_csv(rainfall_path, encoding="utf-8-sig", low_memory=False)
    annual = rainfall.loc[
        rainfall["jenis_periode"].astype(str).str.upper().eq("TAHUNAN")
    ].copy()
    annual["tahun"] = pd.to_numeric(annual["tahun"], errors="coerce")
    annual["rainfall_mm"] = pd.to_numeric(annual["curah_hujan_mm"], errors="coerce")
    annual["station_key"] = annual["nama_stasiun_terpetakan"].map(normalize_region_key)
    annual = annual.loc[
        annual["tahun"].notna()
        & annual["rainfall_mm"].notna()
        & annual["station_key"].isin(station_coordinates)
    ]
    station_year = annual.groupby(["station_key", "tahun"], as_index=False).agg(
        rainfall_mm=("rainfall_mm", "mean"),
        source_series_count=("id_data", "nunique"),
    )

    wilayah = pd.read_csv(wilayah_path, encoding="utf-8-sig", low_memory=False)
    district_by_village = {
        normalize_region_key(row.desa): str(row.kecamatan).strip()
        for row in wilayah.itertuples()
    }
    village_by_key = {
        normalize_region_key(row.desa): str(row.desa).strip()
        for row in wilayah.itertuples()
    }
    district_by_key = {
        normalize_region_key(name): str(name).strip()
        for name in wilayah["kecamatan"].dropna().unique()
    }

    villages_metric = kalurahan_layer.to_crs(metric_crs)
    village_centers = {}
    child_geometries = {}
    for _, feature in villages_metric.iterrows():
        village_key = normalize_region_key(
            feature.get("wilayah", feature.get("namobj", ""))
        )
        district = district_by_village.get(village_key)
        geometry = feature.geometry
        if (
            district is None
            or geometry is None
            or geometry.is_empty
            or not geometry.is_valid
        ):
            continue
        village_centers[village_key] = geometry.representative_point()
        child_geometries.setdefault(normalize_region_key(district), []).append(geometry)

    district_centers = {
        district_key: unary_union(geometries).representative_point()
        for district_key, geometries in child_geometries.items()
        if geometries
    }
    if len(district_centers) != len(district_by_key):
        missing_districts = sorted(set(district_by_key) - set(district_centers))
        raise ValueError(
            "Tidak tersedia poligon Kalurahan valid untuk membuat titik representatif Kapanewon: "
            + ", ".join(missing_districts)
        )

    area_points = []
    for row in wilayah.itertuples():
        village_key = normalize_region_key(row.desa)
        district_name = str(row.kecamatan).strip()
        village_point = village_centers.get(village_key)
        if village_point is None:
            village_point = district_centers[normalize_region_key(district_name)]
            village_geometry_method = "PROXY_CENTROID_KAPANEWON"
        else:
            village_geometry_method = "TITIK_REPRESENTATIF_POLIGON_KALURAHAN"
        area_points.append(
            (
                "KALURAHAN",
                str(row.desa).strip(),
                district_name,
                village_point,
                village_geometry_method,
            )
        )

    for district_key, district_name in district_by_key.items():
        area_points.append(
            (
                "KAPANEWON",
                district_name,
                district_name,
                district_centers[district_key],
                "TITIK_REPRESENTATIF_POLIGON_KALURAHAN_VALID",
            )
        )

    estimates = []
    for year, observations in station_year.groupby("tahun", sort=True):
        station_keys = observations["station_key"].tolist()
        station_xy = np.asarray([station_coordinates[key] for key in station_keys])
        station_values = observations["rainfall_mm"].to_numpy(dtype=float)
        source_series_count = int(observations["source_series_count"].sum())
        if len(station_values) < 3:
            continue

        for level, region_name, district_name, point, geometry_method in area_points:
            distances = np.hypot(station_xy[:, 0] - point.x, station_xy[:, 1] - point.y)
            exact_match = distances < 1e-6
            if exact_match.any():
                estimate = float(station_values[exact_match].mean())
            else:
                weights = 1 / np.maximum(distances, 1.0) ** 2
                estimate = float(np.average(station_values, weights=weights))
            estimates.append(
                {
                    "tingkat_wilayah": level,
                    "wilayah": region_name,
                    "kecamatan": district_name,
                    "tahun": int(year),
                    "curah_hujan_estimasi_mm": estimate,
                    "jumlah_lokasi_stasiun": len(station_values),
                    "jumlah_seri_sumber": source_series_count,
                    "jarak_stasiun_terdekat_km": float(distances.min() / 1000),
                    "metode_estimasi": "IDW_POWER_2_TITIK_REPRESENTATIF",
                    "metode_geometri_wilayah": geometry_method,
                    "status_estimasi": "ESTIMASI_SPASIAL_TIDAK_RESMI",
                }
            )

    result = pd.DataFrame(estimates)
    if result.empty:
        raise ValueError("Tidak ada estimasi curah hujan wilayah yang dapat dihitung.")
    return result


area_rainfall_estimates = build_area_rainfall_estimates()
print(
    "Estimasi curah hujan IDW:",
    len(area_rainfall_estimates),
    "baris | wilayah:",
    area_rainfall_estimates["wilayah"].nunique(),
    "| tahun:",
    sorted(area_rainfall_estimates["tahun"].unique().tolist()),
)

#
# ## Struktur Dashboard Final
#
# 1. **Overview**
# 2. **Rainfall Intelligence**
# 3. **Flood Risk Intelligence**
# 4. **Settlement Exposure**
# 5. **Geospatial Intelligence**
# 6. **Area Detail**
# 7. **Data Quality & Limitations**
#
# **Priority Map tetap tidak diaktifkan.** Dashboard tidak membuat skor prioritas gabungan sebelum hubungan antarindikator dan key spasial tervalidasi.
#
# 07. OVERVIEW — KPI
total_stasiun = (
    int(station["nama_stasiun"].nunique()) if "nama_stasiun" in station.columns else 0
)
jumlah_kapanewon = (
    int(risk["kapanewon"].nunique()) if "kapanewon" in risk.columns else 0
)

if "tahun" in annual.columns:
    th = pd.to_numeric(annual["tahun"], errors="coerce").dropna()
    periode = f"{int(th.min())}–{int(th.max())}" if len(th) else "Tersedia"
else:
    periode = "Tersedia"

# Jangan menjumlahkan seluruh tahun sebagai satu KPI exposure.
# Gunakan tahun referensi terakhir yang tersedia.
settlement_year = None
if "tahun" in settlement.columns:
    ys = pd.to_numeric(settlement["tahun"], errors="coerce").dropna()
    if len(ys):
        settlement_year = int(ys.max())

kpi = pd.DataFrame(
    {
        "Indikator": [
            "Stasiun Hujan",
            "Kapanewon Teranalisis",
            "Periode Curah Hujan",
            "Tahun Settlement Terakhir",
        ],
        "Nilai": [
            total_stasiun,
            jumlah_kapanewon,
            periode,
            settlement_year if settlement_year else "Tersedia",
        ],
    }
)
display(kpi)

# 08. OVERVIEW — RINGKASAN VISUAL
fig = make_subplots(
    rows=1,
    cols=2,
    subplot_titles=("Tren Curah Hujan Tahunan", "Distribusi Kelas Risiko"),
)

if {"tahun", "mean_mm"}.issubset(annual.columns):
    fig.add_trace(
        go.Scatter(
            x=annual["tahun"],
            y=annual["mean_mm"],
            mode="lines+markers",
            name="Rata-rata Curah Hujan",
        ),
        row=1,
        col=1,
    )

if not risk_class.empty:
    k = "trisk" if "trisk" in risk_class.columns else None
    n = "jumlah_record" if "jumlah_record" in risk_class.columns else None
    if k and n:
        fig.add_trace(
            go.Bar(x=risk_class[k].astype(str), y=risk_class[n], name="Jumlah Record"),
            row=1,
            col=2,
        )

fig.update_layout(
    title="BANTUL FLOOD INTELLIGENCE — Overview", height=450, template="plotly_white"
)
fig.show()

# 09. RAINFALL INTELLIGENCE — TREND TAHUNAN
if not annual.empty:
    ycol = next(
        (c for c in ["mean_mm", "mean", "curah_hujan_mean"] if c in annual.columns),
        None,
    )
    if "tahun" in annual.columns and ycol:
        d = annual.copy()
        d[ycol] = pd.to_numeric(d[ycol], errors="coerce")
        fig = px.line(
            d,
            x="tahun",
            y=ycol,
            markers=True,
            title="Rainfall Intelligence — Rata-rata Curah Hujan Tahunan",
            labels={ycol: "Curah Hujan (mm)", "tahun": "Tahun"},
        )
        fig.update_layout(template="plotly_white")
        fig.show()
    else:
        display(annual)

# 10. RAINFALL INTELLIGENCE — POLA BULANAN
if not monthly.empty:
    ycol = next(
        (
            c
            for c in ["mean_mm", "mean", "curah_hujan_mean", "mean_curah_hujan"]
            if c in monthly.columns
        ),
        None,
    )
    if "bulan" in monthly.columns and ycol:
        d = monthly.copy()
        d[ycol] = pd.to_numeric(d[ycol], errors="coerce")
        fig = px.bar(
            d,
            x="bulan",
            y=ycol,
            title="Rainfall Intelligence — Pola Curah Hujan Bulanan",
            labels={ycol: "Curah Hujan Rata-rata (mm)", "bulan": "Bulan"},
        )
        fig.update_layout(template="plotly_white")
        fig.show()
    else:
        display(monthly)

# 11. RAINFALL INTELLIGENCE — PERBANDINGAN STASIUN
if not station.empty:
    name_col = next(
        (
            c
            for c in ["nama_stasiun", "nama_stasiun_terpetakan", "station"]
            if c in station.columns
        ),
        None,
    )
    ycol = next(
        (
            c
            for c in ["mean_mm", "mean", "curah_hujan_mean", "mean_curah_hujan"]
            if c in station.columns
        ),
        None,
    )
    if name_col and ycol:
        d = station.copy()
        d[ycol] = pd.to_numeric(d[ycol], errors="coerce")
        d = d.sort_values(ycol, ascending=False)
        fig = px.bar(
            d,
            x=ycol,
            y=name_col,
            orientation="h",
            title="Rainfall Intelligence — Perbandingan Antarstasiun",
            labels={ycol: "Curah Hujan Rata-rata (mm)", name_col: "Stasiun"},
        )
        fig.update_layout(template="plotly_white", height=600)
        fig.show()
    else:
        display(station)

# 12. FLOOD RISK — PERBANDINGAN KAPANEWON
if not risk.empty:
    wilayah = next((c for c in ["kapanewon", "wilayah"] if c in risk.columns), None)
    rcol = next(
        (
            c
            for c in ["skor_trisk_mean", "mean_risk", "skor_risk_mean"]
            if c in risk.columns
        ),
        None,
    )
    if wilayah and rcol:
        d = risk.copy()
        d[rcol] = pd.to_numeric(d[rcol], errors="coerce")
        d = d.sort_values(rcol, ascending=True)
        fig = px.bar(
            d,
            x=rcol,
            y=wilayah,
            orientation="h",
            title="Flood Risk Intelligence — Rata-rata Skor Risiko per Kapanewon",
            labels={rcol: "Rata-rata Skor Risiko", wilayah: "Kapanewon"},
        )
        fig.update_layout(template="plotly_white", height=650)
        fig.show()
    else:
        display(risk)

# 13. FLOOD RISK — DISTRIBUSI KELAS
if not risk_class.empty:
    k = next(
        (c for c in ["trisk", "kelas_risk", "kelas"] if c in risk_class.columns), None
    )
    n = next(
        (c for c in ["jumlah_record", "jumlah", "count"] if c in risk_class.columns),
        None,
    )
    if k and n:
        fig = px.bar(
            risk_class,
            x=k,
            y=n,
            text=n,
            title="Flood Risk Intelligence — Distribusi Kelas Risiko",
            labels={k: "Kelas Risiko", n: "Jumlah Record"},
        )
        fig.update_layout(template="plotly_white")
        fig.show()
    else:
        display(risk_class)

# 14. SETTLEMENT EXPOSURE
if not settlement.empty:
    ycol = next(
        (
            c
            for c in [
                "total_nilai",
                "luas_total",
                "total_luas",
                "luas_permukiman",
                "luas_permukiman_raw",
            ]
            if c in settlement.columns
        ),
        None,
    )
    tcol = "tahun" if "tahun" in settlement.columns else None
    if tcol and ycol:
        d = settlement.copy()
        d[ycol] = pd.to_numeric(d[ycol], errors="coerce")
        # Hindari grafik yang menyiratkan continuity bila grain wilayah tersedia.
        if "kapanewon" in d.columns:
            fig = px.line(
                d,
                x=tcol,
                y=ycol,
                color="kapanewon",
                markers=True,
                title="Settlement Exposure — Luas Permukiman Rawan per Kapanewon",
                labels={ycol: "Luas Permukiman Rawan", tcol: "Tahun"},
            )
        else:
            agg = d.groupby(tcol, as_index=False)[ycol].sum()
            fig = px.line(
                agg,
                x=tcol,
                y=ycol,
                markers=True,
                title="Settlement Exposure — Total Luas Permukiman Rawan",
                labels={ycol: "Total Luas Permukiman Rawan", tcol: "Tahun"},
            )
        fig.update_layout(template="plotly_white")
        fig.show()
    else:
        display(settlement)

# 15. GEOSPATIAL INTELLIGENCE — STATUS LAYER
display(geo_qc)

print("\nKebijakan dashboard:")
print("- PASS    : layer tersedia, geometry valid, CRS terbukti.")
print("- PARTIAL : layer tersedia tetapi coverage geometry belum lengkap.")
print("- NOT_AVAILABLE/REVIEW : layer tidak digunakan pada dashboard.")
print("- Tidak ada geometry/CRS yang direka ulang pada Tahap 7.")

# 16. GEOSPATIAL INTELLIGENCE — LINK PETA TAHAP 6
if MAP_PATH:
    rel = os.path.relpath(MAP_PATH, DASHBOARD_DIR)
    print("Peta interaktif Tahap 6 tersedia:", MAP_PATH)
    display(
        HTML(
            f'<p><a href="{MAP_PATH.as_uri()}" target="_blank">'
            "Buka Bantul Flood Intelligence Geospatial Map</a></p>"
        )
    )
else:
    print("Peta interaktif Tahap 6 belum tersedia.")

print("\nCatatan:")
print(
    "Peta Tahap 6 adalah sumber geospatial utama. Tahap 7 tidak membuat ulang geometry."
)

# 17. AREA DETAIL — EKSPLORASI
if not risk.empty:
    wilayah = next((c for c in ["kapanewon", "wilayah"] if c in risk.columns), None)
    if wilayah:
        display(risk.sort_values(wilayah).reset_index(drop=True))
    else:
        display(risk)
else:
    print("Data detail Risk belum tersedia.")

# 18. PRIORITY MAP — TIDAK DIAKTIFKAN
priority_status = {
    "Status": "NOT ACTIVATED",
    "Reason": (
        "Relasi rainfall → wilayah administratif belum tervalidasi; "
        "risk dan settlement memiliki grain berbeda; tidak dilakukan join paksa."
    ),
}
display(pd.DataFrame([priority_status]))

print("Priority Map tetap tidak dibuat pada Tahap 7.")

# 19. DATA QUALITY & LIMITATIONS
limitations = pd.DataFrame(
    [
        {
            "Area": "Geospatial Risk",
            "Status": "Terbatas",
            "Catatan": "Geometry valid tersedia, tetapi CRS sumber belum terkonfirmasi; layer tidak dipaksakan ke peta.",
        },
        {
            "Area": "Settlement Kalurahan",
            "Status": "Partial",
            "Catatan": "Data tabular 2023 lengkap; geometry spasial belum lengkap pada sumber.",
        },
        {
            "Area": "Settlement Kapanewon",
            "Status": "Partial",
            "Catatan": "Data tabular 2023 lengkap; geometry spasial belum lengkap pada sumber.",
        },
        {
            "Area": "Rainfall → Wilayah",
            "Status": "Estimasi eksploratif (IDW)",
            "Catatan": "Estimasi IDW pangkat 2 pada titik representatif wilayah dari 9 lokasi stasiun hujan terhubung; bukan observasi langsung atau rerata areal tervalidasi. Lima Kalurahan memakai proxy titik Kapanewon karena geometri sumber tidak tersedia.",
        },
        {
            "Area": "Prediction",
            "Status": "Tidak dilakukan",
            "Catatan": "Project merupakan Flood Intelligence/analytics, bukan model prediksi kejadian banjir.",
        },
    ]
)
display(limitations)

# 20. EXPORT TABLES DASHBOARD
EXPORT_DIR = DASHBOARD_DIR / "tables"
EXPORT_DIR.mkdir(parents=True, exist_ok=True)

exports = {
    "dashboard_annual_rainfall.csv": annual,
    "dashboard_monthly_rainfall.csv": monthly,
    "dashboard_station_summary.csv": station,
    "dashboard_risk_kapanewon.csv": risk,
    "dashboard_risk_class.csv": risk_class,
    "dashboard_settlement.csv": settlement,
    "dashboard_settlement_completeness.csv": settlement_completeness,
    "dashboard_geospatial_layer_status.csv": geo_qc,
    "dashboard_limitations.csv": limitations,
    "dashboard_rainfall_area_estimate.csv": area_rainfall_estimates,
}
for fname, df in exports.items():
    if not df.empty:
        df.to_csv(EXPORT_DIR / fname, index=False)

print("Tabel dashboard diekspor:", EXPORT_DIR)

# 21. LANDING HTML DASHBOARD — SOURCE AWARE
risk_status = (
    geo_qc.loc[geo_qc["Layer"] == "Risk", "Status"].iloc[0]
    if (geo_qc["Layer"] == "Risk").any()
    else "NOT_AVAILABLE"
)
kal_status = (
    geo_qc.loc[geo_qc["Layer"] == "Kalurahan 2023", "Status"].iloc[0]
    if (geo_qc["Layer"] == "Kalurahan 2023").any()
    else "NOT_AVAILABLE"
)
kap_status = (
    geo_qc.loc[geo_qc["Layer"] == "Kapanewon 2023", "Status"].iloc[0]
    if (geo_qc["Layer"] == "Kapanewon 2023").any()
    else "NOT_AVAILABLE"
)
station_status = (
    geo_qc.loc[geo_qc["Layer"] == "Stasiun", "Status"].iloc[0]
    if (geo_qc["Layer"] == "Stasiun").any()
    else "NOT_AVAILABLE"
)

dashboard_html_path = DASHBOARD_DIR / "Bantul_Flood_Intelligence_Dashboard.html"

html_dashboard = f"""<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Bantul Flood Intelligence</title>
<style>
body{{font-family:Arial,sans-serif;margin:0;background:#f5f7fa;color:#1f2937}}
.header{{background:#16324f;color:white;padding:30px 40px}}
.container{{max-width:1200px;margin:auto;padding:30px 40px}}
.grid{{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}}
.card,.section{{background:white;border-radius:10px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,.08)}}
.value{{font-size:26px;font-weight:bold;margin-top:8px}}
.section{{margin-top:22px}}
.note{{background:#fff8e1;border-left:4px solid #d9a441;padding:15px}}
table{{width:100%;border-collapse:collapse}}
th,td{{padding:10px;border-bottom:1px solid #ddd;text-align:left}}
.badge{{font-weight:bold}}
a.button{{display:inline-block;padding:10px 14px;background:#1f6f8b;color:white;text-decoration:none;border-radius:6px}}
</style>
</head>
<body>
<div class="header">
<h1>BANTUL FLOOD INTELLIGENCE</h1>
<p>Integrated Rainfall, Flood Risk & Vulnerable Settlement Analytics System</p>
</div>
<div class="container">
<div class="grid">
<div class="card"><div>Stasiun Hujan</div><div class="value">{total_stasiun}</div></div>
<div class="card"><div>Kapanewon Teranalisis</div><div class="value">{jumlah_kapanewon}</div></div>
<div class="card"><div>Periode Curah Hujan</div><div class="value">{periode}</div></div>
<div class="card"><div>Status Geospatial</div><div class="value">SOURCE-AWARE</div></div>
</div>

<div class="section">
<h2>Modul Analitik</h2>
<ul>
<li>Rainfall Intelligence</li>
<li>Flood Risk Intelligence</li>
<li>Settlement Exposure</li>
<li>Geospatial Intelligence</li>
<li>Area Detail</li>
</ul>
</div>

<div class="section">
<h2>Status Layer Geospatial</h2>
<table>
<tr><th>Layer</th><th>Status</th></tr>
<tr><td>Flood Risk</td><td class="badge">{risk_status}</td></tr>
<tr><td>Settlement Kalurahan 2023</td><td class="badge">{kal_status}</td></tr>
<tr><td>Settlement Kapanewon 2023</td><td class="badge">{kap_status}</td></tr>
<tr><td>Rainfall Stations</td><td class="badge">{station_status}</td></tr>
</table>
</div>

<div class="section note">
<h2>Data Quality & Limitations</h2>
<p>Dashboard tidak melakukan rekonstruksi geometry atau asumsi CRS. Layer geospatial
hanya digunakan jika validasi Tahap 6 mendukungnya.</p>
<p>Priority Map belum diaktifkan karena hubungan antarindikator pada level wilayah
belum tervalidasi.</p>
<p>Dashboard bersifat analitik/monitoring dan bukan sistem prediksi kejadian banjir.</p>
</div>

<div class="section">
<h2>Geospatial Map</h2>
{f'<a class="button" href="../Geospatial/Bantul_Flood_Intelligence_Geospatial_Map.html">Buka Peta Geospatial Tahap 6</a>' if MAP_PATH else "<p>Peta geospatial Tahap 6 belum tersedia.</p>"}
</div>
</div>
</body>
</html>"""

dashboard_html_path.write_text(html_dashboard, encoding="utf-8")
print("Dashboard HTML:", dashboard_html_path)

# 22. QUALITY GATE TAHAP 7 — SOURCE AWARE
analytical_inputs_ok = all(
    not df.empty
    for df in [
        annual,
        monthly,
        station,
        risk,
        risk_class,
        settlement,
        settlement_completeness,
    ]
)

dashboard_html_ok = (
    dashboard_html_path.exists() and dashboard_html_path.stat().st_size > 0
)
stage6_status_ok = stage6_status in {
    "FINAL_PASS",
    "FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION",
}
risk_qc_only = risk_map_status == "QC_ONLY" and not risk_crs_proven
expected_region_counts = {"KALURAHAN": 75, "KAPANEWON": 17}
actual_region_counts = (
    area_rainfall_estimates.groupby("tingkat_wilayah")["wilayah"].nunique().to_dict()
)
expected_area_estimate_rows = sum(expected_region_counts.values()) * (
    area_rainfall_estimates["tahun"].nunique()
)
area_estimate_coverage_ok = (
    len(area_rainfall_estimates) == expected_area_estimate_rows
    and actual_region_counts == expected_region_counts
    and area_rainfall_estimates["status_estimasi"]
    .eq("ESTIMASI_SPASIAL_TIDAK_RESMI")
    .all()
)

# REVIEW teknis yang tidak terdokumentasi tetap menggagalkan quality gate.
unexplained_geo_review = any(
    str(status).startswith("REVIEW:") for status in geo_qc["Status"]
)

checks = {
    "Analytical inputs Tahap 5 tersedia": analytical_inputs_ok,
    "Dashboard HTML berhasil dibuat": dashboard_html_ok,
    "Geospatial QC berhasil dibaca": not geo_qc.empty,
    "Status resmi Tahap 6 tersedia": stage6_status_ok,
    "Risiko CRS belum terbukti dan ditandai QC_ONLY": risk_qc_only,
    "Estimasi hujan tersedia untuk setiap wilayah dan tahun sumber": area_estimate_coverage_ok,
    "Tidak ada geospatial error teknis yang tidak terdokumentasi": not unexplained_geo_review,
    "Priority Map tidak dipaksakan": True,
    "Source limitation terdokumentasi": True,
}

quality_dashboard = pd.DataFrame(
    [{"Check": key, "PASS": bool(value)} for key, value in checks.items()]
)
quality_dashboard["TAHAP6_STATUS"] = stage6_status
quality_dashboard["RISK_MAP_STATUS"] = risk_map_status
display(quality_dashboard)

if all(checks.values()):
    if stage6_status == "FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION" or any(
        status in {"PARTIAL", "QC_ONLY", "NOT_AVAILABLE"}
        for status in geo_qc["Status"].astype(str)
    ):
        status_akhir = "DASHBOARD READY — FINAL WITH DOCUMENTED SOURCE LIMITATION"
    else:
        status_akhir = "DASHBOARD FINAL PASS"
else:
    status_akhir = "DASHBOARD REVIEW — ADA MASALAH PIPELINE"

print("=" * 80)
print("STATUS RESMI TAHAP 6:", stage6_status)
print("STATUS LAYER RISIKO :", risk_map_status)
print("FINAL STATUS TAHAP 7:", status_akhir)
print("=" * 80)

quality_dashboard.to_csv(DASHBOARD_DIR / "dashboard_quality_gate.csv", index=False)
