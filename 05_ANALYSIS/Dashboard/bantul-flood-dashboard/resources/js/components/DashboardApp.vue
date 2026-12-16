<script setup>
import { computed, onBeforeUnmount, onErrorCaptured, onMounted, ref } from 'vue';
import DashboardLayout from '../layouts/DashboardLayout.vue';
import HomeView from '../pages/HomeView.vue';
import ExecutiveSummaryView from '../pages/ExecutiveSummaryView.vue';
import DataSourcesView from '../pages/DataSourcesView.vue';
import FloodRiskView from '../pages/FloodRiskView.vue';
import RainfallView from '../pages/RainfallView.vue';
import GeospatialView from '../pages/GeospatialView.vue';
import AnalyticsView from '../pages/AnalyticsView.vue';
import { formatNumber, normKey } from '../utils/formatters.js';
import {
  computeCountySettlementSummary,
  extractAllAvailableYears,
  extractRainfallYears,
  extractSettlementYears,
  formatPeriodRange,
  getLatestYear
} from '../utils/periodMetadata.js';
import { useTheme } from '../composables/useTheme.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { buildRiskAnalysisStats } from '../utils/riskAnalysisStats.js';
import { useDataUpdate } from '../composables/useDataUpdate.js';
import { formatFullTimestamp, formatRelativeTime } from '../utils/updateDataState.js';
import {
  Activity,
  AlertTriangle,
  Calendar,
  CloudRain,
  Compass,
  Database,
  Filter,
  GitFork,
  Home,
  MapPin,
  MapPinned,
  RefreshCw,
  RotateCcw,
  ShieldAlert
} from '@lucide/vue';

// -----------------------------------------------------------------------------
// NAVIGATION MODULES (6 Menu Utama)
// -----------------------------------------------------------------------------
const modules = [
  { id: 'overview', label: 'Beranda', icon: Activity, aliases: ['overview'] },
  { id: 'risk', label: 'Risiko Banjir', icon: ShieldAlert, aliases: ['risk'] },
  { id: 'rainfall', label: 'Curah Hujan', icon: CloudRain, aliases: ['rainfall'] },
  { id: 'geospatial', label: 'Permukiman Rawan', icon: MapPinned, aliases: ['geospatial', 'settlement', 'stations'] },
  { id: 'analytics', label: 'Analisis Data', icon: GitFork, aliases: ['analytics', 'relation'] },
  { id: 'quality', label: 'Sumber Data', icon: Database, aliases: ['quality', 'about'] }
];

const layoutRef = ref(null);

const MAX_LOAD_ATTEMPTS = 3;

// -----------------------------------------------------------------------------
// REACTIVE APP STATE & COMPOSABLES INTEGRATION
// -----------------------------------------------------------------------------
const { initTheme, toggleDarkMode: themeToggleDarkMode } = useTheme();
const {
  sources,
  analytics,
  meta,
  geospatial,
  limitations,
  loadDashboard: apiLoadDashboard
} = useDashboardData();
const {
  selectedYear,
  selectedKapanewon,
  selectedKalurahan,
  selectedRiskClasses,
  isGlobalFilterActive,
  kapanewonList,
  availableKalurahanList,
  activeRegionName,
  activeRegionContext,
  applyGlobalFilters: filterApplyGlobalFilters,
  resetGlobalFilters: filterResetGlobalFilters,
  onGlobalKapanewonChange,
  onGlobalKalurahanChange
} = useDashboardFilters();

const activeView = ref('executive-summary');
const sidebarOpen = ref(false);
const logoError = ref(false);
const wallpaperError = ref(false);

const componentError = ref(null);

onErrorCaptured((err, instance, info) => {
  console.error('[DashboardApp Error Boundary]', err, info);
  componentError.value = {
    message: err?.message || 'Bagian ini gagal dimuat. Terjadi kendala saat memproses tampilan data.',
    info: String(info || '')
  };
  return false;
});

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
  initTheme();
});

function toggleDarkMode() {
  themeToggleDarkMode();
}

function handleLogoError() {
  logoError.value = true;
}

function handleWallpaperError() {
  wallpaperError.value = true;
}

// -----------------------------------------------------------------------------
// COMPUTED HELPERS & DATA ADAPTERS
// -----------------------------------------------------------------------------
const activeModule = computed(() => {
  if (activeView.value === 'executive-summary') {
    return { id: 'executive-summary', label: 'Ringkasan Eksekutif' };
  }
  return modules.find(m => m.id === activeView.value || (Array.isArray(m.aliases) && m.aliases.includes(activeView.value))) || modules[0];
});

const dataAsOfDate = computed(() => {
  const display = meta.value?.updated_at_display;
  if (display && display !== 'Waktu pembaruan belum diketahui') {
    return display;
  }
  const raw = meta.value?.dataAsOf || meta.value?.last_synced_at;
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
  return 'Waktu pembaruan belum diketahui';
});

// -----------------------------------------------------------------------------
// UPDATE DATA MANUAL (backend P10B)
// -----------------------------------------------------------------------------
const {
  updateMessage,
  isUpdateRunning,
  isCooldownActive,
  cooldownLabel,
  lastSuccessAt,
  updateMeta,
  startUpdate,
  loadLatestStatus
} = useDataUpdate();

const nowTick = ref(Date.now());
let nowTimer = null;

const lastUpdateSource = computed(() => lastSuccessAt.value || null);
const lastUpdateRelative = computed(() => formatRelativeTime(lastUpdateSource.value, nowTick.value));
const lastUpdateFull = computed(() => formatFullTimestamp(lastUpdateSource.value));
const updateButtonStyle = computed(() => ({
  display: 'inline-flex',
  alignItems: 'center',
  gap: '6px',
  padding: '6px 12px',
  fontSize: '11.5px',
  fontWeight: '700',
  borderRadius: '9999px',
  border: '1px solid rgba(37, 99, 235, 0.35)',
  background: 'rgba(37, 99, 235, 0.10)',
  color: '#1D4ED8',
  opacity: (isUpdateRunning.value || isCooldownActive.value) ? '0.65' : '1',
  cursor: isUpdateRunning.value ? 'wait' : (isCooldownActive.value ? 'not-allowed' : 'pointer')
}));
const updateToneColor = computed(() => ({
  ok: '#047857',
  warn: '#B45309',
  danger: '#B91C1C',
  muted: 'var(--text-muted)'
}[updateMeta.value.tone] ?? 'var(--text-muted)'));
const updateButtonLabel = computed(() => {
  if (isUpdateRunning.value) return 'Memperbarui…';
  if (isCooldownActive.value) return cooldownLabel.value;
  return 'Update Data';
});

const datasetFallbackCount = computed(() => {
  const sources = meta.value?.sources;
  if (!sources || typeof sources !== 'object') return 0;
  return Object.values(sources).filter(s => s?.is_fallback).length;
});

const fallbackSummaryText = computed(() => {
  const sources = meta.value?.sources;
  if (!sources || typeof sources !== 'object') return '';
  const fallbackNames = [];
  if (sources.rainfall?.is_fallback) fallbackNames.push('Curah Hujan');
  if (sources.risk?.is_fallback) fallbackNames.push('Risiko');
  if (sources.settlement?.is_fallback) fallbackNames.push('Permukiman');
  if (sources.stations?.is_fallback) fallbackNames.push('Stasiun');
  if (fallbackNames.length === 0) return '';
  return `Arsip Lokal: ${fallbackNames.join(', ')}`;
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

const globalRainfallRange = computed(() =>
  formatPeriodRange(extractRainfallYears(sources.value, analytics.value), 'Belum tersedia')
);
const globalSettlementRange = computed(() =>
  formatPeriodRange(extractSettlementYears(sources.value, analytics.value, geospatial.value), 'Belum tersedia')
);

const yearList = computed(() =>
  extractAllAvailableYears(sources.value, analytics.value, geospatial.value).map(year => ({
    value: year,
    available: true,
    label: year
  }))
);

// Station List (9 Stations)
const stationList = computed(() => {
  const fromAnalytics = (analytics.value.stations ?? sources.value.stations ?? [])
    .map(s => s?.nama_stasiun)
    .filter(Boolean);
  if (fromAnalytics.length > 0) return fromAnalytics;
  return (geospatial.value?.stations?.features ?? [])
    .map(f => f?.properties?.namobj || f?.properties?.nama_stasiun)
    .filter(Boolean);
});

// -----------------------------------------------------------------------------
// FILTER ACTIONS & EVENT HANDLERS (GLOBAL BANNER & LAYOUT)
// -----------------------------------------------------------------------------
function onGlobalYearChange() {
  filterApplyGlobalFilters();
}

function resetGlobalFilters() {
  filterResetGlobalFilters();
}

function onKapanewonChange() {
  onGlobalKapanewonChange();
}

// -----------------------------------------------------------------------------
// 6 KPI CALCULATIONS (Using 100% Real Backend Data)
// -----------------------------------------------------------------------------
const kpiData = computed(() => {
  const totalKal = (sources.value.dimWilayah ?? []).length || 75;
  const validKalGeo = (geospatial.value.kalurahan?.features ?? []).length || totalKal;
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

  if (selectedRiskClasses.value.length < 3) {
    filteredRisk = filteredRisk.filter(r => {
      const trisk = Number(r.trisk);
      const skor = Number(r.skor_trisk);
      let kat = 'Rendah';
      if (skor >= 3 || trisk >= 5) kat = 'Tinggi';
      else if (skor === 2 || trisk === 4) kat = 'Sedang';
      return selectedRiskClasses.value.includes(kat);
    });
  }

  const hasRiskData = filteredRisk.length > 0;
  const highRiskCount = filteredRisk.filter(r => Number(r.skor_trisk) >= 3 || Number(r.trisk) >= 5).length;
  const totalFilteredRecords = filteredRisk.length;
  const highRiskPct = totalFilteredRecords > 0 ? ((highRiskCount / totalFilteredRecords) * 100).toFixed(1) : '0,0';

  // Settlement calculation with zero-fallback avoidance
  let settlementHa = null;
  let settlementSub = '';
  let settlementUnit = 'ha';
  let hasSettlementData = true;

  const settTrend = analytics.value.settlement ?? [];
  const longKal = sources.value.settlementKalurahanLong ?? [];
  const longKap = sources.value.settlementKapanewonLong ?? [];

  const settlementYears = extractSettlementYears(sources.value, analytics.value, geospatial.value);
  const latestSettlementYr = getLatestYear(settlementYears, '');
  const targetYr = selectedYear.value !== 'all' ? String(selectedYear.value) : latestSettlementYr;
  const targetYrLabel = targetYr || 'terbaru';

  if (selectedYear.value !== 'all' && !settlementYears.includes(targetYr)) {
    hasSettlementData = false;
    settlementHa = 'Data belum tersedia untuk tahun ini';
    settlementUnit = '';
    settlementSub = `Tahun ${targetYrLabel}`;
  } else if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    const kalRows = longKal.filter(r => normKey(r.wilayah || r.namobj || r.desa) === kalNorm);
    const matchRow = kalRows.find(r => String(r.tahun) === targetYr);
    if (matchRow && matchRow.luas_permukiman_raw !== undefined && matchRow.luas_permukiman_raw !== null && matchRow.luas_permukiman_raw !== '') {
      settlementHa = formatNumber(Number(matchRow.luas_permukiman_raw || matchRow.luas || 0), 1);
      settlementSub = `Kalurahan ${selectedKalurahan.value} (${targetYrLabel})`;
    } else {
      hasSettlementData = false;
      settlementHa = 'Data tidak tersedia';
      settlementUnit = '';
      settlementSub = `Kalurahan ${selectedKalurahan.value} (${targetYrLabel})`;
    }
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    const kapRows = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm && String(r.tahun) === targetYr);
    if (kapRows.length > 0 && kapRows[0].luas_permukiman_raw !== undefined && kapRows[0].luas_permukiman_raw !== null && kapRows[0].luas_permukiman_raw !== '') {
      settlementHa = formatNumber(Number(kapRows[0].luas_permukiman_raw || kapRows[0].luas || 0), 1);
      settlementSub = `Kapanewon ${selectedKapanewon.value} (${targetYrLabel})`;
    } else {
      const kalInKap = (sources.value.dimWilayah ?? [])
        .filter(w => normKey(w.kecamatan) === kapNorm)
        .map(w => normKey(w.desa));
      const matchKalRows = longKal.filter(r => kalInKap.includes(normKey(r.wilayah || r.namobj || r.desa)) && String(r.tahun) === targetYr);
      if (matchKalRows.length > 0) {
        const sumHa = matchKalRows.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0);
        const allZero = matchKalRows.every(r => Number(r.luas_permukiman_raw || r.luas || 0) === 0);
        settlementHa = formatNumber(sumHa, 1);
        settlementSub = allZero
          ? `Kapanewon ${selectedKapanewon.value} (${targetYrLabel}) · 0 dari ${matchKalRows.length} Kalurahan; Kapanewon belum disurvei`
          : `Kapanewon ${selectedKapanewon.value} (${targetYrLabel})`;
      } else {
        hasSettlementData = false;
        settlementHa = 'Data tidak tersedia';
        settlementUnit = '';
        settlementSub = `Kapanewon ${selectedKapanewon.value} (${targetYrLabel})`;
      }
    }
  } else {
    const countySettlement = computeCountySettlementSummary(
      longKap,
      settTrend,
      selectedYear.value,
      latestSettlementYr
    );
    if (countySettlement.hasData && countySettlement.sumHa !== null) {
      settlementHa = formatNumber(countySettlement.sumHa, 2);
      settlementSub = countySettlement.sub;
    } else {
      hasSettlementData = false;
      settlementHa = 'Data tidak tersedia';
      settlementUnit = '';
      settlementSub = countySettlement.sub;
    }
  }

  // Station check: station -> kalurahan relationship is unvalidated!
  const hasStationData = selectedKalurahan.value === 'all';
  const stationValue = hasStationData ? String(totalStations) : 'Belum Tervalidasi';
  const stationUnit = hasStationData ? 'Titik' : '';
  const stationSub = hasStationData ? 'Titik Spasial WFS (dari 22 indikator API)' : 'Stasiun → Kalurahan belum tervalidasi';

  // Total Kalurahan card dynamic display
  const totalKalValue = selectedKalurahan.value !== 'all' ? '1' : selectedKapanewon.value !== 'all' ? String(availableKalurahanList.value.length) : String(totalKal);
  const totalKalUnit = 'Kalurahan';
  const totalKalSub = selectedKalurahan.value !== 'all' ? `Kapanewon ${selectedKapanewon.value}` : selectedKapanewon.value !== 'all' ? `Bagian Kapanewon ${selectedKapanewon.value}` : `${validKalGeo} Geometri Spasial Valid`;

  const completenessPct = ((validKalGeo / totalKal) * 100).toFixed(1);
  const statusNote = limitations.value?.tahap6Status === 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION'
    ? 'QC Stage 6 Passed'
    : 'Tervalidasi';

  return {
    totalKal,
    totalKalValue,
    totalKalUnit,
    totalKalSub,
    validKalGeo,
    totalKap,
    totalStations,
    hasStationData,
    stationValue,
    stationUnit,
    stationSub,
    hasRiskData,
    highRiskCount,
    highRiskValue: hasRiskData ? String(highRiskCount) : 'Data tidak tersedia',
    highRiskUnit: hasRiskData ? 'Record' : '',
    highRiskSub: hasRiskData ? `${highRiskPct}% dari total record risiko (Zona risiko terpadu)` : 'Tidak ada catatan risiko untuk wilayah ini',
    highRiskPct,
    hasSettlementData,
    settlementHa,
    settlementUnit,
    settlementSub,
    completenessPct,
    statusNote
  };
});

// -----------------------------------------------------------------------------
// SHARED STATS FOR EXTRACTED VIEWS
// -----------------------------------------------------------------------------
const stationTopStats = computed(() => {
  const stations = analytics.value.stations ?? [];
  if (stations.length === 0) return { topName: 'Data tidak tersedia', topVal: null };
  let maxStation = stations[0];
  stations.forEach(s => {
    if (Number(s.mean_mm) > Number(maxStation.mean_mm)) maxStation = s;
  });
  const mean = Number(maxStation.mean_mm);
  return {
    topName: maxStation.nama_stasiun || 'Stasiun tanpa nama',
    topVal: Number.isFinite(mean) ? formatNumber(mean, 2) : null
  };
});

// -----------------------------------------------------------------------------
// STATISTIK ANALISIS RISIKO DINAMIS (Berdasarkan API / Database Aktual)
// -----------------------------------------------------------------------------
const riskAnalysisStats = computed(() => {
  const allRecords = sources.value.riskRecords ?? [];
  let records = allRecords;

  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    records = allRecords.filter(r => normKey(r.desa || r.wilayah_kalurahan || r.kalurahan) === kalNorm);
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    records = allRecords.filter(r => normKey(r.kecamatan) === kapNorm);
  }

  return buildRiskAnalysisStats(records);
});

// -----------------------------------------------------------------------------
// SETTLEMENT ANALYSIS STATS (DINAMIS DENGAN KONTROL DATA BERJALAN 2024)
// -----------------------------------------------------------------------------
const settlementAnalysisStats = computed(() => {
  const longKal = sources.value.settlementKalurahanLong ?? [];
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const settTrend = analytics.value.settlement ?? [];

  const settlementYears = extractSettlementYears(sources.value, analytics.value, geospatial.value);
  const latestSettlementYr = getLatestYear(settlementYears, '');
  const settlementRange = formatPeriodRange(settlementYears, 'Belum tersedia');
  const targetYr = selectedYear.value !== 'all' ? String(selectedYear.value) : latestSettlementYr;
  const targetYrLabel = targetYr || 'terbaru';

  if (selectedYear.value !== 'all' && !settlementYears.includes(targetYr)) {
    return {
      hasData: false,
      reason: `Data luas permukiman rawan banjir belum tersedia untuk tahun ${targetYrLabel}. Periode tersedia: ${settlementRange}.`,
      currentHa: null,
      prevHa: null,
      changePct: null,
      isProvisional: false,
      provisionalNote: null,
      filteredRows: []
    };
  }

  let currentHa = null;
  let prevHa = null;
  let isProvisional = false;
  let provisionalNote = null;
  let filteredRows = [];
  const prevYr = targetYr ? String(Number(targetYr) - 1) : '';

  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    filteredRows = longKal.filter(r => normKey(r.wilayah || r.namobj || r.desa) === kalNorm);
    const matchRow = filteredRows.find(r => String(r.tahun) === targetYr);
    if (matchRow && matchRow.luas_permukiman_raw !== undefined && matchRow.luas_permukiman_raw !== null && matchRow.luas_permukiman_raw !== '') {
      currentHa = Number(matchRow.luas_permukiman_raw || matchRow.luas || 0);
    }
    const rPrev = filteredRows.find(r => String(r.tahun) === prevYr);
    if (rPrev && rPrev.luas_permukiman_raw !== null && rPrev.luas_permukiman_raw !== '') {
      prevHa = Number(rPrev.luas_permukiman_raw || rPrev.luas || 0);
    }
    provisionalNote = `${targetYrLabel} · Kalurahan ${selectedKalurahan.value}`;
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    const kapRows = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm && String(r.tahun) === targetYr);
    if (kapRows.length > 0 && kapRows[0].luas_permukiman_raw !== undefined && kapRows[0].luas_permukiman_raw !== null && kapRows[0].luas_permukiman_raw !== '') {
      currentHa = Number(kapRows[0].luas_permukiman_raw || kapRows[0].luas || 0);
    } else {
      const kalInKap = (sources.value.dimWilayah ?? [])
        .filter(w => normKey(w.kecamatan) === kapNorm)
        .map(w => normKey(w.desa));
      const matchKalRows = longKal.filter(r => kalInKap.includes(normKey(r.wilayah || r.namobj || r.desa)) && String(r.tahun) === targetYr);
      if (matchKalRows.length > 0) {
        currentHa = matchKalRows.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0);
        if (currentHa === 0) {
          provisionalNote = `${targetYrLabel} · Nilai 0 dari ${matchKalRows.length} Kalurahan; Kapanewon belum disurvei`;
        }
      }
    }
    const kapRowsPrev = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm && String(r.tahun) === prevYr);
    if (kapRowsPrev.length > 0 && kapRowsPrev[0].luas_permukiman_raw !== null && kapRowsPrev[0].luas_permukiman_raw !== '') {
      prevHa = Number(kapRowsPrev[0].luas_permukiman_raw || kapRowsPrev[0].luas || 0);
    }
    provisionalNote = provisionalNote || `${targetYrLabel} · Kapanewon ${selectedKapanewon.value}`;
  } else {
    if (selectedYear.value !== 'all') {
      const validRows = longKap.filter(r => String(r.tahun) === targetYr && r.luas_permukiman_raw !== undefined && r.luas_permukiman_raw !== null && r.luas_permukiman_raw !== '');
      if (validRows.length > 0) {
        currentHa = Number(validRows.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0).toFixed(2));
        const prevRows = longKap.filter(r => String(r.tahun) === prevYr && r.luas_permukiman_raw !== undefined && r.luas_permukiman_raw !== null && r.luas_permukiman_raw !== '');
        if (prevRows.length > 0) {
          prevHa = Number(prevRows.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0).toFixed(2));
        }
        provisionalNote = `Tahun ${targetYrLabel} (${validRows.length} Kapanewon)`;
      } else {
        const row = settTrend.find(r => String(r.tahun) === targetYr);
        if (row) currentHa = Number(row.total_nilai);
      }
    } else if (settTrend.length > 0) {
      const latest = settTrend[settTrend.length - 1];
      currentHa = Number(latest.total_nilai);
      const first = settTrend[0];
      prevHa = (first?.total_nilai !== undefined && first?.total_nilai !== null)
        ? Number(first.total_nilai)
        : null;
    }
  }

  const hasData = currentHa !== null;
  const changePct = (currentHa !== null && prevHa !== null && prevHa > 0)
    ? (((currentHa - prevHa) / prevHa) * 100).toFixed(1)
    : null;

  return {
    hasData,
    reason: hasData ? null : 'Data tidak tersedia untuk wilayah/periode yang dipilih.',
    currentHa,
    prevHa,
    changePct,
    isProvisional,
    provisionalNote,
    filteredRows
  };
});

// -----------------------------------------------------------------------------
// API FETCH & NAVIGATION
// -----------------------------------------------------------------------------
async function loadDashboard() {
  try {
    await apiLoadDashboard({
      maxAttempts: MAX_LOAD_ATTEMPTS
    });
  } catch (err) {
    // Handled inside useDashboardData, loadError updated reactively
  }
}

function navigate(id) {
  componentError.value = null;
  layoutRef.value?.clearErrorBoundary?.();
  activeView.value = id;
  sidebarOpen.value = false;
}

onMounted(() => {
  loadDashboard();
  loadLatestStatus();
  nowTimer = setInterval(() => {
    nowTick.value = Date.now();
  }, 60000);
});

onBeforeUnmount(() => {
  if (nowTimer) {
    clearInterval(nowTimer);
    nowTimer = null;
  }
});
</script>

<template>
  <DashboardLayout
    ref="layoutRef"
    v-model:sidebar-open="sidebarOpen"
    :active-view="activeView"
    :active-title="activeModule.label"
    :logo-url="logoUrl"
    :wallpaper-url="wallpaperUrl"
    :logo-error="logoError"
    :wallpaper-error="wallpaperError"
    :modules="modules"
    :year-list="yearList"
    :valid-kal-geo="kpiData.validKalGeo"
    :total-kal="kpiData.totalKal"
    :data-as-of-date="dataAsOfDate"
    @navigate="navigate"
    @logo-error="handleLogoError"
    @toggle-theme="toggleDarkMode"
    @retry="navigate(activeView)"
  >
    <template #before-content>
      <!-- =============================================================
           GLOBAL REGION & PERIOD FILTER SYSTEM (SISTEM FILTER WILAYAH GLOBAL)
           ============================================================= -->
      <section v-if="activeView !== 'executive-summary'" class="global-filter-banner" aria-label="Status Pembaruan Data dan Filter Wilayah Global">
          <div v-if="activeView === 'overview'" class="global-filter-inner">
            <div class="global-filter-title-wrap">
              <span class="filter-main-icon"><Filter :size="16" /></span>
              <div class="filter-title-text">
                <span class="global-filter-title">Filter Wilayah & Periode Global</span>
                <span class="global-filter-sub">Sinkronisasi wilayah ke seluruh modul; filter tahun berlaku untuk curah hujan ({{ globalRainfallRange }}) &amp; permukiman ({{ globalSettlementRange }}), sedangkan data risiko bersifat statis.</span>
              </div>
            </div>

            <div class="global-filter-controls">
              <!-- Kapanewon -->
              <div class="filter-control-item">
                <label class="control-label" for="global-filter-kapanewon">
                  <Compass :size="13" />
                  <span>Kapanewon:</span>
                </label>
                <div class="custom-select-wrap">
                  <select
                    id="global-filter-kapanewon"
                    v-model="selectedKapanewon"
                    class="custom-select global-select"
                    @change="onGlobalKapanewonChange"
                  >
                    <option value="all">Semua Kapanewon (17)</option>
                    <option v-for="kap in kapanewonList" :key="kap" :value="kap">
                      {{ kap }}
                    </option>
                  </select>
                </div>
              </div>

              <!-- Kalurahan -->
              <div class="filter-control-item">
                <label class="control-label" for="global-filter-kalurahan">
                  <MapPin :size="13" />
                  <span>Kalurahan:</span>
                </label>
                <div class="custom-select-wrap">
                  <select
                    id="global-filter-kalurahan"
                    v-model="selectedKalurahan"
                    class="custom-select global-select"
                    @change="onGlobalKalurahanChange"
                  >
                    <option value="all">
                      {{ selectedKapanewon !== 'all' ? `Semua Kalurahan di ${selectedKapanewon} (${availableKalurahanList.length})` : 'Semua Kalurahan (75)' }}
                    </option>
                    <option v-for="kal in availableKalurahanList" :key="kal" :value="kal">
                      {{ kal }}
                    </option>
                  </select>
                </div>
              </div>

              <!-- Periode / Tahun -->
              <div class="filter-control-item">
                <label class="control-label" for="global-filter-year">
                  <Calendar :size="13" />
                  <span>Tahun:</span>
                </label>
                <div class="custom-select-wrap">
                  <select
                    id="global-filter-year"
                    v-model="selectedYear"
                    class="custom-select global-select"
                    @change="onGlobalYearChange"
                  >
                    <option value="all">Semua Periode / Multi-Tahun</option>
                    <option v-for="y in yearList" :key="y.value" :value="y.value" :disabled="!y.available">
                      {{ y.label }}
                    </option>
                  </select>
                </div>
              </div>

              <!-- Reset Button -->
              <button
                class="btn-reset-global"
                :disabled="!isGlobalFilterActive"
                @click="resetGlobalFilters"
              >
                <RotateCcw :size="13" />
                <span>Reset Filter</span>
              </button>
            </div>
          </div>

          <!-- Status strip baris bawah -->
          <div class="global-filter-status-strip">
            <div class="filter-status-left">
              <span class="status-dot"></span>
              <span class="filter-status-badge">
                Wilayah Aktif: <strong>{{ activeRegionName }}</strong>
              </span>
              <span v-if="selectedYear !== 'all'" class="filter-year-badge">
                Periode: <strong>Tahun {{ selectedYear }}</strong>
              </span>
              <span v-if="datasetFallbackCount > 0" class="filter-fallback-pill" :title="'Dataset aktif menggunakan arsip lokal karena WFS/REST API sedang offline.'">
                <Database :size="11" />
                <span>{{ fallbackSummaryText }}</span>
              </span>
              <span v-else class="filter-sync-text">● Terkoneksi ke Seluruh Modul</span>
            </div>
            <div class="filter-status-right" style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
              <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button
                  type="button"
                  :style="updateButtonStyle"
                  :disabled="isUpdateRunning || isCooldownActive"
                  :aria-busy="isUpdateRunning"
                  title="Ambil data terbaru dari API lalu perbarui analisis dan dashboard"
                  @click="startUpdate()"
                >
                  <span v-if="isUpdateRunning" class="spinner-sm" aria-hidden="true"></span>
                  <RefreshCw v-else :size="13" />
                  <span>{{ updateButtonLabel }}</span>
                </button>
                <span v-if="updateMessage" :style="{ fontSize: '11px', color: updateToneColor }">
                  {{ updateMessage }}
                </span>
                <span v-if="lastUpdateSource" style="font-size: 11px; color: var(--text-muted);" :title="lastUpdateFull">
                  Diperbarui {{ lastUpdateRelative }}<template v-if="lastUpdateFull"> ({{ lastUpdateFull }})</template>
                </span>
              </div>
              <span style="color: var(--text-muted); font-size: 11px;">
                {{ activeRegionContext }}
              </span>
            </div>
          </div>
        </section>
      </template>

        <!-- Error Boundary Fallback Alert (Direct componentError fallback) -->
        <div
          v-if="componentError"
          class="component-error-boundary card-container"
          role="alert"
          style="margin-bottom: 24px; padding: 24px; border: 1px solid #EF4444; border-radius: var(--radius-lg, 12px); background: rgba(239, 68, 68, 0.08); display: flex; flex-direction: column; gap: 14px;"
        >
          <div style="display: flex; align-items: center; gap: 10px; color: #EF4444; font-weight: 700; font-size: 16px;">
            <AlertTriangle :size="22" />
            <span>Bagian ini gagal dimuat</span>
          </div>
          <p style="margin: 0; font-size: 13.5px; color: var(--text-secondary); line-height: 1.5;">
            {{ componentError.message }}
          </p>
          <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button
              class="btn btn-primary"
              style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; padding: 8px 16px; cursor: pointer;"
              @click="navigate('overview')"
            >
              <Home :size="15" />
              <span>Kembali ke Beranda</span>
            </button>
            <button
              class="btn btn-outline"
              style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; padding: 8px 16px; cursor: pointer;"
              @click="navigate(activeView)"
            >
              <RotateCcw :size="15" />
              <span>Coba Muat Ulang Tampilan</span>
            </button>
          </div>
        </div>

        <template v-else>
        <!-- =====================================================================
             HALAMAN RINGKASAN EKSEKUTIF (ExecutiveSummaryView.vue)
             ===================================================================== -->
        <template v-if="activeView === 'executive-summary'">
          <ExecutiveSummaryView
            :wallpaper-url="wallpaperUrl"
            :kpi-data="kpiData"
            :risk-analysis-stats="riskAnalysisStats"
            :settlement-analysis-stats="settlementAnalysisStats"
            @navigate="navigate"
          />
        </template>

        <!-- =====================================================================
             HALAMAN 1: BERANDA (HomeView.vue)
             ===================================================================== -->
        <template v-else-if="activeView === 'overview'">
          <HomeView
            :wallpaper-url="wallpaperUrl"
            :year-list="yearList"
            :station-list="stationList"
            :kpi-data="kpiData"
            :risk-analysis-stats="riskAnalysisStats"
            :settlement-analysis-stats="settlementAnalysisStats"
            @navigate="navigate"
          />
        </template>

        <!-- =====================================================================
             HALAMAN 2: ANALISIS RISIKO BANJIR (FloodRiskView.vue)
             ===================================================================== -->
        <template v-else-if="activeView === 'risk'">
          <FloodRiskView
            :wallpaper-url="wallpaperUrl"
          />
        </template>

        <!-- =====================================================================
             HALAMAN 3: RAINFALL INTELLIGENCE (CURAH HUJAN) (RainfallView.vue)
             ===================================================================== -->
        <template v-else-if="activeView === 'rainfall'">
          <RainfallView :wallpaper-url="wallpaperUrl" />
        </template>

        <!-- =====================================================================
             HALAMAN 4 & 5: PETA GEOSPASIAL (PERMUKIMAN & STASIUN HUJAN) (GeospatialView.vue)
             ===================================================================== -->
        <template v-else-if="activeView === 'geospatial' || activeView === 'settlement' || activeView === 'stations'">
          <GeospatialView
            :active-view="activeView"
            :wallpaper-url="wallpaperUrl"
            :station-top-stats="stationTopStats"
            :total-stations="kpiData.totalStations"
          />
        </template>

        <!-- =====================================================================
             HALAMAN 6: RELASI & INTEGRASI DATA (AnalyticsView.vue)
             ===================================================================== -->
        <template v-else-if="activeView === 'relation' || activeView === 'analytics'">
          <AnalyticsView
            :wallpaper-url="wallpaperUrl"
            :year-list="yearList"
          />
        </template>

        <!-- =====================================================================
             HALAMAN 7 & 8: DATA & SUMBER + TENTANG (DataSourcesView.vue)
             ===================================================================== -->
        <template v-else-if="activeView === 'quality' || activeView === 'about'">
          <DataSourcesView
            :active-view="activeView"
            :wallpaper-url="wallpaperUrl"
          />
        </template>
      </template>
  </DashboardLayout>
</template>

<style scoped>
.filter-fallback-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: rgba(245, 158, 11, 0.12);
  color: #D97706;
  border: 1px solid rgba(245, 158, 11, 0.35);
  padding: 2px 9px;
  border-radius: 9999px;
  font-size: 11px;
  font-weight: 600;
}
</style>
