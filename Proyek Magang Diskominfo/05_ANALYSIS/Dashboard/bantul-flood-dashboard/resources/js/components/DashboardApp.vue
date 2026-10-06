<script setup>
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from "vue";
import Chart from "chart.js/auto";
import L from "leaflet";
import {
    Activity,
    ArrowUpRight,
    Building2,
    CheckCircle2,
    CloudRain,
    Compass,
    Database,
    Filter,
    Info,
    Layers3,
    MapPinned,
    RotateCcw,
    ShieldAlert,
} from "@lucide/vue";

const modules = [
    { id: "overview", label: "Ikhtisar", icon: Activity },
    { id: "area-detail", label: "Analisis Wilayah", icon: Compass },
    { id: "rainfall", label: "Curah Hujan", icon: CloudRain },
    { id: "risk", label: "Risiko Banjir", icon: ShieldAlert },
    { id: "settlement", label: "Permukiman Rentan", icon: Building2 },
    { id: "geospatial", label: "Geospasial", icon: MapPinned },
    { id: "quality", label: "Insight & Kualitas Data", icon: Database },
];

const monthNames = [
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
];
// Rentang filter tahun yang ditawarkan (2019-2026). Ketersediaan data per
// tahun dihitung dinamis dari payload (lihat availableYears / yearList).
const yearCandidates = [
    "2026",
    "2025",
    "2024",
    "2023",
    "2022",
    "2021",
    "2020",
    "2019",
];
// Fallback jika metadata tanggal ekspor data tidak tersedia dari API.
const DATA_AS_OF_FALLBACK = "30 September 2026";
const MAX_LOAD_ATTEMPTS = 3;

const activeView = ref("overview");
const selectedKapanewon = ref("all");
const selectedKalurahan = ref("all");
const selectedYear = ref("all");
const mapLayer = ref("stations");
const searchKalurahan = ref("");
const searchRiskText = ref("");
const loading = ref(true);
const loadError = ref("");
const loadAttempt = ref(0);
const sources = ref({});
const analytics = ref({});
const meta = ref({});
const geospatial = ref({});
const limitations = ref({});
const charts = new Map();

let map;
let activeMapLayer;
let areaMap;
let activeAreaMapLayer;
let activeAreaStationLayer;

const activeModule = computed(() =>
    modules.find((module) => module.id === activeView.value),
);
const dataAsOfDate = computed(() => {
    const raw = meta.value?.dataAsOf;
    if (raw) {
        const parsed = new Date(raw);
        if (!Number.isNaN(parsed.getTime())) {
            return new Intl.DateTimeFormat("id-ID", {
                day: "numeric",
                month: "long",
                year: "numeric",
            }).format(parsed);
        }
    }
    return DATA_AS_OF_FALLBACK;
});

// Tahun yang benar-benar memiliki data (curah hujan, estimasi wilayah, atau
// permukiman dengan nilai valid). Dihitung dari payload, bukan hardcoded.
const availableYears = computed(() => {
    const years = new Set();
    (analytics.value.annual ?? []).forEach((r) => years.add(String(r.tahun)));
    (sources.value.areaRainfallEstimates ?? []).forEach((r) =>
        years.add(String(r.tahun)),
    );
    (analytics.value.settlementQuality ?? []).forEach((r) => {
        if (Number(r.nilai_valid) > 0) years.add(String(r.tahun));
    });
    return years;
});

const yearList = computed(() =>
    yearCandidates.map((year) => ({
        value: year,
        available: availableYears.value.has(year),
        label: availableYears.value.has(year)
            ? year
            : `${year} (data belum tersedia)`,
    })),
);
const stage6Status = computed(
    () => limitations.value.tahap6Status ?? "NOT_AVAILABLE",
);
const annualRows = computed(() => analytics.value.annual ?? []);

// Visible annual rows: filter by selected year if specified
const visibleAnnualRows = computed(() => {
    const rows = analytics.value.annual ?? [];
    if (selectedYear.value === "all") return rows;
    return rows.filter((r) => String(r.tahun) === selectedYear.value);
});

const normKey = (str) =>
    String(str || "")
        .replace(/\s+/g, "")
        .toLowerCase();

// Master Kapanewon List (17 Kapanewons)
const kapanewonList = computed(() => {
    const list = new Set();
    (sources.value.dimWilayah ?? []).forEach((row) => {
        if (row.kecamatan) list.add(row.kecamatan.trim());
    });
    // Fallback from risk/settlement if dimWilayah empty
    if (list.size === 0) {
        (sources.value.kapanewon ?? []).forEach((row) => {
            if (row.wilayah) list.add(row.wilayah.trim());
        });
    }
    return Array.from(list).sort((a, b) => a.localeCompare(b, "id-ID"));
});

// Available Kalurahan List (cascading: filtered by selected Kapanewon if chosen)
const availableKalurahanList = computed(() => {
    const rows = sources.value.dimWilayah ?? [];
    if (selectedKapanewon.value === "all") {
        const uniqueDesa = Array.from(new Set(rows.map((r) => r.desa.trim())));
        return uniqueDesa.sort((a, b) => a.localeCompare(b, "id-ID"));
    }
    const targetNorm = normKey(selectedKapanewon.value);
    const filtered = rows
        .filter((r) => normKey(r.kecamatan) === targetNorm)
        .map((r) => r.desa.trim());
    return Array.from(new Set(filtered)).sort((a, b) =>
        a.localeCompare(b, "id-ID"),
    );
});

// Active Region Display Helpers
const isRegionFiltered = computed(
    () =>
        selectedKapanewon.value !== "all" || selectedKalurahan.value !== "all",
);

const activeRegionName = computed(() => {
    if (selectedKalurahan.value !== "all") {
        return `Kalurahan ${selectedKalurahan.value}`;
    }
    if (selectedKapanewon.value !== "all") {
        return `Kapanewon ${selectedKapanewon.value}`;
    }
    return "Kabupaten Bantul (Semua Wilayah)";
});

const activeRegionContext = computed(() => {
    if (selectedKalurahan.value !== "all") {
        return `Kapanewon ${selectedKapanewon.value} · Kabupaten Bantul`;
    }
    if (selectedKapanewon.value !== "all") {
        const kalCount = availableKalurahanList.value.length;
        return `${kalCount} Kalurahan · Kabupaten Bantul`;
    }
    return "Wilayah Administratif Kabupaten Bantul";
});

const activeAnalysisGrain = computed(() => {
    if (selectedKalurahan.value !== "all") {
        return "Grain: Kalurahan (75 wilayah)";
    }
    if (selectedKapanewon.value !== "all") {
        return "Grain: Kapanewon (17 wilayah)";
    }
    return "Grain: Kabupaten (Agregat Wilayah)";
});

const activeFilterSummary = computed(() => {
    const parts = [];
    if (selectedKapanewon.value !== "all")
        parts.push(`Kapanewon: ${selectedKapanewon.value}`);
    if (selectedKalurahan.value !== "all")
        parts.push(`Kalurahan: ${selectedKalurahan.value}`);
    if (selectedYear.value !== "all")
        parts.push(`Tahun: ${selectedYear.value}`);
    return parts.length ? parts.join(" · ") : "Semua Wilayah & Periode";
});

// Filter Handlers
function onKapanewonChange() {
    if (
        selectedKapanewon.value !== "all" &&
        selectedKalurahan.value !== "all"
    ) {
        const targetKap = normKey(selectedKapanewon.value);
        const targetKal = normKey(selectedKalurahan.value);
        const validMatch = (sources.value.dimWilayah ?? []).some(
            (r) =>
                normKey(r.kecamatan) === targetKap &&
                normKey(r.desa) === targetKal,
        );
        if (!validMatch) {
            selectedKalurahan.value = "all";
        }
    }
    refreshCurrentView();
}

function onKalurahanChange() {
    if (selectedKalurahan.value !== "all") {
        const targetKal = normKey(selectedKalurahan.value);
        const match = (sources.value.dimWilayah ?? []).find(
            (r) => normKey(r.desa) === targetKal,
        );
        if (match && match.kecamatan) {
            selectedKapanewon.value = match.kecamatan.trim();
        }
    }
    refreshCurrentView();
}

function onYearChange() {
    refreshCurrentView();
}

function resetFilters() {
    selectedKapanewon.value = "all";
    selectedKalurahan.value = "all";
    selectedYear.value = "all";
    refreshCurrentView();
}

function refreshCurrentView() {
    nextTick(() => {
        if (activeView.value === "area-detail") renderAreaDetail();
        else if (activeView.value === "overview") renderAnnual();
        else if (activeView.value === "rainfall") renderRainfall();
        else if (activeView.value === "risk") renderRisk();
        else if (activeView.value === "settlement") renderSettlement();
        else if (activeView.value === "geospatial") renderMap();
    });
}

// Helpers
const number = (row, key) => {
    const value = Number(row?.[key]);
    return row?.[key] === "" || !Number.isFinite(value) ? null : value;
};
const formatNumber = (value, digits = 2) =>
    value === null || value === undefined || !Number.isFinite(Number(value))
        ? "Tidak tersedia"
        : new Intl.NumberFormat("id-ID", {
              maximumFractionDigits: digits,
          }).format(Number(value));
const formatMetric = (row, key, digits = 2) =>
    formatNumber(number(row, key), digits);

const colors = {
    ink: "#20312a",
    muted: "#718079",
    grid: "#edf0ec",
    green: "#28745b",
    amber: "#d79547",
    blue: "#547a92",
};

const chartOptions = (overrides = {}) => ({
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 380 },
    plugins: {
        legend: {
            labels: {
                color: colors.muted,
                usePointStyle: true,
                pointStyle: "circle",
                boxWidth: 8,
                padding: 16,
                font: { family: "DM Sans", size: 11 },
            },
        },
        tooltip: {
            backgroundColor: "#19372f",
            titleFont: { family: "DM Sans" },
            bodyFont: { family: "DM Sans" },
            padding: 10,
            cornerRadius: 3,
        },
    },
    scales: {
        x: {
            grid: { color: colors.grid },
            border: { display: false },
            ticks: {
                color: colors.muted,
                font: { family: "DM Sans", size: 10 },
            },
        },
        y: {
            beginAtZero: true,
            grid: { color: colors.grid },
            border: { display: false },
            ticks: {
                color: colors.muted,
                font: { family: "DM Sans", size: 10 },
            },
        },
    },
    ...overrides,
});

function replaceChart(id, config) {
    charts.get(id)?.destroy();
    const canvas = document.getElementById(id);
    if (!canvas) return;
    const chart = new Chart(canvas, config);
    charts.set(id, chart);
}

function lineConfig(labels, datasets, options = {}) {
    return {
        type: "line",
        data: {
            labels,
            datasets: datasets.map((dataset, index) => ({
                ...dataset,
                borderColor: index === 0 ? colors.green : colors.amber,
                backgroundColor:
                    index === 0 ? "rgba(40,116,91,.1)" : "rgba(215,149,71,.08)",
                pointBackgroundColor: index === 0 ? colors.green : colors.amber,
                pointRadius: 3.5,
                pointHoverRadius: 5.5,
                borderWidth: 2,
                tension: 0.28,
                fill: index === 0,
                spanGaps: false,
            })),
        },
        options: chartOptions(options),
    };
}

function barConfig(
    labels,
    label,
    data,
    horizontal = false,
    alternateColor = "#43856c",
) {
    const options = chartOptions({ plugins: { legend: { display: false } } });
    if (horizontal) {
        options.indexAxis = "y";
        options.scales.y.grid = { display: false };
        options.scales.y.ticks.autoSkip = false;
    }
    return {
        type: "bar",
        data: {
            labels,
            datasets: [
                {
                    label,
                    data,
                    backgroundColor: labels.map((_, index) =>
                        index === 0 ? colors.green : alternateColor,
                    ),
                    borderRadius: 2,
                    maxBarThickness: horizontal ? 15 : 24,
                },
            ],
        },
        options,
    };
}

// =============================================================================
// COMPUTED DATA FOR ACTIVE FILTER & AREA DETAIL
// =============================================================================

// 1. FLOOD RISK DATA
const activeRiskData = computed(() => {
    const records = sources.value.riskRecords ?? [];
    let filtered = [];

    if (selectedKalurahan.value !== "all") {
        const targetKal = normKey(selectedKalurahan.value);
        filtered = records.filter(
            (r) =>
                normKey(r.desa) === targetKal ||
                normKey(r.wilayah_kalurahan) === targetKal,
        );
    } else if (selectedKapanewon.value !== "all") {
        const targetKap = normKey(selectedKapanewon.value);
        filtered = records.filter((r) => normKey(r.kecamatan) === targetKap);
    } else {
        filtered = records;
    }

    const recordCount = filtered.length;
    if (recordCount === 0) {
        return {
            available: false,
            recordCount: 0,
            records: [],
            meanScore: null,
            medianScore: null,
            minScore: null,
            maxScore: null,
            triskClasses: [],
            classCounts: { 2: 0, 3: 0, 4: 0, 5: 0, 6: 0 },
            triskValuesText: "Data tidak tersedia",
            statusNote: "Tidak ditemukan catatan risiko untuk wilayah ini.",
        };
    }

    const scores = filtered
        .map((r) => Number(r.skor_trisk))
        .filter(Number.isFinite);
    const meanScore = scores.length
        ? scores.reduce((a, b) => a + b, 0) / scores.length
        : null;
    const sortedScores = [...scores].sort((a, b) => a - b);
    const medianScore = sortedScores.length
        ? sortedScores[Math.floor(sortedScores.length / 2)]
        : null;
    const minScore = sortedScores.length ? sortedScores[0] : null;
    const maxScore = sortedScores.length
        ? sortedScores[sortedScores.length - 1]
        : null;

    const classCounts = { 2: 0, 3: 0, 4: 0, 5: 0, 6: 0 };
    filtered.forEach((r) => {
        const k = String(r.trisk);
        if (classCounts[k] !== undefined) classCounts[k]++;
    });

    const triskClasses = Object.keys(classCounts).filter(
        (k) => classCounts[k] > 0,
    );

    // Stage 5 exact summaries if available
    let kalSummary = null;
    let kalSummaryNote = null;
    if (selectedKalurahan.value !== "all") {
        const targetKal = normKey(selectedKalurahan.value);
        const kalSummaryRows = sources.value.riskKalurahanSummary ?? [];
        kalSummary =
            kalSummaryRows.find(
                (r) => normKey(r.wilayah_kalurahan) === targetKal,
            ) ?? null;
        if (!kalSummary) {
            const totalKal = (sources.value.dimWilayah ?? []).length;
            kalSummaryNote = `Ringkasan risiko per-Kalurahan belum tersedia untuk wilayah ini (${kalSummaryRows.length} dari ${totalKal || 75} Kalurahan terwakili). Statistik di bawah dihitung langsung dari record risiko yang terhubung.`;
        }
    }

    let kapSummary = null;
    if (selectedKapanewon.value !== "all") {
        const targetKap = normKey(selectedKapanewon.value);
        kapSummary = (sources.value.riskKapanewonSummary ?? []).find(
            (r) =>
                normKey(r.kapanewon) === targetKap ||
                normKey(r.key_kapanewon) === targetKap,
        );
    }

    return {
        available: true,
        recordCount,
        records: filtered,
        meanScore: kapSummary ? Number(kapSummary.skor_trisk_mean) : meanScore,
        medianScore: kapSummary
            ? Number(kapSummary.skor_trisk_median)
            : medianScore,
        minScore: kapSummary ? Number(kapSummary.skor_trisk_min) : minScore,
        maxScore: kapSummary ? Number(kapSummary.skor_trisk_max) : maxScore,
        classCounts,
        triskClasses,
        kalSummary,
        kalSummaryNote,
        kapSummary,
        triskValuesText: triskClasses.map((c) => `TRISK ${c}`).join(", "),
    };
});

// Filtered Risk Records for search/table
const filteredRiskRecordsTable = computed(() => {
    const list = activeRiskData.value.records;
    const query = searchRiskText.value.trim().toLowerCase();
    if (!query) return list;
    return list.filter(
        (r) =>
            String(r.risk_record_id).toLowerCase().includes(query) ||
            String(r.desa).toLowerCase().includes(query) ||
            String(r.kecamatan).toLowerCase().includes(query) ||
            String(r.trisk).includes(query),
    );
});

// 2. SETTLEMENT EXPOSURE DATA
const activeSettlementData = computed(() => {
    const allYears = [
        "2016",
        "2017",
        "2018",
        "2019",
        "2020",
        "2021",
        "2022",
        "2023",
        "2024",
    ];
    let yearlyData = [];
    let geoStatus = "VALID";
    let isTruncated = false;

    if (selectedKalurahan.value !== "all") {
        const targetKal = normKey(selectedKalurahan.value);
        const rows = (sources.value.settlementKalurahanLong ?? []).filter(
            (r) =>
                normKey(r.wilayah) === targetKal ||
                normKey(r.namobj) === targetKal,
        );
        const geoRow = (sources.value.kalurahan ?? []).find(
            (r) =>
                normKey(r.wilayah) === targetKal ||
                normKey(r.namobj) === targetKal,
        );
        geoStatus = geoRow?.geometry_status || "VALID";
        isTruncated = geoStatus === "SOURCE_TRUNCATED_CONFIRMED";

        yearlyData = allYears.map((year) => {
            const row = rows.find((r) => String(r.tahun) === year);
            const rawVal = row?.luas_permukiman_raw;
            const hasVal =
                rawVal !== "" &&
                rawVal !== null &&
                rawVal !== undefined &&
                Number.isFinite(Number(rawVal));
            const val = hasVal ? Number(rawVal) : null;
            return {
                year,
                value: val,
                status: hasVal
                    ? "Tersedia"
                    : Number(year) < 2020
                      ? "Tidak tersedia (kosong pada sumber)"
                      : "Tidak tersedia",
                note: hasVal
                    ? "Tervalidasi"
                    : Number(year) < 2020
                      ? "Periode 2016–2019 tidak memiliki nilai pada data sumber"
                      : "Data kosong",
            };
        });
    } else if (selectedKapanewon.value !== "all") {
        const targetKap = normKey(selectedKapanewon.value);
        const rows = (sources.value.settlementKapanewonLong ?? []).filter(
            (r) =>
                normKey(r.wilayah) === targetKap ||
                normKey(r.namobj) === targetKap,
        );
        const geoRow = (sources.value.kapanewon ?? []).find(
            (r) =>
                normKey(r.wilayah) === targetKap ||
                normKey(r.namobj) === targetKap,
        );
        geoStatus = geoRow?.geometry_status || "VALID";
        isTruncated = geoStatus === "SOURCE_TRUNCATED_CONFIRMED";

        yearlyData = allYears.map((year) => {
            const row = rows.find((r) => String(r.tahun) === year);
            const rawVal = row?.luas_permukiman_raw;
            const hasVal =
                rawVal !== "" &&
                rawVal !== null &&
                rawVal !== undefined &&
                Number.isFinite(Number(rawVal));
            const val = hasVal ? Number(rawVal) : null;
            return {
                year,
                value: val,
                status: hasVal
                    ? "Tersedia"
                    : Number(year) < 2020
                      ? "Tidak tersedia (kosong pada sumber)"
                      : year === "2024"
                        ? "Tidak tersedia (76,47% kelengkapan Kapanewon)"
                        : "Tidak tersedia",
                note: hasVal
                    ? year === "2024"
                        ? "Pemeriksaan kelengkapan"
                        : "Tervalidasi"
                    : "Data kosong pada sumber",
            };
        });
    } else {
        // Regency Aggregate
        const aggr = sources.value.settlement ?? [];
        yearlyData = allYears.map((year) => {
            const row = aggr.find((r) => String(r.tahun) === year);
            if (row && row.total_nilai) {
                return {
                    year,
                    value: Number(row.total_nilai),
                    status: "Tersedia",
                    note: "Total 17 Kapanewon (Tahap 5)",
                };
            }
            if (year === "2024") {
                const rows2024 = (
                    sources.value.settlementKapanewonLong ?? []
                ).filter(
                    (r) =>
                        String(r.tahun) === "2024" &&
                        r.luas_permukiman_raw !== "" &&
                        Number.isFinite(Number(r.luas_permukiman_raw)),
                );
                const sum2024 = rows2024.reduce(
                    (s, r) => s + Number(r.luas_permukiman_raw),
                    0,
                );
                return {
                    year,
                    value: Number(sum2024.toFixed(2)),
                    status: "Parsial (13/17)",
                    note: "Pemeriksaan kelengkapan 76,47%",
                };
            }
            return {
                year,
                value: null,
                status: "Tidak tersedia (kosong pada sumber)",
                note: "Periode 2016–2019 tidak memiliki nilai pada data sumber",
            };
        });
    }

    let activeYearValue = null;
    let activeYearStatus = "";
    if (selectedYear.value !== "all") {
        const yr = yearlyData.find((d) => d.year === selectedYear.value);
        activeYearValue = yr?.value ?? null;
        activeYearStatus = yr?.status ?? "Tidak tersedia";
    } else {
        const y2023 = yearlyData.find((d) => d.year === "2023");
        activeYearValue = y2023?.value ?? null;
        activeYearStatus = y2023?.status ?? "Tersedia";
    }

    const val2020 = yearlyData.find((d) => d.year === "2020")?.value ?? null;
    const val2023 = yearlyData.find((d) => d.year === "2023")?.value ?? null;
    let deltaText = "";
    if (val2020 !== null && val2023 !== null) {
        const diff = val2023 - val2020;
        if (Math.abs(diff) < 0.001) deltaText = "Stabil (tidak ada perubahan)";
        else if (diff > 0) deltaText = `Meningkat +${formatNumber(diff, 2)} ha`;
        else deltaText = `Menurun ${formatNumber(diff, 2)} ha`;
    }

    return {
        yearlyData,
        activeYearValue,
        activeYearStatus,
        val2020,
        val2023,
        deltaText,
        geoStatus,
        isTruncated,
    };
});

// 3. RAINFALL DATA
const activeRainfallData = computed(() => {
    if (isRegionFiltered.value) {
        const level =
            selectedKalurahan.value !== "all" ? "KALURAHAN" : "KAPANEWON";
        const selectedRegion =
            selectedKalurahan.value !== "all"
                ? selectedKalurahan.value
                : selectedKapanewon.value;
        const regionKey = normKey(selectedRegion);
        const estimates = (sources.value.areaRainfallEstimates ?? [])
            .filter(
                (row) =>
                    row.tingkat_wilayah === level &&
                    normKey(row.wilayah) === regionKey,
            )
            .map((row) => ({
                ...row,
                estimate: Number(row.curah_hujan_estimasi_mm),
                year: String(row.tahun),
            }))
            .filter((row) => Number.isFinite(row.estimate))
            .sort((left, right) => Number(left.year) - Number(right.year));
        const availableYears = [...new Set(estimates.map((row) => row.year))];
        const selectedEstimates =
            selectedYear.value === "all"
                ? estimates
                : estimates.filter((row) => row.year === selectedYear.value);

        if (!selectedEstimates.length) {
            const unavailableMessage = `Estimasi curah hujan ${selectedRegion} belum tersedia untuk tahun ${selectedYear.value}. Tahun dengan data: ${availableYears.join(", ") || "tidak ada"}.`;
            return {
                available: false,
                isEstimate: true,
                valueText: "Data belum tersedia",
                subText: unavailableMessage,
                badge: "PERIODE BELUM TERSEDIA",
                reason: unavailableMessage,
            };
        }

        const mean =
            selectedEstimates.reduce((sum, row) => sum + row.estimate, 0) /
            selectedEstimates.length;
        const highest = estimates.reduce(
            (result, row) => (row.estimate > result.estimate ? row : result),
            estimates[0],
        );
        const lowest = estimates.reduce(
            (result, row) => (row.estimate < result.estimate ? row : result),
            estimates[0],
        );
        const first = estimates[0];
        const last = estimates[estimates.length - 1];
        const change = last.estimate - first.estimate;
        const periodLabel =
            selectedYear.value === "all"
                ? `${first.year}–${last.year}`
                : selectedYear.value;
        const usesProxy = selectedEstimates.some((row) =>
            row.metode_geometri_wilayah.includes("PROXY"),
        );
        const nearestDistance = Math.max(
            ...selectedEstimates.map((row) =>
                Number(row.jarak_stasiun_terdekat_km),
            ),
        );
        const valueText = `${formatNumber(mean, 2)} mm`;
        const trendText =
            change > 0
                ? `meningkat ${formatNumber(change, 2)} mm`
                : change < 0
                  ? `menurun ${formatNumber(Math.abs(change), 2)} mm`
                  : "relatif stabil";
        const subText =
            selectedYear.value === "all"
                ? `Rata-rata estimasi tahunan ${periodLabel} · IDW p=2 · 9 lokasi hujan`
                : `Estimasi ${selectedYear.value} · IDW p=2 · 9 lokasi hujan`;

        return {
            available: true,
            isEstimate: true,
            valueText,
            subText: usesProxy
                ? `${subText} · proxy centroid Kapanewon`
                : `${subText} · titik representatif wilayah`,
            badge: usesProxy
                ? "ESTIMASI IDW · PROXY"
                : "ESTIMASI SPASIAL · IDW",
            reason: `${selectedRegion}: ${valueText} untuk ${periodLabel}. Sepanjang ${first.year}–${last.year}, estimasi tertinggi ${formatNumber(highest.estimate, 2)} mm (${highest.year}) dan terendah ${formatNumber(lowest.estimate, 2)} mm (${lowest.year}); perubahan ${trendText}. Metode IDW pangkat 2 pada titik representatif, dengan 9 lokasi stasiun dan jarak stasiun terdekat hingga ${formatNumber(nearestDistance, 1)} km. Ini estimasi titik, bukan observasi langsung atau rerata curah hujan seluruh luas wilayah.${usesProxy ? " Geometri Kalurahan tidak tersedia; titik proxy memakai centroid Kapanewon." : ""}`,
        };
    }

    const annualRows = analytics.value.annual ?? [];
    const selectedAnnualRow =
        selectedYear.value === "all"
            ? null
            : annualRows.find(
                  (row) => String(row.tahun) === selectedYear.value,
              );

    if (selectedYear.value !== "all" && !selectedAnnualRow) {
        const unavailableMessage = `Data curah hujan tahun ${selectedYear.value} belum tersedia pada sumber lokal. Data yang tersedia saat ini: 2021–2025.`;
        return {
            available: false,
            valueText: "Data belum tersedia",
            subText: unavailableMessage,
            badge: "DATA BELUM TERSEDIA",
            reason: unavailableMessage,
        };
    }

    const availableAnnualValues = annualRows
        .map((row) => Number(row.rata_rata_mm))
        .filter(Number.isFinite);
    const meanAnnual =
        selectedYear.value === "all"
            ? availableAnnualValues.reduce((sum, value) => sum + value, 0) /
              availableAnnualValues.length
            : Number(selectedAnnualRow.rata_rata_mm);

    return {
        available: true,
        valueText: `${formatNumber(meanAnnual, 2)} mm`,
        subText:
            selectedYear.value === "all"
                ? "Rata-rata tahunan dari data tersedia (2021–2025)"
                : `Rata-rata tahun ${selectedYear.value} dari 9 stasiun pemantau Bantul`,
        badge: "TINGKAT KABUPATEN",
        reason: "Rata-rata pengamatan dari 9 stasiun hujan tervalidasi di Kabupaten Bantul (Tahap 4–5).",
    };
});

// 4. DYNAMIC AUTOMATED INSIGHTS
const activeDynamicInsights = computed(() => {
    const regionName = activeRegionName.value;
    const isKal = selectedKalurahan.value !== "all";
    const isKap = selectedKapanewon.value !== "all" && !isKal;
    const isAll = !isKal && !isKap;

    const risk = activeRiskData.value;
    const sett = activeSettlementData.value;
    const yr =
        selectedYear.value === "all"
            ? "periode pengamatan 2016–2024"
            : `tahun ${selectedYear.value}`;

    const items = [];
    // ---- Nilai dinamis tingkat Kabupaten (dihitung dari payload API) ----
    const toTitle = (value) =>
        String(value || "").replace(/\b\w/g, (c) => c.toUpperCase());
    const kabRiskRecords = sources.value.riskRecords ?? [];
    const kabRiskScores = kabRiskRecords
        .map((r) => Number(r.skor_trisk))
        .filter(Number.isFinite);
    const kabRiskMean = kabRiskScores.length
        ? kabRiskScores.reduce((a, b) => a + b, 0) / kabRiskScores.length
        : null;
    const kabRiskClasses = (analytics.value.riskClass ?? [])
        .map((r) => ({ trisk: r.trisk, count: number(r, "jumlah_record_eda") }))
        .filter((r) => r.count !== null)
        .sort((a, b) => b.count - a.count);
    const kabRiskAreas = (analytics.value.risk ?? [])
        .map((r) => ({
            name: r.kapanewon,
            score: number(r, "skor_risiko_deskriptif"),
        }))
        .filter((r) => r.score !== null)
        .sort((a, b) => b.score - a.score);
    const kabRiskClassText =
        kabRiskClasses.length >= 2
            ? `, dengan distribusi kelas risiko terbanyak pada TRISK ${kabRiskClasses[0].trisk} (${formatNumber(kabRiskClasses[0].count, 0)} record) dan TRISK ${kabRiskClasses[1].trisk} (${formatNumber(kabRiskClasses[1].count, 0)} record)`
            : "";
    const kabRiskExtremesText = kabRiskAreas.length
        ? `, dengan Kapanewon ${toTitle(kabRiskAreas[0].name)} mencatat rata-rata tertinggi (${formatNumber(kabRiskAreas[0].score, 2)}) dan ${toTitle(kabRiskAreas[kabRiskAreas.length - 1].name)} terendah (${formatNumber(kabRiskAreas[kabRiskAreas.length - 1].score, 2)})`
        : "";

    const kabSettTrend = (analytics.value.settlement ?? [])
        .map((r) => ({ year: Number(r.tahun), total: number(r, "total_nilai") }))
        .filter((r) => Number.isFinite(r.year) && r.total !== null)
        .sort((a, b) => a.year - b.year);
    const kabSettQuality = analytics.value.settlementQuality ?? [];
    const kabSettFirst = kabSettTrend[0];
    const kabSettLast = kabSettTrend[kabSettTrend.length - 1];
    const kabSettYearsText = kabSettTrend
        .map((r) => `${formatNumber(r.total, 2)} ha (${r.year})`)
        .join(", ");
    const kabSettDelta =
        kabSettFirst && kabSettLast
            ? kabSettLast.total - kabSettFirst.total
            : null;
    const kabSettPartial = kabSettQuality.find(
        (r) =>
            Number(r.nilai_valid) > 0 &&
            Number(r.nilai_valid) < Number(r.jumlah_record),
    );
    const kabSettEmptyYears = kabSettQuality
        .filter((r) => Number(r.nilai_valid) === 0)
        .map((r) => Number(r.tahun))
        .sort((a, b) => a - b);
    const kabSettPeriodText = kabSettFirst
        ? `${kabSettFirst.year}\u2013${kabSettLast.year}`
        : "-";

    const kabAnnual = (analytics.value.annual ?? [])
        .map((r) => ({ year: r.tahun, mean: number(r, "rata_rata_mm") }))
        .filter((r) => r.mean !== null);
    const kabAnnualMean = kabAnnual.length
        ? kabAnnual.reduce((a, b) => a + b.mean, 0) / kabAnnual.length
        : null;
    const kabWettestYear = kabAnnual.reduce(
        (max, r) => (max === null || r.mean > max.mean ? r : max),
        null,
    );
    const kabMonthly = (analytics.value.monthly ?? [])
        .map((r) => ({ name: r.nama_bulan, mean: number(r, "mean_mm") }))
        .filter((r) => r.mean !== null);
    const kabWettestMonth = kabMonthly.reduce(
        (max, r) => (max === null || r.mean > max.mean ? r : max),
        null,
    );
    const kabDriestMonth = kabMonthly.reduce(
        (min, r) => (min === null || r.mean < min.mean ? r : min),
        null,
    );
    const kabRainPeriodText = kabAnnual.length
        ? `${kabAnnual[0].year}\u2013${kabAnnual[kabAnnual.length - 1].year}`
        : "-";
    const kabStationCount = (analytics.value.stations ?? []).length;

    const qTabKal = (sources.value.kalurahan ?? []).length;
    const qTabKap = (sources.value.kapanewon ?? []).length;
    const qTotKal = (sources.value.dimWilayah ?? []).length || qTabKal;
    const qTotKap = kapanewonList.value.length || qTabKap;
    const qGeoKal = geospatial.value.kalurahan?.features?.length ?? 0;
    const qGeoKap = geospatial.value.kapanewon?.features?.length ?? 0;
    const qTruncated =
        limitations.value.truncatedSettlementGeometries ??
        qTotKal - qGeoKal + (qTotKap - qGeoKap);
    const qRiskGeom = limitations.value.riskGeometryCount ?? kabRiskRecords.length;
    const qRiskStatus = limitations.value.riskMapStatus ?? "QC_ONLY";

    // 1. Flood Risk Insight
    if (isAll) {
        items.push({
            domain: "Flood Risk Intelligence",
            title: "Kondisi Risiko Banjir Kabupaten Bantul",
            badge: `DESKRIPTIF · ${kabRiskRecords.length} RECORD`,
            text: `Berdasarkan data risiko yang tersedia, Kabupaten Bantul memiliki ${kabRiskRecords.length} catatan risiko di ${kabRiskAreas.length} Kapanewon${kabRiskClassText}. Rata-rata skor risiko deskriptif tercatat ${formatNumber(kabRiskMean, 2)}${kabRiskExtremesText}. Dataset ini merupakan ringkasan atribut deskriptif dan bukan penetapan probabilitas atau prediksi kejadian banjir.`,
            implication:
                "Mendukung pemantauan sebaran atribut risiko deskriptif antarkapanewon tanpa penetapan prioritas mutlak.",
        });
    } else if (isKap) {
        const recs = risk.recordCount;
        const mean =
            risk.meanScore !== null ? formatNumber(risk.meanScore, 2) : "-";
        const classes = risk.triskValuesText;
        items.push({
            domain: "Flood Risk Intelligence",
            title: `Analisis Risiko di ${regionName}`,
            badge: `${recs} RECORD · SKOR ${mean}`,
            text: `Berdasarkan data risiko yang tersedia, ${regionName} memiliki ${recs} catatan risiko dengan variasi kelas ${classes} dan rata-rata skor risiko deskriptif sebesar ${mean}. Nilai ini mencerminkan atribut risiko yang tercatat pada grain Kapanewon hasil integrasi Tahap 3–5 dan bukan merupakan klaim bahwa wilayah pasti terkena banjir.`,
            implication:
                "Mendukung identifikasi sebaran catatan kerawanan administratif antarkapanewon tanpa mengabaikan perbedaan kondisi mikrolokal.",
        });
    } else {
        if (risk.available) {
            const recs = risk.recordCount;
            const classes = risk.triskValuesText;
            const sumStatus =
                risk.kalSummary?.status_risk_summary || "CATATAN TERHUBUNG";
            items.push({
                domain: "Flood Risk Intelligence",
                title: `Analisis Risiko di ${regionName}`,
                badge: `${recs} RECORD · ${classes}`,
                text: `Berdasarkan data risiko yang tersedia, ${regionName} memiliki ${recs} catatan risiko dengan sebaran kelas ${classes} (status agregasi: ${sumStatus}). Seluruh catatan ini terhubung melalui bridge Stage 3 dan dipertahankan analytical grain-nya tanpa deduplikasi paksa.`,
                implication:
                    "Menjadi dasar eksplorasi atribut kerawanan pada tingkat desa/kelurahan dengan transparansi terhadap jumlah record yang tersedia.",
            });
        } else {
            items.push({
                domain: "Flood Risk Intelligence",
                title: `Data Risiko di ${regionName}`,
                badge: "DATA TIDAK TERSEDIA",
                text: `Berdasarkan dataset risiko yang tersedia, tidak ditemukan catatan risiko tervalidasi untuk ${regionName}. Sesuai kaidah integritas data, ketiadaan data tidak diubah menjadi nilai nol.`,
                implication:
                    "Wilayah ini memerlukan penelusuran identifikasi key administratif lanjutan pada pipeline pengumpulan data.",
            });
        }
    }

    // 2. Settlement Exposure Insight
    if (isAll) {
        items.push({
            domain: "Vulnerable Settlement",
            title: "Dinamika Permukiman Rawan Kabupaten Bantul",
            badge: `${kabSettPeriodText} · LENGKAP`,
            text: `Pada periode yang dipilih (${kabSettPeriodText}), luas permukiman rawan tercatat sebesar ${kabSettYearsText}.${kabSettDelta !== null ? ` Data menunjukkan perubahan settlement exposure dari tahun ${kabSettFirst.year} ke ${kabSettLast.year} dengan tren ${kabSettDelta < 0 ? "penurunan" : kabSettDelta > 0 ? "kenaikan" : "tetap"} sebesar ${formatNumber(Math.abs(kabSettDelta), 2)} ha.` : ""}${kabSettPartial ? ` Untuk tahun ${kabSettPartial.tahun}, kelengkapan data tercatat ${formatNumber(number(kabSettPartial, "valid_pct"), 2)}% (${kabSettPartial.nilai_valid} dari ${kabSettPartial.jumlah_record} Kapanewon).` : ""}${kabSettEmptyYears.length ? ` Data ${kabSettEmptyYears[0]}–${kabSettEmptyYears[kabSettEmptyYears.length - 1]} tidak tersedia pada berkas sumber.` : ""}`,
            implication:
                "Pemantauan tren harus menggunakan periode 2020–2023, sementara tahun 2024 diperlakukan sebagai tinjauan kelengkapan data.",
        });
    } else {
        const curVal =
            sett.activeYearValue !== null
                ? `${formatNumber(sett.activeYearValue, 2)} ha`
                : "Data tidak tersedia";
        const geoMsg = sett.isTruncated
            ? "Geometri batas wilayah terpotong pada sumber XLS (SOURCE TRUNCATED, 32.767 byte) sehingga tidak dapat dipetakan secara poligon."
            : "Geometri batas wilayah valid dan dapat dipetakan (EPSG:4326).";
        const delta = sett.deltaText
            ? ` Data menunjukkan perubahan settlement exposure dari tahun 2020 (${formatNumber(sett.val2020, 2)} ha) ke 2023 (${formatNumber(sett.val2023, 2)} ha): ${sett.deltaText}.`
            : "";

        items.push({
            domain: "Vulnerable Settlement",
            title: `Paparan Permukiman di ${regionName}`,
            badge: `${curVal} · ${selectedYear.value === "all" ? "2023" : selectedYear.value}`,
            text: `Pada ${yr}, luas permukiman rawan tercatat sebesar ${curVal}.${delta} Catatan historis 2016–2019 tidak tersedia pada berkas sumber. ${geoMsg}`,
            implication:
                "Memberikan gambaran luasan permukiman yang berada pada zona rawan banjir berdasarkan dokumen teknis sumber.",
        });
    }

    // 3. Rainfall Insight
    if (isAll) {
        items.push({
            domain: "Rainfall Intelligence",
            title: "Karakteristik Curah Hujan Kabupaten Bantul",
            badge: `${kabStationCount} STASIUN · ${kabRainPeriodText}`,
            text: `Analisis hidrometeorologi Kabupaten Bantul pada periode ${kabRainPeriodText} mencatat rata-rata curah hujan tahunan ${formatNumber(kabAnnualMean, 2)} mm${kabWettestYear ? `, dengan puncaknya terjadi pada tahun ${kabWettestYear.year} (${formatNumber(kabWettestYear.mean, 2)} mm)` : ""}.${kabWettestMonth && kabDriestMonth ? ` Pola bulanan menunjukkan ${kabWettestMonth.name} sebagai bulan paling basah (rata-rata ${formatNumber(kabWettestMonth.mean, 2)} mm) dan ${kabDriestMonth.name} terendah (rata-rata ${formatNumber(kabDriestMonth.mean, 2)} mm).` : ""} Seluruh ${kabStationCount} stasiun pemantau memiliki geometri titik valid pada CRS EPSG:4326.`,
            implication:
                "Konteks fluktuasi curah hujan tahunan dan musiman berfungsi sebagai pemantauan bahaya hidrometeorologis umum.",
        });
    } else {
        items.push({
            domain: "Rainfall Intelligence",
            title: `Estimasi Curah Hujan ${regionName}`,
            badge: activeRainfallData.value.badge,
            text: activeRainfallData.value.reason,
            implication:
                "Gunakan sebagai konteks perbandingan spasial; estimasi IDW tidak menggantikan observasi stasiun atau pengukuran areal resmi.",
        });
    }

    // 4. Data Quality & Limitations Insight
    items.push({
        domain: "Transparansi Data & Geospasial",
        title: `Kelengkapan & Batasan Analisis ${regionName}`,
        badge: "STAGE 6 QC GATE · SOURCE-AWARE",
        text: `Cakupan data tabular mencakup ${qTabKal}/${qTotKal} Kalurahan dan ${qTabKap}/${qTotKap} Kapanewon. Namun cakupan geometri hanya mencakup ${qGeoKal}/${qTotKal} Kalurahan dan ${qGeoKap}/${qTotKap} Kapanewon karena ${qTruncated} geometri terbukti terpotong pada sumber XLS dan tidak direkonstruksi manual. Layer risiko (${qRiskGeom} record) tidak dipetakan karena CRS sumber belum terkonfirmasi (${qRiskStatus}). Tidak ada estimasi probabilitas atau prediksi banjir baru yang dibuat.`,
        implication:
            "Seluruh angka dan status visual mencerminkan kondisi riil dataset tanpa fabrikasi data.",
    });

    return items;
});

// Map Titles & Coverage Text for Area Detail
const areaMapTitle = computed(() => {
    if (selectedKalurahan.value !== "all") {
        return activeSettlementData.value.isTruncated
            ? `Peta Konteks Kalurahan ${selectedKalurahan.value} (Geometri Terpotong)`
            : `Peta Poligon Kalurahan ${selectedKalurahan.value}`;
    }
    if (selectedKapanewon.value !== "all") {
        return activeSettlementData.value.isTruncated
            ? `Peta Poligon Sub-Kalurahan Kapanewon ${selectedKapanewon.value}`
            : `Peta Batas Kapanewon ${selectedKapanewon.value}`;
    }
    return "Peta Sebaran Permukiman Rawan & Stasiun Hujan Kabupaten Bantul";
});

const areaMapSubtitle = computed(() => {
    if (selectedKalurahan.value !== "all") {
        return activeSettlementData.value.isTruncated
            ? "Geometri tidak dapat dipetakan karena marker DATA TRUNCATED (32.767 byte) pada sumber XLS."
            : "Geometri poligon valid · EPSG:4326 · Sumber Tahap 6";
    }
    if (selectedKapanewon.value !== "all") {
        return activeSettlementData.value.isTruncated
            ? "Geometri batas Kapanewon terpotong pada sumber XLS. Menampilkan poligon Kalurahan yang valid di dalamnya."
            : "Geometri batas Kapanewon valid · EPSG:4326 · Sumber Tahap 6";
    }
    return "Data tabular: 75/75 Kalurahan | Geometry tersedia: 70/75 · Stasiun: 9/9 valid";
});

const spatialCoverageText = computed(() => {
    return "Data tabular: 75/75 Kalurahan | Geometry tersedia: 70/75 · Data tabular: 17/17 Kapanewon | Geometry tersedia: 7/17";
});

// Overview KPI Values (adapt to filter)
const overviewRiskValue = computed(() => {
    if (!activeRiskData.value.available) return "Tidak tersedia";
    if (selectedKalurahan.value !== "all") {
        return activeRiskData.value.recordCount;
    }
    if (selectedKapanewon.value !== "all") {
        return activeRiskData.value.recordCount;
    }
    return "249";
});

const overviewSettlementValue = computed(() => {
    if (activeSettlementData.value.activeYearValue !== null) {
        return formatNumber(activeSettlementData.value.activeYearValue, 1);
    }
    return "Tidak tersedia";
});

// Geospatial layer configs for main geospatial view
const layerConfigs = {
    stations: {
        title: "Sebaran stasiun hujan",
        subtitle: "9 dari 9 geometri valid · EPSG:4326",
        filename: "rainfall_stations.geojson",
        color: "#28745b",
        kind: "point",
    },
    kalurahan: {
        title: "Permukiman Kalurahan",
        subtitle: "PARTIAL · 70 dari 75 geometri valid · EPSG:4326",
        filename: "settlement_kalurahan_2023_PARTIAL.geojson",
        color: "#d79547",
        kind: "area",
    },
    kapanewon: {
        title: "Permukiman Kapanewon",
        subtitle: "PARTIAL · 7 dari 17 geometri valid · EPSG:4326",
        filename: "settlement_kapanewon_2023_PARTIAL.geojson",
        color: "#547a92",
        kind: "area",
    },
};
const selectedMap = computed(
    () => layerConfigs[mapLayer.value] ?? layerConfigs.stations,
);

// Filtered Kalurahan for table search in settlement view
const filteredKalurahan = computed(() => {
    const query = searchKalurahan.value.trim().toLocaleLowerCase("id-ID");
    const targetKap =
        selectedKapanewon.value !== "all"
            ? normKey(selectedKapanewon.value)
            : null;
    return (sources.value.kalurahan ?? []).filter((row) => {
        const nameMatch = String(row.wilayah)
            .toLocaleLowerCase("id-ID")
            .includes(query);
        if (!nameMatch) return false;
        if (targetKap) {
            // lookup kapanewon from dimWilayah
            const dim = (sources.value.dimWilayah ?? []).find(
                (d) => normKey(d.desa) === normKey(row.wilayah),
            );
            return dim && normKey(dim.kecamatan) === targetKap;
        }
        return true;
    });
});

// Kalurahan list in selected kapanewon for Area Detail table
const areaDetailKalurahanRows = computed(() => {
    if (selectedKapanewon.value === "all") return [];
    const targetKap = normKey(selectedKapanewon.value);
    // get all kalurahan names in this kapanewon
    const kalNames = (sources.value.dimWilayah ?? [])
        .filter((r) => normKey(r.kecamatan) === targetKap)
        .map((r) => normKey(r.desa));
    // look up tabular data for each
    return (sources.value.kalurahan ?? []).filter((row) =>
        kalNames.includes(normKey(row.wilayah)),
    );
});

// Kapanewon comparison table for Area Detail overview
const kapanewonComparisonTable = computed(() => {
    const riskRows = sources.value.riskKapanewonSummary ?? [];
    const settlRows = sources.value.kapanewon ?? [];
    const activeKap =
        selectedKapanewon.value !== "all"
            ? normKey(selectedKapanewon.value)
            : null;

    return kapanewonList.value
        .map((kap) => {
            const kapNorm = normKey(kap);
            const risk = riskRows.find(
                (r) =>
                    normKey(r.kapanewon) === kapNorm ||
                    normKey(r.key_kapanewon) === kapNorm,
            );
            const sett = settlRows.find((r) => normKey(r.wilayah) === kapNorm);
            const recordCount = (sources.value.riskRecords ?? []).filter(
                (r) => normKey(r.kecamatan) === kapNorm,
            ).length;
            return {
                kapanewon: kap,
                isActive: kapNorm === activeKap,
                riskScore: risk ? Number(risk.skor_trisk_mean) : null,
                recordCount,
                settlement2023: sett ? Number(sett.luas_permukiman) : null,
                geoStatus: sett?.geometry_status || "UNKNOWN",
            };
        })
        .sort(
            (a, b) => (b.riskScore ?? -Infinity) - (a.riskScore ?? -Infinity),
        );
});

// =============================================================================
// CHART RENDERING FUNCTIONS
// =============================================================================

function renderAnnual() {
    const labels = visibleAnnualRows.value.map((row) => row.tahun);
    const datasets = [
        {
            label: "Rata-rata",
            data: visibleAnnualRows.value.map((row) =>
                number(row, "rata_rata_mm"),
            ),
        },
        {
            label: "Median",
            data: visibleAnnualRows.value.map((row) =>
                number(row, "median_mm"),
            ),
        },
    ];
    replaceChart(
        "overview-rain-chart",
        lineConfig(labels, datasets, {
            plugins: { legend: { display: false } },
        }),
    );
    replaceChart("annual-chart", lineConfig(labels, datasets));
}

function renderRainfall() {
    renderAnnual();

    const monthlyRows = [...(analytics.value.monthly ?? [])].sort(
        (left, right) => number(left, "bulan") - number(right, "bulan"),
    );
    const monthLabels = monthlyRows.map(
        (row) => row.nama_bulan || monthNames[(number(row, "bulan") ?? 1) - 1],
    );
    replaceChart(
        "monthly-chart",
        barConfig(
            monthLabels,
            "Rata-rata (mm)",
            monthlyRows.map((row) => number(row, "mean_mm")),
            false,
            colors.amber,
        ),
    );

    const stationRows = [...(analytics.value.stations ?? [])].sort(
        (left, right) =>
            (number(right, "mean_mm") ?? -Infinity) -
            (number(left, "mean_mm") ?? -Infinity),
    );
    replaceChart(
        "station-chart",
        barConfig(
            stationRows.map((row) => row.nama_stasiun),
            "Rata-rata (mm)",
            stationRows.map((row) => number(row, "mean_mm")),
            true,
        ),
    );

    replaceChart(
        "rain-completeness-chart",
        barConfig(
            monthLabels,
            "Jumlah record",
            monthlyRows.map((row) => number(row, "jumlah_record")),
            false,
            colors.blue,
        ),
    );
}

function renderRisk() {
    const rows = [...(analytics.value.risk ?? [])].sort(
        (left, right) =>
            (number(right, "skor_risiko_deskriptif") ?? -Infinity) -
            (number(left, "skor_risiko_deskriptif") ?? -Infinity),
    );
    const classes = analytics.value.riskClass ?? [];
    replaceChart(
        "risk-class-chart",
        barConfig(
            classes.map((row) => `TRISK ${row.trisk}`),
            "Jumlah record",
            classes.map((row) => number(row, "jumlah_record_eda")),
            false,
            "#d5a36b",
        ),
    );
    replaceChart(
        "risk-area-chart",
        barConfig(
            rows.map((row) => row.kapanewon),
            "Skor risiko deskriptif",
            rows.map((row) => number(row, "skor_risiko_deskriptif")),
            true,
        ),
    );
}

function renderSettlement() {
    const trend = analytics.value.settlement ?? [];
    const completeness = analytics.value.settlementQuality ?? [];
    replaceChart(
        "settlement-trend-chart",
        lineConfig(
            trend.map((row) => row.tahun),
            [
                {
                    label: "Nilai total",
                    data: trend.map((row) => number(row, "total_nilai")),
                },
            ],
            { plugins: { legend: { display: false } } },
        ),
    );
    replaceChart(
        "settlement-completeness-chart",
        barConfig(
            completeness.map((row) => row.tahun),
            "Nilai valid (%)",
            completeness.map((row) => number(row, "valid_pct")),
            false,
            "#d5a36b",
        ),
    );
}

// AREA DETAIL CHARTS
function renderAreaRiskChart() {
    const counts = activeRiskData.value.classCounts;
    const labels = ["TRISK 2", "TRISK 3", "TRISK 4", "TRISK 5", "TRISK 6"];
    const data = [
        counts["2"] || 0,
        counts["3"] || 0,
        counts["4"] || 0,
        counts["5"] || 0,
        counts["6"] || 0,
    ];
    replaceChart(
        "area-risk-dist-chart",
        barConfig(labels, "Jumlah Record Risiko", data, false, "#d5a36b"),
    );
}

function renderAreaSettlementChart() {
    const yearly = activeSettlementData.value.yearlyData;
    const labels = yearly.map((d) => d.year);
    const data = yearly.map((d) => d.value);
    const datasets = [
        {
            label: "Luas Permukiman (ha)",
            data,
        },
    ];
    replaceChart("area-settlement-trend-chart", lineConfig(labels, datasets));
}

// Leaflet Map on Geospatial view
function renderMap() {
    if (!map || !selectedMap.value) return;
    activeMapLayer?.remove();
    const collection = geospatial.value[mapLayer.value];
    if (!collection) return;

    activeMapLayer = L.geoJSON(collection, {
        pointToLayer: (_, latlng) =>
            L.circleMarker(latlng, {
                radius: 7,
                fillColor: selectedMap.value.color,
                color: "#fff",
                weight: 2,
                opacity: 1,
                fillOpacity: 0.95,
            }),
        style: () => ({
            color: selectedMap.value.color,
            weight: 1.25,
            opacity: 0.9,
            fillColor: selectedMap.value.color,
            fillOpacity: 0.15,
        }),
        onEachFeature: (feature, featureLayer) => {
            const properties = feature.properties ?? {};
            const popup = document.createElement("div");
            const name = document.createElement("strong");
            name.textContent =
                properties.namobj || properties.wilayah || "Fitur geospasial";
            popup.append(name);
            if (
                selectedMap.value.kind === "area" &&
                properties.luas_permukiman !== undefined
            ) {
                const value = document.createElement("div");
                value.textContent = `Nilai sumber: ${properties.luas_permukiman} ha`;
                popup.append(value);
            }
            featureLayer.bindPopup(popup);
        },
    }).addTo(map);

    const bounds = activeMapLayer.getBounds();
    if (bounds.isValid())
        map.fitBounds(bounds.pad(0.08), {
            maxZoom: selectedMap.value.kind === "point" ? 11 : 10,
        });
}

// Leaflet Map on Area Detail view
async function renderAreaMap() {
    await new Promise((resolve) => requestAnimationFrame(resolve));
    const container = document.getElementById("area-detail-map");
    if (!container) return;

    if (!areaMap) {
        areaMap = L.map(container, { scrollWheelZoom: false }).setView(
            [-7.91, 110.36],
            10,
        );
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 18,
            attribution: "&copy; OpenStreetMap contributors",
        }).addTo(areaMap);
    }
    areaMap.invalidateSize();

    activeAreaMapLayer?.remove();
    activeAreaStationLayer?.remove();

    // 1. Overlay Rain Stations as reference points
    const stationsGeo = geospatial.value.stations;
    if (stationsGeo) {
        activeAreaStationLayer = L.geoJSON(stationsGeo, {
            pointToLayer: (_, latlng) =>
                L.circleMarker(latlng, {
                    radius: 6,
                    fillColor: "#28745b",
                    color: "#fff",
                    weight: 2,
                    opacity: 0.95,
                    fillOpacity: 0.9,
                }),
            onEachFeature: (feature, layer) => {
                const p = feature.properties ?? {};
                layer.bindPopup(
                    `<strong>${p.nama_stasiun || "Stasiun Hujan"}</strong><br><small>Titik pemantau EPSG:4326 · Hubungan wilayah belum tervalidasi</small>`,
                );
            },
        }).addTo(areaMap);
    }

    // 2. Overlay Polygons based on filter
    const kalGeo = geospatial.value.kalurahan;
    const kapGeo = geospatial.value.kapanewon;

    if (selectedKalurahan.value !== "all" && kalGeo) {
        const targetKal = normKey(selectedKalurahan.value);
        activeAreaMapLayer = L.geoJSON(kalGeo, {
            filter: (feature) => {
                const name = normKey(
                    feature.properties?.namobj || feature.properties?.wilayah,
                );
                return name === targetKal;
            },
            style: () => ({
                color: "#28745b",
                weight: 3,
                opacity: 1,
                fillColor: "#28745b",
                fillOpacity: 0.35,
            }),
            onEachFeature: (feature, layer) => {
                const p = feature.properties ?? {};
                layer.bindPopup(
                    `<strong>Kalurahan ${p.namobj || p.wilayah}</strong><br>Luas Permukiman: ${p.luas_permukiman || "-"} ha<br><small>Status: ${p.geometry_status || "VALID"}</small>`,
                );
            },
        }).addTo(areaMap);

        const bounds = activeAreaMapLayer.getBounds();
        if (bounds.isValid()) {
            areaMap.fitBounds(bounds.pad(0.2), { maxZoom: 13 });
        } else {
            areaMap.setView([-7.91, 110.36], 10);
        }
    } else if (selectedKapanewon.value !== "all") {
        const targetKap = normKey(selectedKapanewon.value);
        let foundKapanewonFeature = false;

        if (kapGeo) {
            activeAreaMapLayer = L.geoJSON(kapGeo, {
                filter: (feature) => {
                    const name = normKey(
                        feature.properties?.namobj ||
                            feature.properties?.wilayah,
                    );
                    return name === targetKap;
                },
                style: () => ({
                    color: "#547a92",
                    weight: 3,
                    opacity: 1,
                    fillColor: "#547a92",
                    fillOpacity: 0.3,
                }),
                onEachFeature: (feature, layer) => {
                    const p = feature.properties ?? {};
                    layer.bindPopup(
                        `<strong>Kapanewon ${p.namobj || p.wilayah}</strong><br>Luas Permukiman: ${p.luas_permukiman || "-"} ha<br><small>Status: ${p.geometry_status || "VALID"}</small>`,
                    );
                },
            }).addTo(areaMap);

            const bounds = activeAreaMapLayer.getBounds();
            if (bounds.isValid()) {
                foundKapanewonFeature = true;
                areaMap.fitBounds(bounds.pad(0.12), { maxZoom: 12 });
            }
        }

        // If Kapanewon geometry was truncated, display valid child Kalurahan polygons!
        if (!foundKapanewonFeature && kalGeo) {
            const childKalNorms = (sources.value.dimWilayah ?? [])
                .filter((r) => normKey(r.kecamatan) === targetKap)
                .map((r) => normKey(r.desa));

            activeAreaMapLayer = L.geoJSON(kalGeo, {
                filter: (feature) => {
                    const name = normKey(
                        feature.properties?.namobj ||
                            feature.properties?.wilayah,
                    );
                    return childKalNorms.includes(name);
                },
                style: () => ({
                    color: "#d79547",
                    weight: 2,
                    opacity: 0.9,
                    fillColor: "#d79547",
                    fillOpacity: 0.25,
                }),
                onEachFeature: (feature, layer) => {
                    const p = feature.properties ?? {};
                    layer.bindPopup(
                        `<strong>Kalurahan ${p.namobj || p.wilayah}</strong><br>Kapanewon: ${selectedKapanewon.value}<br>Luas: ${p.luas_permukiman || "-"} ha`,
                    );
                },
            }).addTo(areaMap);

            const bounds = activeAreaMapLayer.getBounds();
            if (bounds.isValid()) {
                areaMap.fitBounds(bounds.pad(0.12), { maxZoom: 12 });
            } else {
                areaMap.setView([-7.91, 110.36], 10);
            }
        }
    } else {
        // Semua Wilayah
        if (kalGeo) {
            activeAreaMapLayer = L.geoJSON(kalGeo, {
                style: () => ({
                    color: "#d79547",
                    weight: 1,
                    opacity: 0.7,
                    fillColor: "#d79547",
                    fillOpacity: 0.12,
                }),
                onEachFeature: (feature, layer) => {
                    const p = feature.properties ?? {};
                    layer.bindPopup(
                        `<strong>Kalurahan ${p.namobj || p.wilayah}</strong><br>Luas: ${p.luas_permukiman || "-"} ha`,
                    );
                },
            }).addTo(areaMap);

            const bounds = activeAreaMapLayer.getBounds();
            if (bounds.isValid())
                areaMap.fitBounds(bounds.pad(0.08), { maxZoom: 10 });
        }
    }
}

async function renderAreaDetail() {
    await nextTick();
    renderAreaRiskChart();
    renderAreaSettlementChart();
    renderAreaMap();
}

async function enterView(view) {
    await nextTick();
    if (view === "overview") renderAnnual();
    if (view === "area-detail") renderAreaDetail();
    if (view === "rainfall") renderRainfall();
    if (view === "risk") renderRisk();
    if (view === "settlement") renderSettlement();
    if (view === "geospatial") {
        await new Promise((resolve) => requestAnimationFrame(resolve));
        const mapContainer = document.getElementById("district-map");
        if (!mapContainer) return;
        if (!map) {
            map = L.map(mapContainer, { scrollWheelZoom: false }).setView(
                [-7.91, 110.36],
                10,
            );
            L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
                maxZoom: 18,
                attribution: "&copy; OpenStreetMap contributors",
            }).addTo(map);
        }
        map.invalidateSize();
        renderMap();
    }
}

async function loadDashboard() {
    loading.value = true;
    loadError.value = "";
    try {
        let payload = null;
        let lastError = null;
        // Retry otomatis (backoff singkat) jika API gagal sementara.
        for (let attempt = 1; attempt <= MAX_LOAD_ATTEMPTS; attempt += 1) {
            loadAttempt.value = attempt;
            try {
                const response = await fetch("/api/dashboard", {
                    headers: { Accept: "application/json" },
                });
                const body = await response.json();
                if (!response.ok)
                    throw new Error(
                        body.message ?? "Data dashboard tidak dapat dimuat.",
                    );
                payload = body;
                break;
            } catch (error) {
                lastError = error;
                if (attempt < MAX_LOAD_ATTEMPTS) {
                    await new Promise((resolve) =>
                        setTimeout(resolve, 600 * attempt),
                    );
                }
            }
        }
        if (!payload) throw lastError;
        sources.value = payload.sources ?? {};
        analytics.value = payload.analytics ?? {};
        meta.value = payload.meta ?? {};
        geospatial.value = payload.geospatial;
        limitations.value = payload.limitations ?? {};
    } catch (error) {
        loadError.value = error.message || "Data dashboard tidak dapat dimuat.";
    } finally {
        loading.value = false;
        if (!loadError.value) enterView(activeView.value);
    }
}

function navigate(view) {
    activeView.value = view;
}

watch(mapLayer, renderMap);
watch(
    activeView,
    (view) => {
        document.title = `${activeModule.value?.label ?? "Ikhtisar"} | Bantul Flood Intelligence`;
        enterView(view);
    },
    { flush: "post" },
);

onMounted(loadDashboard);
onBeforeUnmount(() => {
    charts.forEach((chart) => chart.destroy());
    map?.remove();
    areaMap?.remove();
});
</script>

<template>
    <div class="app-shell">
        <aside class="sidebar">
            <a
                class="brand"
                href="#overview"
                aria-label="Bantul Flood Intelligence, ikhtisar"
                @click.prevent="navigate('overview')"
            >
                <span class="brand-mark">BF</span>
                <span class="brand-copy"
                    ><strong>Bantul</strong
                    ><small>Flood Intelligence</small></span
                >
            </a>
            <div class="office-label">
                <span class="office-dot"></span>DISKOMINFO KABUPATEN BANTUL
            </div>
            <nav class="primary-nav" aria-label="Navigasi dashboard">
                <button
                    v-for="(module, index) in modules"
                    :key="module.id"
                    class="nav-link"
                    :class="{ 'is-active': activeView === module.id }"
                    :aria-current="
                        activeView === module.id ? 'page' : undefined
                    "
                    @click="navigate(module.id)"
                >
                    <span class="nav-index">{{
                        String(index + 1).padStart(2, "0")
                    }}</span>
                    <component
                        :is="module.icon"
                        :size="16"
                        :stroke-width="1.7"
                    />
                    <span>{{ module.label }}</span>
                </button>
            </nav>
            <div class="sidebar-bottom">
                <span class="sidebar-rule"></span>
                <span class="sidebar-caption">ANALITIK TERPADU</span>
                <span class="sidebar-subcaption"
                    >Curah hujan · Risiko · Paparan</span
                >
            </div>
        </aside>

        <main class="main-shell">
            <header class="topbar">
                <div class="breadcrumb">
                    <span>Data Intelligence</span>
                    <span class="breadcrumb-slash">/</span>
                    <strong>{{ activeModule?.label }}</strong>
                    <template v-if="isRegionFiltered">
                        <span class="breadcrumb-slash">/</span>
                        <span>{{ activeRegionName }}</span>
                    </template>
                </div>
                <div class="topbar-meta">
                    <span class="period-pill">
                        <span class="period-dot"></span>
                        {{
                            selectedYear === "all"
                                ? "Rentang filter 2019–2026"
                                : "Tahun " + selectedYear
                        }}
                    </span>
                    <span class="topbar-date">Data per {{ dataAsOfDate }}</span>
                </div>
            </header>

            <div class="page-content">
                <div class="source-strip">
                    <Info :size="15" :stroke-width="1.7" />
                    <span
                        >Statistik utama: Insight Analytics Tahap 5 & Geospatial
                        Tahap 6</span
                    >
                    <span class="source-divider"></span>
                    <span
                        >Metadata dashboard Tahap 7 · Tahap 6:
                        {{ stage6Status }} · risiko QC_ONLY</span
                    >
                </div>

                <div v-if="loading" class="state-message">
                    <span class="loading-line"></span>Memuat sumber analitik...
                    <small v-if="loadAttempt > 1">
                        (percobaan {{ loadAttempt }} dari {{ MAX_LOAD_ATTEMPTS }})
                    </small>
                </div>
                <div v-if="loadError" class="load-error">
                    <Info :size="17" /><span>{{ loadError }}</span>
                    <button
                        type="button"
                        id="btn-retry-load"
                        class="btn-reset-filter"
                        @click="loadDashboard"
                    >
                        <RotateCcw :size="13" /> Coba lagi
                    </button>
                </div>

                <template v-if="!loading && !loadError">
                    <!-- =========================================================
                         GLOBAL FILTER BAR: Kapanewon, Kalurahan, Tahun, Reset
                         ========================================================= -->
                    <div
                        class="filter-bar"
                        role="search"
                        aria-label="Filter Wilayah dan Periode"
                    >
                        <div class="filter-bar-title">
                            <Filter :size="14" />
                            <span>Filter Wilayah & Periode</span>
                        </div>
                        <div class="filter-controls">
                            <!-- Kapanewon Filter -->
                            <div class="filter-field">
                                <label for="global-filter-kapanewon"
                                    >Kapanewon</label
                                >
                                <select
                                    id="global-filter-kapanewon"
                                    v-model="selectedKapanewon"
                                    aria-label="Pilih Kapanewon"
                                    @change="onKapanewonChange"
                                >
                                    <option value="all">
                                        Semua Kapanewon (17)
                                    </option>
                                    <option
                                        v-for="k in kapanewonList"
                                        :key="k"
                                        :value="k"
                                    >
                                        {{ k }}
                                    </option>
                                </select>
                            </div>

                            <!-- Kalurahan Filter -->
                            <div class="filter-field">
                                <label for="global-filter-kalurahan"
                                    >Kalurahan</label
                                >
                                <select
                                    id="global-filter-kalurahan"
                                    v-model="selectedKalurahan"
                                    aria-label="Pilih Kalurahan"
                                    @change="onKalurahanChange"
                                >
                                    <option value="all">
                                        Semua Kalurahan ({{
                                            availableKalurahanList.length
                                        }})
                                    </option>
                                    <option
                                        v-for="k in availableKalurahanList"
                                        :key="k"
                                        :value="k"
                                    >
                                        {{ k }}
                                    </option>
                                </select>
                            </div>

                            <!-- Tahun / Periode Filter -->
                            <div class="filter-field">
                                <label for="global-filter-year">Tahun</label>
                                <select
                                    id="global-filter-year"
                                    v-model="selectedYear"
                                    aria-label="Pilih Tahun atau Periode"
                                    @change="onYearChange"
                                >
                                    <option value="all">
                                        Semua Tahun (2019–2026)
                                    </option>
                                    <option
                                        v-for="y in yearList"
                                        :key="y.value"
                                        :value="y.value"
                                        :disabled="!y.available"
                                    >
                                        {{ y.label }}
                                    </option>
                                </select>
                            </div>

                            <!-- Reset Button -->
                            <div class="filter-actions">
                                <button
                                    class="btn-reset-filter"
                                    :disabled="
                                        selectedKapanewon === 'all' &&
                                        selectedKalurahan === 'all' &&
                                        selectedYear === 'all'
                                    "
                                    title="Reset filter ke seluruh wilayah Kabupaten Bantul"
                                    @click="resetFilters"
                                >
                                    <RotateCcw :size="13" /> Reset Filter
                                </button>
                            </div>
                        </div>

                        <!-- Active Filter Indicator -->
                        <div class="filter-status-indicator">
                            <span
                                class="filter-status-dot"
                                :class="{
                                    'is-active':
                                        isRegionFiltered ||
                                        selectedYear !== 'all',
                                }"
                            ></span>
                            <span class="filter-status-text">
                                <strong>Wilayah Aktif:</strong>
                                {{ activeRegionName }}
                                <template v-if="selectedYear !== 'all'">
                                    · <strong>Tahun:</strong>
                                    {{ selectedYear }}</template
                                >
                                <template v-else>
                                    ·
                                    <strong>Periode:</strong>
                                    Rentang filter 2019–2026</template
                                >
                            </span>
                            <button
                                v-if="activeView !== 'area-detail'"
                                class="btn-goto-detail"
                                title="Buka modul analisis detail wilayah ini"
                                @click="navigate('area-detail')"
                            >
                                Buka Analisis Wilayah
                                <ArrowUpRight :size="12" />
                            </button>
                        </div>
                    </div>

                    <!-- =========================================================
                         VIEW 1: OVERVIEW (IKHTISAR)
                         ========================================================= -->
                    <section
                        v-if="activeView === 'overview'"
                        class="view is-visible"
                        aria-labelledby="overview-title"
                    >
                        <!-- Active Region Banner if filtered -->
                        <div
                            v-if="isRegionFiltered"
                            class="filter-active-banner"
                        >
                            <div>
                                <strong>Filter Wilayah Aktif:</strong>
                                Menampilkan ringkasan analitik untuk
                                {{ activeRegionName }} ({{
                                    activeRegionContext
                                }}).
                            </div>
                            <button
                                class="text-link"
                                @click="navigate('area-detail')"
                            >
                                Analisis Wilayah Lengkap
                                <ArrowUpRight :size="13" />
                            </button>
                        </div>

                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">
                                    BANTUL · PEMANTAUAN TERPADU
                                </p>
                                <h1 id="overview-title">Ikhtisar wilayah</h1>
                                <p class="heading-copy">
                                    Ringkasan kondisi curah hujan, risiko
                                    banjir, dan permukiman rentan dari data
                                    analitik yang tersedia.
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label">PERIODE SUMBER</span>
                                <strong>2016—2025</strong>
                                <small
                                    >Settlement 2016—2024 · hujan
                                    2021—2025</small
                                >
                            </div>
                        </div>

                        <div class="kpi-grid">
                            <article class="kpi kpi-featured">
                                <span class="kpi-label">Wilayah Terpilih</span>
                                <strong
                                    class="kpi-value"
                                    style="font-size: 20px; line-height: 1.2"
                                    >{{ activeRegionName }}</strong
                                >
                                <span class="kpi-foot">{{
                                    activeRegionContext
                                }}</span>
                            </article>
                            <article class="kpi">
                                <span class="kpi-label">Flood Risk</span>
                                <strong class="kpi-value">{{
                                    overviewRiskValue
                                }}</strong>
                                <span class="kpi-foot">
                                    {{
                                        activeRiskData.available
                                            ? `${activeRiskData.recordCount} record · skor ${activeRiskData.meanScore !== null ? formatNumber(activeRiskData.meanScore, 2) : "-"}`
                                            : "Data tidak tersedia"
                                    }}
                                </span>
                            </article>
                            <article class="kpi">
                                <span class="kpi-label">Permukiman Rawan</span>
                                <strong
                                    class="kpi-value"
                                    style="font-size: 23px"
                                    >{{ overviewSettlementValue }} ha</strong
                                >
                                <span class="kpi-foot">{{
                                    selectedYear === "all"
                                        ? "Nilai 2023 · " +
                                          activeSettlementData.geoStatus
                                        : "Tahun " + selectedYear
                                }}</span>
                            </article>
                            <article class="kpi">
                                <span class="kpi-label">Curah Hujan</span>
                                <strong
                                    class="kpi-value"
                                    style="font-size: 19px"
                                >
                                    {{
                                        activeRainfallData.available
                                            ? activeRainfallData.valueText
                                            : activeRainfallData.valueText
                                    }}
                                </strong>
                                <span class="kpi-foot">{{
                                    activeRainfallData.available
                                        ? activeRainfallData.isEstimate
                                            ? "Estimasi spasial · IDW"
                                            : "Rata-rata 9 stasiun"
                                        : activeRainfallData.badge
                                }}</span>
                            </article>
                            <article class="kpi kpi-period">
                                <span class="kpi-label">Status Geospasial</span>
                                <strong
                                    class="kpi-value"
                                    style="font-size: 20px"
                                    >{{
                                        activeSettlementData.isTruncated
                                            ? "TRUNCATED"
                                            : "VALID"
                                    }}</strong
                                >
                                <span class="kpi-foot">{{
                                    activeSettlementData.isTruncated
                                        ? "Terpotong pd berkas sumber"
                                        : "EPSG:4326 tervalidasi"
                                }}</span>
                            </article>
                        </div>

                        <div class="overview-grid">
                            <article class="panel panel-chart overview-rain">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">
                                            CURAH HUJAN TINGKAT KABUPATEN
                                        </p>
                                        <h2>Rata-rata tahunan</h2>
                                    </div>
                                    <button
                                        class="text-link"
                                        @click="navigate('rainfall')"
                                    >
                                        Detail hujan <ArrowUpRight :size="14" />
                                    </button>
                                </div>
                                <div class="chart-wrap chart-overview">
                                    <canvas
                                        id="overview-rain-chart"
                                        aria-label="Grafik rata-rata curah hujan tahunan"
                                    ></canvas>
                                    <p
                                        v-if="
                                            selectedYear !== 'all' &&
                                            !visibleAnnualRows.length
                                        "
                                        role="status"
                                    >
                                        Data curah hujan tahun
                                        {{ selectedYear }} belum tersedia pada
                                        sumber lokal.
                                    </p>
                                </div>
                                <div class="chart-foot">
                                    <span>Rata-rata (mm)</span
                                    ><span
                                        >Sumber: Tahap 5 · hujan tahunan (9
                                        stasiun pemantau)</span
                                    >
                                </div>
                            </article>

                            <article class="panel summary-panel">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">
                                            INSIGHT DINAMIS WILAYAH
                                        </p>
                                        <h2>Temuan analitik</h2>
                                    </div>
                                    <button
                                        class="text-link"
                                        @click="navigate('area-detail')"
                                    >
                                        Analisis Wilayah
                                        <ArrowUpRight :size="13" />
                                    </button>
                                </div>
                                <div class="overview-insights">
                                    <article
                                        v-for="insight in activeDynamicInsights.slice(
                                            0,
                                            3,
                                        )"
                                        :key="insight.title"
                                        class="insight-item insight-compact"
                                    >
                                        <span class="insight-domain">{{
                                            insight.domain
                                        }}</span>
                                        <h3>{{ insight.title }}</h3>
                                        <p>{{ insight.text }}</p>
                                    </article>
                                </div>
                                <button
                                    class="text-link insight-link"
                                    @click="navigate('quality')"
                                >
                                    Buka seluruh kualitas data
                                    <ArrowUpRight :size="14" />
                                </button>
                            </article>
                        </div>

                        <div class="overview-bottom">
                            <article class="panel stat-panel">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">LAYER GEOSPASIAL</p>
                                        <h2>Status sumber</h2>
                                    </div>
                                    <button
                                        class="text-link"
                                        @click="navigate('geospatial')"
                                    >
                                        Buka peta <ArrowUpRight :size="14" />
                                    </button>
                                </div>
                                <div class="layer-status-list">
                                    <div class="layer-status-row">
                                        <span>Stasiun hujan</span
                                        ><strong>9/9</strong
                                        ><span class="status-text status-pass"
                                            >Valid</span
                                        >
                                    </div>
                                    <div class="layer-status-row">
                                        <span>Settlement Kalurahan</span
                                        ><strong>70/75</strong
                                        ><span
                                            class="status-text status-partial"
                                            >PARTIAL</span
                                        >
                                    </div>
                                    <div class="layer-status-row">
                                        <span>Settlement Kapanewon</span
                                        ><strong>7/17</strong
                                        ><span
                                            class="status-text status-partial"
                                            >PARTIAL</span
                                        >
                                    </div>
                                    <div class="layer-status-row">
                                        <span>Risiko banjir</span
                                        ><strong>249</strong
                                        ><span class="status-text status-review"
                                            >CRS belum terkonfirmasi</span
                                        >
                                    </div>
                                </div>
                            </article>

                            <div class="notice-band">
                                <span class="notice-mark">!</span>
                                <div>
                                    <strong
                                        >Dashboard analitik, bukan
                                        prediksi</strong
                                    >
                                    <p>
                                        Hubungan curah hujan dengan wilayah
                                        administratif belum tervalidasi.
                                        Priority Map tidak diaktifkan.
                                    </p>
                                </div>
                                <button
                                    class="notice-link"
                                    @click="navigate('quality')"
                                >
                                    Lihat batasan <ArrowUpRight :size="13" />
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- =========================================================
                         VIEW 2: AREA DETAIL (ANALISIS WILAYAH) — FITUR UTAMA BARU
                         ========================================================= -->
                    <section
                        v-else-if="activeView === 'area-detail'"
                        class="view is-visible"
                        aria-labelledby="area-detail-title"
                    >
                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">
                                    EKSPLORASI ANALISIS WILAYAH
                                </p>
                                <h1 id="area-detail-title">
                                    {{ activeRegionName }}
                                </h1>
                                <p class="heading-copy">
                                    Eksplorasi kondisi wilayah terpadu
                                    berdasarkan data aktual hasil pipeline Stage
                                    1–6 (Risiko Banjir, Paparan Permukiman,
                                    Hubungan Hujan, dan Geospasial).
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label">KONTEKS WILAYAH</span>
                                <strong>{{ activeRegionContext }}</strong>
                                <small
                                    >{{ activeAnalysisGrain }} ·
                                    {{
                                        selectedYear === "all"
                                            ? "Rentang filter 2019–2026"
                                            : "Tahun " + selectedYear
                                    }}</small
                                >
                            </div>
                        </div>

                        <!-- Active Filter Badges -->
                        <div class="active-filter-tags">
                            <span class="filter-tag">
                                <strong>Kapanewon:</strong>
                                {{
                                    selectedKapanewon === "all"
                                        ? "Semua Kapanewon (17)"
                                        : selectedKapanewon
                                }}
                            </span>
                            <span class="filter-tag">
                                <strong>Kalurahan:</strong>
                                {{
                                    selectedKalurahan === "all"
                                        ? "Semua Kalurahan (" +
                                          availableKalurahanList.length +
                                          ")"
                                        : selectedKalurahan
                                }}
                            </span>
                            <span class="filter-tag">
                                <strong>Tahun / Periode:</strong>
                                {{
                                    selectedYear === "all"
                                        ? "Semua Tahun (2019–2026)"
                                        : selectedYear
                                }}
                            </span>
                            <button
                                v-if="
                                    selectedKapanewon !== 'all' ||
                                    selectedKalurahan !== 'all' ||
                                    selectedYear !== 'all'
                                "
                                class="filter-clear-link"
                                @click="resetFilters"
                            >
                                <RotateCcw :size="12" /> Reset ke Semua Wilayah
                            </button>
                        </div>

                        <!-- 3 PRIMARY KPI CARDS: Flood Risk | Settlement Exposure | Rainfall -->
                        <div class="area-kpi-grid">
                            <!-- Card 1: Flood Risk -->
                            <article class="kpi area-kpi">
                                <div class="kpi-head">
                                    <span class="kpi-label">FLOOD RISK</span>
                                    <span
                                        class="status-badge"
                                        :class="
                                            activeRiskData.available
                                                ? 'status-pass'
                                                : 'status-review'
                                        "
                                    >
                                        {{
                                            activeRiskData.available
                                                ? activeRiskData.recordCount +
                                                  " RECORD"
                                                : "TIDAK TERSEDIA"
                                        }}
                                    </span>
                                </div>
                                <strong class="kpi-value">
                                    {{
                                        activeRiskData.available
                                            ? activeRiskData.meanScore !== null
                                                ? formatNumber(
                                                      activeRiskData.meanScore,
                                                      2,
                                                  )
                                                : activeRiskData.recordCount
                                            : "Tidak tersedia"
                                    }}
                                </strong>
                                <span class="kpi-foot">
                                    <template v-if="activeRiskData.available">
                                        Rata-rata skor TRISK deskriptif ·
                                        Sebaran:
                                        {{ activeRiskData.triskValuesText }}
                                    </template>
                                    <template v-else>
                                        Tidak ditemukan catatan risiko untuk
                                        wilayah ini
                                    </template>
                                </span>
                                <small
                                    v-if="activeRiskData.kalSummaryNote"
                                    class="kpi-foot kpi-note"
                                    id="risk-summary-note"
                                    role="note"
                                >
                                    {{ activeRiskData.kalSummaryNote }}
                                </small>
                            </article>

                            <!-- Card 2: Settlement Exposure -->
                            <article class="kpi area-kpi">
                                <div class="kpi-head">
                                    <span class="kpi-label"
                                        >SETTLEMENT EXPOSURE</span
                                    >
                                    <span
                                        class="status-badge"
                                        :class="
                                            activeSettlementData.activeYearValue !==
                                            null
                                                ? 'status-pass'
                                                : 'status-review'
                                        "
                                    >
                                        {{
                                            activeSettlementData.activeYearValue !==
                                            null
                                                ? "TERSEDIA"
                                                : "TIDAK TERSEDIA"
                                        }}
                                    </span>
                                </div>
                                <strong class="kpi-value">
                                    {{
                                        activeSettlementData.activeYearValue !==
                                        null
                                            ? formatNumber(
                                                  activeSettlementData.activeYearValue,
                                                  2,
                                              ) + " ha"
                                            : "Tidak tersedia"
                                    }}
                                </strong>
                                <span class="kpi-foot">
                                    <template
                                        v-if="
                                            activeSettlementData.activeYearValue !==
                                            null
                                        "
                                    >
                                        Luas kawasan permukiman rawan
                                        {{
                                            selectedYear === "all"
                                                ? "(data 2023)"
                                                : "(tahun " + selectedYear + ")"
                                        }}
                                        ·
                                        {{
                                            activeSettlementData.geoStatus ===
                                            "VALID"
                                                ? "Geometri valid"
                                                : "Geometri terpotong"
                                        }}
                                    </template>
                                    <template v-else>
                                        {{
                                            selectedYear !== "all" &&
                                            Number(selectedYear) < 2020
                                                ? "Data 2016–2019 kosong pada sumber"
                                                : "Data tidak tersedia pada catatan sumber"
                                        }}
                                    </template>
                                </span>
                            </article>

                            <!-- Card 3: Rainfall -->
                            <article
                                class="kpi area-kpi"
                                :class="{
                                    'area-kpi-muted':
                                        !activeRainfallData.available,
                                }"
                            >
                                <div class="kpi-head">
                                    <span class="kpi-label">RAINFALL</span>
                                    <span
                                        class="status-badge"
                                        :class="
                                            activeRainfallData.available &&
                                            !activeRainfallData.isEstimate
                                                ? 'status-pass'
                                                : 'status-review'
                                        "
                                    >
                                        {{ activeRainfallData.badge }}
                                    </span>
                                </div>
                                <strong
                                    class="kpi-value"
                                    :class="{
                                        'kpi-value-sm':
                                            !activeRainfallData.available,
                                    }"
                                >
                                    {{ activeRainfallData.valueText }}
                                </strong>
                                <span class="kpi-foot">
                                    {{ activeRainfallData.subText }}
                                </span>
                            </article>
                        </div>

                        <!-- 1. RISK ANALYSIS: Distribution Chart + Records Table -->
                        <div class="section-block">
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">01 / ANALISIS RISIKO</p>
                                    <h2>
                                        Risk Analysis — {{ activeRegionName }}
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >Grain: Catatan Risiko Stage 3 ·
                                    {{ activeRiskData.recordCount }} record
                                    terdaftar</span
                                >
                            </div>
                            <div class="section-grid area-risk-grid">
                                <article class="panel panel-chart">
                                    <div class="panel-heading">
                                        <div>
                                            <p class="eyebrow">
                                                DISTRIBUSI KELAS
                                            </p>
                                            <h3>
                                                Sebaran Record menurut Kode
                                                TRISK
                                            </h3>
                                        </div>
                                    </div>
                                    <div class="chart-wrap chart-large">
                                        <canvas
                                            id="area-risk-dist-chart"
                                            aria-label="Grafik distribusi kelas TRISK wilayah"
                                        ></canvas>
                                    </div>
                                    <div class="chart-foot">
                                        <span>Kelas TRISK (2, 3, 4, 5, 6)</span>
                                        <span
                                            >Sumber:
                                            integrated_risk_settlement_bridge.csv</span
                                        >
                                    </div>
                                </article>

                                <article class="panel table-panel">
                                    <div class="panel-heading">
                                        <div>
                                            <p class="eyebrow">
                                                CATATAN RISIKO TERHUBUNG
                                            </p>
                                            <h3>
                                                Daftar Record Risiko ({{
                                                    activeRiskData.records
                                                        .length
                                                }}
                                                Catatan)
                                            </h3>
                                        </div>
                                    </div>
                                    <label class="search-control">
                                        Cari Record
                                        <input
                                            v-model="searchRiskText"
                                            type="search"
                                            placeholder="ID, Wilayah, atau TRISK"
                                            autocomplete="off"
                                        />
                                    </label>
                                    <div class="table-scroll compact-table">
                                        <table
                                            v-if="
                                                filteredRiskRecordsTable.length
                                            "
                                        >
                                            <thead>
                                                <tr>
                                                    <th>ID Record</th>
                                                    <th>Kapanewon</th>
                                                    <th>Kalurahan</th>
                                                    <th>Kelas TRISK</th>
                                                    <th>Skor TRISK</th>
                                                    <th>Status Match</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    v-for="rec in filteredRiskRecordsTable"
                                                    :key="rec.risk_record_id"
                                                >
                                                    <td>
                                                        {{ rec.risk_record_id }}
                                                    </td>
                                                    <td>{{ rec.kecamatan }}</td>
                                                    <td>{{ rec.desa }}</td>
                                                    <td>
                                                        <span
                                                            class="status-badge status-partial"
                                                            >TRISK
                                                            {{
                                                                rec.trisk
                                                            }}</span
                                                        >
                                                    </td>
                                                    <td>
                                                        {{ rec.skor_trisk }}
                                                    </td>
                                                    <td>
                                                        <span
                                                            class="status-text status-pass"
                                                            >{{
                                                                rec.status_match_kalurahan ||
                                                                "MATCHED"
                                                            }}</span
                                                        >
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <div v-else class="empty-state-table">
                                            <Info :size="16" />
                                            <span
                                                >Tidak ditemukan catatan risiko
                                                untuk filter wilayah yang
                                                aktif.</span
                                            >
                                        </div>
                                    </div>
                                    <p class="table-source">
                                        Skor risiko bersifat deskriptif untuk
                                        eksplorasi dan bukan penetapan prioritas
                                        penanganan atau probabilitas kejadian
                                        banjir.
                                    </p>
                                </article>
                            </div>
                        </div>

                        <!-- 2. SETTLEMENT EXPOSURE: Multi-Year Trend + Yearly Table -->
                        <div class="section-block">
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">
                                        02 / PAPARAN PERMUKIMAN
                                    </p>
                                    <h2>
                                        Settlement Exposure — Tren Periode
                                        2016–2024
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >Grain: {{ activeAnalysisGrain }} · Satuan:
                                    Hektar (ha)</span
                                >
                            </div>
                            <div class="section-grid area-settlement-grid">
                                <article class="panel panel-chart">
                                    <div class="panel-heading">
                                        <div>
                                            <p class="eyebrow">TREN TEMPORAL</p>
                                            <h3>
                                                Luas Permukiman Rawan Banjir
                                                (2016–2024)
                                            </h3>
                                        </div>
                                    </div>
                                    <div class="chart-wrap chart-large">
                                        <canvas
                                            id="area-settlement-trend-chart"
                                            aria-label="Grafik tren luas permukiman rawan"
                                        ></canvas>
                                    </div>
                                    <div class="chart-foot">
                                        <span>Tahun pengamatan (ha)</span>
                                        <span
                                            >2016–2019: Data tidak tersedia pada
                                            sumber · 2024: Pemeriksaan
                                            kelengkapan</span
                                        >
                                    </div>
                                </article>

                                <article class="panel table-panel">
                                    <div class="panel-heading">
                                        <div>
                                            <p class="eyebrow">TABEL TAHUNAN</p>
                                            <h3>Rincian Nilai per Tahun</h3>
                                        </div>
                                    </div>
                                    <div class="table-scroll compact-table">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Tahun</th>
                                                    <th>Luas Permukiman</th>
                                                    <th>Status Ketersediaan</th>
                                                    <th>Catatan Validitas</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr
                                                    v-for="row in activeSettlementData.yearlyData"
                                                    :key="row.year"
                                                >
                                                    <td>
                                                        <strong>{{
                                                            row.year
                                                        }}</strong>
                                                    </td>
                                                    <td>
                                                        {{
                                                            row.value !== null
                                                                ? formatNumber(
                                                                      row.value,
                                                                      2,
                                                                  ) + " ha"
                                                                : "Data tidak tersedia"
                                                        }}
                                                    </td>
                                                    <td>
                                                        <span
                                                            class="status-badge"
                                                            :class="
                                                                row.value !==
                                                                null
                                                                    ? 'status-pass'
                                                                    : 'status-review'
                                                            "
                                                        >
                                                            {{ row.status }}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <small
                                                            class="text-muted"
                                                            >{{
                                                                row.note
                                                            }}</small
                                                        >
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="table-source">
                                        Nilai yang tidak tersedia ditampilkan
                                        apa adanya dan tidak diubah menjadi nol.
                                    </p>
                                </article>
                            </div>
                        </div>

                        <!-- 3. GEOSPATIAL INFORMATION: Interactive Leaflet Map & Spatial Details -->
                        <div class="section-block">
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">
                                        03 / INFORMASI GEOSPASIAL
                                    </p>
                                    <h2>
                                        Geospatial Information —
                                        {{ activeRegionName }}
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >CRS: EPSG:4326 · Leaflet Engine</span
                                >
                            </div>
                            <article class="panel map-panel">
                                <div class="panel-heading map-heading">
                                    <div>
                                        <p class="eyebrow">
                                            VISUALISASI SPASIAL
                                        </p>
                                        <h3>{{ areaMapTitle }}</h3>
                                        <p class="map-subtitle">
                                            {{ areaMapSubtitle }}
                                        </p>
                                    </div>
                                    <div class="map-badges">
                                        <span
                                            class="status-badge"
                                            :class="
                                                activeSettlementData.isTruncated
                                                    ? 'status-review'
                                                    : 'status-pass'
                                            "
                                        >
                                            {{
                                                activeSettlementData.isTruncated
                                                    ? "GEOMETRI TERPOTONG (TRUNCATED)"
                                                    : "GEOMETRI TERSEDIA (EPSG:4326)"
                                            }}
                                        </span>
                                    </div>
                                </div>
                                <div class="map-shell">
                                    <div
                                        id="area-detail-map"
                                        role="img"
                                        aria-label="Peta geospasial detail wilayah terpilih"
                                    ></div>
                                    <div class="map-legend">
                                        <span
                                            class="legend-dot"
                                            style="--layer-color: #28745b"
                                        ></span>
                                        <span>Stasiun Hujan (9/9)</span>
                                        <span
                                            class="legend-area"
                                            style="--layer-color: #d79547"
                                        ></span>
                                        <span>Poligon Permukiman Rawan</span>
                                    </div>
                                </div>
                                <div class="map-footer">
                                    <span
                                        >Coverage Spasial:
                                        {{ spatialCoverageText }}</span
                                    >
                                    <span class="source-tag"
                                        >TIDAK ADA REKONSTRUKSI GEOMETRI</span
                                    >
                                </div>
                            </article>
                        </div>

                        <!-- 4. DATA QUALITY: Coverage, Missing, Geometry Status -->
                        <div class="section-block">
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">
                                        04 / KELENGKAPAN & KUALITAS DATA
                                    </p>
                                    <h2>
                                        Data Quality — Status Integritas Wilayah
                                    </h2>
                                </div>
                                <span class="source-tag"
                                    >TAHAP 6 · {{ stage6Status }}</span
                                >
                            </div>
                            <div class="quality-status-grid">
                                <article class="quality-card">
                                    <span class="quality-label"
                                        >CAKUPAN TABULAR</span
                                    >
                                    <strong class="quality-val">100%</strong>
                                    <p>
                                        Data tabular: 75/75 Kalurahan | 17/17
                                        Kapanewon tersedia lengkap.
                                    </p>
                                    <span class="status-badge status-pass"
                                        >TABULAR LENGKAP</span
                                    >
                                </article>
                                <article class="quality-card">
                                    <span class="quality-label"
                                        >CAKUPAN GEOMETRI KALURAHAN</span
                                    >
                                    <strong class="quality-val">70 / 75</strong>
                                    <p>
                                        Geometry tersedia: 70/75 Kalurahan. 5
                                        terpotong pada sumber XLS (32.767 byte).
                                    </p>
                                    <span class="status-badge status-partial"
                                        >PARTIAL 70/75</span
                                    >
                                </article>
                                <article class="quality-card">
                                    <span class="quality-label"
                                        >CAKUPAN GEOMETRI KAPANEWON</span
                                    >
                                    <strong class="quality-val">7 / 17</strong>
                                    <p>
                                        Geometry tersedia: 7/17 Kapanewon. 10
                                        terpotong pada sumber XLS (32.767 byte).
                                    </p>
                                    <span class="status-badge status-partial"
                                        >PARTIAL 7/17</span
                                    >
                                </article>
                                <article class="quality-card">
                                    <span class="quality-label"
                                        >STATUS LAYER RISIKO</span
                                    >
                                    <strong class="quality-val"
                                        >249 Record</strong
                                    >
                                    <p>
                                        Geometri risiko tersedia untuk QC,
                                        tetapi CRS belum terkonfirmasi sehingga
                                        tidak dipetakan.
                                    </p>
                                    <span class="status-badge status-review"
                                        >QC_ONLY (TIDAK DIPETAKAN)</span
                                    >
                                </article>
                            </div>
                        </div>

                        <!-- 5. INSIGHT WILAYAH: Dynamic Automated Insights -->
                        <div class="section-block">
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">
                                        05 / INSIGHT WILAYAH OTOMATIS
                                    </p>
                                    <h2>
                                        Insight Wilayah — Berbasis Data Aktual
                                        Terfilter
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >Dihasilkan otomatis berdasarkan nilai
                                    aktual analisis, bukan teks statis</span
                                >
                            </div>
                            <div class="quality-grid">
                                <article
                                    v-for="ins in activeDynamicInsights"
                                    :key="ins.title"
                                    class="insight-item"
                                >
                                    <div class="insight-header">
                                        <span class="insight-domain">{{
                                            ins.domain
                                        }}</span>
                                        <span
                                            class="status-badge status-neutral"
                                            >{{ ins.badge }}</span
                                        >
                                    </div>
                                    <h3>{{ ins.title }}</h3>
                                    <p>{{ ins.text }}</p>
                                    <div class="insight-detail">
                                        <span>KONTEKS & IMPLIKASI</span>
                                        <p>{{ ins.implication }}</p>
                                    </div>
                                </article>
                            </div>
                        </div>

                        <!-- 6. TABEL PERBANDINGAN KAPANEWON: Full kapanewon cross-compare -->
                        <div class="section-block">
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">
                                        06 / TABEL PERBANDINGAN WILAYAH
                                    </p>
                                    <h2>
                                        Perbandingan Kapanewon — 17 Wilayah
                                        Kabupaten Bantul
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >Klik baris untuk memilih Kapanewon ·
                                    Terurut: Skor Risiko Deskriptif</span
                                >
                            </div>
                            <article
                                class="panel table-panel"
                                style="margin-top: 0"
                            >
                                <div class="table-scroll">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Kapanewon</th>
                                                <th>Record Risiko</th>
                                                <th>Skor TRISK (Mean)</th>
                                                <th>Permukiman 2023 (ha)</th>
                                                <th>Status Geometri</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="row in kapanewonComparisonTable"
                                                :key="row.kapanewon"
                                                :style="
                                                    row.isActive
                                                        ? 'background: #eef5f0; font-weight: 600;'
                                                        : ''
                                                "
                                            >
                                                <td>
                                                    <span
                                                        v-if="row.isActive"
                                                        class="status-badge status-pass"
                                                        style="
                                                            margin-right: 6px;
                                                            font-size: 7px;
                                                        "
                                                        >AKTIF</span
                                                    >
                                                    {{ row.kapanewon }}
                                                </td>
                                                <td>
                                                    {{
                                                        row.recordCount > 0
                                                            ? row.recordCount +
                                                              " record"
                                                            : "—"
                                                    }}
                                                </td>
                                                <td>
                                                    <span
                                                        v-if="
                                                            row.riskScore !==
                                                            null
                                                        "
                                                        >{{
                                                            formatNumber(
                                                                row.riskScore,
                                                                2,
                                                            )
                                                        }}</span
                                                    >
                                                    <span
                                                        v-else
                                                        class="text-muted"
                                                        >Tidak tersedia</span
                                                    >
                                                </td>
                                                <td>
                                                    <span
                                                        v-if="
                                                            row.settlement2023 !==
                                                                null &&
                                                            row.settlement2023 >
                                                                0
                                                        "
                                                        >{{
                                                            formatNumber(
                                                                row.settlement2023,
                                                                2,
                                                            )
                                                        }}
                                                        ha</span
                                                    >
                                                    <span
                                                        v-else
                                                        class="text-muted"
                                                        >—</span
                                                    >
                                                </td>
                                                <td>
                                                    <span
                                                        class="status-text"
                                                        :class="
                                                            row.geoStatus ===
                                                            'VALID'
                                                                ? 'status-pass'
                                                                : 'status-review'
                                                        "
                                                    >
                                                        {{
                                                            row.geoStatus ===
                                                            "VALID"
                                                                ? "VALID"
                                                                : "PARTIAL"
                                                        }}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button
                                                        class="text-link"
                                                        style="
                                                            font-size: 9px;
                                                            margin-top: 0;
                                                        "
                                                        @click="
                                                            selectedKapanewon =
                                                                row.kapanewon;
                                                            selectedKalurahan =
                                                                'all';
                                                            onKapanewonChange();
                                                        "
                                                    >
                                                        Pilih
                                                        <ArrowUpRight
                                                            :size="10"
                                                        />
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="table-source">
                                    Skor risiko bersifat deskriptif.
                                    Perbandingan antarkapanewon untuk eksplorasi
                                    data, bukan penetapan prioritas penanganan.
                                </p>
                            </article>
                        </div>

                        <!-- 7. KALURAHAN LIST (hanya saat Kapanewon dipilih) -->
                        <div
                            v-if="selectedKapanewon !== 'all'"
                            class="section-block"
                        >
                            <div class="section-block-header">
                                <div>
                                    <p class="eyebrow">07 / DAFTAR KALURAHAN</p>
                                    <h2>
                                        Kalurahan di {{ selectedKapanewon }} ({{
                                            areaDetailKalurahanRows.length
                                        }}
                                        Kalurahan)
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >Sumber: Geospatial Tahap 6 · Grain
                                    Kalurahan</span
                                >
                            </div>
                            <article
                                class="panel table-panel"
                                style="margin-top: 0"
                            >
                                <div class="table-scroll compact-table">
                                    <table
                                        v-if="areaDetailKalurahanRows.length"
                                    >
                                        <thead>
                                            <tr>
                                                <th>Kalurahan</th>
                                                <th>
                                                    Luas Permukiman 2023 (ha)
                                                </th>
                                                <th>Status Geometri</th>
                                                <th>Aksi Filter</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="row in areaDetailKalurahanRows"
                                                :key="row.FID || row.wilayah"
                                                :style="
                                                    selectedKalurahan !==
                                                        'all' &&
                                                    normKey(row.wilayah) ===
                                                        normKey(
                                                            selectedKalurahan,
                                                        )
                                                        ? 'background: #eef5f0;'
                                                        : ''
                                                "
                                            >
                                                <td>{{ row.wilayah }}</td>
                                                <td>
                                                    {{
                                                        formatMetric(
                                                            row,
                                                            "luas_permukiman",
                                                        ) !== "Tidak tersedia"
                                                            ? formatMetric(
                                                                  row,
                                                                  "luas_permukiman",
                                                              ) + " ha"
                                                            : "—"
                                                    }}
                                                </td>
                                                <td>
                                                    <span
                                                        class="status-text"
                                                        :class="
                                                            String(
                                                                row.geometry_status,
                                                            ).toUpperCase() ===
                                                            'VALID'
                                                                ? 'status-pass'
                                                                : 'status-review'
                                                        "
                                                    >
                                                        {{
                                                            String(
                                                                row.geometry_status,
                                                            ).toUpperCase() ===
                                                            "VALID"
                                                                ? "VALID"
                                                                : "TERPOTONG"
                                                        }}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button
                                                        class="text-link"
                                                        style="
                                                            font-size: 9px;
                                                            margin-top: 0;
                                                        "
                                                        @click="
                                                            selectedKalurahan =
                                                                row.wilayah;
                                                            onKalurahanChange();
                                                        "
                                                    >
                                                        Pilih
                                                        <ArrowUpRight
                                                            :size="10"
                                                        />
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                    <div v-else class="empty-state-table">
                                        <Info :size="16" />
                                        <span
                                            >Tidak ditemukan data Kalurahan
                                            untuk Kapanewon
                                            {{ selectedKapanewon }}.</span
                                        >
                                    </div>
                                </div>
                                <p class="table-source">
                                    Data tabular: 75/75 Kalurahan tersedia.
                                    Geometri: 70/75 valid. Sumber: Geospatial
                                    Tahap 6.
                                </p>
                            </article>
                        </div>
                    </section>

                    <!-- =========================================================
                         VIEW 3: RAINFALL (CURAH HUJAN)
                         ========================================================= -->
                    <section
                        v-else-if="activeView === 'rainfall'"
                        class="view is-visible"
                        aria-labelledby="rainfall-title"
                    >
                        <div
                            v-if="isRegionFiltered"
                            class="filter-active-banner"
                        >
                            <div>
                                <strong>Transparansi Wilayah:</strong> Data
                                curah hujan untuk {{ activeRegionName }} tidak
                                ditampilkan karena hubungan stasiun–wilayah
                                belum tervalidasi. Grafik di bawah menampilkan
                                observasi 9 stasiun pemantau tingkat Kabupaten
                                Bantul.
                            </div>
                        </div>

                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">01 / HIDROMETEOROLOGI</p>
                                <h1 id="rainfall-title">
                                    Rainfall Intelligence
                                </h1>
                                <p class="heading-copy">
                                    Pola hujan tahunan, bulanan, dan variasi
                                    antarstasiun pada periode data yang
                                    tersedia.
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label">PERIODE SUMBER</span>
                                <strong>2021—2025</strong>
                                <small
                                    >Ringkasan Insight Analytics Tahap 5</small
                                >
                            </div>
                        </div>

                        <div class="section-grid rainfall-grid">
                            <article class="panel panel-chart wide-panel">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">TREN TAHUNAN</p>
                                        <h2>Curah hujan rata-rata per tahun</h2>
                                    </div>
                                    <label class="select-control">
                                        Tampilkan
                                        <select
                                            v-model="selectedYear"
                                            aria-label="Filter tahun curah hujan"
                                            @change="onYearChange"
                                        >
                                            <option value="all">
                                                Semua tahun
                                            </option>
                                            <option
                                                v-for="row in annualRows"
                                                :key="row.tahun"
                                                :value="row.tahun"
                                            >
                                                {{ row.tahun }}
                                            </option>
                                        </select>
                                    </label>
                                </div>
                                <div class="chart-wrap chart-large">
                                    <canvas
                                        id="annual-chart"
                                        aria-label="Grafik tren curah hujan tahunan"
                                    ></canvas>
                                    <p
                                        v-if="
                                            selectedYear !== 'all' &&
                                            !visibleAnnualRows.length
                                        "
                                        role="status"
                                    >
                                        Data curah hujan tahun
                                        {{ selectedYear }} belum tersedia pada
                                        sumber lokal.
                                    </p>
                                </div>
                                <div class="chart-foot">
                                    <span>Mean dan median (mm)</span
                                    ><span
                                        >Sumber: Insight Analytics Tahap 5 ·
                                        dashboard_rainfall_annual.csv</span
                                    >
                                </div>
                            </article>

                            <article class="panel panel-chart">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">POLA BULANAN</p>
                                        <h2>Rata-rata per bulan</h2>
                                    </div>
                                </div>
                                <div class="chart-wrap chart-large">
                                    <canvas
                                        id="monthly-chart"
                                        aria-label="Grafik pola curah hujan bulanan"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span>Mean (mm)</span
                                    ><span
                                        >Sumber: Tahap 5 ·
                                        dashboard_rainfall_monthly.csv</span
                                    >
                                </div>
                            </article>

                            <article class="panel panel-chart wide-panel">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">
                                            PERBANDINGAN STASIUN
                                        </p>
                                        <h2>Rata-rata antarstasiun</h2>
                                    </div>
                                    <span class="chart-note"
                                        >9 stasiun · ringkasan Tahap 5</span
                                    >
                                </div>
                                <div class="chart-wrap chart-stations">
                                    <canvas
                                        id="station-chart"
                                        aria-label="Grafik perbandingan curah hujan antarstasiun"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span>Mean (mm)</span
                                    ><span
                                        >Sumber: Tahap 5 ·
                                        dashboard_rainfall_station.csv</span
                                    >
                                </div>
                            </article>

                            <article class="panel panel-chart">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">KELENGKAPAN</p>
                                        <h2>Jumlah catatan bulanan</h2>
                                    </div>
                                </div>
                                <div class="chart-wrap chart-large">
                                    <canvas
                                        id="rain-completeness-chart"
                                        aria-label="Jumlah catatan curah hujan bulanan"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span>Jumlah record pada tiap bulan</span
                                    ><span
                                        >Sumber: Tahap 5 ·
                                        dashboard_rainfall_monthly.csv</span
                                    >
                                </div>
                            </article>
                        </div>
                    </section>

                    <!-- =========================================================
                         VIEW 4: RISK (RISIKO BANJIR)
                         ========================================================= -->
                    <section
                        v-else-if="activeView === 'risk'"
                        class="view is-visible"
                        aria-labelledby="risk-title"
                    >
                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">02 / ANALISIS ATRIBUT</p>
                                <h1 id="risk-title">Flood Risk Intelligence</h1>
                                <p class="heading-copy">
                                    Distribusi kode kelas dan ringkasan
                                    deskriptif risiko per Kapanewon dari data
                                    sumber.
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label">CAKUPAN SUMBER</span>
                                <strong>17 Kapanewon</strong>
                                <small
                                    >Analisis atribut tersedia · tanpa
                                    prediksi</small
                                >
                            </div>
                        </div>

                        <div class="notice-band risk-caveat">
                            <span class="notice-mark"><Info :size="14" /></span>
                            <div>
                                <strong
                                    >Nilai risiko bersifat deskriptif</strong
                                >
                                <p>
                                    Ringkasan skor per Kapanewon bukan bobot
                                    resmi dan tidak menetapkan kelas risiko
                                    representatif.
                                </p>
                            </div>
                            <span class="source-tag">SUMBER TAHAP 5</span>
                        </div>

                        <div class="risk-kpis">
                            <article class="kpi">
                                <span class="kpi-label"
                                    >Kapanewon dianalisis</span
                                >
                                <strong class="kpi-value">17</strong>
                                <span class="kpi-foot"
                                    >pada tabel risiko Tahap 5</span
                                >
                            </article>
                            <article class="kpi">
                                <span class="kpi-label"
                                    >Kode kelas tersedia</span
                                >
                                <strong class="kpi-value">05</strong>
                                <span class="kpi-foot"
                                    >kategori TRISK Tahap 5</span
                                >
                            </article>
                            <article class="kpi">
                                <span class="kpi-label">Geometri untuk QC</span>
                                <strong class="kpi-value">249</strong>
                                <span class="kpi-foot"
                                    ><b class="status-text status-review"
                                        >QC_ONLY · CRS belum terbukti</b
                                    ></span
                                >
                            </article>
                        </div>

                        <div class="section-grid risk-grid">
                            <article class="panel panel-chart">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">DISTRIBUSI KELAS</p>
                                        <h2>Record menurut kode TRISK</h2>
                                    </div>
                                </div>
                                <div class="chart-wrap chart-large">
                                    <canvas
                                        id="risk-class-chart"
                                        aria-label="Distribusi record berdasarkan kode TRISK"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span>Kode TRISK sesuai sumber</span
                                    ><span
                                        >Sumber: Tahap 5 ·
                                        dashboard_risk_class.csv</span
                                    >
                                </div>
                            </article>

                            <article class="panel panel-chart">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">
                                            PERBANDINGAN WILAYAH
                                        </p>
                                        <h2>Skor ringkasan deskriptif</h2>
                                    </div>
                                </div>
                                <div class="chart-wrap chart-risk">
                                    <canvas
                                        id="risk-area-chart"
                                        aria-label="Skor risiko ringkasan deskriptif per Kapanewon"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span>Skor risiko deskriptif Tahap 5</span
                                    ><span>Bukan skor prioritas</span>
                                </div>
                            </article>
                        </div>

                        <article class="panel table-panel">
                            <div class="panel-heading">
                                <div>
                                    <p class="eyebrow">STATISTIK TAHAP 5</p>
                                    <h2>
                                        Skor risiko deskriptif per Kapanewon
                                    </h2>
                                </div>
                                <span class="chart-note"
                                    >17 wilayah · grain sumber</span
                                >
                            </div>
                            <div class="table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Kapanewon</th>
                                            <th>Skor risiko deskriptif</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="row in [
                                                ...(analytics?.risk ?? []),
                                            ].sort(
                                                (left, right) =>
                                                    (number(
                                                        right,
                                                        'skor_risiko_deskriptif',
                                                    ) ?? -Infinity) -
                                                    (number(
                                                        left,
                                                        'skor_risiko_deskriptif',
                                                    ) ?? -Infinity),
                                            )"
                                            :key="row.kapanewon"
                                            :style="
                                                selectedKapanewon !== 'all' &&
                                                normKey(row.kapanewon) ===
                                                    normKey(selectedKapanewon)
                                                    ? 'background: #eef5f0;'
                                                    : ''
                                            "
                                        >
                                            <td>{{ row.kapanewon }}</td>
                                            <td>
                                                {{
                                                    formatMetric(
                                                        row,
                                                        "skor_risiko_deskriptif",
                                                    )
                                                }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="table-source">
                                Ringkasan bukan bobot resmi dan bukan pemilihan
                                kelas risiko representatif. CRS geometri risiko
                                belum terbukti; layer hanya untuk QC.
                            </p>
                        </article>
                    </section>

                    <!-- =========================================================
                         VIEW 5: SETTLEMENT (PERMUKIMAN RENTAN)
                         ========================================================= -->
                    <section
                        v-else-if="activeView === 'settlement'"
                        class="view is-visible"
                        aria-labelledby="settlement-title"
                    >
                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">03 / PAPARAN PERMUKIMAN</p>
                                <h1 id="settlement-title">
                                    Vulnerable Settlement
                                </h1>
                                <p class="heading-copy">
                                    Tren nilai permukiman rawan dan kelengkapan
                                    data pada grain sumber masing-masing
                                    (2016–2024).
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label"
                                    >PERIODE PENGAMATAN</span
                                >
                                <strong>2016—2024</strong>
                                <small
                                    >2016–2019 kosong · 2020–2023 lengkap · 2024
                                    kelengkapan</small
                                >
                            </div>
                        </div>

                        <div class="notice-band">
                            <span class="notice-mark">!</span>
                            <div>
                                <strong
                                    >Nilai yang tidak tersedia bukan nol</strong
                                >
                                <p>
                                    Tren utama menggunakan periode 2020—2023.
                                    Data 2016–2019 tidak tersedia pada berkas
                                    sumber. Data 2024 dipisahkan untuk
                                    pemeriksaan kelengkapan (76,47%).
                                </p>
                            </div>
                            <span class="source-tag">GRAIN TETAP</span>
                        </div>

                        <div class="section-grid settlement-grid">
                            <article class="panel panel-chart">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">TREN KAPANEWON</p>
                                        <h2>Nilai total per tahun</h2>
                                    </div>
                                    <span class="chart-note"
                                        >17 record per tahun</span
                                    >
                                </div>
                                <div class="chart-wrap chart-large">
                                    <canvas
                                        id="settlement-trend-chart"
                                        aria-label="Tren nilai total permukiman rawan per tahun"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span
                                        >Nilai total mengikuti variabel
                                        sumber</span
                                    ><span>Grain: Kapanewon per tahun</span>
                                </div>
                            </article>

                            <article class="panel panel-chart">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">KELENGKAPAN DATA</p>
                                        <h2>Record valid per tahun</h2>
                                    </div>
                                </div>
                                <div class="chart-wrap chart-large">
                                    <canvas
                                        id="settlement-completeness-chart"
                                        aria-label="Kelengkapan data permukiman per tahun"
                                    ></canvas>
                                </div>
                                <div class="chart-foot">
                                    <span>Persentase valid dari sumber</span
                                    ><span
                                        >2024: 13 dari 17 nilai tersedia</span
                                    >
                                </div>
                            </article>
                        </div>

                        <div class="comparison-heading">
                            <div>
                                <p class="eyebrow">PERBANDINGAN 2023</p>
                                <h2>Nilai menurut wilayah</h2>
                            </div>
                            <p>
                                Data atribut tetap terpisah untuk menjaga
                                perbedaan grain. Status geometri tidak mengubah
                                nilai tabular.
                            </p>
                        </div>

                        <div class="section-grid comparison-grid">
                            <article class="panel table-panel">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">GRAIN KALURAHAN</p>
                                        <h2>Permukiman rawan · 75 Kalurahan</h2>
                                    </div>
                                    <span class="partial-badge"
                                        >PARTIAL 70/75</span
                                    >
                                </div>
                                <label class="search-control">
                                    Cari Kalurahan
                                    <input
                                        v-model="searchKalurahan"
                                        type="search"
                                        placeholder="Nama Kalurahan"
                                        autocomplete="off"
                                    />
                                </label>
                                <div class="table-scroll compact-table">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Kalurahan</th>
                                                <th>Tahun</th>
                                                <th>Nilai sumber</th>
                                                <th>Status geometri</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="row in filteredKalurahan"
                                                :key="row.FID"
                                                :style="
                                                    selectedKalurahan !==
                                                        'all' &&
                                                    normKey(row.wilayah) ===
                                                        normKey(
                                                            selectedKalurahan,
                                                        )
                                                        ? 'background: #eef5f0;'
                                                        : ''
                                                "
                                            >
                                                <td>{{ row.wilayah }}</td>
                                                <td>
                                                    {{ row.tahun || "2023" }}
                                                </td>
                                                <td>
                                                    {{
                                                        formatMetric(
                                                            row,
                                                            "luas_permukiman",
                                                        )
                                                    }}
                                                    ha
                                                </td>
                                                <td>
                                                    <span
                                                        class="status-text"
                                                        :class="
                                                            String(
                                                                row.geometry_status,
                                                            ).toUpperCase() ===
                                                            'VALID'
                                                                ? 'status-pass'
                                                                : 'status-review'
                                                        "
                                                    >
                                                        {{
                                                            String(
                                                                row.geometry_status,
                                                            ).toUpperCase() ===
                                                            "VALID"
                                                                ? "VALID"
                                                                : "SOURCE LIMITATION"
                                                        }}
                                                    </span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="table-source">
                                    Data tabular: 75/75 Kalurahan | Geometry
                                    tersedia: 70/75. Sumber: Geospatial Tahap 6.
                                </p>
                            </article>

                            <article class="panel table-panel">
                                <div class="panel-heading">
                                    <div>
                                        <p class="eyebrow">GRAIN KAPANEWON</p>
                                        <h2>Permukiman rawan · 17 Kapanewon</h2>
                                    </div>
                                    <span class="partial-badge"
                                        >PARTIAL 7/17</span
                                    >
                                </div>
                                <div class="table-scroll compact-table">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Kapanewon</th>
                                                <th>Tahun</th>
                                                <th>Nilai sumber</th>
                                                <th>Status geometri</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="row in sources.kapanewon"
                                                :key="row.FID"
                                                :style="
                                                    selectedKapanewon !==
                                                        'all' &&
                                                    normKey(row.wilayah) ===
                                                        normKey(
                                                            selectedKapanewon,
                                                        )
                                                        ? 'background: #eef5f0;'
                                                        : ''
                                                "
                                            >
                                                <td>{{ row.wilayah }}</td>
                                                <td>
                                                    {{ row.tahun || "2023" }}
                                                </td>
                                                <td>
                                                    {{
                                                        formatMetric(
                                                            row,
                                                            "luas_permukiman",
                                                        )
                                                    }}
                                                    ha
                                                </td>
                                                <td>
                                                    <span
                                                        class="status-text"
                                                        :class="
                                                            String(
                                                                row.geometry_status,
                                                            ).toUpperCase() ===
                                                            'VALID'
                                                                ? 'status-pass'
                                                                : 'status-review'
                                                        "
                                                    >
                                                        {{
                                                            String(
                                                                row.geometry_status,
                                                            ).toUpperCase() ===
                                                            "VALID"
                                                                ? "VALID"
                                                                : "SOURCE LIMITATION"
                                                        }}
                                                    </span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="table-source">
                                    Data tabular: 17/17 Kapanewon | Geometry
                                    tersedia: 7/17. Sumber: Geospatial Tahap 6.
                                </p>
                            </article>
                        </div>
                    </section>

                    <!-- =========================================================
                         VIEW 6: GEOSPATIAL (GEOSPASIAL)
                         ========================================================= -->
                    <section
                        v-else-if="activeView === 'geospatial'"
                        class="view is-visible"
                        aria-labelledby="geo-title"
                    >
                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">04 / STATUS SPASIAL</p>
                                <h1 id="geo-title">Geospatial Intelligence</h1>
                                <p class="heading-copy">
                                    Layer ditampilkan sesuai validasi geometri
                                    dan sistem koordinat dari sumber.
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label"
                                    >LAYER DAPAT DITAMPILKAN</span
                                >
                                <strong>3 status sumber</strong>
                                <small
                                    >Stasiun valid · settlement parsial</small
                                >
                            </div>
                        </div>

                        <div class="geo-status-grid">
                            <article class="geo-status">
                                <div class="geo-status-top">
                                    <span class="geo-symbol station-symbol"
                                        ><MapPinned :size="16"
                                    /></span>
                                    <span class="status-badge status-pass"
                                        >VALID</span
                                    >
                                </div>
                                <strong>Stasiun hujan</strong>
                                <span class="geo-count">9 / 9</span>
                                <small>Geometri valid · CRS: EPSG:4326</small>
                            </article>

                            <article class="geo-status">
                                <div class="geo-status-top">
                                    <span class="geo-symbol settlement-symbol"
                                        ><Layers3 :size="16"
                                    /></span>
                                    <span class="status-badge status-partial"
                                        >PARTIAL</span
                                    >
                                </div>
                                <strong>Permukiman Kalurahan</strong>
                                <span class="geo-count">70 / 75</span>
                                <small
                                    >Data tabular: 75/75 | Geometry:
                                    70/75</small
                                >
                            </article>

                            <article class="geo-status">
                                <div class="geo-status-top">
                                    <span class="geo-symbol settlement-symbol"
                                        ><Layers3 :size="16"
                                    /></span>
                                    <span class="status-badge status-partial"
                                        >PARTIAL</span
                                    >
                                </div>
                                <strong>Permukiman Kapanewon</strong>
                                <span class="geo-count">7 / 17</span>
                                <small
                                    >Data tabular: 17/17 | Geometry: 7/17</small
                                >
                            </article>

                            <article class="geo-status geo-status-blocked">
                                <div class="geo-status-top">
                                    <span class="geo-symbol risk-symbol"
                                        ><ShieldAlert :size="16"
                                    /></span>
                                    <span class="status-badge status-review"
                                        >QC_ONLY</span
                                    >
                                </div>
                                <strong>Risiko banjir</strong>
                                <span class="geo-count">249</span>
                                <small
                                    >Geometri untuk QC; CRS belum
                                    terbukti</small
                                >
                            </article>
                        </div>

                        <article class="panel map-panel">
                            <div class="panel-heading map-heading">
                                <div>
                                    <p class="eyebrow">PETA INTERAKTIF</p>
                                    <h2>{{ selectedMap.title }}</h2>
                                    <p class="map-subtitle">
                                        {{ selectedMap.subtitle }}
                                    </p>
                                </div>
                                <label class="select-control">
                                    Layer
                                    <select
                                        v-model="mapLayer"
                                        aria-label="Pilih layer geospasial"
                                    >
                                        <option value="stations">
                                            Stasiun hujan · 9/9 valid
                                        </option>
                                        <option value="kalurahan">
                                            Settlement Kalurahan · PARTIAL 70/75
                                        </option>
                                        <option value="kapanewon">
                                            Settlement Kapanewon · PARTIAL 7/17
                                        </option>
                                        <option value="risk" disabled>
                                            Risiko banjir · QC_ONLY · CRS belum
                                            terbukti
                                        </option>
                                    </select>
                                </label>
                            </div>
                            <div class="map-shell">
                                <div
                                    id="district-map"
                                    role="img"
                                    aria-label="Peta geospasial dari layer tervalidasi"
                                ></div>
                                <div class="map-legend">
                                    <span
                                        class="legend-dot"
                                        :style="{
                                            '--layer-color': selectedMap.color,
                                        }"
                                    ></span>
                                    <span>{{
                                        selectedMap.kind === "point"
                                            ? "Stasiun hujan (9 titik)"
                                            : "Geometri settlement valid"
                                    }}</span>
                                    <span
                                        v-if="selectedMap.kind === 'area'"
                                        class="partial-badge"
                                        >PARTIAL</span
                                    >
                                </div>
                            </div>
                            <div class="map-footer">
                                <span
                                    >Sumber: Geospatial Tahap 6 ·
                                    {{ selectedMap.filename }}</span
                                >
                                <span class="source-tag"
                                    >TIDAK ADA REKONSTRUKSI</span
                                >
                            </div>
                        </article>

                        <div class="notice-band map-limitation">
                            <span class="notice-mark">!</span>
                            <div>
                                <strong>Priority Map belum diaktifkan</strong>
                                <p>
                                    Hubungan curah hujan dengan wilayah
                                    administratif belum tervalidasi. Layer
                                    risiko tidak ditampilkan sebelum CRS sumber
                                    terkonfirmasi.
                                </p>
                            </div>
                        </div>
                    </section>

                    <!-- =========================================================
                         VIEW 7: QUALITY (INSIGHT & KUALITAS DATA)
                         ========================================================= -->
                    <section
                        v-else
                        class="view is-visible"
                        aria-labelledby="quality-title"
                    >
                        <div class="page-heading">
                            <div>
                                <p class="eyebrow">05 / TRANSPARANSI SUMBER</p>
                                <h1 id="quality-title">
                                    Insight & Kualitas Data
                                </h1>
                                <p class="heading-copy">
                                    Temuan analitik Tahap 5 beserta keterbatasan
                                    data yang memengaruhi interpretasi
                                    dashboard.
                                </p>
                            </div>
                            <div class="heading-aside">
                                <span class="as-of-label">PRINSIP</span>
                                <strong>Source-aware</strong>
                                <small
                                    >Fakta · interpretasi · implikasi ·
                                    batasan</small
                                >
                            </div>
                        </div>

                        <div class="quality-summary">
                            <span class="quality-icon"
                                ><Info :size="14"
                            /></span>
                            <div>
                                <strong
                                    >Keterbatasan sumber tetap
                                    ditampilkan</strong
                                >
                                <p>
                                    Tidak ada geometri yang direkonstruksi, CRS
                                    yang ditebak, atau nilai kosong yang
                                    dianggap nol.
                                </p>
                            </div>
                        </div>

                        <div class="quality-grid">
                            <article
                                v-for="row in sources.insights"
                                :key="row.fakta"
                                class="insight-item"
                            >
                                <span class="insight-domain">{{
                                    row.domain
                                }}</span>
                                <h3>{{ row.fakta }}</h3>
                                <p>{{ row.interpretasi }}</p>
                                <div class="insight-detail">
                                    <span>IMPLIKASI</span>
                                    <p>{{ row.implikasi }}</p>
                                    <span>BATASAN</span>
                                    <p>{{ row.keterbatasan }}</p>
                                </div>
                            </article>
                        </div>

                        <div class="limitations-heading">
                            <div>
                                <p class="eyebrow">
                                    DATA QUALITY & LIMITATIONS
                                </p>
                                <h2>Batasan penggunaan</h2>
                            </div>
                            <span class="source-tag"
                                >TAHAP 6 · {{ stage6Status }}</span
                            >
                        </div>

                        <div class="limitations-list">
                            <article class="limitation-row">
                                <span class="limitation-number">01</span>
                                <div>
                                    <strong
                                        >Geometri settlement tidak lengkap pada
                                        source XLS</strong
                                    >
                                    <p>
                                        Data tabular: 75/75 Kalurahan | Geometry
                                        tersedia: 70/75. Data tabular: 17/17
                                        Kapanewon | Geometry tersedia: 7/17.
                                    </p>
                                </div>
                                <span class="status-badge status-partial"
                                    >PARTIAL</span
                                >
                            </article>
                            <article class="limitation-row">
                                <span class="limitation-number">02</span>
                                <div>
                                    <strong
                                        >15 geometri terbukti terpotong</strong
                                    >
                                    <p>
                                        Geometri yang terpotong pada file sumber
                                        tidak direkonstruksi dan tidak
                                        ditampilkan sebagai geometri valid.
                                    </p>
                                </div>
                                <span class="status-badge status-review"
                                    >SOURCE LIMITATION</span
                                >
                            </article>
                            <article class="limitation-row">
                                <span class="limitation-number">03</span>
                                <div>
                                    <strong
                                        >CRS layer risiko belum
                                        terkonfirmasi</strong
                                    >
                                    <p>
                                        249 geometri valid tetap digunakan untuk
                                        analisis atribut. Layer risiko tidak
                                        dipetakan sampai CRS sumber
                                        terkonfirmasi.
                                    </p>
                                </div>
                                <span class="status-badge status-review"
                                    >TIDAK DIPETAKAN</span
                                >
                            </article>
                            <article class="limitation-row">
                                <span class="limitation-number">04</span>
                                <div>
                                    <strong
                                        >Priority Map belum diaktifkan</strong
                                    >
                                    <p>
                                        Relasi curah hujan dengan wilayah
                                        administratif belum tervalidasi. Tidak
                                        dibuat area perhatian atau skor
                                        prioritas baru.
                                    </p>
                                </div>
                                <span class="status-badge status-review"
                                    >BELUM AKTIF</span
                                >
                            </article>
                            <article class="limitation-row">
                                <span class="limitation-number">05</span>
                                <div>
                                    <strong
                                        >Dashboard bukan sistem prediksi
                                        banjir</strong
                                    >
                                    <p>
                                        Visualisasi mendeskripsikan data
                                        historis yang tersedia dan tidak
                                        menghasilkan prediksi kejadian banjir.
                                    </p>
                                </div>
                                <span class="status-badge status-neutral"
                                    >ANALITIK</span
                                >
                            </article>
                            <article class="limitation-row">
                                <span class="limitation-number">06</span>
                                <div>
                                    <strong
                                        >Kelengkapan settlement 2024 perlu
                                        diperhatikan</strong
                                    >
                                    <p>
                                        Ekspor Tahap 5 mencatat 13 nilai valid
                                        dari 17 record (76,47%). Tahun 2024
                                        ditampilkan sebagai pemeriksaan
                                        kelengkapan, bukan tren penuh.
                                    </p>
                                </div>
                                <span class="status-badge status-partial"
                                    >76,47%</span
                                >
                            </article>
                        </div>

                        <div class="quality-footer">
                            <span>SUMBER</span>
                            <strong
                                >Insight Analytics Tahap 5 · Geospatial Tahap 6
                                · ekspor dashboard Tahap 7</strong
                            >
                            <span class="quality-footer-period"
                                >Periode mengikuti masing-masing tabel
                                sumber.</span
                            >
                        </div>
                    </section>
                </template>
            </div>

            <footer class="app-footer">
                <span>BANTUL FLOOD INTELLIGENCE</span>
                <span
                    >Integrated Rainfall, Flood Risk & Vulnerable Settlement
                    Analytics · Informasi analitik pendukung, bukan prediksi
                    kejadian banjir</span
                >
            </footer>
        </main>
    </div>
</template>
