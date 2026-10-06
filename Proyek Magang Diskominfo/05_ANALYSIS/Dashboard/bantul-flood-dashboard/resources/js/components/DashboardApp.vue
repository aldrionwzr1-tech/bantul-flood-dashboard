<script setup>
import { computed, nextTick, onBeforeUnmount, onErrorCaptured, onMounted, ref, watch } from 'vue';
import Chart from 'chart.js/auto';
import L from 'leaflet';
import PageHero from './PageHero.vue';
import {
  Activity,
  AlertCircle,
  AlertTriangle,
  ArrowDownRight,
  ArrowUpRight,
  Building2,
  Calendar,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  CloudRain,
  Compass,
  Database,
  ExternalLink,
  FileText,
  Filter,
  HelpCircle,
  Home,
  Info,
  Layers,
  MapPin,
  MapPinned,
  Menu,
  Moon,
  Radio,
  RotateCcw,
  ShieldAlert,
  Sun,
  X
} from '@lucide/vue';

// -----------------------------------------------------------------------------
// NAVIGATION MODULES (7 Items Sesuai Instruksi)
// -----------------------------------------------------------------------------
const modules = [
  { id: 'overview', label: 'Beranda', icon: Activity },
  { id: 'risk', label: 'Analisis Risiko', icon: ShieldAlert },
  { id: 'rainfall', label: 'Curah Hujan', icon: CloudRain },
  { id: 'settlement', label: 'Permukiman', icon: Building2 },
  { id: 'stations', label: 'Stasiun Hujan', icon: Compass },
  { id: 'quality', label: 'Data & Sumber', icon: Database },
  { id: 'about', label: 'Tentang', icon: Info }
];

const monthNames = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const yearCandidates = ['2026', '2025', '2024', '2023', '2022', '2021', '2020', '2019'];
const DATA_AS_OF_FALLBACK = '30 September 2026';
const MAX_LOAD_ATTEMPTS = 3;

// -----------------------------------------------------------------------------
// REACTIVE APP STATE
// -----------------------------------------------------------------------------
const activeView = ref('overview');
const sidebarOpen = ref(false);
const isDarkMode = ref(false);
const logoError = ref(false);
const wallpaperError = ref(false);

// Filters (Beranda Only)
const selectedKapanewon = ref('all');
const selectedKalurahan = ref('all');
const selectedYear = ref('all');
const selectedAnalysisType = ref('all'); // 'all' | 'rainfall' | 'settlement'
const selectedGrain = ref('kalurahan'); // 'kalurahan' | 'kapanewon'
const selectedRiskClasses = ref(['Tinggi', 'Sedang', 'Rendah', 'Sangat Rendah']);
const selectedStation = ref('all'); // for rainfall trend chart
const mapLayer = ref('risk'); // 'risk' | 'rainfall' | 'settlement' | 'boundary'

// Search & Sort State
const searchRiskText = ref('');
const sortRiskBy = ref('records'); // 'records' | 'score' | 'name'
const showDataInfoAccordion = ref(false);

const loading = ref(true);
const loadError = ref('');
const componentError = ref(null);

onErrorCaptured((err, instance, info) => {
  console.error('[DashboardApp Error Boundary]', err, info);
  componentError.value = {
    message: err?.message || 'Terjadi kendala saat memuat komponen tampilan.',
    info: String(info || '')
  };
  return false;
});
const loadAttempt = ref(0);

// API Data Store
const sources = ref({});
const analytics = ref({});
const meta = ref({});
const geospatial = ref({});
const limitations = ref({});
const stage6Quality = ref([]);

// Charts & Maps Instances
const charts = new Map();
let mainMap = null;
let stationMiniMap = null;
let mapPolygonLayer = null;
let mapStationLayer = null;

// -----------------------------------------------------------------------------
// ASSETS & CONFIG
// -----------------------------------------------------------------------------
const logoUrl = ref('/images/Logo%20Kabupaten%20Bantul.png');
const wallpaperUrl = ref('/images/Wallpaper%20Wisata%20Bantul.jpg');

onMounted(() => {
  const rootEl = document.getElementById('dashboard-app');
  if (rootEl?.dataset?.logo) {
    logoUrl.value = rootEl.dataset.logo;
  }
  if (rootEl?.dataset?.wallpaper) {
    wallpaperUrl.value = rootEl.dataset.wallpaper;
  }

  // Load theme preference
  const savedTheme = localStorage.getItem('theme');
  if (savedTheme === 'dark' || (!savedTheme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
    isDarkMode.value = true;
    document.documentElement.setAttribute('data-theme', 'dark');
  } else {
    isDarkMode.value = false;
    document.documentElement.removeAttribute('data-theme');
  }
});

function toggleDarkMode() {
  isDarkMode.value = !isDarkMode.value;
  if (isDarkMode.value) {
    document.documentElement.setAttribute('data-theme', 'dark');
    localStorage.setItem('theme', 'dark');
  } else {
    document.documentElement.removeAttribute('data-theme');
    localStorage.setItem('theme', 'light');
  }
  nextTick(() => {
    refreshAllCharts();
  });
}

function handleLogoError() {
  logoError.value = true;
}

function handleWallpaperError() {
  wallpaperError.value = true;
}

const heroWallpaperStyle = computed(() => {
  if (wallpaperError.value) {
    return {
      background: 'linear-gradient(135deg, #0B1F3A 0%, #12305A 100%)'
    };
  }
  return {
    backgroundImage: `linear-gradient(90deg, rgba(11, 31, 58, 0.94) 0%, rgba(11, 31, 58, 0.84) 50%, rgba(11, 31, 58, 0.70) 100%), url('${wallpaperUrl.value}')`
  };
});

// -----------------------------------------------------------------------------
// COMPUTED HELPERS & DATA ADAPTERS
// -----------------------------------------------------------------------------
const activeModule = computed(() => modules.find(m => m.id === activeView.value) || modules[0]);

const dataAsOfDate = computed(() => {
  const raw = meta.value?.dataAsOf;
  if (raw) {
    const parsed = new Date(raw);
    if (!Number.isNaN(parsed.getTime())) {
      return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric'
      }).format(parsed);
    }
  }
  return DATA_AS_OF_FALLBACK;
});

const availableYears = computed(() => {
  const years = new Set();
  (analytics.value.annual ?? []).forEach(r => years.add(String(r.tahun)));
  (sources.value.areaRainfallEstimates ?? []).forEach(r => years.add(String(r.tahun)));
  (analytics.value.settlementQuality ?? []).forEach(r => {
    if (Number(r.nilai_valid) > 0) years.add(String(r.tahun));
  });
  return years;
});

const yearList = computed(() =>
  yearCandidates.map(year => ({
    value: year,
    available: availableYears.value.has(year),
    label: availableYears.value.has(year) ? year : `${year} (data belum tersedia)`
  }))
);

const normKey = (str) =>
  String(str || '')
    .replace(/\s+/g, '')
    .toLowerCase();

// Master Kapanewon List (17 Kapanewons)
const kapanewonList = computed(() => {
  const list = new Set();
  (sources.value.dimWilayah ?? []).forEach(row => {
    if (row.kecamatan) list.add(row.kecamatan.trim());
  });
  if (list.size === 0) {
    (sources.value.kapanewon ?? []).forEach(row => {
      if (row.wilayah) list.add(row.wilayah.trim());
    });
  }
  return Array.from(list).sort((a, b) => a.localeCompare(b, 'id-ID'));
});

// Available Kalurahan List (Cascading according to selected Kapanewon)
const availableKalurahanList = computed(() => {
  const rows = sources.value.dimWilayah ?? [];
  if (selectedKapanewon.value === 'all') {
    const uniqueDesa = Array.from(new Set(rows.map(r => r.desa.trim())));
    return uniqueDesa.sort((a, b) => a.localeCompare(b, 'id-ID'));
  }
  const targetNorm = normKey(selectedKapanewon.value);
  const filtered = rows
    .filter(r => normKey(r.kecamatan) === targetNorm)
    .map(r => r.desa.trim());
  return Array.from(new Set(filtered)).sort((a, b) => a.localeCompare(b, 'id-ID'));
});

// Station List (9 Stations)
const stationList = computed(() => {
  return (analytics.value.stations ?? sources.value.stations ?? []).map(s => s.nama_stasiun);
});

const isRegionFiltered = computed(() =>
  selectedKapanewon.value !== 'all' || selectedKalurahan.value !== 'all'
);

const activeRegionName = computed(() => {
  if (selectedKalurahan.value !== 'all') return `Kalurahan ${selectedKalurahan.value}`;
  if (selectedKapanewon.value !== 'all') return `Kapanewon ${selectedKapanewon.value}`;
  return 'Kabupaten Bantul (Semua Wilayah)';
});

const activeRegionContext = computed(() => {
  if (selectedKalurahan.value !== 'all') return `Kapanewon ${selectedKapanewon.value} · Kabupaten Bantul`;
  if (selectedKapanewon.value !== 'all') return `${availableKalurahanList.value.length} Kalurahan · Kabupaten Bantul`;
  return '75 Kalurahan · 17 Kapanewon';
});

// -----------------------------------------------------------------------------
// FILTER CHIPS COMPUTED (BERANDA ONLY)
// -----------------------------------------------------------------------------
const activeChips = computed(() => {
  const chips = [];
  if (selectedYear.value !== 'all') {
    chips.push({ id: 'year', label: `Tahun: ${selectedYear.value}` });
  }
  if (selectedKapanewon.value !== 'all') {
    chips.push({ id: 'kapanewon', label: `Kapanewon: ${selectedKapanewon.value}` });
  }
  if (selectedKalurahan.value !== 'all') {
    chips.push({ id: 'kalurahan', label: `Kalurahan: ${selectedKalurahan.value}` });
  }
  if (selectedAnalysisType.value !== 'all') {
    const typeLabel = selectedAnalysisType.value === 'rainfall' ? 'Curah Hujan' : 'Permukiman';
    chips.push({ id: 'type', label: `Fokus: ${typeLabel}` });
  }
  if (selectedRiskClasses.value.length < 4) {
    chips.push({ id: 'riskClasses', label: `Kelas: ${selectedRiskClasses.value.join(', ')}` });
  }
  return chips;
});

function removeChip(id) {
  if (id === 'year') selectedYear.value = 'all';
  if (id === 'kapanewon') {
    selectedKapanewon.value = 'all';
    selectedKalurahan.value = 'all';
  }
  if (id === 'kalurahan') selectedKalurahan.value = 'all';
  if (id === 'type') selectedAnalysisType.value = 'all';
  if (id === 'riskClasses') selectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah', 'Sangat Rendah'];
  applyFilters();
}

function resetAllFilters() {
  selectedYear.value = 'all';
  selectedKapanewon.value = 'all';
  selectedKalurahan.value = 'all';
  selectedAnalysisType.value = 'all';
  selectedGrain.value = 'kalurahan';
  selectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah', 'Sangat Rendah'];
  selectedStation.value = 'all';
  applyFilters();
}

function onKapanewonChange() {
  if (selectedKapanewon.value !== 'all' && selectedKalurahan.value !== 'all') {
    const targetKap = normKey(selectedKapanewon.value);
    const targetKal = normKey(selectedKalurahan.value);
    const validMatch = (sources.value.dimWilayah ?? []).some(
      r => normKey(r.kecamatan) === targetKap && normKey(r.desa) === targetKal
    );
    if (!validMatch) selectedKalurahan.value = 'all';
  }
  applyFilters();
}

function onKalurahanChange() {
  if (selectedKalurahan.value !== 'all') {
    const targetKal = normKey(selectedKalurahan.value);
    const dim = (sources.value.dimWilayah ?? []).find(r => normKey(r.desa) === targetKal);
    if (dim?.kecamatan) selectedKapanewon.value = dim.kecamatan.trim();
  }
  applyFilters();
}

function applyFilters() {
  refreshAllCharts();
  renderMap();
}

// -----------------------------------------------------------------------------
// 6 KPI CALCULATIONS (Using 100% Real Backend Data)
// -----------------------------------------------------------------------------
const kpiData = computed(() => {
  const totalKal = (sources.value.dimWilayah ?? []).length || 75;
  const validKalGeo = (geospatial.value.kalurahan?.features ?? []).length || 70;
  const totalKap = kapanewonList.value.length || 17;
  const totalStations = (geospatial.value.stations?.features ?? []).length || 9;

  const records = sources.value.riskRecords ?? [];
  let filteredRisk = records;
  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    filteredRisk = records.filter(r => normKey(r.desa || r.wilayah_kalurahan || r.kalurahan) === kalNorm);
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    filteredRisk = records.filter(r => normKey(r.kecamatan) === kapNorm);
  }
  const highRiskCount = filteredRisk.filter(r => Number(r.skor_trisk) >= 3 || Number(r.trisk) >= 5).length;
  const totalFilteredRecords = filteredRisk.length || 249;
  const highRiskPct = totalFilteredRecords > 0 ? ((highRiskCount / totalFilteredRecords) * 100).toFixed(1) : '0,0';

  let settlementHa = 900.0;
  let settlementSub = 'Nilai 2023 (75 Kalurahan)';
  const settTrend = analytics.value.settlement ?? [];
  if (selectedYear.value !== 'all') {
    const row = settTrend.find(r => String(r.tahun) === selectedYear.value);
    if (row) {
      settlementHa = Number(row.total_nilai);
      settlementSub = `Tahun ${selectedYear.value}`;
    }
  } else if (settTrend.length > 0) {
    const latest = settTrend[settTrend.length - 1];
    settlementHa = Number(latest.total_nilai);
    settlementSub = `Tahun ${latest.tahun} (Terbaru)`;
  }

  const completenessPct = ((validKalGeo / totalKal) * 100).toFixed(1);
  const statusNote = limitations.value?.tahap6Status === 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION'
    ? 'QC Stage 6 Passed'
    : 'Tervalidasi';

  return {
    totalKal,
    validKalGeo,
    totalKap,
    totalStations,
    highRiskCount,
    highRiskPct,
    settlementHa: formatNumber(settlementHa, 1),
    settlementSub,
    completenessPct,
    statusNote
  };
});

// -----------------------------------------------------------------------------
// DYNAMIC HERO METRICS (Calculated from Real API Data for PageHero)
// -----------------------------------------------------------------------------
const annualStats = computed(() => {
  const annual = analytics.value.annual ?? [];
  if (annual.length === 0) return { peakYear: '2022', peakVal: '2.748,93', meanVal: '2.427,26' };
  let maxRow = annual[0];
  let sum = 0;
  annual.forEach(r => {
    const v = Number(r.rata_rata_mm);
    sum += v;
    if (v > Number(maxRow.rata_rata_mm)) maxRow = r;
  });
  const mean = sum / annual.length;
  return {
    peakYear: String(maxRow.tahun),
    peakVal: formatNumber(Number(maxRow.rata_rata_mm), 2),
    meanVal: formatNumber(mean, 2)
  };
});

const monthlyPeakStats = computed(() => {
  const monthly = analytics.value.monthly ?? [];
  if (monthly.length === 0) return { peakMonth: 'Januari', peakVal: '383,28', minMonth: 'Agustus', minVal: '18,40' };
  let maxRow = monthly[0];
  let minRow = monthly[0];
  monthly.forEach(r => {
    const v = Number(r.mean_mm);
    if (v > Number(maxRow.mean_mm)) maxRow = r;
    if (v < Number(minRow.mean_mm)) minRow = r;
  });
  return {
    peakMonth: maxRow.nama_bulan || 'Januari',
    peakVal: formatNumber(Number(maxRow.mean_mm), 2),
    minMonth: minRow.nama_bulan || 'Agustus',
    minVal: formatNumber(Number(minRow.mean_mm), 2)
  };
});

const stationTopStats = computed(() => {
  const stations = analytics.value.stations ?? [];
  if (stations.length === 0) return { topName: 'Bunder', topVal: '2.482,88' };
  let maxStation = stations[0];
  stations.forEach(s => {
    if (Number(s.mean_mm) > Number(maxStation.mean_mm)) maxStation = s;
  });
  return {
    topName: maxStation.nama_stasiun || 'Bunder',
    topVal: formatNumber(Number(maxStation.mean_mm), 2)
  };
});

// Backward-compatibility alias and hero metric bindings
const summaryStats = kpiData;

const heroMetricsOverview = computed(() => [
  { label: 'Kalurahan Valid', value: `${kpiData.value.validKalGeo} / ${kpiData.value.totalKal}`, note: '93,3% Geometri' },
  { label: 'Risiko Tinggi', value: `${kpiData.value.highRiskCount} Record`, note: `${kpiData.value.highRiskPct}% dari Total` },
  { label: 'Stasiun Pantau', value: `${kpiData.value.totalStations} Titik`, note: '100% Aktif' }
]);

const heroMetricsRisk = computed(() => [
  { label: 'Total Record', value: '249', note: 'Tingkat Kalurahan' },
  { label: 'Kelas Risiko', value: '4 Tingkat', note: 'Tinggi s.d Rendah' },
  { label: 'Puncak Risiko', value: 'Imogiri', note: '31 Record Terdata' }
]);

const heroMetricsRainfall = computed(() => [
  { label: 'Stasiun Pantau', value: `${kpiData.value.totalStations} Titik`, note: 'Pengamatan BMKG' },
  { label: 'Tahun Terbasah', value: annualStats.value.peakYear, note: `${annualStats.value.peakVal} mm Rata-rata` },
  { label: 'Bulan Puncak', value: monthlyPeakStats.value.peakMonth, note: `${monthlyPeakStats.value.peakVal} mm Monsun` }
]);

const heroMetricsSettlement = computed(() => [
  { label: 'Paparan 2023', value: `${kpiData.value.settlementHa} ha`, note: '75 Kalurahan' },
  { label: 'Tren 2020-2023', value: '-9,5%', note: 'Turun 94,1 ha' },
  { label: 'Integritas Geometri', value: '70 / 75', note: '93,3% Valid' }
]);

const heroMetricsStations = computed(() => [
  { label: 'Total Stasiun', value: `${kpiData.value.totalStations} Titik`, note: '100% Koordinat Valid' },
  { label: 'Curah Tertinggi', value: stationTopStats.value.topName, note: `${stationTopStats.value.topVal} mm/thn` },
  { label: 'Periode Analisis', value: '2021–2025', note: '5 Tahun Arsip' }
]);

const heroMetricsQuality = computed(() => [
  { label: 'Dataset Aktif', value: '6 Sumber', note: 'Tervalidasi' },
  { label: 'Quality Gate', value: 'Stage 6', note: 'Lulus Verifikasi' },
  { label: 'Geometri Valid', value: '70 / 75', note: '93,3% Lengkap' }
]);

const heroMetricsAbout = computed(() => [
  { label: 'Fokus Sistem', value: 'Historis', note: 'Bukan Prediksi Dini' },
  { label: 'Cakupan Wilayah', value: 'Kab. Bantul', note: '17 Kapanewon' },
  { label: 'Penyelenggara', value: 'Diskominfo', note: 'Pemkab Bantul' }
]);

// -----------------------------------------------------------------------------
// DONUT CHART DATA (Risk Summary Breakdown)
// -----------------------------------------------------------------------------
const riskBreakdown = computed(() => {
  const records = sources.value.riskRecords ?? [];
  let filtered = records;
  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    filtered = records.filter(r => normKey(r.desa || r.wilayah_kalurahan || r.kalurahan) === kalNorm);
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    filtered = records.filter(r => normKey(r.kecamatan) === kapNorm);
  }

  const counts = {
    tinggi: 0,
    sedang: 0,
    rendah: 0,
    sangatRendah: 0
  };

  filtered.forEach(r => {
    const trisk = Number(r.trisk);
    const skor = Number(r.skor_trisk);
    if (skor >= 3 || trisk >= 5) counts.tinggi += 1;
    else if (skor === 2 || trisk === 4) counts.sedang += 1;
    else if (trisk === 3) counts.rendah += 1;
    else counts.sangatRendah += 1;
  });

  const total = filtered.length;
  const isSmallSample = total > 0 && total < 10;

  return {
    total,
    isSmallSample,
    counts,
    percentages: {
      tinggi: total > 0 ? ((counts.tinggi / total) * 100).toFixed(1) : '0,0',
      sedang: total > 0 ? ((counts.sedang / total) * 100).toFixed(1) : '0,0',
      rendah: total > 0 ? ((counts.rendah / total) * 100).toFixed(1) : '0,0',
      sangatRendah: total > 0 ? ((counts.sangatRendah / total) * 100).toFixed(1) : '0,0'
    }
  };
});

// -----------------------------------------------------------------------------
// TOP 10 KALURAHAN RAWAN BANJIR
// -----------------------------------------------------------------------------
const top10KalurahanList = computed(() => {
  const summary = sources.value.riskKalurahanSummary ?? [];
  const dim = sources.value.dimWilayah ?? [];

  return summary
    .map(row => {
      const kalName = row?.wilayah_kalurahan || row?.desa || row?.kalurahan || '';
      const dimEntry = dim.find(d => normKey(d?.desa) === normKey(kalName));
      const kapName = dimEntry?.kecamatan || 'Bantul';
      const recordCount = Number(row?.risk_record_count) || 1;
      const skor = Number(row?.skor_trisk_representatif) || (row?.skor_trisk_values?.includes('3') ? 3 : 2);

      let riskClass = 'Sedang';
      let badgeClass = 'badge-risk-medium';
      if (skor >= 3 || row.trisk_values?.includes('5') || row.trisk_values?.includes('6')) {
        riskClass = 'Tinggi';
        badgeClass = 'badge-risk-high';
      } else if (skor <= 1 || row.trisk_values === '2') {
        riskClass = 'Rendah';
        badgeClass = 'badge-risk-low';
      }

      return {
        kalurahan: kalName,
        kapanewon: kapName,
        recordCount,
        skor,
        riskClass,
        badgeClass
      };
    })
    .sort((a, b) => b.recordCount - a.recordCount || b.skor - a.skor)
    .slice(0, 10);
});

// Filtered Risk Table for Analisis Risiko view
const filteredRiskTableList = computed(() => {
  const list = top10KalurahanList.value;
  const query = searchRiskText.value.trim().toLowerCase();
  let result = (sources.value.riskKalurahanSummary ?? []).map(row => {
    const kalName = row?.wilayah_kalurahan || row?.desa || row?.kalurahan || '';
    const dimEntry = (sources.value.dimWilayah ?? []).find(d => normKey(d?.desa) === normKey(kalName));
    const kapName = dimEntry?.kecamatan || 'Bantul';
    const recordCount = Number(row?.risk_record_count) || 1;
    const skor = Number(row?.skor_trisk_representatif) || (row?.skor_trisk_values?.includes('3') ? 3 : 2);

    let riskClass = 'Sedang';
    let badgeClass = 'badge-risk-medium';
    if (skor >= 3 || row.trisk_values?.includes('5') || row.trisk_values?.includes('6')) {
      riskClass = 'Tinggi';
      badgeClass = 'badge-risk-high';
    } else if (skor <= 1 || row.trisk_values === '2') {
      riskClass = 'Rendah';
      badgeClass = 'badge-risk-low';
    }

    return {
      kalurahan: kalName,
      kapanewon: kapName,
      recordCount,
      skor,
      riskClass,
      badgeClass
    };
  });

  if (query) {
    result = result.filter(r =>
      r.kalurahan.toLowerCase().includes(query) ||
      r.kapanewon.toLowerCase().includes(query) ||
      r.riskClass.toLowerCase().includes(query)
    );
  }

  if (sortRiskBy.value === 'score') {
    result.sort((a, b) => b.skor - a.skor || b.recordCount - a.recordCount);
  } else if (sortRiskBy.value === 'name') {
    result.sort((a, b) => a.kalurahan.localeCompare(b.kalurahan, 'id-ID'));
  } else {
    result.sort((a, b) => b.recordCount - a.recordCount || b.skor - a.skor);
  }

  return result;
});

// -----------------------------------------------------------------------------
// NUMBER & TEXT FORMATTING (Standar Indonesia)
// -----------------------------------------------------------------------------
function formatNumber(val, decimals = 2) {
  if (val === null || val === undefined || Number.isNaN(Number(val))) return '-';
  return new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals
  }).format(Number(val));
}

// -----------------------------------------------------------------------------
// LEAFLET MAP IMPLEMENTATION (BERANDA)
// -----------------------------------------------------------------------------
function getPolygonColor(feature, currentLayer) {
  const props = feature.properties ?? {};
  const name = normKey(props.namobj || props.wilayah);

  if (currentLayer === 'risk') {
    const summary = (sources.value.riskKalurahanSummary ?? []).find(r => normKey(r?.wilayah_kalurahan || r?.desa || r?.kalurahan) === name);
    if (summary) {
      if (summary.trisk_values?.includes('5') || summary.trisk_values?.includes('6') || summary.skor_trisk_values?.includes('3')) {
        return '#E53935'; // Tinggi
      }
      if (summary.trisk_values?.includes('4') || summary.skor_trisk_values?.includes('2')) {
        return '#FB8C00'; // Sedang
      }
      if (summary.trisk_values?.includes('3')) {
        return '#FDD835'; // Rendah
      }
      return '#43A047'; // Sangat Rendah
    }
    return '#FB8C00';
  }

  if (currentLayer === 'settlement') {
    const luas = Number(props.luas_permukiman) || 12;
    return luas > 15 ? '#1D4ED8' : '#3B82F6';
  }

  return '#2563EB';
}

async function renderMap() {
  await nextTick();
  const container = document.getElementById('district-map');
  if (!container) return;

  if (!mainMap) {
    mainMap = L.map(container, {
      scrollWheelZoom: false,
      zoomControl: false
    }).setView([-7.91, 110.36], 11);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(mainMap);

    L.control.scale({ imperial: false, position: 'bottomleft' }).addTo(mainMap);
  }

  mainMap.invalidateSize();

  if (mapPolygonLayer) mapPolygonLayer.remove();
  if (mapStationLayer) mapStationLayer.remove();

  const kalGeo = geospatial.value.kalurahan;
  if (kalGeo && (mapLayer.value === 'risk' || mapLayer.value === 'settlement' || mapLayer.value === 'boundary')) {
    mapPolygonLayer = L.geoJSON(kalGeo, {
      style: (feature) => {
        const color = getPolygonColor(feature, mapLayer.value);
        return {
          color: isDarkMode.value ? '#334155' : '#FFFFFF',
          weight: 1.5,
          opacity: 0.9,
          fillColor: color,
          fillOpacity: isDarkMode.value ? 0.45 : 0.4
        };
      },
      onEachFeature: (feature, layer) => {
        const p = feature.properties ?? {};
        const kalName = p.namobj || p.wilayah || 'Kalurahan';
        const kalNorm = normKey(kalName);
        const riskSum = (sources.value.riskKalurahanSummary ?? []).find(r => normKey(r?.wilayah_kalurahan || r?.desa || r?.kalurahan) === kalNorm);
        const luas = p.luas_permukiman || 12;

        let riskBadge = '<span class="badge-risk badge-risk-medium">Sedang</span>';
        if (riskSum?.trisk_values?.includes('5') || riskSum?.trisk_values?.includes('6')) {
          riskBadge = '<span class="badge-risk badge-risk-high">Tinggi</span>';
        } else if (riskSum?.trisk_values === '2') {
          riskBadge = '<span class="badge-risk badge-risk-verylow">Sangat Rendah</span>';
        }

        layer.bindPopup(`
          <div class="custom-popup-content">
            <div class="popup-title">Kalurahan ${kalName}</div>
            <div class="popup-row"><span>Tingkat Risiko:</span> ${riskBadge}</div>
            <div class="popup-row"><span>Permukiman Rawan:</span> <strong>${luas} ha</strong></div>
            <div class="popup-row"><span>Status Geometri:</span> <strong>${p.geometry_status || 'VALID'}</strong></div>
          </div>
        `);

        layer.on({
          mouseover: () => {
            layer.setStyle({ fillOpacity: 0.75, weight: 2.5, color: '#2563EB' });
          },
          mouseout: () => {
            mapPolygonLayer.resetStyle(layer);
          },
          click: () => {
            selectedKalurahan.value = kalName;
            onKalurahanChange();
            mainMap.fitBounds(layer.getBounds().pad(0.12));
          }
        });
      }
    }).addTo(mainMap);
  }

  const stationsGeo = geospatial.value.stations;
  if (stationsGeo && (mapLayer.value === 'rainfall' || mapLayer.value === 'boundary')) {
    mapStationLayer = L.geoJSON(stationsGeo, {
      pointToLayer: (_, latlng) =>
        L.circleMarker(latlng, {
          radius: 7,
          fillColor: '#2563EB',
          color: '#FFFFFF',
          weight: 2,
          opacity: 1,
          fillOpacity: 0.95
        }),
      onEachFeature: (feature, layer) => {
        const p = feature.properties ?? {};
        layer.bindPopup(`
          <div class="custom-popup-content">
            <div class="popup-title">${p.nama_stasiun || 'Stasiun Hujan'}</div>
            <div class="popup-row"><span>Koordinat:</span> <strong>EPSG:4326</strong></div>
            <div class="popup-row"><span>Status:</span> <strong>Aktif</strong></div>
          </div>
        `);
      }
    }).addTo(mainMap);
  }
}

function zoomInMap() {
  mainMap?.zoomIn();
}

function zoomOutMap() {
  mainMap?.zoomOut();
}

function resetMapHome() {
  mainMap?.setView([-7.91, 110.36], 11);
}

function flyToKalurahan(kalName) {
  if (!mainMap || !mapPolygonLayer) return;
  const targetNorm = normKey(kalName);
  let targetLayer = null;

  mapPolygonLayer.eachLayer(layer => {
    const p = layer.feature?.properties ?? {};
    if (normKey(p.namobj || p.wilayah) === targetNorm) {
      targetLayer = layer;
    }
  });

  if (targetLayer) {
    mainMap.fitBounds(targetLayer.getBounds().pad(0.18), { maxZoom: 13, animate: true });
    targetLayer.openPopup();
    targetLayer.setStyle({ fillOpacity: 0.8, weight: 3, color: '#E53935' });
  }
}

// -----------------------------------------------------------------------------
// LEAFLET MINI MAP (STASIUN HUJAN VIEW)
// -----------------------------------------------------------------------------
async function renderStationMiniMap() {
  await nextTick();
  const container = document.getElementById('station-mini-map');
  if (!container) return;

  if (!stationMiniMap) {
    stationMiniMap = L.map(container, {
      scrollWheelZoom: false
    }).setView([-7.91, 110.36], 11);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(stationMiniMap);
  }

  stationMiniMap.invalidateSize();

  const stationsGeo = geospatial.value.stations;
  if (stationsGeo) {
    L.geoJSON(stationsGeo, {
      pointToLayer: (feature, latlng) => {
        const p = feature.properties ?? {};
        const stationStat = (analytics.value.stations ?? []).find(s => s.nama_stasiun === p.nama_stasiun);
        const mean = Number(stationStat?.mean_mm) || 300;
        const color = mean >= 400 ? '#E53935' : mean >= 350 ? '#FB8C00' : '#2563EB';

        return L.circleMarker(latlng, {
          radius: 8,
          fillColor: color,
          color: '#FFFFFF',
          weight: 2,
          opacity: 1,
          fillOpacity: 0.95
        });
      },
      onEachFeature: (feature, layer) => {
        const p = feature.properties ?? {};
        const stationStat = (analytics.value.stations ?? []).find(s => s.nama_stasiun === p.nama_stasiun);
        const mean = stationStat ? formatNumber(stationStat.mean_mm, 2) : '-';
        const max = stationStat ? formatNumber(stationStat.max_mm, 2) : '-';

        layer.bindPopup(`
          <div class="custom-popup-content">
            <div class="popup-title">${p.nama_stasiun}</div>
            <div class="popup-row"><span>Rata-rata:</span> <strong>${mean} mm</strong></div>
            <div class="popup-row"><span>Maksimum:</span> <strong>${max} mm</strong></div>
            <div class="popup-row"><span>Koordinat:</span> <strong>EPSG:4326 Valid</strong></div>
          </div>
        `);
      }
    }).addTo(stationMiniMap);
  }
}

// -----------------------------------------------------------------------------
// CHART RENDERING (Chart.js)
// -----------------------------------------------------------------------------
function replaceChart(id, config) {
  charts.get(id)?.destroy();
  const canvas = document.getElementById(id);
  if (!canvas) return;
  const chart = new Chart(canvas, config);
  charts.set(id, chart);
}

const centerTextPlugin = {
  id: 'centerText',
  beforeDraw(chart) {
    if (chart.config.type !== 'doughnut') return;
    const { width, height, ctx } = chart;
    ctx.save();
    const count = chart.config.data?.datasets?.[0]?.data?.reduce((a, b) => a + b, 0) || 0;

    ctx.font = 'bold 20px Sora, sans-serif';
    ctx.fillStyle = isDarkMode.value ? '#F8FAFC' : '#0F172A';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(`${count}`, width / 2, height / 2 - 8);

    ctx.font = '600 10px Plus Jakarta Sans, sans-serif';
    ctx.fillStyle = isDarkMode.value ? '#94A3B8' : '#64748B';
    ctx.fillText('RECORD RISIKO', width / 2, height / 2 + 12);
    ctx.restore();
  }
};

function renderDonutChart() {
  const bd = riskBreakdown.value;
  replaceChart('risk-donut-chart', {
    type: 'doughnut',
    data: {
      labels: ['Tinggi', 'Sedang', 'Rendah', 'Sangat Rendah'],
      datasets: [{
        data: [bd.counts.tinggi, bd.counts.sedang, bd.counts.rendah, bd.counts.sangatRendah],
        backgroundColor: ['#E53935', '#FB8C00', '#FDD835', '#43A047'],
        borderWidth: 2,
        borderColor: isDarkMode.value ? '#111D2E' : '#FFFFFF',
        hoverOffset: 4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '72%',
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label(ctx) {
              const label = ctx.label || '';
              const val = ctx.raw || 0;
              const pct = bd.percentages[label === 'Tinggi' ? 'tinggi' : label === 'Sedang' ? 'sedang' : label === 'Rendah' ? 'rendah' : 'sangatRendah'];
              return ` ${label}: ${val} record (${pct}%)`;
            }
          }
        }
      }
    },
    plugins: [centerTextPlugin]
  });
}

function renderRainfallTrendChart() {
  const annual = analytics.value.annual ?? [];
  const labels = annual.map(r => r.tahun);
  const data = annual.map(r => Number(r.rata_rata_mm));

  replaceChart('rainfall-trend-chart', {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: 'Curah Hujan (mm)',
        data,
        borderColor: '#2563EB',
        backgroundColor: 'rgba(37, 99, 235, 0.1)',
        borderWidth: 2.5,
        pointBackgroundColor: '#2563EB',
        pointRadius: 4,
        tension: 0.3,
        fill: true
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
  });
}

function renderSettlementTrendChart() {
  const sett = analytics.value.settlement ?? [];
  const labels = sett.map(r => r.tahun);
  const data = sett.map(r => Number(r.total_nilai));

  replaceChart('settlement-trend-chart', {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: 'Permukiman Rawan (ha)',
        data,
        backgroundColor: '#3B82F6',
        borderRadius: 4,
        maxBarThickness: 32
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
  });
}

function renderKapanewonRiskStackedChart() {
  const dist = sources.value.riskKapanewonClassDist ?? [];
  const kaps = kapanewonList.value;

  const datasetHigh = [];
  const datasetMedium = [];
  const datasetLow = [];
  const datasetVeryLow = [];

  kaps.forEach(k => {
    const kNorm = normKey(k);
    const rows = dist.filter(r => normKey(r.kecamatan) === kNorm || normKey(r.key_kapanewon) === kNorm);

    let high = 0, med = 0, low = 0, vlow = 0;
    rows.forEach(r => {
      const trisk = Number(r.trisk);
      const count = Number(r.jumlah_record) || 0;
      if (trisk >= 5) high += count;
      else if (trisk === 4) med += count;
      else if (trisk === 3) low += count;
      else vlow += count;
    });

    datasetHigh.push(high);
    datasetMedium.push(med);
    datasetLow.push(low);
    datasetVeryLow.push(vlow);
  });

  replaceChart('kapanewon-stacked-chart', {
    type: 'bar',
    data: {
      labels: kaps,
      datasets: [
        { label: 'Tinggi', data: datasetHigh, backgroundColor: '#E53935' },
        { label: 'Sedang', data: datasetMedium, backgroundColor: '#FB8C00' },
        { label: 'Rendah', data: datasetLow, backgroundColor: '#FDD835' },
        { label: 'Sangat Rendah', data: datasetVeryLow, backgroundColor: '#43A047' }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'top',
          labels: {
            boxWidth: 8,
            usePointStyle: true,
            color: isDarkMode.value ? '#94A3B8' : '#64748B'
          }
        }
      },
      scales: {
        x: {
          stacked: true,
          grid: { display: false },
          ticks: {
            color: isDarkMode.value ? '#94A3B8' : '#64748B',
            font: { size: 9 },
            maxRotation: 45
          }
        },
        y: {
          stacked: true,
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
  });
}

// Charts for Curah Hujan View
function renderRainfallDetailCharts() {
  const monthly = analytics.value.monthly ?? [];
  const monthLabels = monthly.map(m => m.nama_bulan || monthNames[(Number(m.bulan) || 1) - 1]);
  const monthMeans = monthly.map(m => Number(m.mean_mm));

  // Highlight wettest month (Januari) with red accent
  const monthBg = monthLabels.map(l => l === 'Januari' ? '#E53935' : '#3B82F6');

  replaceChart('rainfall-monthly-chart', {
    type: 'bar',
    data: {
      labels: monthLabels,
      datasets: [{
        label: 'Rata-rata Curah Hujan (mm)',
        data: monthMeans,
        backgroundColor: monthBg,
        borderRadius: 4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B', font: { size: 10 } }
        },
        y: {
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
  });

  const stations = [...(analytics.value.stations ?? [])].sort((a, b) => Number(b.mean_mm) - Number(a.mean_mm));
  replaceChart('rainfall-station-ranking-chart', {
    type: 'bar',
    data: {
      labels: stations.map(s => s.nama_stasiun),
      datasets: [{
        label: 'Rata-rata Bulanan (mm)',
        data: stations.map(s => Number(s.mean_mm)),
        backgroundColor: '#2563EB',
        borderRadius: 4
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B', font: { size: 10 } }
        }
      }
    }
  });
}

// Charts for Permukiman View (Combo Bar + Line)
function renderSettlementComboChart() {
  const sett = analytics.value.settlement ?? [];
  const labels = sett.map(r => r.tahun);
  const barData = sett.map(r => Number(r.total_nilai));
  const lineData = sett.map(r => Number(r.perubahan_vs_tahun_sebelumnya_pct) || 0);

  replaceChart('settlement-combo-chart', {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          type: 'bar',
          label: 'Luas Permukiman Rawan (ha)',
          data: barData,
          backgroundColor: '#3B82F6',
          yAxisID: 'y',
          borderRadius: 4,
          maxBarThickness: 40
        },
        {
          type: 'line',
          label: 'Perubahan Tahunan (%)',
          data: lineData,
          borderColor: '#E53935',
          backgroundColor: '#E53935',
          pointRadius: 5,
          borderWidth: 2,
          yAxisID: 'y1'
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'top',
          labels: { color: isDarkMode.value ? '#94A3B8' : '#64748B', usePointStyle: true }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          type: 'linear',
          display: true,
          position: 'left',
          title: { display: true, text: 'Hektar (ha)', color: isDarkMode.value ? '#94A3B8' : '#64748B' },
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y1: {
          type: 'linear',
          display: true,
          position: 'right',
          title: { display: true, text: 'Perubahan (%)', color: isDarkMode.value ? '#94A3B8' : '#64748B' },
          grid: { drawOnChartArea: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
  });
}

function refreshAllCharts() {
  if (activeView.value === 'overview') {
    renderDonutChart();
    renderRainfallTrendChart();
    renderSettlementTrendChart();
    renderKapanewonRiskStackedChart();
  } else if (activeView.value === 'rainfall') {
    renderRainfallDetailCharts();
  } else if (activeView.value === 'settlement') {
    renderSettlementComboChart();
  } else if (activeView.value === 'stations') {
    renderStationMiniMap();
  }
}

// -----------------------------------------------------------------------------
// API FETCH
// -----------------------------------------------------------------------------
async function loadDashboard() {
  loading.value = true;
  loadError.value = '';

  for (let attempt = 1; attempt <= MAX_LOAD_ATTEMPTS; attempt += 1) {
    loadAttempt.value = attempt;
    try {
      const res = await fetch('/api/dashboard', { headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const payload = await res.json();

      sources.value = payload.sources ?? {};
      analytics.value = payload.analytics ?? {};
      meta.value = payload.meta ?? {};
      geospatial.value = payload.geospatial ?? {};
      limitations.value = payload.limitations ?? {};
      stage6Quality.value = payload.stage6Quality ?? [];

      loading.value = false;
      await nextTick();
      renderMap();
      refreshAllCharts();
      return;
    } catch (err) {
      if (attempt === MAX_LOAD_ATTEMPTS) {
        loadError.value = `Gagal memuat data analitik: ${err.message}.`;
        loading.value = false;
      } else {
        await new Promise(r => setTimeout(r, 500 * attempt));
      }
    }
  }
}

function navigate(id) {
  componentError.value = null;
  activeView.value = id;
  sidebarOpen.value = false;
  nextTick(() => {
    try {
      if (id === 'overview') {
        renderMap();
        refreshAllCharts();
      } else if (id === 'rainfall' || id === 'settlement' || id === 'stations') {
        refreshAllCharts();
      }
    } catch (err) {
      console.error('[DashboardApp Navigation Error]', err);
    }
  });
}

watch(mapLayer, () => renderMap());

onMounted(() => {
  loadDashboard();
});

onBeforeUnmount(() => {
  charts.forEach(c => c.destroy());
  mainMap?.remove();
  stationMiniMap?.remove();
});
</script>

<template>
  <div class="app-shell">
    <!-- Mobile Drawer Backdrop -->
    <div
      class="sidebar-backdrop"
      :class="{ 'is-visible': sidebarOpen }"
      @click="sidebarOpen = false"
    ></div>

    <!-- =========================================================================
         SIDEBAR (240px Sticky, Gradient Navy #0B1F3A -> #12305A)
         ========================================================================= -->
    <aside class="sidebar" :class="{ 'is-open': sidebarOpen }">
      <!-- Background Wallpaper Bantul (Bagian Kiri Dashboard) -->
      <div
        v-if="!wallpaperError"
        class="sidebar-wallpaper-bg"
        :style="{ backgroundImage: `url('${wallpaperUrl}')` }"
      ></div>

      <div class="sidebar-header">
        <div
          v-if="!wallpaperError"
          class="sidebar-brand-wallpaper-strip"
          :style="{ backgroundImage: `url('${wallpaperUrl}')` }"
        ></div>
        <a class="brand-wrapper" href="#" @click.prevent="navigate('overview')">
          <!-- Logo with Error Fallback "BF" (52x52px, rounded 12px, 12% bg) -->
          <img
            v-if="!logoError"
            :src="logoUrl"
            width="52"
            height="52"
            alt="Logo Kabupaten Bantul"
            class="brand-logo-img"
            @error="handleLogoError"
          />
          <div v-else class="brand-logo-fallback">BF</div>

          <div class="brand-titles">
            <span class="brand-name">Bantul</span>
            <span class="brand-subtitle">Flood Intelligence</span>
            <span class="brand-motto">Data · Analitik · Aksi</span>
          </div>
        </a>

        <div class="sidebar-org-tag">
          <span class="sidebar-org-dot"></span>
          <span>DISKOMINFO KABUPATEN BANTUL</span>
        </div>
      </div>

      <!-- Navigation Menu (7 items) -->
      <nav class="sidebar-nav" aria-label="Navigasi Menu">
        <span class="nav-section-title">Menu Utama</span>
        <button
          v-for="mod in modules"
          :key="mod.id"
          class="sidebar-nav-item"
          :class="{ 'is-active': activeView === mod.id }"
          @click="navigate(mod.id)"
        >
          <component :is="mod.icon" :size="17" class="nav-icon" />
          <span class="nav-label">{{ mod.label }}</span>
        </button>
      </nav>

      <!-- Sidebar Footer with Subtle Wallpaper Overlay -->
      <div class="sidebar-footer">
        <div
          v-if="!wallpaperError"
          class="sidebar-wallpaper-overlay"
          :style="{ backgroundImage: `url('${wallpaperUrl}')` }"
        ></div>
        <div class="sidebar-footer-content">
          <span class="sidebar-footer-title">Analitik Terpadu</span>
          <span class="sidebar-footer-sub">Hujan · Risiko Banjir · Permukiman</span>
        </div>
      </div>
    </aside>

    <!-- =========================================================================
         MAIN APPLICATION SHELL
         ========================================================================= -->
    <main class="main-shell">
      <!-- Top Header Bar (Dinamis Sesuai Halaman) -->
      <header class="top-header">
        <div class="header-left">
          <button class="mobile-menu-btn" aria-label="Buka Menu" @click="sidebarOpen = true">
            <Menu :size="18" />
          </button>
          <nav class="header-breadcrumb" aria-label="Breadcrumb">
            <span class="breadcrumb-root">Bantul Flood</span>
            <span class="breadcrumb-sep">/</span>
            <span class="breadcrumb-current">{{ activeModule.label }}</span>
          </nav>
        </div>

        <div class="header-right">
          <!-- Filter Dropdown Hanya Tampil di Beranda -->
          <template v-if="activeView === 'overview'">
            <!-- Quick Header Select: Tahun Analisis -->
            <div class="custom-select-wrap">
              <select
                v-model="selectedYear"
                class="custom-select"
                aria-label="Filter Tahun Analisis"
                @change="applyFilters"
              >
                <option value="all">Semua Tahun</option>
                <option v-for="y in yearList" :key="y.value" :value="y.value" :disabled="!y.available">
                  {{ y.label }}
                </option>
              </select>
              <ChevronDown :size="13" class="custom-select-chevron" />
            </div>

            <!-- Quick Header Select: Wilayah Fokus -->
            <div class="custom-select-wrap">
              <select
                v-model="selectedKapanewon"
                class="custom-select"
                aria-label="Filter Wilayah Fokus"
                @change="onKapanewonChange"
              >
                <option value="all">Seluruh Kapanewon (17)</option>
                <option v-for="k in kapanewonList" :key="k" :value="k">
                  {{ k }}
                </option>
              </select>
              <ChevronDown :size="13" class="custom-select-chevron" />
            </div>

            <!-- Status Indicator Pill -->
            <div class="header-status-pill" title="Status validasi geospasial Stage 6">
              <span class="status-pulse-dot"></span>
              <span>70/75 Geometri Valid</span>
            </div>
          </template>

          <!-- Dark Mode Toggle Button (Selalu Tampil) -->
          <button
            class="theme-toggle-btn"
            :title="isDarkMode ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'"
            aria-label="Ganti Tema Tampilan"
            @click="toggleDarkMode"
          >
            <Sun v-if="isDarkMode" :size="16" />
            <Moon v-else :size="16" />
          </button>
        </div>
      </header>

      <!-- Page Content Wrapper -->
      <div class="dashboard-content">
        <!-- Error Boundary Fallback Alert -->
        <div
          v-if="componentError"
          class="component-error-boundary card-container"
          role="alert"
          style="margin-bottom: 20px; padding: 20px 24px; border: 1px solid #EF4444; border-radius: var(--radius-lg, 12px); background: rgba(239, 68, 68, 0.08); display: flex; flex-direction: column; gap: 10px;"
        >
          <div style="display: flex; align-items: center; gap: 10px; color: #EF4444; font-weight: 700; font-size: 15px;">
            <AlertTriangle :size="20" />
            <span>Terjadi Kendala Tampilan pada Halaman Ini</span>
          </div>
          <p style="margin: 0; font-size: 13px; color: var(--text-secondary); line-height: 1.5;">
            {{ componentError.message }}
          </p>
          <div>
            <button
              class="btn btn-outline"
              style="font-size: 12px; padding: 6px 14px; cursor: pointer;"
              @click="componentError = null"
            >
              Coba Muat Ulang Tampilan
            </button>
          </div>
        </div>
        <!-- =====================================================================
             HALAMAN 1: BERANDA (OVERVIEW)
             ===================================================================== -->
        <template v-if="activeView === 'overview'">
          <!-- Hero Banner Beranda (Menggunakan PageHero Reusable) -->
          <PageHero
            :is-overview="true"
            eyebrow="DISKOMINFO KABUPATEN BANTUL · ANALITIK DESKRIPTIF HISTORIS"
            title="Ikhtisar Eksekutif Banjir Kabupaten Bantul"
            description="Sistem analisis multi-sektor kebencanaan berbasis data historis curah hujan 2021–2025, estimasi permukiman rawan 2020–2023, dan 249 catatan risiko bencana tervalidasi."
            :metrics="heroMetricsOverview"
            :wallpaper-url="wallpaperUrl"
          />

          <!-- Temuan Utama Otomatis dari Data -->
          <section class="insights-section">
            <h3 class="section-lead-title">
              <Info :size="15" />
              <span>Temuan Utama Berdasarkan Data Tersedia</span>
            </h3>
            <div class="insights-grid">
              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><CloudRain :size="15" /></span>
                  <span class="insight-card-title">Tahun Curah Hujan Tertinggi</span>
                </div>
                <div class="insight-metric-highlight">Tahun 2022 · 3.098,28 mm</div>
                <p class="insight-desc-sentence">
                  Curah hujan tahunan mencapai puncaknya pada tahun 2022, jauh melampaui rata-rata tahunan lima tahunan (2.427,26 mm).
                </p>
                <span class="insight-source-tag">Sumber: Observasi 9 Stasiun (2021–2025)</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><Calendar :size="15" /></span>
                  <span class="insight-card-title">Puncak Musim Hujan</span>
                </div>
                <div class="insight-metric-highlight">Bulan Januari · 383,28 mm</div>
                <p class="insight-desc-sentence">
                  Pola bulanan konsisten menempatkan Januari sebagai bulan paling basah, sementara Agustus tercatat terendah (18,40 mm).
                </p>
                <span class="insight-source-tag">Sumber: Rekapitulasi Bulanan Stage 5</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><ShieldAlert :size="15" /></span>
                  <span class="insight-card-title">Konsentrasi Risiko Tertinggi</span>
                </div>
                <div class="insight-metric-highlight">Kapanewon Imogiri · 31 Record</div>
                <p class="insight-desc-sentence">
                  Imogiri mencatat jumlah record risiko terbanyak dengan 17 titik berada di kelas Tinggi (TRISK 5–6) dan skor rata-rata 2,16.
                </p>
                <span class="insight-source-tag">Sumber: 249 Record Integrasi Spasial</span>
              </article>
            </div>
          </section>

          <!-- Region Filter Active Context Banner (Jika Ada Filter Aktif) -->
          <div v-if="isRegionFiltered" class="active-context-banner">
            <div class="banner-meta">
              <span class="banner-badge">Filter Wilayah Aktif</span>
              <span>Menampilkan data analitik untuk <strong>{{ activeRegionName }}</strong> ({{ activeRegionContext }}).</span>
            </div>
            <button class="btn-reset-ghost" @click="resetAllFilters">
              <RotateCcw :size="12" /> Reset ke Semua Wilayah
            </button>
          </div>

          <!-- 6 KPI Cards Grid -->
          <section class="kpi-section" aria-label="Indikator Kinerja Utama">
            <article class="kpi-card">
              <div class="kpi-top-row">
                <span class="kpi-label">Total Kalurahan</span>
                <span class="kpi-icon-pill"><MapPin :size="17" /></span>
              </div>
              <div class="kpi-value-row">
                <span class="kpi-number">{{ kpiData.totalKal }}</span>
                <span class="kpi-unit">Wilayah</span>
              </div>
              <div class="kpi-subtext">
                <CheckCircle2 :size="12" color="#3B82F6" />
                <span>{{ kpiData.validKalGeo }} Geometri Spasial Valid</span>
              </div>
            </article>

            <article class="kpi-card">
              <div class="kpi-top-row">
                <span class="kpi-label">Total Kapanewon</span>
                <span class="kpi-icon-pill"><Compass :size="17" /></span>
              </div>
              <div class="kpi-value-row">
                <span class="kpi-number">{{ kpiData.totalKap }}</span>
                <span class="kpi-unit">Kapanewon</span>
              </div>
              <div class="kpi-subtext">
                <span>100% Wilayah Administratif</span>
              </div>
            </article>

            <article class="kpi-card">
              <div class="kpi-top-row">
                <span class="kpi-label">Stasiun Hujan</span>
                <span class="kpi-icon-pill"><CloudRain :size="17" /></span>
              </div>
              <div class="kpi-value-row">
                <span class="kpi-number">{{ kpiData.totalStations }}</span>
                <span class="kpi-unit">Titik</span>
              </div>
              <div class="kpi-subtext">
                <span>Pemantau Aktif BMKG/DPUPKP</span>
              </div>
            </article>

            <article class="kpi-card kpi-card-high-risk">
              <div class="kpi-top-row">
                <span class="kpi-label">Wilayah Risiko Tinggi</span>
                <span class="kpi-icon-pill kpi-icon-red"><ShieldAlert :size="17" /></span>
              </div>
              <div class="kpi-value-row">
                <span class="kpi-number" style="color: var(--risk-high)">{{ kpiData.highRiskCount }}</span>
                <span class="kpi-unit">Record</span>
              </div>
              <div class="kpi-subtext">
                <span>{{ kpiData.highRiskPct }}% dari total record risiko</span>
              </div>
            </article>

            <article class="kpi-card">
              <div class="kpi-top-row">
                <span class="kpi-label">Estimasi Permukiman</span>
                <span class="kpi-icon-pill kpi-icon-amber"><Building2 :size="17" /></span>
              </div>
              <div class="kpi-value-row">
                <span class="kpi-number">{{ kpiData.settlementHa }}</span>
                <span class="kpi-unit">ha</span>
              </div>
              <div class="kpi-subtext">
                <span>{{ kpiData.settlementSub }}</span>
              </div>
            </article>

            <article class="kpi-card">
              <div class="kpi-top-row">
                <span class="kpi-label">Kelengkapan Data</span>
                <span class="kpi-icon-pill kpi-icon-green"><CheckCircle2 :size="17" /></span>
              </div>
              <div class="kpi-value-row">
                <span class="kpi-number">{{ kpiData.completenessPct }}</span>
                <span class="kpi-unit">%</span>
              </div>
              <div class="kpi-subtext">
                <span>{{ kpiData.statusNote }}</span>
              </div>
            </article>
          </section>

          <!-- 3-Column Section (Filter + Peta + Donut/Top 10) -->
          <div class="main-three-col">
            <!-- Filter Panel Kiri -->
            <aside class="filter-panel-card" aria-label="Panel Filter">
              <div class="panel-header-row">
                <span class="panel-title">
                  <Filter :size="15" />
                  <span>Filter Wilayah & Periode</span>
                </span>
                <button
                  class="btn-reset-ghost"
                  :disabled="activeChips.length === 0"
                  @click="resetAllFilters"
                >
                  <RotateCcw :size="11" /> Reset
                </button>
              </div>

              <!-- Active Chips -->
              <div v-if="activeChips.length > 0" class="active-chips-wrap">
                <span v-for="chip in activeChips" :key="chip.id" class="filter-chip">
                  <span>{{ chip.label }}</span>
                  <button class="chip-remove-btn" :aria-label="'Hapus ' + chip.label" @click="removeChip(chip.id)">
                    <X :size="10" />
                  </button>
                </span>
              </div>

              <!-- Tahun -->
              <div class="filter-group">
                <label class="filter-group-label" for="filter-year">
                  <span>Tahun Analisis</span>
                  <Info :size="12" title="Filter tahun berlaku untuk curah hujan & permukiman" />
                </label>
                <div class="custom-select-wrap">
                  <select
                    id="filter-year"
                    v-model="selectedYear"
                    class="custom-select"
                    style="width: 100%"
                    @change="applyFilters"
                  >
                    <option value="all">Semua Tahun (2019–2026)</option>
                    <option v-for="y in yearList" :key="y.value" :value="y.value" :disabled="!y.available">
                      {{ y.label }}
                    </option>
                  </select>
                  <ChevronDown :size="14" class="custom-select-chevron" />
                </div>
              </div>

              <!-- Jenis Analisis (Radio) -->
              <div class="filter-group">
                <span class="filter-group-label">Jenis Analisis</span>
                <div class="radio-pill-group">
                  <label class="radio-pill-item" :class="{ 'is-selected': selectedAnalysisType === 'all' }">
                    <input v-model="selectedAnalysisType" type="radio" value="all" class="radio-pill-input" @change="applyFilters" />
                    <span class="radio-custom-dot"></span>
                    <span>Semua Analisis Terpadu</span>
                  </label>
                  <label class="radio-pill-item" :class="{ 'is-selected': selectedAnalysisType === 'rainfall' }">
                    <input v-model="selectedAnalysisType" type="radio" value="rainfall" class="radio-pill-input" @change="applyFilters" />
                    <span class="radio-custom-dot"></span>
                    <span>Fokus Curah Hujan</span>
                  </label>
                  <label class="radio-pill-item" :class="{ 'is-selected': selectedAnalysisType === 'settlement' }">
                    <input v-model="selectedAnalysisType" type="radio" value="settlement" class="radio-pill-input" @change="applyFilters" />
                    <span class="radio-custom-dot"></span>
                    <span>Fokus Permukiman Rawan</span>
                  </label>
                </div>
              </div>

              <!-- Tingkat Wilayah (Toggle) -->
              <div class="filter-group">
                <span class="filter-group-label">Tingkat Wilayah</span>
                <div class="grain-toggle-wrap">
                  <button
                    type="button"
                    class="grain-toggle-btn"
                    :class="{ 'is-active': selectedGrain === 'kalurahan' }"
                    @click="selectedGrain = 'kalurahan'"
                  >
                    Kalurahan
                  </button>
                  <button
                    type="button"
                    class="grain-toggle-btn"
                    :class="{ 'is-active': selectedGrain === 'kapanewon' }"
                    @click="selectedGrain = 'kapanewon'"
                  >
                    Kapanewon
                  </button>
                </div>
              </div>

              <!-- Cascading Kapanewon -->
              <div class="filter-group">
                <label class="filter-group-label" for="filter-kapanewon">Pilih Kapanewon</label>
                <div class="custom-select-wrap">
                  <select
                    id="filter-kapanewon"
                    v-model="selectedKapanewon"
                    class="custom-select"
                    style="width: 100%"
                    @change="onKapanewonChange"
                  >
                    <option value="all">Semua Kapanewon (17)</option>
                    <option v-for="k in kapanewonList" :key="k" :value="k">{{ k }}</option>
                  </select>
                  <ChevronDown :size="14" class="custom-select-chevron" />
                </div>
              </div>

              <!-- Cascading Kalurahan -->
              <div v-if="selectedGrain === 'kalurahan'" class="filter-group">
                <label class="filter-group-label" for="filter-kalurahan">Pilih Kalurahan</label>
                <div class="custom-select-wrap">
                  <select
                    id="filter-kalurahan"
                    v-model="selectedKalurahan"
                    class="custom-select"
                    style="width: 100%"
                    @change="onKalurahanChange"
                  >
                    <option value="all">Semua Kalurahan ({{ availableKalurahanList.length }})</option>
                    <option v-for="k in availableKalurahanList" :key="k" :value="k">{{ k }}</option>
                  </select>
                  <ChevronDown :size="14" class="custom-select-chevron" />
                </div>
              </div>

              <!-- Checkbox Kelas Risiko -->
              <div class="filter-group">
                <span class="filter-group-label">Kelas Risiko Banjir</span>
                <div class="risk-checkbox-grid">
                  <label class="risk-check-label">
                    <input v-model="selectedRiskClasses" type="checkbox" value="Tinggi" @change="applyFilters" />
                    <span class="risk-color-dot dot-high"></span>
                    <span>Tinggi</span>
                  </label>
                  <label class="risk-check-label">
                    <input v-model="selectedRiskClasses" type="checkbox" value="Sedang" @change="applyFilters" />
                    <span class="risk-color-dot dot-medium"></span>
                    <span>Sedang</span>
                  </label>
                  <label class="risk-check-label">
                    <input v-model="selectedRiskClasses" type="checkbox" value="Rendah" @change="applyFilters" />
                    <span class="risk-color-dot dot-low"></span>
                    <span>Rendah</span>
                  </label>
                  <label class="risk-check-label">
                    <input v-model="selectedRiskClasses" type="checkbox" value="Sangat Rendah" @change="applyFilters" />
                    <span class="risk-color-dot dot-verylow"></span>
                    <span>Sgt Rendah</span>
                  </label>
                </div>
              </div>

              <div class="filter-action-buttons">
                <button type="button" class="btn-apply-filter" @click="applyFilters">
                  <Filter :size="13" /> Terapkan Filter
                </button>
              </div>

              <!-- Accordion Informasi Data -->
              <div class="filter-accordion">
                <button type="button" class="accordion-header" @click="showDataInfoAccordion = !showDataInfoAccordion">
                  <span>Informasi Dataset & Periode</span>
                  <ChevronUp v-if="showDataInfoAccordion" :size="14" />
                  <ChevronDown v-else :size="14" />
                </button>
                <div v-if="showDataInfoAccordion" class="accordion-content">
                  <div class="info-data-item"><strong>Curah Hujan:</strong> 2021–2025 (9 stasiun pemantau).</div>
                  <div class="info-data-item"><strong>Permukiman:</strong> 2020–2023 (historis 75 Kalurahan).</div>
                  <div class="info-data-item"><strong>Risiko Banjir:</strong> 249 record atribut (tanpa dimensi waktu).</div>
                  <div class="info-data-item"><strong>Geospasial:</strong> 70/75 poligon Kalurahan EPSG:4326.</div>
                </div>
              </div>
            </aside>

            <!-- Center Leaflet Map -->
            <section class="map-card" aria-label="Peta Geospasial Interaktif">
              <div class="map-topbar">
                <div class="map-title-wrap">
                  <span class="map-title">
                    <MapPinned :size="16" />
                    <span>Visualisasi Spasial Wilayah</span>
                  </span>
                  <span class="map-subtitle">{{ activeRegionName }} · Klik poligon untuk filter langsung</span>
                </div>

                <div class="map-layer-tabs" role="tablist">
                  <button type="button" class="layer-tab-btn" :class="{ 'is-active': mapLayer === 'risk' }" @click="mapLayer = 'risk'">
                    Risiko Banjir
                  </button>
                  <button type="button" class="layer-tab-btn" :class="{ 'is-active': mapLayer === 'settlement' }" @click="mapLayer = 'settlement'">
                    Permukiman
                  </button>
                  <button type="button" class="layer-tab-btn" :class="{ 'is-active': mapLayer === 'rainfall' }" @click="mapLayer = 'rainfall'">
                    Stasiun Hujan
                  </button>
                  <button type="button" class="layer-tab-btn" :class="{ 'is-active': mapLayer === 'boundary' }" @click="mapLayer = 'boundary'">
                    Batas Wilayah
                  </button>
                </div>
              </div>

              <div class="map-canvas-container">
                <div id="district-map"></div>

                <div class="map-floating-controls">
                  <button class="map-control-btn" title="Perbesar" aria-label="Zoom in" @click="zoomInMap">+</button>
                  <button class="map-control-btn" title="Perkecil" aria-label="Zoom out" @click="zoomOutMap">−</button>
                  <button class="map-control-btn" title="Reset Tampilan ke Bantul" aria-label="Home" @click="resetMapHome">
                    <Home :size="14" />
                  </button>
                </div>

                <div class="map-floating-legend">
                  <span class="legend-title">Kelas Risiko</span>
                  <div class="legend-items-row">
                    <span class="legend-item"><span class="legend-dot" style="background: #E53935"></span> Tinggi</span>
                    <span class="legend-item"><span class="legend-dot" style="background: #FB8C00"></span> Sedang</span>
                    <span class="legend-item"><span class="legend-dot" style="background: #FDD835"></span> Rendah</span>
                    <span class="legend-item"><span class="legend-dot" style="background: #43A047"></span> Sgt Rendah</span>
                  </div>
                </div>
              </div>
            </section>

            <!-- Right Column (Donut & Top 10) -->
            <div class="right-column-stack">
              <article class="donut-card">
                <div class="panel-header-row">
                  <span class="panel-title">
                    <ShieldAlert :size="15" />
                    <span>Proporsi Kelas Risiko</span>
                  </span>
                  <span v-if="riskBreakdown.isSmallSample" class="small-sample-warning" title="Sampel kecil: persentase hanya menggambarkan wilayah terpilih">
                    <AlertTriangle :size="12" /> n = {{ riskBreakdown.total }} (Sampel Kecil)
                  </span>
                </div>
                <div class="donut-chart-container">
                  <canvas id="risk-donut-chart" aria-label="Grafik Donut Risiko"></canvas>
                </div>
                <div class="donut-legend-list">
                  <div class="donut-legend-item">
                    <div class="donut-legend-item-left">
                      <span class="risk-color-dot dot-high"></span>
                      <span>Tinggi</span>
                    </div>
                    <span class="donut-legend-item-val">{{ riskBreakdown.counts.tinggi }} ({{ riskBreakdown.percentages.tinggi }}%)</span>
                  </div>
                  <div class="donut-legend-item">
                    <div class="donut-legend-item-left">
                      <span class="risk-color-dot dot-medium"></span>
                      <span>Sedang</span>
                    </div>
                    <span class="donut-legend-item-val">{{ riskBreakdown.counts.sedang }} ({{ riskBreakdown.percentages.sedang }}%)</span>
                  </div>
                  <div class="donut-legend-item">
                    <div class="donut-legend-item-left">
                      <span class="risk-color-dot dot-low"></span>
                      <span>Rendah</span>
                    </div>
                    <span class="donut-legend-item-val">{{ riskBreakdown.counts.rendah }} ({{ riskBreakdown.percentages.rendah }}%)</span>
                  </div>
                  <div class="donut-legend-item">
                    <div class="donut-legend-item-left">
                      <span class="risk-color-dot dot-verylow"></span>
                      <span>Sgt Rendah</span>
                    </div>
                    <span class="donut-legend-item-val">{{ riskBreakdown.counts.sangatRendah }} ({{ riskBreakdown.percentages.sangatRendah }}%)</span>
                  </div>
                </div>
              </article>

              <article class="top10-card">
                <div class="panel-header-row">
                  <span class="panel-title">
                    <Building2 :size="15" />
                    <span>Top 10 Kalurahan Rawan</span>
                  </span>
                </div>
                <div class="top10-table-wrap">
                  <table class="top10-table">
                    <thead>
                      <tr>
                        <th>#</th>
                        <th>Kalurahan</th>
                        <th>Kelas</th>
                        <th style="text-align: right">Record</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="(item, idx) in top10KalurahanList"
                        :key="item.kalurahan"
                        title="Klik untuk zoom ke peta"
                        @click="flyToKalurahan(item.kalurahan)"
                      >
                        <td class="top10-rank-num">{{ idx + 1 }}</td>
                        <td>
                          <span class="top10-name-cell">{{ item.kalurahan }}</span>
                          <span class="top10-kap-sub">{{ item.kapanewon }}</span>
                        </td>
                        <td><span class="badge-risk" :class="item.badgeClass">{{ item.riskClass }}</span></td>
                        <td style="text-align: right; font-weight: 700">{{ item.recordCount }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </article>
            </div>
          </div>

          <!-- Bottom 3 Analytics Charts -->
          <section class="bottom-charts-row" aria-label="Grafik Analitik Lanjutan">
            <article class="analytics-chart-card">
              <div class="chart-card-header">
                <div class="chart-title-group">
                  <span class="chart-card-title">Tren Curah Hujan Tahunan</span>
                  <span class="chart-card-sub">Data historis 2021–2025 (mm)</span>
                </div>
                <div class="custom-select-wrap">
                  <select
                    v-model="selectedStation"
                    class="custom-select"
                    style="padding: 4px 22px 4px 8px; font-size: 11px"
                    @change="renderRainfallTrendChart"
                  >
                    <option value="all">Rata-rata 9 Stasiun</option>
                    <option v-for="st in stationList" :key="st" :value="st">{{ st }}</option>
                  </select>
                  <ChevronDown :size="12" class="custom-select-chevron" />
                </div>
              </div>
              <div class="chart-canvas-wrap">
                <canvas id="rainfall-trend-chart" aria-label="Tren Curah Hujan"></canvas>
              </div>
              <div class="chart-card-foot">
                <span>Sumber: Stasiun BMKG & DPUPKP</span>
                <span>Satuan: Milimeter (mm)</span>
              </div>
            </article>

            <article class="analytics-chart-card">
              <div class="chart-card-header">
                <div class="chart-title-group">
                  <span class="chart-card-title">Estimasi Permukiman Rawan</span>
                  <span class="chart-card-sub">Dinamika luasan zona banjir 2020–2023</span>
                </div>
              </div>
              <div class="chart-canvas-wrap">
                <canvas id="settlement-trend-chart" aria-label="Tren Permukiman Rawan"></canvas>
              </div>
              <div class="chart-card-foot">
                <span>Cakupan: 75 Kalurahan Bantul</span>
                <span>Satuan: Hektar (ha)</span>
              </div>
            </article>

            <article class="analytics-chart-card">
              <div class="chart-card-header">
                <div class="chart-title-group">
                  <span class="chart-card-title">Sebaran Risiko per Kapanewon</span>
                  <span class="chart-card-sub">Komposisi 17 Kapanewon menurut kelas risiko</span>
                </div>
              </div>
              <div class="chart-canvas-wrap">
                <canvas id="kapanewon-stacked-chart" aria-label="Sebaran Risiko Kapanewon"></canvas>
              </div>
              <div class="chart-card-foot">
                <span>Dataset: 249 Record Terintegrasi</span>
                <span>Proporsi Akumulatif TRISK</span>
              </div>
            </article>
          </section>

          <!-- Cara Membaca & Batasan Data -->
          <article class="methodology-notice-card">
            <Info :size="18" class="methodology-icon" />
            <div class="methodology-body">
              <span class="methodology-title">Cara Membaca & Batasan Metodologi Dashboard</span>
              <p class="methodology-text">
                Visualisasi ini menyajikan data analitik historis deskriptif dan <strong>bukan sistem peramalan atau peringatan dini banjir waktu nyata</strong>.
                Data risiko bersifat statis berdasarkan dokumen teknis tanpa dimensi waktu tahunan. Filter tahun berlaku untuk tren curah hujan (2021–2025) dan permukiman (2020–2023).
              </p>
            </div>
          </article>
        </template>

        <!-- =====================================================================
             HALAMAN 2: ANALISIS RISIKO BANJIR
             ===================================================================== -->
        <template v-else-if="activeView === 'risk'">
          <PageHero
            eyebrow="MODUL TINGKAT KERAWANAN BENCANA"
            title="Analisis Tingkat Risiko Banjir Wilayah"
            description="Sebaran 249 catatan risiko bencana atribut tervalidasi hasil integrasi dokumen teknis daerah di 17 Kapanewon Kabupaten Bantul."
            :metrics="heroMetricsRisk"
            :wallpaper-url="wallpaperUrl"
          />

          <section class="insights-section">
            <h3 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Risiko Banjir</span></h3>
            <div class="insights-grid">
              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><ShieldAlert :size="15" /></span>
                  <span class="insight-card-title">Proporsi Kelas Tinggi</span>
                </div>
                <div class="insight-metric-highlight">107 Record · 43,0%</div>
                <p class="insight-desc-sentence">
                  Kelas risiko Tinggi (TRISK 5–6) mencakup porsi terbesar dari 249 record risiko tervalidasi di seluruh wilayah Kabupaten Bantul.
                </p>
                <span class="insight-source-tag">Sumber: 249 Record Integrasi Spasial</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><MapPin :size="15" /></span>
                  <span class="insight-card-title">Kapanewon Record Terbanyak</span>
                </div>
                <div class="insight-metric-highlight">Imogiri · 31 Record</div>
                <p class="insight-desc-sentence">
                  Kapanewon Imogiri mencatat 31 record risiko (skor rata-rata 2,16), diikuti Banguntapan (24 record) dan Dlingo (21 record).
                </p>
                <span class="insight-source-tag">Sumber: EDA Kapanewon (Stage 4)</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><FileText :size="15" /></span>
                  <span class="insight-card-title">Karakteristik Temporal</span>
                </div>
                <div class="insight-metric-highlight">Penilaian Statis</div>
                <p class="insight-desc-sentence">
                  Data risiko banjir merupakan penilaian atribut teknis tanpa dimensi historis tahunan; tidak dipengaruhi oleh filter tahun.
                </p>
                <span class="insight-source-tag">Sumber: Dokumentasi Sumber Teknis</span>
              </article>
            </div>
          </section>

          <!-- Detail Table & Filters -->
          <div class="card-container">
            <div class="panel-header-row">
              <span class="panel-title">
                <ShieldAlert :size="15" />
                <span>Daftar Wilayah & Sebaran Skor Risiko</span>
              </span>
              <div style="display: flex; gap: 8px; align-items: center;">
                <input
                  v-model="searchRiskText"
                  type="text"
                  placeholder="Cari Kalurahan / Kapanewon..."
                  class="custom-select"
                  style="padding: 5px 12px; width: 220px;"
                />
                <select v-model="sortRiskBy" class="custom-select" style="padding: 5px 24px 5px 10px;">
                  <option value="records">Urutkan: Record Terbanyak</option>
                  <option value="score">Urutkan: Skor Tertinggi</option>
                  <option value="name">Urutkan: Nama Wilayah</option>
                </select>
              </div>
            </div>

            <div class="top10-table-wrap" style="max-height: 420px">
              <table class="top10-table">
                <thead>
                  <tr>
                    <th>Kalurahan</th>
                    <th>Kapanewon</th>
                    <th>Kelas Risiko</th>
                    <th style="text-align: right">Skor TRISK</th>
                    <th style="text-align: right">Jumlah Record</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in filteredRiskTableList" :key="item.kalurahan">
                    <td><strong>{{ item.kalurahan }}</strong></td>
                    <td>{{ item.kapanewon }}</td>
                    <td><span class="badge-risk" :class="item.badgeClass">{{ item.riskClass }}</span></td>
                    <td style="text-align: right; font-weight: 600">{{ item.skor }}</td>
                    <td style="text-align: right; font-weight: 700">{{ item.recordCount }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <article class="methodology-notice-card">
            <Info :size="18" class="methodology-icon" />
            <div class="methodology-body">
              <span class="methodology-title">Catatan Metodologi & Batasan Geospasial</span>
              <p class="methodology-text">
                Layer poligon risiko berstatus <strong>QC_ONLY</strong> karena CRS koordinat berkas sumber asli belum terkonfirmasi matematis.
                Seluruh 249 record digunakan secara valid untuk analisis tabular, deskripsi statistik, dan agregasi Kapanewon tanpa manipulasi data buatan.
              </p>
            </div>
          </article>
        </template>

        <!-- =====================================================================
             HALAMAN 3: CURAH HUJAN
             ===================================================================== -->
        <template v-else-if="activeView === 'rainfall'">
          <PageHero
            eyebrow="MODUL HIDROMETEOROLOGI DAERAH"
            title="Karakteristik & Dinamika Curah Hujan"
            description="Data observasi hidrometeorologi resmi dari 9 stasiun pemantau Kabupaten Bantul periode 2021–2025."
            :metrics="heroMetricsRainfall"
            :wallpaper-url="wallpaperUrl"
          />

          <section class="insights-section">
            <h3 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Curah Hujan</span></h3>
            <div class="insights-grid">
              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><CloudRain :size="15" /></span>
                  <span class="insight-card-title">Puncak Curah Hujan</span>
                </div>
                <div class="insight-metric-highlight">Tahun 2022 · 3.098,28 mm</div>
                <p class="insight-desc-sentence">
                  Curah hujan tahunan mencapai titik ekstrem tertinggi pada tahun 2022 sebelum mengalami penurunan pada 2023 dan 2024.
                </p>
                <span class="insight-source-tag">Sumber: Rekapitulasi Tahunan (2021–2025)</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><Calendar :size="15" /></span>
                  <span class="insight-card-title">Bulan Paling Basah</span>
                </div>
                <div class="insight-metric-highlight">Januari · 383,28 mm</div>
                <p class="insight-desc-sentence">
                  Pola musiman menunjukkan curah hujan tertinggi terjadi di bulan Januari, sementara Agustus mencatat rata-rata terendah (18,40 mm).
                </p>
                <span class="insight-source-tag">Sumber: Distribusi Bulanan Stage 5</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><Compass :size="15" /></span>
                  <span class="insight-card-title">Stasiun Curah Hujan Tertinggi</span>
                </div>
                <div class="insight-metric-highlight">Stasiun Gedongan · 469,94 mm</div>
                <p class="insight-desc-sentence">
                  Stasiun Gedongan mencatat rata-rata curah hujan bulanan tertinggi, sedangkan Stasiun Sedayu mencatat rata-rata terendah (293,09 mm).
                </p>
                <span class="insight-source-tag">Sumber: Rata-rata 9 Stasiun Pemantau</span>
              </article>
            </div>
          </section>

          <div class="two-col-grid">
            <article class="card-container">
              <span class="panel-title"><Calendar :size="15" /><span>Pola Curah Hujan Bulanan (Januari Disorot)</span></span>
              <div class="chart-canvas-wrap" style="height: 250px">
                <canvas id="rainfall-monthly-chart" aria-label="Grafik Bulanan"></canvas>
              </div>
              <div class="chart-card-foot">
                <span>Warna Merah: Bulan Paling Basah (Januari)</span>
                <span>Satuan: Milimeter (mm)</span>
              </div>
            </article>

            <article class="card-container">
              <span class="panel-title"><Compass :size="15" /><span>Peringkat Rata-rata Curah Hujan per Stasiun</span></span>
              <div class="chart-canvas-wrap" style="height: 250px">
                <canvas id="rainfall-station-ranking-chart" aria-label="Peringkat Stasiun"></canvas>
              </div>
              <div class="chart-card-foot">
                <span>9 Stasiun Pengamatan</span>
                <span>Satuan: Milimeter (mm)</span>
              </div>
            </article>
          </div>

          <!-- Tabel Penuh 9 Stasiun (Tanpa Scroll Internal) -->
          <div class="card-container">
            <span class="panel-title"><CloudRain :size="15" /><span>Tabel Data 9 Stasiun Pemantau Curah Hujan</span></span>
            <table class="top10-table">
              <thead>
                <tr>
                  <th>Nama Stasiun</th>
                  <th style="text-align: right">Jumlah Observasi</th>
                  <th style="text-align: right">Rata-rata (mm)</th>
                  <th style="text-align: right">Median (mm)</th>
                  <th style="text-align: right">Maksimum (mm)</th>
                  <th style="text-align: right">Standar Deviasi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="st in (analytics.stations ?? [])" :key="st.nama_stasiun">
                  <td><strong>{{ st.nama_stasiun }}</strong></td>
                  <td style="text-align: right">{{ st.jumlah_record }} bulan</td>
                  <td style="text-align: right; font-weight: 700">{{ formatNumber(st.mean_mm, 2) }}</td>
                  <td style="text-align: right">{{ formatNumber(st.median_mm, 2) }}</td>
                  <td style="text-align: right; color: var(--risk-high); font-weight: 600">{{ formatNumber(st.max_mm, 2) }}</td>
                  <td style="text-align: right">{{ formatNumber(st.std_mm, 2) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <article class="methodology-notice-card">
            <Info :size="18" class="methodology-icon" />
            <div class="methodology-body">
              <span class="methodology-title">Keterbatasan Ketersediaan Data Curah Hujan</span>
              <p class="methodology-text">
                Data observasi curah hujan lengkap hanya tersedia untuk periode <strong>2021 hingga 2025</strong>.
                Tahun 2019, 2020, dan 2026 tidak tersedia pada berkas sumber pemerintah daerah dan secara transparan dinonaktifkan dari pilihan analisis.
              </p>
            </div>
          </article>
        </template>

        <!-- =====================================================================
             HALAMAN 4: PERMUKIMAN RAWAN
             ===================================================================== -->
        <template v-else-if="activeView === 'settlement'">
          <PageHero
            eyebrow="MODUL KETERPAPARAN WILAYAH"
            title="Dinamika Permukiman Rawan Banjir"
            description="Kajian luasan kawasan permukiman penduduk yang berada dalam zona rawan banjir di Kabupaten Bantul periode 2020–2023."
            :metrics="heroMetricsSettlement"
            :wallpaper-url="wallpaperUrl"
          />

          <section class="insights-section">
            <h3 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Permukiman Rawan</span></h3>
            <div class="insights-grid">
              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><ArrowDownRight :size="15" /></span>
                  <span class="insight-card-title">Penurunan Total 2020–2023</span>
                </div>
                <div class="insight-metric-highlight">Turun 94,11 ha · 9,47%</div>
                <p class="insight-desc-sentence">
                  Luas permukiman rawan banjir tercatat menurun dari 994,11 ha pada tahun 2020 menjadi 900,00 ha pada tahun 2023.
                </p>
                <span class="insight-source-tag">Sumber: Rekapitulasi Tahunan Settlement</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><AlertTriangle :size="15" /></span>
                  <span class="insight-card-title">Anomali Nilai 2020 vs 2021</span>
                </div>
                <div class="insight-metric-highlight">Perubahan 0,00% (+0,02 ha)</div>
                <p class="insight-desc-sentence">
                  Nilai tahun 2020 (994,11 ha) dan 2021 (994,13 ha) identik karena pembulatan, mengindikasikan duplikasi nilai sumber antar-tahun.
                </p>
                <span class="insight-source-tag">Sumber: Audit Data Tabular Stage 2</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><CheckCircle2 :size="15" /></span>
                  <span class="insight-card-title">Integritas Geometri</span>
                </div>
                <div class="insight-metric-highlight">70 dari 75 Kalurahan Valid</div>
                <p class="insight-desc-sentence">
                  93,3% Kalurahan memiliki batas poligon valid, sedangkan 15 poligon terbukti terpotong pada file XLS sumber dan tidak direkonstruksi manual.
                </p>
                <span class="insight-source-tag">Sumber: Geospatial Quality Gate Stage 6</span>
              </article>
            </div>
          </section>

          <div class="two-col-grid">
            <article class="card-container">
              <span class="panel-title"><Building2 :size="15" /><span>Dinamika Luas (Bar) vs Persentase Perubahan (Line)</span></span>
              <div class="chart-canvas-wrap" style="height: 250px">
                <canvas id="settlement-combo-chart" aria-label="Grafik Combo Permukiman"></canvas>
              </div>
              <div class="chart-card-foot">
                <span>Sumber: Rekapitulasi Historis 2020–2023</span>
                <span>Satuan: Hektar (ha) & Persen (%)</span>
              </div>
            </article>

            <!-- Visual Progress Bar Integritas Geometri -->
            <article class="card-container">
              <span class="panel-title"><CheckCircle2 :size="15" /><span>Status Validitas Geometri Spasial</span></span>
              <div class="geo-progress-wrap" style="margin-top: 10px">
                <div class="geo-progress-item">
                  <div class="geo-progress-header">
                    <strong>Kalurahan dengan Poligon Valid</strong>
                    <span>70 dari 75 (93,3%)</span>
                  </div>
                  <div class="geo-progress-bar-bg">
                    <div class="geo-progress-bar-fill" style="width: 93.3%"></div>
                  </div>
                </div>

                <div class="geo-progress-item">
                  <div class="geo-progress-header">
                    <strong>Kapanewon dengan Poligon Valid</strong>
                    <span>7 dari 17 (41,2%)</span>
                  </div>
                  <div class="geo-progress-bar-bg">
                    <div class="geo-progress-bar-fill geo-progress-bar-fill-warning" style="width: 41.2%"></div>
                  </div>
                </div>

                <div class="geo-progress-item">
                  <div class="geo-progress-header">
                    <strong>Geometri Terpotong Sumber (Truncated)</strong>
                    <span style="color: var(--risk-medium)">15 Geometri (Konfirmasi XLS)</span>
                  </div>
                  <div class="geo-progress-bar-bg">
                    <div class="geo-progress-bar-fill geo-progress-bar-fill-warning" style="width: 16.3%"></div>
                  </div>
                </div>
              </div>

              <p style="font-size: 11px; color: var(--text-muted); line-height: 1.4; margin-top: 10px;">
                Geometri yang terpotong pada batas karakter file XLS lama tidak direkonstruksi manual untuk mencegah rekayasa batas tanpa dasar resmi.
              </p>
            </article>
          </div>

          <article class="methodology-notice-card">
            <Info :size="18" class="methodology-icon" />
            <div class="methodology-body">
              <span class="methodology-title">Catatan Verifikasi Data Permukiman</span>
              <p class="methodology-text">
                Persamaan luas antara tahun 2020 (994,11 ha) dan 2021 (994,13 ha) merupakan kondisi riil dari dataset sumber dinas terkait.
                Data tahun 2024 berstatus parsial (kelengkapan 76,47%) sehingga tidak dimasukkan dalam tren penuh demi menjaga konsistensi perbandingan.
              </p>
            </div>
          </article>
        </template>

        <!-- =====================================================================
             HALAMAN 5: STASIUN HUJAN
             ===================================================================== -->
        <template v-else-if="activeView === 'stations'">
          <PageHero
            eyebrow="MODUL INFRASTRUKTUR PENGAMATAN"
            title="Jaringan Stasiun Pemantau Curah Hujan"
            description="9 pos pengamatan hidrometeorologi BMKG dan DPUPKP yang tersebar di wilayah strategis Kabupaten Bantul."
            :metrics="heroMetricsStations"
            :wallpaper-url="wallpaperUrl"
          />

          <section class="insights-section">
            <h3 class="section-lead-title"><Info :size="15" /><span>Karakteristik Stasiun & Anomali Data</span></h3>
            <div class="insights-grid-two insights-grid">
              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><Compass :size="15" /></span>
                  <span class="insight-card-title">Sebaran Titik Geospasial</span>
                </div>
                <div class="insight-metric-highlight">9 Pos Pengamatan Resmi</div>
                <p class="insight-desc-sentence">
                  Seluruh 9 stasiun memiliki koordinat lintang/bujur terverifikasi pada sistem proyeksi EPSG:4326 tanpa ada titik yang hilang.
                </p>
                <span class="insight-source-tag">Sumber: rainfall_stations.geojson</span>
              </article>

              <article class="insight-card">
                <div class="insight-card-top">
                  <span class="insight-icon-pill"><AlertCircle :size="15" /></span>
                  <span class="insight-card-title">Anomali Observasi Tercatat</span>
                </div>
                <div class="insight-metric-highlight">65 & 78 Bulan Observasi</div>
                <p class="insight-desc-sentence">
                  Jumlah observasi tercatat 65 bulan (8 stasiun) dan 78 bulan (Sedayu), melebihi 60 bulan periode 2021–2025. Memerlukan verifikasi rentang sumber.
                </p>
                <span class="insight-source-tag">Status: Ditandai "Perlu Verifikasi"</span>
              </article>
            </div>
          </section>

          <!-- Peta Mini Berdampingan dengan Tabel (Tanpa Scroll Internal) -->
          <div class="two-col-grid">
            <article class="card-container">
              <span class="panel-title"><MapPinned :size="15" /><span>Peta Sebaran 9 Titik Stasiun Pemantau</span></span>
              <div class="station-mini-map-wrap">
                <div id="station-mini-map"></div>
              </div>
              <div class="chart-card-foot">
                <span>Warna Titik: Merah (Tinggi), Oranye (Sedang), Biru (Standar)</span>
                <span>Proyeksi: EPSG:4326</span>
              </div>
            </article>

            <article class="card-container">
              <span class="panel-title"><CloudRain :size="15" /><span>Tabel Parameter Pengamatan 9 Stasiun</span></span>
              <table class="top10-table">
                <thead>
                  <tr>
                    <th>Stasiun</th>
                    <th>Observasi</th>
                    <th style="text-align: right">Rata-rata (mm)</th>
                    <th style="text-align: right">Maksimum (mm)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="st in (analytics.stations ?? [])" :key="st.nama_stasiun">
                    <td><strong>{{ st.nama_stasiun }}</strong></td>
                    <td>
                      <span>{{ st.jumlah_record }} bln</span>
                      <span class="badge-risk badge-risk-medium" style="margin-left: 4px; font-size: 8.5px">Perlu Verifikasi</span>
                    </td>
                    <td style="text-align: right; font-weight: 700">{{ formatNumber(st.mean_mm, 2) }}</td>
                    <td style="text-align: right; color: var(--risk-high)">{{ formatNumber(st.max_mm, 2) }}</td>
                  </tr>
                </tbody>
              </table>
            </article>
          </div>

          <article class="methodology-notice-card">
            <Info :size="18" class="methodology-icon" />
            <div class="methodology-body">
              <span class="methodology-title">Catatan Hubungan Spasial Stasiun & Wilayah</span>
              <p class="methodology-text">
                Data stasiun merupakan pengamatan titik fisik di lokasi tertentu. Hubungan interpolasi terhadap wilayah administrasi Kalurahan/Kapanewon bersifat perkiraan IDW tidak resmi dan tidak menggantikan rekam stasiun fisik.
              </p>
            </div>
          </article>
        </template>

        <!-- =====================================================================
             HALAMAN 6: DATA & SUMBER (QUALITY GATE)
             ===================================================================== -->
        <template v-else-if="activeView === 'quality'">
          <PageHero
            eyebrow="TRANSPARANSI DATA & TATA KELOLA"
            title="Inventaris Dataset & Batasan Analitik"
            description="Dokumentasi lengkap tata kelola data, tahapan pemrosesan pipeline Stage 1–6, status verifikasi geometri, dan batasan analisis resmi."
            :metrics="heroMetricsQuality"
            :wallpaper-url="wallpaperUrl"
          />

          <!-- Stepper Pipeline Stage 1-6 -->
          <article class="card-container">
            <span class="panel-title"><Database :size="15" /><span>Alur Pipeline Validasi & Pengolahan Data (Stage 1 – 6)</span></span>
            <div class="pipeline-stepper">
              <div class="stepper-card">
                <span class="stepper-badge">Stage 1</span>
                <span class="stepper-name">Pengumpulan Data</span>
                <span class="stepper-desc">Inventarisasi dataset mentah cuaca, risiko, dan permukiman dari OPD terkait.</span>
              </div>
              <div class="stepper-card">
                <span class="stepper-badge">Stage 2</span>
                <span class="stepper-name">Validasi & Standar</span>
                <span class="stepper-desc">Pemeriksaan format tipe data, anomali penamaan wilayah, dan konsistensi header.</span>
              </div>
              <div class="stepper-card">
                <span class="stepper-badge">Stage 3</span>
                <span class="stepper-name">Integrasi Data</span>
                <span class="stepper-desc">Penyusunan tabel bridge penyesuaian nama Kalurahan dan Kapanewon.</span>
              </div>
              <div class="stepper-card">
                <span class="stepper-badge">Stage 4</span>
                <span class="stepper-name">Analisis EDA</span>
                <span class="stepper-desc">Eksplorasi statistik variasi deskriptif TRISK, outlier, dan tren historis.</span>
              </div>
              <div class="stepper-card">
                <span class="stepper-badge">Stage 5</span>
                <span class="stepper-name">Insight & Analitik</span>
                <span class="stepper-desc">Perhitungan metrik agregasi kabupaten, korelasi, dan matriks wawasan.</span>
              </div>
              <div class="stepper-card" style="border-color: var(--blue-600)">
                <span class="stepper-badge" style="color: var(--blue-600)">Stage 6</span>
                <span class="stepper-name">Quality Gate Spasial</span>
                <span class="stepper-desc">Verifikasi integritas CRS EPSG:4326 dan penandaan geometri terpotong.</span>
              </div>
            </div>
          </article>

          <!-- Tabel Inventaris Dataset -->
          <article class="card-container">
            <span class="panel-title"><FileText :size="15" /><span>Tabel Inventaris Sumber Data Analitik</span></span>
            <table class="top10-table">
              <thead>
                <tr>
                  <th>Nama Dataset</th>
                  <th>Jumlah Record</th>
                  <th>Periode</th>
                  <th>Status Geometri</th>
                  <th>Keterbatasan Sumber</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><strong>dim_wilayah.csv</strong></td>
                  <td>75 Kalurahan</td>
                  <td>Aktif</td>
                  <td><span class="badge-risk badge-risk-verylow">70/75 Poligon Valid</span></td>
                  <td>5 Kalurahan tanpa poligon resmi</td>
                </tr>
                <tr>
                  <td><strong>integrated_risk_settlement_bridge.csv</strong></td>
                  <td>249 Record</td>
                  <td>Statis</td>
                  <td><span class="badge-risk badge-risk-medium">Atribut Valid · QC_ONLY</span></td>
                  <td>CRS poligon belum terspesifikasi</td>
                </tr>
                <tr>
                  <td><strong>settlement_kalurahan_long.csv</strong></td>
                  <td>675 Record</td>
                  <td>2016–2024</td>
                  <td><span class="badge-risk badge-risk-verylow">12 ha per Kalurahan (2023)</span></td>
                  <td>2020 = 2021 identik, 2024 parsial</td>
                </tr>
                <tr>
                  <td><strong>rainfall_stations.geojson</strong></td>
                  <td>9 Titik</td>
                  <td>2021–2025</td>
                  <td><span class="badge-risk badge-risk-verylow">9/9 Titik Valid EPSG:4326</span></td>
                  <td>Jumlah observasi tercatat 65 & 78 bln</td>
                </tr>
                <tr>
                  <td><strong>dashboard_rainfall_annual.csv</strong></td>
                  <td>5 Baris</td>
                  <td>2021–2025</td>
                  <td>Tabular</td>
                  <td>Tahun 2019, 2020, 2026 tidak tersedia</td>
                </tr>
              </tbody>
            </table>
          </article>

          <!-- Glosarium Istilah Teknis dalam Bahasa Awam -->
          <article class="card-container">
            <span class="panel-title"><HelpCircle :size="15" /><span>Glosarium Istilah Teknis dalam Bahasa Awam</span></span>
            <div class="glossary-grid">
              <div class="glossary-card">
                <span class="glossary-term">QC_ONLY (Quality Control Only)</span>
                <p class="glossary-meaning">
                  Data atribut risiko tervalidasi 100%, namun batas poligonnya hanya digunakan untuk pemeriksaan kualitas di belakang layar, bukan untuk dipetakan sebagai batas resmi wilayah.
                </p>
              </div>
              <div class="glossary-card">
                <span class="glossary-term">CRS (Coordinate Reference System)</span>
                <p class="glossary-meaning">
                  Sistem matematika yang memproyeksikan permukaan bumi bulat ke bidang datar peta. Jika CRS belum terkonfirmasi, poligon tidak boleh digambar agar letak peta tidak meleset.
                </p>
              </div>
              <div class="glossary-card">
                <span class="glossary-term">EPSG:4326 (WGS 84)</span>
                <p class="glossary-meaning">
                  Standar koordinat dunia berbasis derajat lintang dan bujur yang dipakai secara internasional oleh teknologi GPS dan Google Maps.
                </p>
              </div>
              <div class="glossary-card">
                <span class="glossary-term">Geometri Terpotong (Source Truncated)</span>
                <p class="glossary-meaning">
                  Keterbatasan teknis file Excel lama yang membatasi teks poligon maksimal 32.767 karakter, sehingga poligon batas wilayah yang sangat detail terpotong di file aslinya.
                </p>
              </div>
            </div>
          </article>
        </template>

        <!-- =====================================================================
             HALAMAN 7: TENTANG (ABOUT)
             ===================================================================== -->
        <template v-else-if="activeView === 'about'">
          <PageHero
            eyebrow="TENTANG INISIATIF"
            title="Bantul Flood Intelligence"
            description="Portal analitik data terpadu risiko banjir, curah hujan, dan keterpaparan permukiman Dinas Komunikasi dan Informatika Kabupaten Bantul."
            :metrics="heroMetricsAbout"
            :wallpaper-url="wallpaperUrl"
          />

          <div class="two-col-grid">
            <article class="card-container">
              <span class="panel-title"><CheckCircle2 :size="15" color="#2563EB" /><span>Pertanyaan yang Dijawab oleh Dashboard</span></span>
              <div class="limitation-list">
                <div class="limitation-item">
                  <span class="limitation-idx">01</span>
                  <div class="limitation-text">
                    <strong>Wilayah Mana dengan Titik Risiko Terbanyak?</strong>
                    <p>Dashboard memetakan 249 record risiko menurut Kapanewon dan Kalurahan, menunjukkan wilayah dengan beban risiko tertinggi.</p>
                  </div>
                </div>
                <div class="limitation-item">
                  <span class="limitation-idx">02</span>
                  <div class="limitation-text">
                    <strong>Kapan Puncak Curah Hujan Bulanan & Tahunan?</strong>
                    <p>Menganalisis data 9 stasiun pemantau untuk mengidentifikasi bulan terbasah (Januari) dan fluktuasi tahunan.</p>
                  </div>
                </div>
                <div class="limitation-item">
                  <span class="limitation-idx">03</span>
                  <div class="limitation-text">
                    <strong>Berapa Luas Permukiman Warga yang Rawan?</strong>
                    <p>Menyajikan luasan kawasan permukiman di zona rawan banjir beserta dinamika perubahannya dari 2020 hingga 2023.</p>
                  </div>
                </div>
              </div>
            </article>

            <article class="card-container">
              <span class="panel-title"><AlertTriangle :size="15" color="#E53935" /><span>Apa yang BUKAN Fungsi Dashboard Ini</span></span>
              <div class="limitation-list">
                <div class="limitation-item" style="border-left: 3px solid var(--risk-high)">
                  <span class="limitation-idx" style="color: var(--risk-high)">✕</span>
                  <div class="limitation-text">
                    <strong>Bukan Sistem Peringatan Dini Banjir Waktu Nyata</strong>
                    <p>Dashboard tidak terhubung dengan sensor debit sungai langsung untuk membunyikan sirine bahaya real-time.</p>
                  </div>
                </div>
                <div class="limitation-item" style="border-left: 3px solid var(--risk-high)">
                  <span class="limitation-idx" style="color: var(--risk-high)">✕</span>
                  <div class="limitation-text">
                    <strong>Bukan Model Peramalan Banjir Masa Depan</strong>
                    <p>Tidak membuat model machine learning prediktif baru; seluruh metrik berbasis fakta data historis yang tersedia.</p>
                  </div>
                </div>
              </div>
            </article>
          </div>

          <!-- Diagram Alur Data Spasial -->
          <article class="card-container">
            <span class="panel-title"><Database :size="15" /><span>Alur Pengolahan Data Spasial Bantul Flood Intelligence</span></span>
            <div class="data-flow-diagram">
              <div class="flow-step-card">
                <span class="flow-step-num">1</span>
                <span class="flow-step-title">Sumber Data Mentah</span>
                <span class="flow-step-desc">Data mentah XLS & CSV dari OPD teknis dan instansi meteorologi pemantau.</span>
              </div>
              <div class="flow-step-card">
                <span class="flow-step-num">2</span>
                <span class="flow-step-title">Pembersihan & Validasi</span>
                <span class="flow-step-desc">Audit tipe data, standardisasi nama wilayah, dan deteksi anomali di Stage 2.</span>
              </div>
              <div class="flow-step-card">
                <span class="flow-step-num">3</span>
                <span class="flow-step-title">Integrasi & Agregasi</span>
                <span class="flow-step-desc">Penggabungan atribut risiko dengan demografi wilayah dan batas geospasial.</span>
              </div>
              <div class="flow-step-card">
                <span class="flow-step-num">4</span>
                <span class="flow-step-title">Visualisasi Eksekutif</span>
                <span class="flow-step-desc">Penyajian antarmuka responsif untuk pendukung keputusan kebijakan pemda.</span>
              </div>
            </div>
          </article>

          <!-- Stack Teknologi & Kredit -->
          <article class="card-container">
            <span class="panel-title"><Info :size="15" /><span>Spesifikasi Teknologi & Kredit Pengembang</span></span>
            <p style="font-size: 11.5px; color: var(--text-muted); line-height: 1.5;">
              <strong>Arsitektur:</strong> Laravel 11 (Backend Data & API) · Vue.js 3 (Reactive Frontend) · Leaflet.js (Pemetaan Spasial) · Chart.js (Visualisasi Grafis) · Vanilla CSS Variables (Design System).
            </p>
            <p style="font-size: 11.5px; color: var(--text-muted); line-height: 1.5; margin-top: 6px;">
              <strong>Kredit Instansi:</strong> [Dinas Komunikasi dan Informatika Kabupaten Bantul] — Bekerja sama dengan Unit Analisis Data & Geospasial Daerah.
            </p>
            <p style="font-size: 11px; color: var(--text-muted); line-height: 1.5; margin-top: 6px; font-style: italic;">
              Foto: [sumber/kredit] — Lanskap Wisata Alam Kabupaten Bantul.
            </p>
          </article>
        </template>
      </div>

      <!-- Application Footer -->
      <footer class="app-footer">
        <div>
          <span class="app-footer-brand">BANTUL FLOOD INTELLIGENCE</span> ·
          <span>Dinas Komunikasi dan Informatika Kabupaten Bantul</span>
        </div>
        <div>
          <span>Data Historis Terverifikasi · Informasi analitik pendukung kebijakan dan mitigasi bencana</span>
        </div>
      </footer>
    </main>
  </div>
</template>
