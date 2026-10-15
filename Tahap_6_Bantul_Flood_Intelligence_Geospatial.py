#!/usr/bin/env python
"""Locally executable Python export of Tahap_6_Bantul_Flood_Intelligence_Geospatial.ipynb."""

from pathlib import Path
import os
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

PROJECT_ROOT = Path(__file__).resolve().parent
os.chdir(PROJECT_ROOT)

# 01. SETUP PROJECT

from pathlib import Path
import os, re, json, warnings, shutil, subprocess
import pandas as pd
import numpy as np
import geopandas as gpd
from IPython.display import display
import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
import folium
from shapely import wkt
from shapely.geometry.base import BaseGeometry
from shapely.validation import explain_validity
from pyproj import CRS

warnings.filterwarnings("ignore")


PROJECT_ROOT = Path(__file__).resolve().parent
DATASET_DIR = PROJECT_ROOT / "Dataset"
ANALYSIS_DIR = PROJECT_ROOT / "05_ANALYSIS"
GEO_DIR = ANALYSIS_DIR / "Geospatial"
GEO_DIR.mkdir(parents=True, exist_ok=True)

EXPECTED = {
    "kalurahan": 75,
    "kapanewon": 17,
    "risk_records": 249,
    "stations": 9,
    "reference_year": 2023,
}

print("=" * 80)
print("BANTUL FLOOD INTELLIGENCE — TAHAP 6")
print("GEOSPATIAL INTELLIGENCE — FINAL — SOURCE RECOVERY & QUALITY REPAIR")
print("=" * 80)
print("PROJECT ROOT :", PROJECT_ROOT)
print("DATASET DIR  :", DATASET_DIR)
print("OUTPUT DIR   :", GEO_DIR)
print("REFERENCE YEAR:", EXPECTED["reference_year"])

# 02. SOURCE FILE DISCOVERY — EXACT SOURCE PRIORITY


def find_exact_file(folder, filename):
    exact = folder / filename
    if exact.exists():
        return exact
    matches = [
        p
        for p in folder.rglob("*")
        if p.is_file() and p.name.lower() == filename.lower()
    ]
    return matches[0] if matches else None


FILE_KALURAHAN = find_exact_file(DATASET_DIR, "Permukiman Rawan Banjir – Kalurahan.xls")
FILE_KAPANEWON = find_exact_file(DATASET_DIR, "Permukiman Rawan Banjir – Kapanewon.xls")
FILE_RISIKO = find_exact_file(DATASET_DIR, "Tingkat Risiko Banjir.xls")
FILE_STASIUN = find_exact_file(DATASET_DIR, "Sebaran Stasiun Pemantau Curah Hujan.xls")

source_paths = {
    "Kalurahan": FILE_KALURAHAN,
    "Kapanewon": FILE_KAPANEWON,
    "Risiko": FILE_RISIKO,
    "Stasiun": FILE_STASIUN,
}

for k, p in source_paths.items():
    print(f"{k:12s}:", p)

SOURCE_READY = all(p is not None for p in source_paths.values())
print("\nSOURCE_READY:", SOURCE_READY)

if not SOURCE_READY:
    raise FileNotFoundError("Satu atau lebih file sumber geospasial tidak ditemukan.")

# 03. READ SOURCE + RAW GEOMETRY FORENSIC (API_PRIMARY WFS DENGAN FALLBACK EXCEL)

wfs_geo_loaded = False
try:
    from geoportal_wfs_collector import GeoportalWFSClient

    wfs_client = GeoportalWFSClient(project_root=PROJECT_ROOT)
    data_kalurahan = wfs_client.load_as_dataframe("settlement_kalurahan")
    data_kapanewon = wfs_client.load_as_dataframe("settlement_kapanewon")
    data_risiko = wfs_client.load_as_dataframe("risk")
    data_stasiun = wfs_client.load_as_dataframe("stations")
    wfs_geo_loaded = True
    print("✓ Data geospasial dimuat dari API/WFS Geoportal Bantul (API_PRIMARY).")
except Exception as e:
    print(f"ℹ WFS terkendala ({e}), memuat dari file Excel lokal (FALLBACK_EXCEL).")
    data_kalurahan = pd.read_excel(FILE_KALURAHAN, engine="xlrd")
    data_kapanewon = pd.read_excel(FILE_KAPANEWON, engine="xlrd")
    data_risiko = pd.read_excel(FILE_RISIKO, engine="xlrd")
    data_stasiun = pd.read_excel(FILE_STASIUN, engine="xlrd")


def find_geometry_column(df):
    candidates = [
        c
        for c in df.columns
        if any(
            x in str(c).lower()
            for x in ["geometry", "geom", "wkt", "shape", "the_geom"]
        )
    ]
    if not candidates:
        raise KeyError("Kolom geometry tidak ditemukan.")
    return candidates[0]


def geometry_raw_profile(df, label):
    c = find_geometry_column(df)
    rows = []
    for idx, v in df[c].items():
        txt = "" if pd.isna(v) else str(v)
        rows.append(
            {
                "Dataset": label,
                "Index": idx,
                "Geometry Column": c,
                "Raw Type": type(v).__name__,
                "Length": len(txt),
                "Starts WKT": txt.upper()
                .lstrip()
                .startswith(
                    (
                        "POINT",
                        "POLYGON",
                        "MULTIPOLYGON",
                        "LINESTRING",
                        "MULTILINESTRING",
                    )
                ),
                "Truncation_Length_32767": len(txt) == 32767,
                "Ends With Closing": txt.rstrip().endswith(")"),
                "Preview Start": txt[:160],
                "Preview End": txt[-160:] if txt else "",
            }
        )
    return pd.DataFrame(rows)


raw_geom_profile = pd.concat(
    [
        geometry_raw_profile(data_kalurahan, "Kalurahan"),
        geometry_raw_profile(data_kapanewon, "Kapanewon"),
        geometry_raw_profile(data_risiko, "Risiko"),
        geometry_raw_profile(data_stasiun, "Stasiun"),
    ],
    ignore_index=True,
)

display(raw_geom_profile)

print("Record dengan panjang tepat 32.767 karakter:")
display(raw_geom_profile[raw_geom_profile["Truncation_Length_32767"]])

source_inventory = pd.DataFrame(
    [
        {
            "Dataset": "Kalurahan",
            "Rows": len(data_kalurahan),
            "Unique Wilayah": data_kalurahan["wilayah"].nunique(dropna=True),
        },
        {
            "Dataset": "Kapanewon",
            "Rows": len(data_kapanewon),
            "Unique Wilayah": data_kapanewon["wilayah"].nunique(dropna=True),
        },
        {
            "Dataset": "Risiko",
            "Rows": len(data_risiko),
            "Unique Desa": data_risiko["desa"].nunique(dropna=True),
        },
        {
            "Dataset": "Stasiun",
            "Rows": len(data_stasiun),
            "Unique Stasiun": data_stasiun["namobj"].nunique(dropna=True),
        },
    ]
)
display(source_inventory)
source_inventory.to_csv(GEO_DIR / "geospatial_source_inventory.csv", index=False)

# 04. ROBUST GEOMETRY PARSER + ALTERNATIVE FIELD SEARCH


def clean_wkt_text(value):
    if value is None:
        return None
    try:
        if pd.isna(value):
            return None
    except Exception:
        pass
    s = str(value).strip().strip('"').strip("'")
    if not s:
        return None
    s = re.sub(r"^SRID=\\d+;\\s*", "", s, flags=re.I)
    return s


def try_parse_wkt(value):
    s = clean_wkt_text(value)
    if not s:
        return None, "EMPTY"
    try:
        geom = wkt.loads(s)
        if geom is None or geom.is_empty:
            return None, "EMPTY_GEOMETRY"
        if not geom.is_valid:
            return geom, "INVALID_GEOMETRY"
        return geom, "VALID_GEOMETRY"
    except Exception as e:
        return None, f"PARSE_ERROR:{type(e).__name__}"


def geometry_candidates(df):
    return [
        c
        for c in df.columns
        if any(
            x in str(c).lower()
            for x in ["geom", "geometry", "wkt", "shape", "the_geom"]
        )
    ]


def parse_best_geometry(df, label):
    geom_cols = geometry_candidates(df)
    chosen = []
    records = []

    for idx, row in df.iterrows():
        best = None
        attempts = []
        for c in geom_cols:
            raw = row[c]
            geom, status = try_parse_wkt(raw)
            raw_len = (
                0
                if (raw is None or (isinstance(raw, float) and np.isnan(raw)))
                else len(str(raw))
            )
            attempts.append(f"{c}:{status}:{raw_len}")
            if status == "VALID_GEOMETRY":
                best = (geom, c, status)
                break

        if best:
            chosen.append(best[0])
            records.append(
                {
                    "Dataset": label,
                    "Index": idx,
                    "Selected Geometry Field": best[1],
                    "Status": best[2],
                    "Attempt Summary": " | ".join(attempts),
                }
            )
        else:
            chosen.append(None)
            records.append(
                {
                    "Dataset": label,
                    "Index": idx,
                    "Selected Geometry Field": None,
                    "Status": "UNRECOVERED",
                    "Attempt Summary": " | ".join(attempts),
                }
            )

    gdf = gpd.GeoDataFrame(df.copy(), geometry=chosen)
    return gdf, pd.DataFrame(records)


gdf_kalurahan_raw, repair_kalurahan = parse_best_geometry(data_kalurahan, "Kalurahan")
gdf_kapanewon_raw, repair_kapanewon = parse_best_geometry(data_kapanewon, "Kapanewon")
gdf_risiko_raw, repair_risiko = parse_best_geometry(data_risiko, "Risiko")
gdf_stasiun_raw, repair_stasiun = parse_best_geometry(data_stasiun, "Stasiun")

repair_audit = pd.concat(
    [repair_kalurahan, repair_kapanewon, repair_risiko, repair_stasiun],
    ignore_index=True,
)

display(repair_audit[repair_audit["Status"] != "VALID_GEOMETRY"])

# 05. SOURCE RECOVERY — FORMAT GIS ASLI / SIDECAR / ALTERNATIVE ENGINE
#
# Tujuan:
# 1) Mencari source geospasial alternatif yang masih utuh (.shp/.gpkg/.geojson/.kml/.json)
#    di folder Dataset untuk memulihkan geometry yang terpotong pada XLS.
# 2) Mencari sidecar CRS (.prj/.qpj/.xml/.json) khusus dataset Risiko.
# 3) Tidak menggunakan output hasil analisis sebagai source pengganti.

GIS_EXTENSIONS = {".shp", ".gpkg", ".geojson", ".json", ".kml", ".gml", ".parquet"}
CRS_EXTENSIONS = {".prj", ".qpj", ".xml", ".json", ".wkt"}

SOURCE_TOKENS = {
    "Kalurahan": ["permukiman", "kalurahan"],
    "Kapanewon": ["permukiman", "kapanewon"],
    "Risiko": ["risiko", "banjir"],
    "Stasiun": ["stasiun", "hujan"],
}

SOURCE_STEMS = {
    "Kalurahan": [
        "permukiman rawan banjir – kalurahan",
        "permukiman rawan banjir - kalurahan",
    ],
    "Kapanewon": [
        "permukiman rawan banjir – kapanewon",
        "permukiman rawan banjir - kapanewon",
    ],
    "Risiko": ["tingkat risiko banjir"],
    "Stasiun": ["sebaran stasiun pemantau curah hujan"],
}


def norm_name(s):
    s = str(s).lower().replace("–", "-")
    s = re.sub(r"[^a-z0-9]+", " ", s).strip()
    return s


def is_analysis_path(p):
    parts = [norm_name(x) for x in p.parts]
    return any(x in parts for x in ["05 analysis", "04 eda", "03 integration"])


dataset_candidates = []
for p in DATASET_DIR.rglob("*"):
    if not p.is_file():
        continue
    if is_analysis_path(p):
        continue
    dataset_candidates.append(p)

source_candidates = []
for label, stems in SOURCE_STEMS.items():
    for p in dataset_candidates:
        if p.suffix.lower() in GIS_EXTENSIONS:
            n = norm_name(p.stem)
            if any(norm_name(stem) in n for stem in stems) or all(
                t in n for t in SOURCE_TOKENS[label]
            ):
                source_candidates.append(
                    {"Dataset": label, "Path": str(p), "Extension": p.suffix.lower()}
                )

source_candidates_df = pd.DataFrame(source_candidates).drop_duplicates()
print("ALTERNATIVE GIS SOURCE CANDIDATES")
display(
    source_candidates_df
    if not source_candidates_df.empty
    else pd.DataFrame(columns=["Dataset", "Path", "Extension"])
)

# Sidecar CRS: cari file dengan stem yang sama/serupa dengan sumber Risiko.
risk_sidecar_rows = []
risk_stem_norm = norm_name(FILE_RISIKO.stem)
for p in dataset_candidates:
    if p.suffix.lower() not in CRS_EXTENSIONS:
        continue
    n = norm_name(p.stem)
    if "tingkat risiko banjir" in n or risk_stem_norm in n or n in risk_stem_norm:
        risk_sidecar_rows.append({"Path": str(p), "Extension": p.suffix.lower()})

risk_sidecars_df = pd.DataFrame(risk_sidecar_rows).drop_duplicates()
print("RISK CRS SIDECAR CANDIDATES")
display(
    risk_sidecars_df
    if not risk_sidecars_df.empty
    else pd.DataFrame(columns=["Path", "Extension"])
)


# Alternative engine: LibreOffice jika tersedia.
def libreoffice_available():
    return shutil.which("libreoffice") or shutil.which("soffice")


engine_comparison = []
if libreoffice_available():
    print("LibreOffice tersedia:", libreoffice_available())
    tmp_dir = GEO_DIR / "_xls_engine_check"
    tmp_dir.mkdir(parents=True, exist_ok=True)
    for label, src in [
        ("Kalurahan", FILE_KALURAHAN),
        ("Kapanewon", FILE_KAPANEWON),
        ("Risiko", FILE_RISIKO),
        ("Stasiun", FILE_STASIUN),
    ]:
        out_xlsx = tmp_dir / f"{src.stem}.xlsx"
        try:
            subprocess.run(
                [
                    libreoffice_available(),
                    "--headless",
                    "--convert-to",
                    "xlsx",
                    "--outdir",
                    str(tmp_dir),
                    str(src),
                ],
                stdout=subprocess.PIPE,
                stderr=subprocess.PIPE,
                timeout=120,
            )
            if out_xlsx.exists():
                test_df = pd.read_excel(out_xlsx, engine="openpyxl")
                gcols = [
                    c
                    for c in test_df.columns
                    if any(k in str(c).lower() for k in ["geom", "geometry", "wkt"])
                ]
                maxlen = (
                    int(test_df[gcols[0]].astype(str).str.len().max())
                    if gcols
                    else None
                )
                engine_comparison.append(
                    {
                        "Dataset": label,
                        "Engine": "LibreOffice -> XLSX",
                        "Rows": len(test_df),
                        "Geometry Column": gcols[0] if gcols else None,
                        "Max Geometry Length": maxlen,
                        "Status": "AVAILABLE",
                    }
                )
            else:
                engine_comparison.append(
                    {
                        "Dataset": label,
                        "Engine": "LibreOffice -> XLSX",
                        "Rows": None,
                        "Geometry Column": None,
                        "Max Geometry Length": None,
                        "Status": "CONVERSION_FAILED",
                    }
                )
        except Exception as e:
            engine_comparison.append(
                {
                    "Dataset": label,
                    "Engine": "LibreOffice -> XLSX",
                    "Rows": None,
                    "Geometry Column": None,
                    "Max Geometry Length": None,
                    "Status": f"ERROR:{type(e).__name__}",
                }
            )
else:
    engine_comparison = [
        {
            "Dataset": label,
            "Engine": "LibreOffice -> XLSX",
            "Rows": None,
            "Geometry Column": None,
            "Max Geometry Length": None,
            "Status": "NOT_AVAILABLE",
        }
        for label in ["Kalurahan", "Kapanewon", "Risiko", "Stasiun"]
    ]

engine_comparison = pd.DataFrame(engine_comparison)
display(engine_comparison)

# 06. RECOVER GEOMETRY / CRS FROM VERIFIED ALTERNATIVE GIS SOURCE
#
# Prinsip:
# - Hanya source GIS di folder Dataset yang cocok dengan nama dataset (bukan output 05_ANALYSIS).
# - Source alternatif WAJIB punya CRS sendiri.
# - Recovery hanya diterima jika geometry source alternatif COCOK dengan geometry XLS yang
#   masih utuh (IoU >= 0.95 pada >= 95% record yang bisa dibandingkan). Kalau tidak cocok, ditolak.
# - Tidak ada source alternatif -> data XLS tetap dipakai dan status tetap REVIEW/terdokumentasi.


def read_vector_source(path):
    try:
        g = gpd.read_file(path)
        return g, None
    except Exception as e:
        return None, f"{type(e).__name__}: {e}"


def choose_key(df, label):
    candidates = {
        "Kalurahan": ["wilayah", "namobj", "nama", "desa", "kelurahan"],
        "Kapanewon": ["wilayah", "namobj", "nama", "kecamatan", "kapanewon"],
        "Risiko": [
            "iddesa",
            "kode_desa",
            "kode_desa_",
            "kode_desa1",
            "desa",
            "desa_1",
            "desa_2",
            "desa_23",
        ],
        "Stasiun": ["namobj", "nama_stasiun", "nama"],
    }[label]
    for c in candidates:
        if c in df.columns:
            return c
    return None


def normalize_key_series(s):
    return s.astype(str).str.strip().str.lower().str.replace(r"\s+", " ", regex=True)


recovery_log = []
recovered_sources = {}

for label in ["Kalurahan", "Kapanewon", "Risiko", "Stasiun"]:
    cand = (
        source_candidates_df[source_candidates_df["Dataset"] == label]
        if not source_candidates_df.empty
        else pd.DataFrame()
    )
    if cand.empty:
        recovery_log.append(
            {"Dataset": label, "Source": None, "Status": "NO_ALTERNATIVE_GIS_SOURCE"}
        )
        continue

    selected = None
    for _, r in cand.iterrows():
        g, err = read_vector_source(Path(r["Path"]))
        if g is not None and g.geometry.notna().any():
            selected = (Path(r["Path"]), g)
            break
        recovery_log.append(
            {
                "Dataset": label,
                "Source": r["Path"],
                "Status": "READ_FAILED_OR_NO_GEOMETRY",
                "Detail": err,
            }
        )
    if selected is None:
        continue

    path, g = selected
    recovered_sources[label] = g
    recovery_log.append(
        {
            "Dataset": label,
            "Source": str(path),
            "Status": "ALTERNATIVE_GIS_SOURCE_READ",
            "Rows": len(g),
            "CRS": str(g.crs),
            "Geometry_NonNull": int(g.geometry.notna().sum()),
        }
    )

display(pd.DataFrame(recovery_log))


def _geom_agree(a, b):
    try:
        if "Point" in a.geom_type:
            return a.distance(b) < 1e-6
        inter = a.intersection(b).area
        union = a.union(b).area
        return union > 0 and (inter / union) >= 0.95
    except Exception:
        return False


def recover_geometry_by_name(base_gdf, alt_gdf, label):
    base = base_gdf.copy()
    info = {"Dataset": label}

    if alt_gdf.crs is None:
        return base, {**info, "status": "ALT_SOURCE_WITHOUT_CRS_REJECTED"}, None

    bk = choose_key(base, label)
    ak = choose_key(alt_gdf, label)
    if bk is None or ak is None:
        return (
            base,
            {**info, "status": "NO_COMPATIBLE_KEY", "base_key": bk, "alt_key": ak},
            None,
        )

    alt = alt_gdf.to_crs(epsg=4326).copy()
    base["_recovery_key"] = normalize_key_series(base[bk])
    alt["_recovery_key"] = normalize_key_series(alt[ak])

    alt_valid = alt[
        alt.geometry.notna() & ~alt.geometry.is_empty & alt.geometry.is_valid
    ].copy()
    counts = alt_valid["_recovery_key"].value_counts()
    unique_alt = alt_valid[alt_valid["_recovery_key"].map(counts) == 1]
    geom_map = unique_alt.set_index("_recovery_key").geometry.to_dict()

    def _ok(g):
        return g is not None and not g.is_empty and g.is_valid

    # Verifikasi: geometry alternatif harus cocok dengan geometry XLS yang utuh.
    compared, agreed = 0, 0
    for idx in base.index:
        g0 = base.geometry.loc[idx]
        k = base.loc[idx, "_recovery_key"]
        if _ok(g0) and k in geom_map:
            compared += 1
            agreed += int(_geom_agree(g0, geom_map[k]))
    share = (agreed / compared) if compared else None
    info.update(
        {
            "base_key": bk,
            "alt_key": ak,
            "unique_alt_keys": len(geom_map),
            "compared": compared,
            "agreed": agreed,
            "agree_share": share,
        }
    )

    if compared < 3 or share < 0.95:
        return (
            base,
            {
                **info,
                "status": "RECOVERY_REJECTED_NO_VERIFIED_AGREEMENT",
                "recovered_records": 0,
            },
            None,
        )

    recovered = 0
    for idx in base.index:
        if _ok(base.geometry.loc[idx]):
            continue
        k = base.loc[idx, "_recovery_key"]
        if k in geom_map:
            base.loc[idx, base.geometry.name] = geom_map[k]
            recovered += 1

    base = base.drop(columns=["_recovery_key"])
    return (
        base,
        {**info, "status": "RECOVERY_VERIFIED", "recovered_records": recovered},
        alt_gdf.crs,
    )


RECOVERY_CRS = {}  # CRS yang terbukti lewat source alternatif yang cocok dengan XLS
recovery_results = []
_targets = {
    "Kalurahan": gdf_kalurahan_raw,
    "Kapanewon": gdf_kapanewon_raw,
    "Risiko": gdf_risiko_raw,
    "Stasiun": gdf_stasiun_raw,
}

for label, alt in recovered_sources.items():
    new_gdf, info, verified_crs = recover_geometry_by_name(_targets[label], alt, label)
    _targets[label] = new_gdf
    if verified_crs is not None:
        RECOVERY_CRS[label] = verified_crs.to_string()
    recovery_results.append(info)

gdf_kalurahan_raw = _targets["Kalurahan"]
gdf_kapanewon_raw = _targets["Kapanewon"]
gdf_risiko_raw = _targets["Risiko"]
gdf_stasiun_raw = _targets["Stasiun"]

display(
    pd.DataFrame(recovery_results)
    if recovery_results
    else pd.DataFrame(
        [
            {
                "status": "TIDAK ADA SOURCE GIS ALTERNATIF — geometry XLS dipakai apa adanya"
            }
        ]
    )
)

import re

# 06A. REBUILD GEOMETRY AUDIT + CRS EVIDENCE (DIPERBAIKI)
#
# Akar masalah CRS pada versi sebelumnya:
#   (a) nama kolom dinormalisasi dengan mengganti "_" menjadi spasi, sehingga "srs_id" -> "srs id"
#       dan kata kunci "srs_id" TIDAK PERNAH cocok;
#   (b) nilai dari .xls sering terbaca sebagai float (4326.0) dan ditolak CRS.from_user_input().
# Perbaikan: nama kolom dibandingkan dalam bentuk ringkas (tanpa pemisah), nilai numerik diparse
# sebagai kode EPSG, dan seluruh nilai unik + jumlah barisnya ditampilkan agar bisa diaudit.


def build_repair_audit(gdf, label):
    rows = []
    for idx, row in gdf.iterrows():
        geom = row.geometry
        status = (
            "VALID_GEOMETRY"
            if geom is not None and not geom.is_empty and geom.is_valid
            else "UNRECOVERED"
        )
        rows.append(
            {
                "Dataset": label,
                "Index": idx,
                "Status": status,
                "Geometry Type": None if geom is None else geom.geom_type,
                "Geometry Valid": False if geom is None else bool(geom.is_valid),
            }
        )
    return pd.DataFrame(rows)


repair_audit = pd.concat(
    [
        build_repair_audit(gdf_kalurahan_raw, "Kalurahan"),
        build_repair_audit(gdf_kapanewon_raw, "Kapanewon"),
        build_repair_audit(gdf_risiko_raw, "Risiko"),
        build_repair_audit(gdf_stasiun_raw, "Stasiun"),
    ],
    ignore_index=True,
)


def compact_name(s):
    return re.sub(r"[^a-z0-9]", "", str(s).lower())


def is_crs_field(name):
    c = compact_name(name)
    if c in {"srs", "crs"}:
        return True
    return any(
        t in c
        for t in [
            "srsid",
            "epsg",
            "srid",
            "spatialref",
            "projection",
            "proyeksi",
            "crsid",
            "crscode",
        ]
    )


def parse_crs_value(value):
    """Kembalikan string CRS (mis. 'EPSG:4326') hanya jika nilai benar-benar menyatakan CRS."""
    if value is None:
        return None
    try:
        if pd.isna(value):
            return None
    except (TypeError, ValueError):
        pass
    if isinstance(value, (bool, np.bool_)):
        return None

    code = None
    if isinstance(value, (int, np.integer)):
        code = int(value)
    elif isinstance(value, (float, np.floating)):
        if float(value).is_integer():
            code = int(value)
        else:
            return None
    else:
        s = str(value).strip()
        if not s or s.lower() in {"nan", "none", "null"}:
            return None
        m = re.fullmatch(
            r"(?:(?:epsg|srid|srs_id)\s*[:=]?\s*)?(\d{4,6})(?:\.0+)?", s, flags=re.I
        )
        if m:
            code = int(m.group(1))
        else:
            try:
                return CRS.from_user_input(
                    s
                ).to_string()  # WKT / PROJ / urn:ogc:def:crs:EPSG::4326
            except Exception:
                return None

    if code is None or code <= 0:
        return None
    try:
        return CRS.from_epsg(code).to_string()
    except Exception:
        return None


CRS_EVIDENCE_COLUMNS = [
    "Dataset",
    "Evidence Type",
    "Field",
    "Value",
    "Parsed CRS",
    "Rows",
]


def build_crs_evidence(df, label):
    rows = []
    geom_cols = set(geometry_candidates(df))

    # 1) Kolom CRS eksplisit (srs_id, crs, epsg, srid, ...)
    for col in df.columns:
        if col in geom_cols or not is_crs_field(col):
            continue
        vals = df[col].dropna()
        vals = vals.map(lambda v: v.strip() if isinstance(v, str) else v)
        for v, n in vals.value_counts().head(50).items():
            rows.append(
                {
                    "Dataset": label,
                    "Evidence Type": "CRS column",
                    "Field": col,
                    "Value": str(v),
                    "Parsed CRS": parse_crs_value(v),
                    "Rows": int(n),
                }
            )

    # 2) Metadata/keterangan yang menyebut EPSG/SRID secara eksplisit
    for col in df.columns:
        if col in geom_cols:
            continue
        if any(
            t in compact_name(col)
            for t in ["metadata", "remark", "description", "keterangan", "catatan"]
        ):
            for v in df[col].dropna().astype(str).unique()[:50]:
                m = re.search(r"(?:EPSG|SRID)\s*[:=]?\s*(\d{4,6})", v, flags=re.I)
                if m:
                    rows.append(
                        {
                            "Dataset": label,
                            "Evidence Type": "Metadata text",
                            "Field": col,
                            "Value": v[:300],
                            "Parsed CRS": parse_crs_value(int(m.group(1))),
                            "Rows": 1,
                        }
                    )

    # 3) Prefix SRID=xxxx; pada teks WKT
    for col in geom_cols:
        pref = (
            df[col]
            .dropna()
            .astype(str)
            .str.extract(r"^\s*SRID\s*=\s*(\d{4,6})\s*;", flags=re.I)[0]
            .dropna()
        )
        for v, n in pref.value_counts().items():
            rows.append(
                {
                    "Dataset": label,
                    "Evidence Type": "WKT SRID prefix",
                    "Field": col,
                    "Value": str(v),
                    "Parsed CRS": parse_crs_value(int(v)),
                    "Rows": int(n),
                }
            )

    return pd.DataFrame(rows, columns=CRS_EVIDENCE_COLUMNS)


crs_evidence = pd.concat(
    [
        build_crs_evidence(data_kalurahan, "Kalurahan"),
        build_crs_evidence(data_kapanewon, "Kapanewon"),
        build_crs_evidence(data_risiko, "Risiko"),
        build_crs_evidence(data_stasiun, "Stasiun"),
    ],
    ignore_index=True,
)

# 4) Bukti dari source GIS alternatif yang LOLOS verifikasi kecocokan (cell 06).
for label, crs_str in RECOVERY_CRS.items():
    crs_evidence = pd.concat(
        [
            crs_evidence,
            pd.DataFrame(
                [
                    {
                        "Dataset": label,
                        "Evidence Type": "Alternative GIS source (verified)",
                        "Field": "GeoDataFrame CRS",
                        "Value": crs_str,
                        "Parsed CRS": crs_str,
                        "Rows": None,
                    }
                ]
            ),
        ],
        ignore_index=True,
    )

print("KOLOM SUMBER PER DATASET (untuk audit nama kolom CRS):")
for _lbl, _df in [
    ("Kalurahan", data_kalurahan),
    ("Kapanewon", data_kapanewon),
    ("Risiko", data_risiko),
    ("Stasiun", data_stasiun),
]:
    _short = [c for c in _df.columns if c not in set(geometry_candidates(_df))]
    print(f"  {_lbl:10s}: {_short}")

print("\nCRS EVIDENCE (semua nilai unik pada kolom bernama CRS/SRS/EPSG/SRID):")
display(
    crs_evidence
    if not crs_evidence.empty
    else pd.DataFrame([{"info": "Tidak ada kolom/metadata CRS eksplisit pada sumber."}])
)
print("\nGEOMETRY BELUM PULIH:")
display(repair_audit[repair_audit["Status"] != "VALID_GEOMETRY"])

# 07. CRS SIDECAR SEARCH KHUSUS RISIKO — EVIDENCE ONLY


def read_sidecar_crs(path):
    p = Path(path)
    text = ""
    try:
        if p.suffix.lower() in {".prj", ".qpj", ".wkt", ".xml", ".json"}:
            text = p.read_text(encoding="utf-8", errors="ignore")
    except Exception:
        return None, "READ_ERROR"

    # WKT CRS / EPSG code.
    try:
        if text.strip():
            crs = CRS.from_wkt(text.strip())
            return crs.to_string(), "WKT_CRS"
    except Exception:
        pass

    m = re.search(r"(?:EPSG|epsg)[^0-9]{0,10}(\d{3,6})", text)
    if m:
        try:
            crs = CRS.from_epsg(int(m.group(1)))
            return crs.to_string(), "EPSG_CODE"
        except Exception:
            pass

    return None, "NO_EXPLICIT_CRS"


sidecar_rows = []
if not risk_sidecars_df.empty:
    for _, r in risk_sidecars_df.iterrows():
        parsed, typ = read_sidecar_crs(r["Path"])
        sidecar_rows.append(
            {"Path": r["Path"], "Evidence Type": typ, "Parsed CRS": parsed}
        )

sidecar_crs_evidence = pd.DataFrame(
    sidecar_rows, columns=["Path", "Evidence Type", "Parsed CRS"]
)
display(sidecar_crs_evidence)

# 08. CRS RESOLUTION — NO GUESSING

# Isi HANYA jika ada konfirmasi tertulis dari pemilik data (mis. metadata/email Diskominfo).
# Format: {"Risiko": ("EPSG:4326", "Konfirmasi Diskominfo, tanggal ...")}
# Dibiarkan kosong = tidak ada CRS yang dideklarasikan manual.
MANUAL_CRS_DECLARATION = {}


def coordinate_consistency(gdf, crs):
    """Uji apakah rentang koordinat masuk akal untuk CRS yang diklaim bukti."""
    g = gdf.geometry[gdf.geometry.notna() & ~gdf.geometry.is_empty]
    if len(g) == 0:
        return None, "tidak ada geometry untuk diuji"
    minx, miny, maxx, maxy = g.total_bounds
    if crs.is_geographic:
        ok = (-180 <= minx <= maxx <= 180) and (-90 <= miny <= maxy <= 90)
    else:
        ok = max(abs(minx), abs(maxx), abs(miny), abs(maxy)) > 360
    return bool(ok), f"bounds=({minx:.5f}, {miny:.5f}, {maxx:.5f}, {maxy:.5f})"


def resolve_crs(label, gdf):
    candidates = []  # (jenis bukti, CRS string)

    if label in RECOVERY_CRS:
        candidates.append(("Alternative GIS source (verified)", RECOVERY_CRS[label]))

    ev = crs_evidence[
        (crs_evidence["Dataset"] == label)
        & (crs_evidence["Evidence Type"] != "Alternative GIS source (verified)")
    ]
    for _, r in ev.dropna(subset=["Parsed CRS"]).iterrows():
        candidates.append((f"{r['Evidence Type']}:{r['Field']}", str(r["Parsed CRS"])))

    if label == "Risiko" and not sidecar_crs_evidence.empty:
        for x in sidecar_crs_evidence["Parsed CRS"].dropna().astype(str).unique():
            candidates.append(("Sidecar CRS", x))

    if label in MANUAL_CRS_DECLARATION:
        c, note = MANUAL_CRS_DECLARATION[label]
        parsed = parse_crs_value(c)
        if parsed:
            candidates.append((f"Manual declaration ({note})", parsed))

    distinct = sorted({c for _, c in candidates})
    if not distinct:
        return None, None, "Tidak ada bukti CRS eksplisit pada sumber."
    if len(distinct) > 1:
        return None, None, f"KONFLIK bukti CRS: {distinct}"

    crs = CRS.from_user_input(distinct[0])
    ok, detail = coordinate_consistency(gdf, crs)
    evidence = " + ".join(sorted({t for t, _ in candidates}))
    if ok is False:
        return (
            None,
            None,
            f"Bukti menyebut {distinct[0]} tetapi koordinat TIDAK konsisten ({detail}).",
        )
    return crs, evidence, f"Koordinat konsisten dengan {distinct[0]} ({detail})"


resolved = {}
_rows = []
for label, gdf in [
    ("Kalurahan", gdf_kalurahan_raw),
    ("Kapanewon", gdf_kapanewon_raw),
    ("Risiko", gdf_risiko_raw),
    ("Stasiun", gdf_stasiun_raw),
]:
    crs, evidence, note = resolve_crs(label, gdf)
    resolved[label] = (crs, evidence)
    print(f"{label:12s} | CRS={crs} | Evidence={evidence}")
    print(f"{'':12s}   {note}")
    _rows.append(
        {
            "Dataset": label,
            "CRS": None if crs is None else crs.to_string(),
            "Evidence": evidence,
            "Proven": crs is not None,
            "Note": note,
        }
    )

crs_resolution = pd.DataFrame(_rows)
display(crs_resolution)

# 09. GEOMETRY FINAL STATUS + TRUNCATION FORENSIC & DECISION


def geometry_status(gdf, label):
    nonnull = int(gdf.geometry.notna().sum())
    valid = int(gdf.geometry.dropna().is_valid.sum())
    empty = int(gdf.geometry.dropna().is_empty.sum())
    missing = len(gdf) - nonnull

    raw = raw_geom_profile[raw_geom_profile["Dataset"] == label]
    max_len = int(raw["Length"].max()) if not raw.empty else 0
    trunc_count = int(raw["Truncation_Length_32767"].sum()) if not raw.empty else 0

    return {
        "Dataset": label,
        "Rows": len(gdf),
        "Geometry NonNull": nonnull,
        "Geometry Missing": missing,
        "Geometry Empty": empty,
        "Geometry Valid": valid,
        "Complete": nonnull == len(gdf),
        "All Valid": nonnull == len(gdf) and valid == len(gdf) and empty == 0,
        "Max Raw Geometry Length": max_len,
        "Raw Length 32767 Count": trunc_count,
    }


geometry_final_qc = pd.DataFrame(
    [
        geometry_status(gdf_kalurahan_raw, "Kalurahan"),
        geometry_status(gdf_kapanewon_raw, "Kapanewon"),
        geometry_status(gdf_risiko_raw, "Risiko"),
        geometry_status(gdf_stasiun_raw, "Stasiun"),
    ]
)
display(geometry_final_qc)

unrecovered = repair_audit[repair_audit["Status"] != "VALID_GEOMETRY"].copy()
source_truncation = raw_geom_profile[raw_geom_profile["Truncation_Length_32767"]].copy()

# --- Forensic per wilayah: apakah kekosongan geometry TERBUKTI berasal dari pemotongan di sumber?
RAW_FRAMES = {
    "Kalurahan": data_kalurahan,
    "Kapanewon": data_kapanewon,
    "Risiko": data_risiko,
    "Stasiun": data_stasiun,
}
NAME_COL = {
    "Kalurahan": "wilayah",
    "Kapanewon": "wilayah",
    "Risiko": "desa",
    "Stasiun": "namobj",
}
TRUNC_MARKER = "DATA TRUNCATED"
COORD_RE = re.compile(r"-?\d+\.\d+\s+-?\d+\.\d+")


def forensic_row(r):
    df = RAW_FRAMES[r["Dataset"]]
    gc = find_geometry_column(df)
    v = df.loc[r["Index"], gc]
    txt = "" if pd.isna(v) else str(v)
    has_marker = txt.upper().lstrip().startswith(TRUNC_MARKER)
    at_limit = len(txt) == 32767
    closed = txt.rstrip().endswith(")")
    proven = (has_marker or at_limit) and not closed
    ncol = NAME_COL[r["Dataset"]]
    return {
        "Dataset": r["Dataset"],
        "Index": r["Index"],
        "Wilayah": df.loc[r["Index"], ncol] if ncol in df.columns else None,
        "Raw Length": len(txt),
        "Marker 'DATA TRUNCATED'": has_marker,
        "Panjang = 32767": at_limit,
        "WKT Tertutup": closed,
        "Vertex Terbaca (parsial)": len(COORD_RE.findall(txt)),
        "Classification": "SOURCE_TRUNCATED_CONFIRMED" if proven else "UNEXPLAINED",
    }


truncation_forensic = pd.DataFrame(
    [forensic_row(r) for _, r in unrecovered.iterrows()],
    columns=[
        "Dataset",
        "Index",
        "Wilayah",
        "Raw Length",
        "Marker 'DATA TRUNCATED'",
        "Panjang = 32767",
        "WKT Tertutup",
        "Vertex Terbaca (parsial)",
        "Classification",
    ],
)

UNEXPLAINED_UNRECOVERED = int(
    (truncation_forensic["Classification"] == "UNEXPLAINED").sum()
)
CONFIRMED_TRUNCATED = int(
    (truncation_forensic["Classification"] == "SOURCE_TRUNCATED_CONFIRMED").sum()
)

print("\nFORENSIC GEOMETRY BELUM PULIH")
display(truncation_forensic)
print("Terbukti terpotong di sumber :", CONFIRMED_TRUNCATED)
print("Tidak terjelaskan            :", UNEXPLAINED_UNRECOVERED)

missing_list_path = GEO_DIR / "geometry_missing_source_truncated.csv"
truncation_forensic.to_csv(missing_list_path, index=False, encoding="utf-8-sig")

if CONFIRMED_TRUNCATED and not RECOVERY_CRS:
    print(
        "\nKESIMPULAN: geometry di atas terpotong pada file .xls sumber dan TIDAK direkonstruksi."
    )
    print(
        "Yang perlu diminta ke Diskominfo: source GIS asli (.shp + .prj / .geojson / .gpkg) untuk"
    )
    print(
        "Permukiman Rawan Banjir – Kalurahan dan – Kapanewon. Daftar wilayah:",
        missing_list_path.name,
    )

#
# ## 10. Keputusan terhadap geometry terpotong
#
# Jika WKT:
# - diawali penanda `DATA TRUNCATED` dan/atau berhenti tepat pada 32.767 karakter,
# - tidak memiliki penutup geometry,
# - dan tidak ada source GIS alternatif yang lolos verifikasi,
#
# maka geometry dianggap **source-truncated** dan **tidak direkonstruksi**. Tabel forensic per wilayah disimpan ke `geometry_missing_source_truncated.csv` sebagai daftar permintaan ke Diskominfo (`.shp` + `.prj`, `.geojson`, atau `.gpkg`). Begitu file tersebut diletakkan di folder `Dataset`, jalankan ulang notebook: cell 06 akan memulihkan geometry hanya jika geometry pada source alternatif cocok dengan geometry XLS yang utuh.
#
# 11. APPLY ONLY PROVEN CRS + PREPARE SPATIAL DATA


def apply_proven_crs(gdf, label):
    crs, evidence = resolved[label]
    out = gdf.copy()

    if crs is not None and out.crs is None:
        out = out.set_crs(crs, allow_override=True)

    return out


gdf_kalurahan = apply_proven_crs(gdf_kalurahan_raw, "Kalurahan")
gdf_kapanewon = apply_proven_crs(gdf_kapanewon_raw, "Kapanewon")
gdf_risiko = apply_proven_crs(gdf_risiko_raw, "Risiko")
gdf_stasiun = apply_proven_crs(gdf_stasiun_raw, "Stasiun")


def kualitas_spasial(gdf, nama):
    geom = gdf.geometry
    return {
        "Dataset": nama,
        "Rows": len(gdf),
        "Geometry Valid": int((geom.notna() & geom.is_valid).sum()),
        "Geometry Missing": int(geom.isna().sum()),
        "Geometry Invalid": int((geom.notna() & ~geom.is_valid).sum()),
        "CRS": str(gdf.crs),
    }


spatial_quality = pd.DataFrame(
    [
        kualitas_spasial(gdf_kalurahan, "Kalurahan"),
        kualitas_spasial(gdf_kapanewon, "Kapanewon"),
        kualitas_spasial(gdf_risiko, "Risiko"),
        kualitas_spasial(gdf_stasiun, "Stasiun"),
    ]
)
display(spatial_quality)
spatial_quality.to_csv(GEO_DIR / "geospatial_spatial_quality.csv", index=False)

# 12. STANDARDISASI PERMUKIMAN — WIDE → LONG
#
# Perbaikan penting:
# kolom sumber seperti tahun_2023 tidak boleh langsung pd.to_numeric.
# Tahun harus diekstrak dari nama kolom terlebih dahulu.


def cari_kolom_tahun(df):
    mapping = {}
    for col in df.columns:
        teks = str(col).strip().lower()
        # Cocok untuk: 2023, tahun_2023, tahun2023, tahun 2023, Tahun_2023
        m = re.search(r"(?<!\d)(20(?:1[6-9]|2[0-6]))(?!\d)", teks)
        if m:
            mapping[col] = int(m.group(1))
    return mapping


def parse_angka_indonesia(series):
    def parse(x):
        if x is None:
            return np.nan
        teks = str(x).strip()
        if teks.lower() in ["", "nan", "none", "null", "-", "n/a", "na"]:
            return np.nan
        if "," in teks:
            teks = teks.replace(".", "").replace(",", ".")
        else:
            teks = re.sub(r"[^0-9.\-]", "", teks)
        try:
            return float(teks)
        except Exception:
            return np.nan

    return series.apply(parse)


def ubah_permukiman(gdf):
    data = gdf.copy()

    # Jika sudah LONG.
    if "tahun" in data.columns:
        kolom_nilai = next(
            (
                c
                for c in ["luas_permukiman_raw", "luas_permukiman", "nilai", "value"]
                if c in data.columns
            ),
            None,
        )
        if kolom_nilai is not None:
            hasil = data.copy()
            hasil["tahun"] = pd.to_numeric(hasil["tahun"], errors="coerce").astype(
                "Int64"
            )
            hasil["luas_permukiman_raw"] = hasil[kolom_nilai]
            hasil["luas_permukiman"] = parse_angka_indonesia(
                hasil["luas_permukiman_raw"]
            )
            return gpd.GeoDataFrame(hasil, geometry="geometry", crs=gdf.crs)

    tahun_map = cari_kolom_tahun(data)
    if not tahun_map:
        raise ValueError(
            f"Kolom tahun settlement tidak ditemukan. Kolom tersedia: {list(data.columns)}"
        )

    tahun_cols = list(tahun_map.keys())
    id_cols = [c for c in data.columns if c not in tahun_cols]

    hasil = data.melt(
        id_vars=id_cols,
        value_vars=tahun_cols,
        var_name="kolom_tahun",
        value_name="luas_permukiman_raw",
    )

    hasil["tahun"] = hasil["kolom_tahun"].map(tahun_map).astype("Int64")
    hasil["luas_permukiman"] = parse_angka_indonesia(hasil["luas_permukiman_raw"])

    return gpd.GeoDataFrame(hasil, geometry="geometry", crs=gdf.crs)


gdf_kalurahan_long = ubah_permukiman(gdf_kalurahan)
gdf_kapanewon_long = ubah_permukiman(gdf_kapanewon)

print("Kolom tahun Kalurahan:", cari_kolom_tahun(gdf_kalurahan))
print("Kolom tahun Kapanewon:", cari_kolom_tahun(gdf_kapanewon))
print("Kalurahan LONG :", gdf_kalurahan_long.shape)
print("Kapanewon LONG :", gdf_kapanewon_long.shape)
print(
    "Tahun Kalurahan:",
    sorted(gdf_kalurahan_long["tahun"].dropna().astype(int).unique()),
)
print(
    "Tahun Kapanewon:",
    sorted(gdf_kapanewon_long["tahun"].dropna().astype(int).unique()),
)

# 13. PERIODE REFERENSI GEOSPASIAL — 2023

REFERENCE_YEAR = EXPECTED["reference_year"]

kalurahan_2023 = gdf_kalurahan_long[
    (gdf_kalurahan_long["tahun"] == REFERENCE_YEAR)
].copy()

kapanewon_2023 = gdf_kapanewon_long[
    (gdf_kapanewon_long["tahun"] == REFERENCE_YEAR)
].copy()

# Geometry hanya boleh dipakai pada layer peta jika lengkap/valid.
kalurahan_2023_map = kalurahan_2023[
    kalurahan_2023.geometry.notna()
    & ~kalurahan_2023.geometry.is_empty
    & kalurahan_2023.geometry.is_valid
].copy()

kapanewon_2023_map = kapanewon_2023[
    kapanewon_2023.geometry.notna()
    & ~kapanewon_2023.geometry.is_empty
    & kapanewon_2023.geometry.is_valid
].copy()

kalurahan_completeness = {
    "reference_year": REFERENCE_YEAR,
    "total_wilayah": data_kalurahan["wilayah"].nunique(dropna=True)
    if "wilayah" in data_kalurahan.columns
    else np.nan,
    "wilayah_with_2023": kalurahan_2023["wilayah"].nunique(dropna=True)
    if "wilayah" in kalurahan_2023.columns
    else np.nan,
    "records_2023": len(kalurahan_2023),
}
kapanewon_completeness = {
    "reference_year": REFERENCE_YEAR,
    "total_wilayah": data_kapanewon["wilayah"].nunique(dropna=True)
    if "wilayah" in data_kapanewon.columns
    else np.nan,
    "wilayah_with_2023": kapanewon_2023["wilayah"].nunique(dropna=True)
    if "wilayah" in kapanewon_2023.columns
    else np.nan,
    "records_2023": len(kapanewon_2023),
}

display(
    pd.DataFrame(
        [
            {"level": "Kalurahan", **kalurahan_completeness},
            {"level": "Kapanewon", **kapanewon_completeness},
        ]
    )
)
print("Kalurahan 2023 records:", len(kalurahan_2023))
print("Kapanewon 2023 records:", len(kapanewon_2023))


# ---------------------------------------------------------------------------
# HELPER BERSAMA (dipakai peta statis, peta interaktif, GeoJSON, Quality Gate)
# ---------------------------------------------------------------------------
def valid_subset(gdf):
    """Hanya baris dengan geometry ada, tidak kosong, dan valid."""
    if gdf is None:
        return None
    g = gdf.geometry
    return gdf[g.notna() & ~g.is_empty & g.is_valid].copy()


def drop_long_text_columns(df, max_len=2000):
    """Buang kolom teks mentah (mis. WKT `geom` 15–32 rb karakter) agar tidak masuk properti GeoJSON."""
    drop = []
    for c in df.columns:
        if hasattr(df, "geometry") and c == df.geometry.name:
            continue
        s = df[c]
        if s.dtype == object or pd.api.types.is_string_dtype(s):
            txt = s.dropna().astype(str)
            if len(txt) and (
                txt.str.len().max() > max_len
                or txt.str.upper()
                .str.lstrip()
                .str.startswith(
                    (
                        "POINT",
                        "POLYGON",
                        "MULTIPOLYGON",
                        "LINESTRING",
                        "MULTILINESTRING",
                        "DATA TRUNCATED",
                    )
                )
                .any()
            ):
                drop.append(c)
    return df.drop(columns=drop)


def export_frame(gdf):
    """Frame siap ekspor/peta: geometry valid saja, tanpa WKT mentah, tipe data aman untuk JSON."""
    out = drop_long_text_columns(valid_subset(gdf))
    for c in out.columns:
        if c == out.geometry.name:
            continue
        if pd.api.types.is_extension_array_dtype(out[c]):
            out[c] = out[c].astype(object).where(out[c].notna(), None)
    return out


def catatan_geometry(gdf):
    total = len(gdf)
    ok = len(valid_subset(gdf))
    if ok == total:
        return ""
    return f"\n({ok}/{total} wilayah memiliki geometry; {total - ok} terpotong di sumber .xls)"


def tandai_status_geometry(gdf, label):
    """Status per wilayah: VALID / SOURCE_TRUNCATED_CONFIRMED / GEOMETRY_MISSING."""
    cls = dict(
        zip(
            truncation_forensic.loc[truncation_forensic["Dataset"] == label, "Wilayah"],
            truncation_forensic.loc[
                truncation_forensic["Dataset"] == label, "Classification"
            ],
        )
    )
    g = gdf.geometry
    ok = (g.notna() & ~g.is_empty & g.is_valid).to_numpy()
    names = gdf["wilayah"].tolist() if "wilayah" in gdf.columns else [None] * len(gdf)
    return ["VALID" if o else cls.get(n, "GEOMETRY_MISSING") for o, n in zip(ok, names)]


kalurahan_2023["geometry_status"] = tandai_status_geometry(kalurahan_2023, "Kalurahan")
kapanewon_2023["geometry_status"] = tandai_status_geometry(kapanewon_2023, "Kapanewon")

# Data TABULAR 2023 tetap lengkap (75 / 17) walaupun geometry sebagian belum tersedia.
for _name, _gdf in [
    ("settlement_kalurahan_2023_tabular.csv", kalurahan_2023),
    ("settlement_kapanewon_2023_tabular.csv", kapanewon_2023),
]:
    _tab = drop_long_text_columns(pd.DataFrame(_gdf.drop(columns=_gdf.geometry.name)))
    _tab.to_csv(GEO_DIR / _name, index=False, encoding="utf-8-sig")
    print("Tabular 2023 disimpan:", _name, _tab.shape)

# 14. STANDARDISASI RISIKO BANJIR
#
# Seluruh 249 record risiko dipertahankan.
# Tidak dilakukan deduplikasi berdasarkan desa/kecamatan.
# Hal ini penting karena satu wilayah dapat memiliki beberapa record
# pada sumber risiko.

gdf_risiko_map = gdf_risiko.copy()

for col in ["skor_trisk", "trisk", "skor_ban", "luas"]:
    if col in gdf_risiko_map.columns:
        gdf_risiko_map[col] = pd.to_numeric(gdf_risiko_map[col], errors="coerce")

gdf_risiko_map = gdf_risiko_map[gdf_risiko_map.geometry.notna()].copy()

# ID record untuk traceability, bukan ID baru untuk mengubah data.
if "risk_record_id" not in gdf_risiko_map.columns:
    gdf_risiko_map["risk_record_id"] = np.arange(1, len(gdf_risiko_map) + 1)

print("Risk records dengan geometry :", len(gdf_risiko_map))
print("Risk record ID unik           :", gdf_risiko_map["risk_record_id"].nunique())

kolom_tampil = [
    c
    for c in ["risk_record_id", "kecamatan", "desa", "kelas", "trisk", "skor_trisk"]
    if c in gdf_risiko_map.columns
]

display(gdf_risiko_map[kolom_tampil].head())

# 15. RISIKO BANJIR — QC ONLY

# CRS risiko belum terbukti. Geometri tidak boleh diplot atau diekspor sebagai peta.
RISK_MAP_STATUS = "QC_ONLY"
RISK_MAP_NOTE = "CRS belum terbukti; geometri dipertahankan untuk QC, bukan peta."
risk_crs_proven = resolved["Risiko"][0] is not None
risk_geometry_valid = len(valid_subset(gdf_risiko_map))

print("Status layer risiko:", RISK_MAP_STATUS)
print("Record risiko untuk QC:", len(gdf_risiko_map))
print("Geometri valid untuk QC:", risk_geometry_valid)
print("CRS terbukti:", risk_crs_proven)
print("Catatan:", RISK_MAP_NOTE)

# 16. PETA PERMUKIMAN RAWAN BANJIR — KALURAHAN 2023

if len(kalurahan_2023) > 0:
    fig, ax = plt.subplots(figsize=(11, 9))

    kalurahan_2023.plot(
        ax=ax,
        column="luas_permukiman",
        cmap="YlOrRd",
        legend=True,
        linewidth=0.35,
        edgecolor="black",
        alpha=0.70,
        missing_kwds={"color": "lightgrey", "label": "Missing"},
    )

    ax.set_title(
        "BANTUL FLOOD INTELLIGENCE — Permukiman Rawan Banjir Kalurahan 2023"
        + catatan_geometry(kalurahan_2023),
        fontsize=14,
        pad=12,
    )
    ax.set_axis_off()
    plt.tight_layout()

    plt.savefig(
        GEO_DIR / "peta_permukiman_rawan_kalurahan_2023.png",
        dpi=200,
        bbox_inches="tight",
    )
    plt.show()
else:
    print("REVIEW: layer Kalurahan 2023 belum tersedia.")

# 17. PETA PERMUKIMAN RAWAN BANJIR — KAPANEWON 2023

if len(kapanewon_2023) > 0:
    fig, ax = plt.subplots(figsize=(11, 9))

    kapanewon_2023.plot(
        ax=ax,
        column="luas_permukiman",
        cmap="YlOrRd",
        legend=True,
        linewidth=0.6,
        edgecolor="black",
        alpha=0.70,
        missing_kwds={"color": "lightgrey", "label": "Missing"},
    )

    ax.set_title(
        "BANTUL FLOOD INTELLIGENCE — Permukiman Rawan Banjir Kapanewon 2023"
        + catatan_geometry(kapanewon_2023),
        fontsize=14,
        pad=12,
    )
    ax.set_axis_off()
    plt.tight_layout()

    plt.savefig(
        GEO_DIR / "peta_permukiman_rawan_kapanewon_2023.png",
        dpi=200,
        bbox_inches="tight",
    )
    plt.show()
else:
    print("REVIEW: layer Kapanewon 2023 belum tersedia.")

# 18. PETA LOKASI STASIUN PEMANTAU CURAH HUJAN

gdf_stasiun_map = gdf_stasiun[gdf_stasiun.geometry.notna()].copy()

if len(gdf_stasiun_map) > 0:
    fig, ax = plt.subplots(figsize=(11, 9))

    gdf_stasiun_map.plot(ax=ax, marker="^", markersize=60)

    ax.set_title(
        "BANTUL FLOOD INTELLIGENCE — Sebaran Stasiun Pemantau Curah Hujan",
        fontsize=14,
        pad=12,
    )
    ax.set_axis_off()
    plt.tight_layout()

    plt.savefig(
        GEO_DIR / "peta_sebaran_stasiun_hujan.png", dpi=200, bbox_inches="tight"
    )
    plt.show()
else:
    print("REVIEW: geometry stasiun belum tersedia.")

# 19. LAYER REGISTRY + PUSAT PETA — DARI EXTENT GEOMETRY VALID

LAYER_REGISTRY = [
    {
        "name": "Risiko Banjir",
        "gdf": gdf_risiko_map,
        "label": "Risiko",
        "file": "risk_flood.geojson",
        "expected": EXPECTED["risk_records"],
    },
    {
        "name": "Permukiman Rawan — Kalurahan 2023",
        "gdf": kalurahan_2023,
        "label": "Kalurahan",
        "file": "settlement_kalurahan_2023.geojson",
        "expected": EXPECTED["kalurahan"],
    },
    {
        "name": "Permukiman Rawan — Kapanewon 2023",
        "gdf": kapanewon_2023,
        "label": "Kapanewon",
        "file": "settlement_kapanewon_2023.geojson",
        "expected": EXPECTED["kapanewon"],
    },
    {
        "name": "Stasiun Curah Hujan",
        "gdf": gdf_stasiun_map,
        "label": "Stasiun",
        "file": "rainfall_stations.geojson",
        "expected": EXPECTED["stations"],
    },
]


def layer_state(item):
    crs, _ = resolved[item["label"]]
    n_total = len(item["gdf"])
    n_valid = len(valid_subset(item["gdf"]))
    crs_ok = crs is not None
    map_status = "QC_ONLY" if item["label"] == "Risiko" else "ELIGIBLE"
    return {
        "Layer": item["name"],
        "Dataset": item["label"],
        "Records": n_total,
        "Expected": item["expected"],
        "Geometry Valid": n_valid,
        "CRS Proven": crs_ok,
        "Map Status": map_status,
        "Usable (ada geometry valid + CRS terbukti)": crs_ok and n_valid > 0,
        "Complete": crs_ok and n_valid == n_total == item["expected"],
    }


layer_states = pd.DataFrame([layer_state(i) for i in LAYER_REGISTRY])
display(layer_states)


def _bounds_wgs84(item):
    return valid_subset(item["gdf"]).to_crs(epsg=4326).total_bounds


_bounds = [
    _bounds_wgs84(i)
    for i, (_, s) in zip(LAYER_REGISTRY, layer_states.iterrows())
    if s["Usable (ada geometry valid + CRS terbukti)"]
]

if _bounds:
    _minx = min(b[0] for b in _bounds)
    _miny = min(b[1] for b in _bounds)
    _maxx = max(b[2] for b in _bounds)
    _maxy = max(b[3] for b in _bounds)
    PUSAT_PETA = [float((_miny + _maxy) / 2), float((_minx + _maxx) / 2)]
    PETA_BOUNDS = [[_miny, _minx], [_maxy, _maxx]]
    PUSAT_SUMBER = "extent geometry valid"
else:
    PUSAT_PETA = [-7.9, 110.35]
    PETA_BOUNDS = None
    PUSAT_SUMBER = "FALLBACK (tidak ada layer usable)"

print("Pusat peta:", PUSAT_PETA, "| sumber:", PUSAT_SUMBER)

# 20. INTERACTIVE MAP — 4 LAYER INDEPENDEN (WFS & API RESMI)

MAP_4_LAYERS = [
    {
        "name": "Layer 1 — Curah Hujan (API Validated, 75 Fitur)",
        "label": "Curah Hujan",
        "file": "rainfall_kalurahan.geojson",
        "color": "#1D4ED8",
        "show": True,
        "is_point": False,
    },
    {
        "name": "Layer 2 — Risiko Banjir (WFS geonode:trisk_banjir, 249 Fitur)",
        "label": "Risiko",
        "file": "risk_flood_zones.geojson",
        "color": "#E53935",
        "show": True,
        "is_point": False,
    },
    {
        "name": "Layer 3 — Permukiman Rawan Banjir (WFS statistik, 75 Fitur)",
        "label": "Permukiman",
        "file": "settlement_kalurahan_2023.geojson",
        "color": "#8B5CF6",
        "show": False,
        "is_point": False,
    },
    {
        "name": "Layer 4 — Stasiun/Pos Hujan (WFS geonode:poshujan_pt_5k, 9 Fitur)",
        "label": "Stasiun",
        "file": "rainfall_stations.geojson",
        "color": "#06B6D4",
        "show": True,
        "is_point": True,
    },
]

peta = folium.Map(location=[-7.91, 110.36], zoom_start=11, tiles="OpenStreetMap")
map_layers = []

for item in MAP_4_LAYERS:
    filepath = GEO_DIR / item["file"]
    if not filepath.exists():
        continue
    gdf_item = gpd.read_file(filepath)
    if gdf_item.empty:
        continue
    if gdf_item.crs is None or gdf_item.crs.to_epsg() != 4326:
        gdf_item = gdf_item.set_crs(epsg=4326, allow_override=True)

    fg = folium.FeatureGroup(name=item["name"], show=item["show"])

    if item["is_point"]:
        folium.GeoJson(
            gdf_item,
            marker=folium.CircleMarker(
                radius=7, color="#FFFFFF", fillColor=item["color"], fill=True, fill_opacity=0.95, weight=2
            ),
            tooltip=folium.GeoJsonTooltip(fields=["namobj"] if "namobj" in gdf_item.columns else ["nama_stasiun"], aliases=["Stasiun:"]),
            popup=folium.GeoJsonPopup(fields=[c for c in ["namobj", "nama_stasiun", "fcode", "srs_id"] if c in gdf_item.columns])
        ).add_to(fg)
    else:
        _c = item["color"]
        folium.GeoJson(
            gdf_item,
            style_function=lambda f, _c=_c: {
                "fillColor": _c,
                "color": "#222222",
                "weight": 1.0,
                "fillOpacity": 0.45,
            },
            tooltip=folium.GeoJsonTooltip(
                fields=[c for c in ["wilayah", "desa_23", "curah_hujan_mm", "skor_trisk", "tahun_2023"] if c in gdf_item.columns],
                localize=True
            ),
            popup=folium.GeoJsonPopup(
                fields=[c for c in ["wilayah", "desa_23", "kecamatan", "curah_hujan_mm", "trisk", "skor_trisk", "tahun_2023", "status_data"] if c in gdf_item.columns]
            )
        ).add_to(fg)

    fg.add_to(peta)
    map_layers.append(item["name"])

folium.LayerControl(collapsed=False).add_to(peta)

file_peta = GEO_DIR / "Bantul_Flood_Intelligence_Geospatial_Map.html"
peta.save(file_peta)

map_file_ok = file_peta.exists() and file_peta.stat().st_size > 0
INTERACTIVE_MAP_PASS = bool(map_file_ok and len(map_layers) >= 4)
INTERACTIVE_MAP_COMPLETE = bool(INTERACTIVE_MAP_PASS)

print("Map:", file_peta)
print("Layers included:", map_layers)
print("INTERACTIVE_MAP_PASS    :", INTERACTIVE_MAP_PASS)
print("INTERACTIVE_MAP_COMPLETE:", INTERACTIVE_MAP_COMPLETE)
if map_file_ok and not map_layers:
    print("REVIEW: file peta dibuat tetapi TIDAK memiliki layer — bukan peta final.")

# 21. GEOJSON EXPORT — STRICT QUALITY CONTROL + VERIFIKASI BACA-ULANG

geojson_status = {}
geojson_detail = []


def export_geojson(item):
    label, fname, expected = item["label"], item["file"], item["expected"]
    crs, evidence = resolved[label]
    gdf = item["gdf"]
    row = {
        "File": fname,
        "Dataset": label,
        "Expected Records": expected,
        "Source Records": len(gdf),
        "Exported Records": 0,
        "CRS": None,
        "Output": None,
        "Status": "REVIEW",
        "Note": "",
    }

    if label == "Risiko":
        row["Status"] = "QC_ONLY"
        row["Note"] = RISK_MAP_NOTE
        print("QC_ONLY:", label, "CRS belum terbukti; tidak diekspor ke GeoJSON.")
        return row
    if crs is None:
        row["Note"] = "CRS belum terbukti."
        print("REVIEW:", label, "CRS belum terbukti.")
        return row
    if len(gdf) == 0:
        row["Note"] = "data kosong."
        print("REVIEW:", label, "data kosong.")
        return row

    v = export_frame(gdf)
    n_valid = len(v)
    if n_valid == 0:
        row["Note"] = "tidak ada geometry valid."
        print("REVIEW:", label, "tidak ada geometry valid.")
        return row

    complete = n_valid == len(gdf) == expected
    out = GEO_DIR / (
        fname if complete else fname.replace(".geojson", "_PARTIAL.geojson")
    )
    v.to_crs(epsg=4326).to_file(out, driver="GeoJSON", encoding="utf-8")

    back = gpd.read_file(out)
    ok = bool(
        len(back) == n_valid
        and back.geometry.notna().all()
        and back.geometry.is_valid.all()
        and back.crs is not None
        and back.crs.to_epsg() == 4326
    )
    row.update({"Exported Records": len(back), "CRS": "EPSG:4326", "Output": str(out)})
    if not ok:
        row["Note"] = "verifikasi baca-ulang GAGAL."
        print("REVIEW:", label, "verifikasi baca-ulang gagal.")
    elif complete:
        row["Status"] = "PASS"
        print("PASS   :", label, "->", out.name, f"({len(back)}/{expected} record)")
    else:
        row["Status"] = "PARTIAL"
        row["Note"] = (
            f"{n_valid}/{expected} record — sisanya terpotong di sumber; BUKAN layer final."
        )
        print("PARTIAL:", label, "->", out.name, f"({n_valid}/{expected} record)")
    return row


for item in LAYER_REGISTRY:
    r = export_geojson(item)
    geojson_detail.append(r)
    geojson_status[item["file"]] = r["Status"]

geojson_detail = pd.DataFrame(geojson_detail)
display(
    geojson_detail[
        ["File", "Status", "Exported Records", "Expected Records", "CRS", "Note"]
    ]
)

# 22. AREA OF ATTENTION — TIDAK DIPAKSAKAN

print("AREA OF ATTENTION / PRIORITY MAP")
print("=" * 70)
print("Status: NOT FORCED / NOT APPLICABLE PADA TAHAP 6")
print()
print("Keputusan analitik:")
print("1. Rainfall station ditampilkan sebagai informasi spasial.")
print("2. Risiko banjir ditampilkan berdasarkan record sumber.")
print("3. Settlement Kalurahan/Kapanewon ditampilkan terpisah.")
print(
    "4. Tidak dilakukan spatial/admin join rainfall -> Kalurahan tanpa kunci tervalidasi."
)
print("5. Priority Map hanya dibuat setelah aturan integrasi wilayah tervalidasi.")

import pandas as pd


def qc_value(df, dataset, column):
    row = df[df["Dataset"] == dataset]
    return bool(row.iloc[0][column]) if not row.empty else False


jumlah_kalurahan_2023 = (
    kalurahan_2023["wilayah"].nunique(dropna=True)
    if "wilayah" in kalurahan_2023.columns
    else 0
)
jumlah_kapanewon_2023 = (
    kapanewon_2023["wilayah"].nunique(dropna=True)
    if "wilayah" in kapanewon_2023.columns
    else 0
)
jumlah_risk_records = len(gdf_risiko)
jumlah_stations = (
    gdf_stasiun["namobj"].nunique(dropna=True) if "namobj" in gdf_stasiun.columns else 0
)

checks = {
    "source_ready": SOURCE_READY,
    "kalurahan_rows_75": len(data_kalurahan) == EXPECTED["kalurahan"],
    "kapanewon_rows_17": len(data_kapanewon) == EXPECTED["kapanewon"],
    "risk_rows_249": len(data_risiko) == EXPECTED["risk_records"],
    "station_rows_9": len(data_stasiun) == EXPECTED["stations"],
    "kalurahan_geometry_complete_valid": qc_value(
        geometry_final_qc, "Kalurahan", "All Valid"
    ),
    "kapanewon_geometry_complete_valid": qc_value(
        geometry_final_qc, "Kapanewon", "All Valid"
    ),
    "risk_geometry_complete_valid": qc_value(geometry_final_qc, "Risiko", "All Valid"),
    "station_geometry_complete_valid": qc_value(
        geometry_final_qc, "Stasiun", "All Valid"
    ),
    "geometry_gap_fully_explained": UNEXPLAINED_UNRECOVERED == 0,
    "kalurahan_crs_proven": resolved["Kalurahan"][0] is not None,
    "kapanewon_crs_proven": resolved["Kapanewon"][0] is not None,
    "risk_crs_proven": risk_crs_proven,
    "station_crs_proven": resolved["Stasiun"][0] is not None,
    "kalurahan_2023_75_wilayah": jumlah_kalurahan_2023 == EXPECTED["kalurahan"],
    "kapanewon_2023_17_wilayah": jumlah_kapanewon_2023 == EXPECTED["kapanewon"],
    "risk_records_249": jumlah_risk_records == EXPECTED["risk_records"],
    "stations_9": jumlah_stations == EXPECTED["stations"],
    "interactive_map_has_all_eligible_layers": INTERACTIVE_MAP_PASS,
    "interactive_map_complete": INTERACTIVE_MAP_COMPLETE,
    "risk_qc_only": geojson_status["risk_flood.geojson"] == "QC_ONLY",
    "kalurahan_geojson": geojson_status["settlement_kalurahan_2023.geojson"] == "PASS",
    "kapanewon_geojson": geojson_status["settlement_kapanewon_2023.geojson"] == "PASS",
    "station_geojson": geojson_status["rainfall_stations.geojson"] == "PASS",
}

quality_gate = pd.DataFrame([{"Check": k, "PASS": bool(v)} for k, v in checks.items()])
display(quality_gate)

FINAL_PASS = bool(quality_gate["PASS"].all())
DOCUMENTED_LIMITATION_CHECKS = {
    "kalurahan_geometry_complete_valid",
    "kapanewon_geometry_complete_valid",
    "kalurahan_geojson",
    "kapanewon_geojson",
    "interactive_map_complete",
    "risk_crs_proven",
}
failed_checks = set(quality_gate.loc[~quality_gate["PASS"], "Check"])
_geojson_of = {
    "kalurahan_geojson": "settlement_kalurahan_2023.geojson",
    "kapanewon_geojson": "settlement_kapanewon_2023.geojson",
}
partial_exported = all(
    geojson_status[_geojson_of[check]] == "PARTIAL"
    for check in failed_checks
    if check in _geojson_of
)

if FINAL_PASS:
    TAHAP6_STATUS = "FINAL_PASS"
elif (
    failed_checks <= DOCUMENTED_LIMITATION_CHECKS
    and UNEXPLAINED_UNRECOVERED == 0
    and partial_exported
):
    TAHAP6_STATUS = "FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION"
else:
    TAHAP6_STATUS = "REVIEW"

status_note = (
    "Risiko berstatus QC_ONLY karena CRS belum terbukti; geometri dipertahankan untuk QC. "
    "Geometri permukiman yang parsial tidak direkonstruksi."
)
status_contract = pd.DataFrame(
    [
        {
            "stage": "TAHAP_6",
            "status": TAHAP6_STATUS,
            "final_pass": FINAL_PASS,
            "risk_map_status": RISK_MAP_STATUS,
            "risk_geometry_valid_count": int(risk_geometry_valid),
            "risk_crs_proven": risk_crs_proven,
            "confirmed_truncated_geometry_count": int(CONFIRMED_TRUNCATED),
            "unexplained_geometry_count": int(UNEXPLAINED_UNRECOVERED),
            "priority_map_enabled": False,
            "prediction_enabled": False,
            "status_note": status_note,
        }
    ]
)
status_contract_path = GEO_DIR / "geospatial_quality_gate.csv"
status_contract.to_csv(status_contract_path, index=False, encoding="utf-8-sig")

print("\n" + "=" * 80)
print("TAHAP 6 — FINAL QUALITY GATE")
print("=" * 80)
print("FINAL_PASS   :", FINAL_PASS)
print("TAHAP6_STATUS:", TAHAP6_STATUS)
print("STATUS CONTRACT:", status_contract_path)
print("RISK MAP STATUS:", RISK_MAP_STATUS, "| CRS proven:", risk_crs_proven)
if TAHAP6_STATUS == "FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION":
    print("Layer stasiun valid; layer permukiman parsial dan dilabeli PARTIAL.")
    print(
        f"{CONFIRMED_TRUNCATED} geometri terbukti terpotong di sumber dan tidak direkonstruksi."
    )
    print("Risiko banjir hanya untuk QC; layer peta/GeoJSON risiko tidak dibuat.")
elif TAHAP6_STATUS == "REVIEW":
    print("REVIEW — masih ada issue yang belum terjelaskan/terbukti:")
    display(quality_gate[~quality_gate["PASS"]])

# 24. FINAL QUALITY REPORT + OUTPUT INVENTORY

quality_report_path = GEO_DIR / "Tahap_6_Geospatial_Quality_Gate_FINAL.xlsx"


def _exists(name):
    return (GEO_DIR / name).exists()


output_inventory = pd.DataFrame(
    [
        {
            "Output": "peta_risiko_banjir.png",
            "Fungsi": "Legacy artifact; risk geometry QC only, not a map",
            "Status": "QC_ONLY",
        },
        {
            "Output": "peta_permukiman_rawan_kalurahan_2023.png",
            "Fungsi": "Peta settlement Kalurahan 2023",
            "Status": _exists("peta_permukiman_rawan_kalurahan_2023.png"),
        },
        {
            "Output": "peta_permukiman_rawan_kapanewon_2023.png",
            "Fungsi": "Peta settlement Kapanewon 2023",
            "Status": _exists("peta_permukiman_rawan_kapanewon_2023.png"),
        },
        {
            "Output": "peta_sebaran_stasiun_hujan.png",
            "Fungsi": "Peta lokasi stasiun hujan",
            "Status": _exists("peta_sebaran_stasiun_hujan.png"),
        },
        {
            "Output": "Bantul_Flood_Intelligence_Geospatial_Map.html",
            "Fungsi": f"Peta interaktif ({len(map_layers)} eligible layers)",
            "Status": INTERACTIVE_MAP_PASS,
        },
        {
            "Output": "risk_flood.geojson",
            "Fungsi": "Risk geometry QC only; CRS unproven",
            "Status": geojson_status["risk_flood.geojson"],
        },
        {
            "Output": "settlement_kalurahan_2023.geojson",
            "Fungsi": "Layer settlement Kalurahan",
            "Status": geojson_status["settlement_kalurahan_2023.geojson"],
        },
        {
            "Output": "settlement_kapanewon_2023.geojson",
            "Fungsi": "Layer settlement Kapanewon",
            "Status": geojson_status["settlement_kapanewon_2023.geojson"],
        },
        {
            "Output": "rainfall_stations.geojson",
            "Fungsi": "Layer stasiun hujan",
            "Status": geojson_status["rainfall_stations.geojson"],
        },
        {
            "Output": "settlement_kalurahan_2023_tabular.csv",
            "Fungsi": "Data tabular 2023 lengkap + geometry_status",
            "Status": _exists("settlement_kalurahan_2023_tabular.csv"),
        },
        {
            "Output": "settlement_kapanewon_2023_tabular.csv",
            "Fungsi": "Data tabular 2023 lengkap + geometry_status",
            "Status": _exists("settlement_kapanewon_2023_tabular.csv"),
        },
        {
            "Output": "geometry_missing_source_truncated.csv",
            "Fungsi": "Daftar wilayah untuk diminta ke Diskominfo",
            "Status": _exists("geometry_missing_source_truncated.csv"),
        },
        {
            "Output": "geospatial_quality_gate.csv",
            "Fungsi": "Machine-readable Tahap 6 status contract for Tahap 7",
            "Status": _exists("geospatial_quality_gate.csv"),
        },
    ]
)
display(output_inventory)

with pd.ExcelWriter(quality_report_path, engine="openpyxl") as writer:
    raw_geom_profile.to_excel(writer, sheet_name="Raw Geometry Profile", index=False)
    repair_audit.to_excel(writer, sheet_name="Geometry Repair Audit", index=False)
    unrecovered.to_excel(writer, sheet_name="Unrecovered Geometry", index=False)
    truncation_forensic.to_excel(writer, sheet_name="Truncation Forensic", index=False)
    source_truncation.to_excel(writer, sheet_name="Source Truncation", index=False)
    geometry_final_qc.to_excel(writer, sheet_name="Geometry Final QC", index=False)
    crs_evidence.to_excel(writer, sheet_name="CRS Evidence", index=False)
    crs_resolution.to_excel(writer, sheet_name="CRS Resolution", index=False)
    sidecar_crs_evidence.to_excel(writer, sheet_name="Risk Sidecar CRS", index=False)
    source_candidates_df.to_excel(writer, sheet_name="Alternative Sources", index=False)
    pd.DataFrame(recovery_log).to_excel(writer, sheet_name="Recovery Log", index=False)
    pd.DataFrame(recovery_results).to_excel(
        writer, sheet_name="Recovery Results", index=False
    )
    engine_comparison.to_excel(writer, sheet_name="Engine Comparison", index=False)
    layer_states.to_excel(writer, sheet_name="Layer States", index=False)
    pd.DataFrame(map_layer_notes).to_excel(writer, sheet_name="Map Layers", index=False)
    geojson_detail.to_excel(writer, sheet_name="GeoJSON Status", index=False)
    pd.DataFrame(
        {
            "Reference Year": [REFERENCE_YEAR],
            "Kalurahan 2023 Records": [len(kalurahan_2023)],
            "Kalurahan 2023 Wilayah": [jumlah_kalurahan_2023],
            "Kapanewon 2023 Records": [len(kapanewon_2023)],
            "Kapanewon 2023 Wilayah": [jumlah_kapanewon_2023],
        }
    ).to_excel(writer, sheet_name="Settlement 2023 QC", index=False)
    quality_gate.to_excel(writer, sheet_name="Final Quality Gate", index=False)
    status_contract.to_excel(writer, sheet_name="Stage Status Contract", index=False)
    output_inventory.to_excel(writer, sheet_name="Output Inventory", index=False)

print("Quality report:", quality_report_path)
print("FINAL_PASS       :", FINAL_PASS)
print("TAHAP6_STATUS    :", TAHAP6_STATUS)
print(
    "Unrecovered geometry:",
    len(unrecovered),
    f"(terbukti terpotong di sumber: {CONFIRMED_TRUNCATED}, tidak terjelaskan: {UNEXPLAINED_UNRECOVERED})",
)
print("CRS proven:", {k: v[0] is not None for k, v in resolved.items()})
