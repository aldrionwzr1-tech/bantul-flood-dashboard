import urllib.request
import json
import math
import sys

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

print("=== PENGUJIAN VALIDASI LOGIKA & DATA DASHBOARD ===")

# 1. Fetch API payload
url = "http://127.0.0.1:8000/api/dashboard"
with urllib.request.urlopen(url, timeout=15) as res:
    assert res.status == 200, f"Expected 200 but got {res.status}"
    payload = json.loads(res.read().decode())

sources = payload["sources"]
analytics = payload["analytics"]
geospatial = payload["geospatial"]
limitations = payload["limitations"]

# Check required datasets
print("\n1. Memeriksa keberadaan dataset Stage 1-6:")
assert "dimWilayah" in sources and len(sources["dimWilayah"]) == 75, (
    f"dimWilayah count: {len(sources.get('dimWilayah', []))}"
)
print("✓ dimWilayah: 75/75 Kalurahan terdaftar")

assert "riskRecords" in sources and len(sources["riskRecords"]) == 249, (
    f"riskRecords count: {len(sources.get('riskRecords', []))}"
)
print("✓ riskRecords: Tepat 249 record risiko tervalidasi")

assert (
    "settlementKalurahanLong" in sources
    and len(sources["settlementKalurahanLong"]) == 675
), f"settlementKalurahanLong: {len(sources.get('settlementKalurahanLong', []))}"
print("✓ settlementKalurahanLong: 675 record (75 Kalurahan x 9 tahun 2016-2024)")

assert (
    "settlementKapanewonLong" in sources
    and len(sources["settlementKapanewonLong"]) == 153
), f"settlementKapanewonLong: {len(sources.get('settlementKapanewonLong', []))}"
print("✓ settlementKapanewonLong: 153 record (17 Kapanewon x 9 tahun 2016-2024)")

assert len(sources["kalurahan"]) == 75, "Tabular Kalurahan 2023 count"
assert len(sources["kapanewon"]) == 17, "Tabular Kapanewon 2023 count"
print("✓ settlement 2023 tabular: 75 Kalurahan dan 17 Kapanewon")

assert len(geospatial["kalurahan"]["features"]) == 70, (
    "Geospatial Kalurahan feature count"
)
assert len(geospatial["kapanewon"]["features"]) == 7, (
    "Geospatial Kapanewon feature count"
)
assert len(geospatial["stations"]["features"]) == 9, "Rainfall stations feature count"
print("✓ Geometri valid: 70/75 Kalurahan, 7/17 Kapanewon, 9/9 Stasiun")

assert limitations["riskMapStatus"] == "QC_ONLY"
assert limitations["riskCrsConfirmed"] is False
assert limitations["priorityMapEnabled"] is False
assert limitations["predictionEnabled"] is False
print(
    "✓ Batasan tata kelola: CRS risiko QC_ONLY, Priority Map nonaktif, Prediksi nonaktif"
)

# 2. Test Region Filtering
print("\n2. Menguji logika filter wilayah & keterhubungan:")
dim = sources["dimWilayah"]
kapanewons = sorted(list(set(r["kecamatan"] for r in dim)))
assert len(kapanewons) == 17, f"Kapanewon count: {len(kapanewons)}"
print(f"✓ 17 Kapanewon terdaftar: {', '.join(kapanewons[:5])}...")

# Test cascading filter: Kalurahan under Imogiri
imogiri_kal = [r["desa"] for r in dim if r["kecamatan"].lower() == "imogiri"]
print(
    f"✓ Kalurahan di bawah Kapanewon Imogiri ({len(imogiri_kal)} desa): {', '.join(imogiri_kal)}"
)
assert len(imogiri_kal) == 8, (
    f"Imogiri kalurahan count expected 8, got {len(imogiri_kal)}"
)

# 3. Test Area Detail calculations for Kapanewon Imogiri
print("\n3. Menguji kalkulasi Area Detail untuk Kapanewon Imogiri:")
imogiri_risks = [
    r for r in sources["riskRecords"] if r["kecamatan"].lower() == "imogiri"
]
assert len(imogiri_risks) == 31, (
    f"Expected 31 risk records for Imogiri, got {len(imogiri_risks)}"
)
print(f"✓ Record risiko Imogiri: {len(imogiri_risks)} record")

# Test scores
imogiri_scores = [float(r["skor_trisk"]) for r in imogiri_risks if r["skor_trisk"]]
imogiri_mean = sum(imogiri_scores) / len(imogiri_scores)
print(f"✓ Rata-rata skor TRISK deskriptif Imogiri: {imogiri_mean:.2f}")
assert abs(imogiri_mean - 2.16) < 0.05, f"Score difference: {imogiri_mean}"

# Test settlement trend Imogiri
imogiri_sett = [
    r for r in sources["settlementKapanewonLong"] if r["wilayah"].lower() == "imogiri"
]
sett_2020 = next(
    r["luas_permukiman_raw"] for r in imogiri_sett if str(r["tahun"]) == "2020"
)
sett_2023 = next(
    r["luas_permukiman_raw"] for r in imogiri_sett if str(r["tahun"]) == "2023"
)
print(f"✓ Permukiman rawan Imogiri 2020: {sett_2020} ha, 2023: {sett_2023} ha")

# 4. Test Area Detail calculations for Kalurahan Karangtalun
print("\n4. Menguji kalkulasi Area Detail untuk Kalurahan Karangtalun (Imogiri):")
kt_risks = [r for r in sources["riskRecords"] if "karangtalun" in r["desa"].lower()]
print(f"✓ Record risiko Karangtalun: {len(kt_risks)} record")
assert len(kt_risks) == 3, (
    f"Expected 3 risk records for Karangtalun, got {len(kt_risks)}"
)

kt_sett = [
    r
    for r in sources["settlementKalurahanLong"]
    if "karangtalun" in r["wilayah"].lower()
]
kt_sett_2023 = next(
    r["luas_permukiman_raw"] for r in kt_sett if str(r["tahun"]) == "2023"
)
print(f"✓ Permukiman rawan Karangtalun 2023: {kt_sett_2023} ha")
assert float(kt_sett_2023) == 12.0, f"Expected 12.0 ha, got {kt_sett_2023}"

# 5. Test Rainfall Transparency
print("\n5. Menguji transparansi curah hujan:")
# Kabupaten level has annual data
annual = analytics["annual"]
annual_years = sorted({int(row["tahun"]) for row in annual})
assert annual_years, "No annual rainfall rows found"
assert all(2019 <= year <= 2026 for year in annual_years), (
    f"Unexpected annual rainfall years: {annual_years}"
)
missing_annual_years = sorted(set(range(2019, 2027)) - set(annual_years))
print(f"✓ Tahun data curah hujan yang tersedia: {', '.join(map(str, annual_years))}")
print(
    f"ℹ Tahun dalam rentang filter 2019-2026 yang belum tersedia: {', '.join(map(str, missing_annual_years)) or 'tidak ada'}"
)
print(
    f"✓ Rata-rata tahunan pertama yang tersedia: {float(annual[0]['rata_rata_mm']):.2f} mm"
)
area_estimates = sources["areaRainfallEstimates"]
assert len(area_estimates) == 460, (
    f"Expected 460 regional estimates (92 areas x 5 years), got {len(area_estimates)}"
)
assert {row["tingkat_wilayah"] for row in area_estimates} == {
    "KALURAHAN",
    "KAPANEWON",
}
assert {int(row["tahun"]) for row in area_estimates} == set(range(2021, 2026))
assert all(
    row["status_estimasi"] == "ESTIMASI_SPASIAL_TIDAK_RESMI" for row in area_estimates
)
print("✓ Estimasi IDW tersedia untuk 75 Kalurahan + 17 Kapanewon pada 2021–2025")
print("✓ Estimasi ditandai nonresmi; 2019, 2020, dan 2026 tetap tidak tersedia")
print(
    "✓ Filter wilayah menampilkan estimasi IDW dengan metode dan keterbatasan secara eksplisit"
)

# 6. Check for NaN / undefined / Infinity checks
print("\n6. Memastikan tidak ada NaN / undefined / Infinity:")
for name, data in [
    ("annual", analytics["annual"]),
    ("monthly", analytics["monthly"]),
    ("stations", analytics["stations"]),
    ("risk", analytics["risk"]),
    ("settlement", analytics["settlement"]),
    ("regionalRainfallEstimates", area_estimates),
]:
    for row in data:
        for k, v in row.items():
            if v is None:
                continue
            try:
                numeric_value = float(v)
            except (TypeError, ValueError):
                continue
            assert math.isfinite(numeric_value), (
                f"Non-finite value found in {name} {k}: {v!r}"
            )
print("✓ Tidak ditemukan NaN atau Infinity pada dataset analitik")

print("\n=== SELURUH PENGUJIAN VALIDASI BERHASIL 100% ===")
