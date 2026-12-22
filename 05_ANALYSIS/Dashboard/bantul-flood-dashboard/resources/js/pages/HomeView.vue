<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import L from 'leaflet';
import PageHero from '../components/PageHero.vue';
import { MONTH_NAMES, normKey, formatNumber } from '../utils/formatters.js';
import { fetchRainfallKalurahan, fetchRainfallKalurahanMeta } from '../services/dashboardApi.js';
import { extractRainfallYears, extractSettlementYears, formatPeriodRange, getIndicatorCount, getLatestYear } from '../utils/periodMetadata.js';
import { computeStackTotals, resolveStackedLabelMode } from '../utils/chartMath.js';
import { createBarLabelsPlugin, createLineLabelsPlugin } from '../utils/chartDataLabels.js';
import { MAP_LAYER_SOURCES } from '../utils/dataSourceCatalog.js';
import SourceMeta from '../components/SourceMeta.vue';
import { AVAILABLE_RISK_CATEGORIES, getRiskCategory, getRiskColor } from '../utils/riskCalculators.js';
import { useTheme } from '../composables/useTheme.js';
import { useChartManager } from '../composables/useChartManager.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useMapLayers } from '../composables/useMapLayers.js';
import {
  AlertTriangle,
  ArrowRight,
  Building2,
  Calendar,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  CloudRain,
  Compass,
  Filter,
  Home,
  Info,
  Layers,
  MapPin,
  RotateCcw,
  ShieldAlert,
  X
} from '@lucide/vue';

const props = defineProps({
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  },
  yearList: {
    type: Array,
    default: () => []
  },
  stationList: {
    type: Array,
    default: () => []
  },
  kpiData: {
    type: Object,
    required: true
  },
  riskAnalysisStats: {
    type: Object,
    required: true
  },
  settlementAnalysisStats: {
    type: Object,
    required: true
  }
});

const emit = defineEmits(['navigate']);

const { isDarkMode } = useTheme();
const { replaceChart, destroyChart, centerTextPlugin } = useChartManager();
const { sources, analytics, geospatial, meta, loading, loadLayerData } = useDashboardData();

const rainfallYears = computed(() => extractRainfallYears(sources.value, analytics.value));
const rainfallPeriodRange = computed(() => formatPeriodRange(rainfallYears.value, 'Belum tersedia'));
const settlementYears = computed(() => extractSettlementYears(sources.value, analytics.value, geospatial.value));
const settlementTrendYears = computed(() => {
  const fromTrend = (analytics.value?.settlement ?? sources.value?.settlement ?? [])
    .map(r => String(r?.tahun ?? ''))
    .filter(y => /^\d{4}$/.test(y));
  return fromTrend.length > 0 ? fromTrend : settlementYears.value;
});
const settlementPeriodRange = computed(() => formatPeriodRange(settlementYears.value, 'Belum tersedia'));
const latestSettlementYear = computed(() => getLatestYear(settlementYears.value, ''));
const indicatorCount = computed(() => getIndicatorCount(meta.value, sources.value, 22));
const {
  selectedYear,
  selectedKapanewon,
  selectedKalurahan,
  selectedGrain,
  selectedAnalysisType,
  selectedRiskClasses,
  selectedStation,
  tempSelectedRiskClasses,
  isRiskDropdownOpen,
  activeChips,
  isGlobalFilterActive,
  kapanewonList,
  availableKalurahanList,
  isRegionFiltered,
  activeRegionName,
  activeRegionContext,
  onFilterChange,
  applyGlobalFilters: filterApplyGlobalFilters,
  resetGlobalFilters: filterResetGlobalFilters,
  removeChip: filterRemoveChip,
  handleGrainChange: filterHandleGrainChange,
  onGlobalKapanewonChange,
  onGlobalKalurahanChange,
  selectKalurahanFromMap,
  toggleRiskDropdown,
  closeRiskDropdown,
  toggleTempRiskClass,
  selectAllTempRiskClasses,
  resetRiskClassesFilter: filterResetRiskClassesFilter,
  applyRiskClassesFilter: filterApplyRiskClassesFilter
} = useDashboardFilters();

const {
  effectiveLayers,
  hasActiveLayers,
  activeRiskFeaturesCount,
  activeStationFeaturesCount,
  showLayerMetadataModal,
  layerMetadataList,
  activeLayerMetadataList,
  toggleLayer: mapToggleLayer,
  focusOnlyLayer: mapFocusOnlyLayer,
  toggleAllLayers: mapToggleAllLayers,
  syncLayersWithMap
} = useMapLayers();

// -----------------------------------------------------------------------------
// LOCAL OVERVIEW STATE
// -----------------------------------------------------------------------------
const riskDropdownRef = ref(null);
const availableRiskCategories = AVAILABLE_RISK_CATEGORIES;
const showDataInfoAccordion = ref(false);
const showOnlyActiveLayersInModal = ref(true);
const mapLayersLoading = ref(false);
const mapLayersError = ref(null);

let mainMap = null;
let riskLayerGroup = null;
let settlementLayerGroup = null;
let stationLayerGroup = null;
let rainfallKalurahanLayerGroup = null;
let rainfallKalurahanAbort = null;

const RAINFALL_SCALE_MAX_MM = 3500;
const RAINFALL_COLOR_LOW = [219, 234, 254];
const RAINFALL_COLOR_HIGH = [30, 64, 175];
const RAINFALL_NO_DATA_COLOR = '#CBD5E1';

const rainfallKalurahanData = ref(null);
const rainfallKalurahanMeta = ref(null);
const rainfallKalurahanLoading = ref(false);
const rainfallKalurahanError = ref(null);
let mapResizeObserver = null;
let unsubscribeFilter = null;

// -----------------------------------------------------------------------------
// RISK DROPDOWN & FILTER COMPUTEDS
// -----------------------------------------------------------------------------
const riskCategoryCounts = computed(() => {
  const records = sources.value.riskRecords ?? [];
  let filtered = records;
  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    filtered = records.filter(r => normKey(r.desa || r.wilayah_kalurahan || r.kalurahan) === kalNorm);
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    filtered = records.filter(r => normKey(r.kecamatan) === kapNorm);
  }
  const counts = { Tinggi: 0, Sedang: 0, Rendah: 0 };
  filtered.forEach(r => {
    const kat = getRiskCategory(r);
    if (counts[kat] !== undefined) counts[kat]++;
  });
  return counts;
});

const riskFilterSummary = computed(() => {
  const len = selectedRiskClasses.value.length;
  if (len === 3) return 'Semua Kelas (3)';
  if (len === 0) return '0 Kelas Dipilih';
  if (len === 1) return `1 Kelas: ${selectedRiskClasses.value[0]}`;
  return `${len} Kelas Dipilih`;
});

function resetRiskClassesFilter() {
  filterResetRiskClassesFilter();
}

function applyRiskClassesFilter() {
  filterApplyRiskClassesFilter();
}

function handleRiskDropdownClickOutside(event) {
  if (isRiskDropdownOpen.value && riskDropdownRef.value && !riskDropdownRef.value.contains(event.target)) {
    closeRiskDropdown();
  }
}

function handleRiskDropdownKeydown(event) {
  if (event.key === 'Escape' && isRiskDropdownOpen.value) {
    closeRiskDropdown();
  }
}

function removeChip(id) {
  filterRemoveChip(id);
}

function resetAllFilters() {
  resetGlobalFilters();
}

function handleGrainChange(grain) {
  filterHandleGrainChange(grain);
}

function onGlobalYearChange() {
  filterApplyGlobalFilters();
}

function resetGlobalFilters() {
  filterResetGlobalFilters();
  resetMapHome();
}

function onKapanewonChange() {
  onGlobalKapanewonChange();
}

function onKalurahanChange() {
  onGlobalKalurahanChange();
}

function applyFilters() {
  filterApplyGlobalFilters();
}

// -----------------------------------------------------------------------------
// OVERVIEW STATS & HERO METRICS
// -----------------------------------------------------------------------------
const activeRainfallParentKapanewon = computed(() => {
  if (selectedKapanewon.value !== 'all') return selectedKapanewon.value;
  if (selectedKalurahan.value !== 'all') {
    const dim = (sources.value.dimWilayah ?? []).find(d => normKey(d.desa) === normKey(selectedKalurahan.value));
    return dim?.kecamatan || '';
  }
  return '';
});

function filterRainfallRecordsForCards(jenisPeriode) {
  const allRecords = sources.value.rainfallRecords ?? [];
  let list = allRecords.filter(r => r.jenis_periode === jenisPeriode);

  if (selectedStation.value && selectedStation.value !== 'all') {
    const targetClean = normKey(selectedStation.value.replace(/^Stasiun\s+/i, ''));
    list = list.filter(r =>
      (r.spatial_station_name && normKey(r.spatial_station_name) === normKey(selectedStation.value)) ||
      (normKey(r.nama_stasiun) === targetClean && !String(r.base_id_data || r.id_data || '').startsWith('9.29.'))
    );
  } else if (activeRainfallParentKapanewon.value) {
    const kapNorm = normKey(activeRainfallParentKapanewon.value);
    list = list.filter(r => r.kapanewon && normKey(r.kapanewon) === kapNorm);
  }

  if (selectedYear.value !== 'all') {
    list = list.filter(r => String(r.tahun) === String(selectedYear.value));
  }
  return list;
}

const annualStats = computed(() => {
  const isYearSelected = selectedYear.value !== 'all';
  const records = filterRainfallRecordsForCards('TAHUNAN');
  const validRows = records
    .map(r => ({ tahun: String(r.tahun), val: getValidRainfallNum(r) }))
    .filter(r => r.val !== null);

  if (validRows.length === 0) {
    return {
      hasData: false,
      label: isYearSelected ? `Curah Hujan Tahun ${selectedYear.value}` : 'Tahun Curah Hujan Tertinggi',
      peakYear: 'Data Tidak Tersedia',
      peakVal: null,
      meanVal: null,
      scopeNote: activeRainfallParentKapanewon.value
        ? `Tidak tersedia observasi tahunan pada 22 indikator API untuk ${activeRainfallParentKapanewon.value}${isYearSelected ? ` (${selectedYear.value})` : ''}`
        : `Data observasi tahunan tidak tersedia untuk periode ${isYearSelected ? selectedYear.value : 'terpilih'}`
    };
  }

  const byYear = new Map();
  let totalSum = 0;
  validRows.forEach(({ tahun, val }) => {
    totalSum += val;
    if (!byYear.has(tahun)) byYear.set(tahun, []);
    byYear.get(tahun).push(val);
  });

  const yearStatusMap = new Map(
    (analytics.value.annual ?? []).map(r => [String(r?.tahun ?? ''), String(r?.year_status ?? 'UNKNOWN').toUpperCase()])
  );
  const yearStatusOf = (yr) => yearStatusMap.get(String(yr)) ?? 'UNKNOWN';
  const isPartialYearRow = (yr) => yearStatusOf(yr) === 'PARTIAL';
  const isUnknownYearRow = (yr) => yearStatusOf(yr) === 'UNKNOWN';
  const yearStatusSuffix = (yr) => isPartialYearRow(yr)
    ? ' (Parsial)'
    : (isUnknownYearRow(yr) ? ' (Status tidak diketahui)' : '');

  const yearEntries = Array.from(byYear.entries()).map(([yr, vals]) => ({
    yr,
    mean: vals.reduce((a, b) => a + b, 0) / vals.length
  }));
  const fullEntries = yearEntries.filter(e => yearStatusOf(e.yr) === 'FULL');
  const peakPool = fullEntries.length > 0 ? fullEntries : yearEntries;
  let peak = null;
  peakPool.forEach(e => {
    if (!peak || e.mean > peak.mean) peak = e;
  });
  const peakYear = peak?.yr ?? null;
  const peakMean = peak?.mean ?? null;
  const peakIsPartial = fullEntries.length === 0 && yearEntries.length > 0;

  const overallMean = totalSum / validRows.length;
  const scopeLabel = selectedStation.value !== 'all'
    ? selectedStation.value
    : (activeRainfallParentKapanewon.value ? `Kapanewon ${activeRainfallParentKapanewon.value}` : `${indicatorCount.value} indikator API, ${rainfallPeriodRange.value}`);

  return {
    hasData: true,
    label: isYearSelected
      ? `Curah Hujan Tahun ${selectedYear.value}${yearStatusSuffix(selectedYear.value)}`
      : `Tahun Curah Hujan Tertinggi${peakIsPartial ? ' (Tanpa Tahun Penuh)' : ' (Data Penuh)'}`,
    peakYear,
    peakVal: formatNumber(peakMean, 2),
    meanVal: formatNumber(overallMean, 2),
    scopeNote: isYearSelected
      ? `Tahun ${selectedYear.value} · ${scopeLabel}${isPartialYearRow(selectedYear.value) ? ' · Kelengkapan statistik parsial (bukan tahun penuh)' : (isUnknownYearRow(selectedYear.value) ? ' · Status kelengkapan tidak tersedia' : '')}`
      : `Rata-rata periode: ${formatNumber(overallMean, 2)} mm/tahun (${scopeLabel}) · Puncak diprioritaskan dari tahun berstatus FULL`
  };
});

const monthlyPeakStats = computed(() => {
  const records = filterRainfallRecordsForCards('BULANAN');
  const byMonth = new Map();
  records.forEach(r => {
    const val = getValidRainfallNum(r);
    const b = Number(r.bulan);
    if (val !== null && b >= 1 && b <= 12) {
      if (!byMonth.has(b)) byMonth.set(b, []);
      byMonth.get(b).push(val);
    }
  });

  if (byMonth.size === 0) {
    return {
      hasData: false,
      peakMonth: 'Data Tidak Tersedia',
      peakVal: null,
      minMonth: null,
      minVal: null,
      scopeNote: activeRainfallParentKapanewon.value
        ? `Observasi bulanan tidak tersedia untuk ${activeRainfallParentKapanewon.value}${selectedYear.value !== 'all' ? ` (${selectedYear.value})` : ''}`
        : `Data observasi bulanan tidak tersedia untuk periode ${selectedYear.value !== 'all' ? selectedYear.value : 'terpilih'}`
    };
  }

  let peakB = null;
  let peakMean = null;
  let minB = null;
  let minMean = null;
  byMonth.forEach((vals, b) => {
    const mean = vals.reduce((a, bVal) => a + bVal, 0) / vals.length;
    if (peakMean === null || mean > peakMean) { peakMean = mean; peakB = b; }
    if (minMean === null || mean < minMean) { minMean = mean; minB = b; }
  });

  const scopeSuffix = selectedStation.value !== 'all'
    ? selectedStation.value
    : (activeRainfallParentKapanewon.value ? `Kapanewon ${activeRainfallParentKapanewon.value}` : '22 indikator API');

  return {
    hasData: true,
    peakMonth: MONTH_NAMES[(peakB || 1) - 1] || 'Januari',
    peakVal: formatNumber(peakMean, 2),
    minMonth: MONTH_NAMES[(minB || 1) - 1] || 'Agustus',
    minVal: formatNumber(minMean, 2),
    scopeNote: `Terendah: ${MONTH_NAMES[(minB || 1) - 1]} (${formatNumber(minMean, 2)} mm/bulan) · ${scopeSuffix}${selectedYear.value !== 'all' ? ` · ${selectedYear.value}` : ''}`
  };
});

const heroMetricsOverview = computed(() => [
  {
    label: selectedKalurahan.value !== 'all' ? 'Kalurahan Terpilih' : selectedKapanewon.value !== 'all' ? 'Kalurahan Wilayah' : 'Kalurahan Valid',
    value: selectedKalurahan.value !== 'all' ? selectedKalurahan.value : selectedKapanewon.value !== 'all' ? `${availableKalurahanList.value.length} Kalurahan` : `${props.kpiData.validKalGeo} / ${props.kpiData.totalKal}`,
    note: selectedKalurahan.value !== 'all' ? `Kapanewon ${selectedKapanewon.value}` : `${formatNumber(props.kpiData.completenessPct, 1)}% Geometri Valid`
  },
  {
    label: 'Risiko Tinggi',
    value: props.kpiData.hasRiskData ? `${props.kpiData.highRiskValue} Record` : 'Data tidak tersedia',
    note: props.kpiData.hasRiskData ? `${props.kpiData.highRiskPct}% dari Total` : 'Tidak ada catatan risiko'
  },
  {
    label: 'Stasiun Pantau',
    value: props.kpiData.hasStationData ? `${props.kpiData.stationValue} Titik` : 'Belum Tervalidasi',
    note: props.kpiData.hasStationData ? `${props.kpiData.stationValue} Titik Terpetakan (dari 22 indikator API)` : 'Stasiun → Kalurahan belum tervalidasi'
  }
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

  if (selectedRiskClasses.value.length < 3) {
    filtered = filtered.filter(r => {
      const trisk = Number(r.trisk);
      const skor = Number(r.skor_trisk);
      let kat = 'Rendah';
      if (skor >= 3 || trisk >= 5) kat = 'Tinggi';
      else if (skor === 2 || trisk === 4) kat = 'Sedang';
      return selectedRiskClasses.value.includes(kat);
    });
  }

  const counts = {
    tinggi: 0,
    sedang: 0,
    rendah: 0
  };

  filtered.forEach(r => {
    const trisk = Number(r.trisk);
    const skor = Number(r.skor_trisk);
    if (skor >= 3 || trisk >= 5) counts.tinggi += 1;
    else if (skor === 2 || trisk === 4) counts.sedang += 1;
    else counts.rendah += 1;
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
      rendah: total > 0 ? ((counts.rendah / total) * 100).toFixed(1) : '0,0'
    }
  };
});

// -----------------------------------------------------------------------------
// TOP 10 KALURAHAN RAWAN BANJIR
// -----------------------------------------------------------------------------
const top10KalurahanList = computed(() => {
  const summary = sources.value.riskKalurahanSummary ?? [];
  const dim = sources.value.dimWilayah ?? [];

  let list = summary.map(row => {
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
  });

  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    list = list.filter(r => normKey(r.kalurahan) === kalNorm);
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    list = list.filter(r => normKey(r.kapanewon) === kapNorm);
  }

  return list
    .sort((a, b) => b.recordCount - a.recordCount || b.skor - a.skor)
    .slice(0, 10);
});

// -----------------------------------------------------------------------------
// LEAFLET MAP IMPLEMENTATION — 4 LAYER INDEPENDEN (BERANDA)
// -----------------------------------------------------------------------------
function toggleLayer(key) {
  mapToggleLayer(key);
  afterLayerStateChange();
}

function focusOnlyLayer(key) {
  mapFocusOnlyLayer(key);
  afterLayerStateChange();
}

function toggleAllLayers(state = true) {
  mapToggleAllLayers(state);
  afterLayerStateChange();
}

const homeLayerMetadataList = computed(() => layerMetadataList.value.filter(l => l.key !== 'rainfall'));
const homeActiveLayerMetadataList = computed(() => activeLayerMetadataList.value.filter(l => l.key !== 'rainfall'));

const layerSourceShort = (key) => MAP_LAYER_SOURCES[key]?.system ?? '';

function syncLayersVisibility() {
  syncLayersWithMap(mainMap, {
    hujan_kalurahan: rainfallKalurahanLayerGroup,
    risk: riskLayerGroup,
    settlement: settlementLayerGroup,
    stations: stationLayerGroup
  });
}

// -----------------------------------------------------------------------------
// LAYER CURAH HUJAN PER KALURAHAN (observasi stasiun resmi, tanpa interpolasi)
// -----------------------------------------------------------------------------
function rainfallKalurahanColor(value) {
  const ratio = Math.max(0, Math.min(Number(value) / RAINFALL_SCALE_MAX_MM, 1));
  const rgb = RAINFALL_COLOR_LOW.map((channel, index) =>
    Math.round(channel + (RAINFALL_COLOR_HIGH[index] - channel) * ratio)
  );
  return `rgb(${rgb.join(', ')})`;
}

function rainfallKalurahanStyle(properties = {}) {
  const hasValue = properties.curah_hujan_mm !== null && properties.curah_hujan_mm !== undefined;
  const isObserved = properties.status === 'OBSERVED';

  return {
    color: isObserved ? '#1D4ED8' : (hasValue ? '#3B82F6' : '#94A3B8'),
    weight: isObserved ? 1.6 : 1.0,
    opacity: 0.9,
    fillColor: hasValue ? rainfallKalurahanColor(properties.curah_hujan_mm) : RAINFALL_NO_DATA_COLOR,
    fillOpacity: hasValue ? (isObserved ? 0.65 : 0.45) : 0.35,
    dashArray: isObserved ? null : (hasValue ? '5 3' : '3 3')
  };
}

function rainfallStatusLabel(status) {
  if (status === 'OBSERVED') return 'Observasi langsung';
  if (status === 'KAPANEWON_CONTEXT') return 'Konteks Kapanewon';

  return 'Tidak ada data';
}

function rainfallKalurahanPopupHtml(properties) {
  const hasValue = properties.curah_hujan_mm !== null && properties.curah_hujan_mm !== undefined;
  const nilai = hasValue ? `${formatNumber(properties.curah_hujan_mm, 1)} mm/tahun` : 'Tidak tersedia';
  const stasiun = (properties.stasiun ?? []).join(', ') || '-';
  const minMax = properties.curah_hujan_min_mm !== null && properties.curah_hujan_max_mm !== null
    ? `${formatNumber(properties.curah_hujan_min_mm, 1)} – ${formatNumber(properties.curah_hujan_max_mm, 1)} mm`
    : '-';
  const catatan = properties.status === 'OBSERVED'
    ? 'Observasi langsung dari stasiun di dalam poligon Kalurahan. Nilai tidak mewakili rata-rata seluruh wilayah Kalurahan.'
    : properties.status === 'KAPANEWON_CONTEXT'
      ? 'Nilai konteks Kapanewon induk berdasarkan rata-rata observasi stasiun yang tersedia. Nilai ini bukan pengukuran langsung Kalurahan.'
      : 'Tidak ada observasi valid untuk Kalurahan ini pada periode tersedia.';

  return `
    <div class="custom-popup-content">
      <div class="popup-title">${properties.nama_kalurahan}</div>
      <div class="popup-row"><span>Kapanewon:</span> <strong>${properties.nama_kapanewon}</strong></div>
      <div class="popup-row"><span>Curah hujan:</span> <strong>${nilai}</strong></div>
      <div class="popup-row"><span>Status sumber nilai:</span> <strong>${rainfallStatusLabel(properties.status)}</strong></div>
      <div class="popup-row"><span>Periode data:</span> <strong>${properties.periode || '-'}</strong></div>
      <div class="popup-row"><span>Tahun valid:</span> <strong>${properties.jumlah_tahun_valid ?? 0}</strong></div>
      <div class="popup-row"><span>Jumlah stasiun:</span> <strong>${properties.jumlah_stasiun ?? 0}</strong></div>
      <div class="popup-row"><span>Stasiun:</span> <strong>${stasiun}</strong></div>
      <div class="popup-row"><span>Rentang nilai:</span> <strong>${minMax}</strong></div>
      <div class="popup-row"><span>Sumber:</span> <strong>${properties.sumber}</strong></div>
      <div class="popup-note">${catatan}</div>
    </div>
  `;
}

function renderRainfallKalurahanLayer(data) {
  if (!mainMap) return;

  if (rainfallKalurahanLayerGroup) {
    rainfallKalurahanLayerGroup.remove();
    rainfallKalurahanLayerGroup = null;
  }
  if (!data?.features?.length) return;

  rainfallKalurahanLayerGroup = L.geoJSON(data, {
    pane: 'hujanPane',
    style: (feature) => rainfallKalurahanStyle(feature.properties ?? {}),
    onEachFeature: (feature, layer) => {
      const properties = feature.properties ?? {};
      const nilai = properties.curah_hujan_mm !== null && properties.curah_hujan_mm !== undefined
        ? `${formatNumber(properties.curah_hujan_mm, 1)} mm/tahun`
        : 'NO_DATA';
      const suffix = properties.status === 'KAPANEWON_CONTEXT' ? ' (konteks Kapanewon)' : '';
      layer.bindTooltip(`${properties.nama_kalurahan} — ${nilai}${suffix}`, { sticky: true });
      layer.bindPopup(rainfallKalurahanPopupHtml(properties));
    }
  });

  syncLayersVisibility();
  // Tetap di bawah layer lain meskipun ditambahkan belakangan.
  rainfallKalurahanLayerGroup.bringToBack();
}

async function loadRainfallKalurahanLayer() {
  if (!effectiveLayers.value.hujan_kalurahan) return;

  if (rainfallKalurahanLayerGroup && rainfallKalurahanData.value) {
    syncLayersVisibility();
    return;
  }

  rainfallKalurahanAbort?.abort();
  const controller = new AbortController();
  rainfallKalurahanAbort = controller;
  rainfallKalurahanLoading.value = true;
  rainfallKalurahanError.value = null;

  try {
    if (!rainfallKalurahanMeta.value) {
      rainfallKalurahanMeta.value = await fetchRainfallKalurahanMeta();
    }
    const data = await fetchRainfallKalurahan({ signal: controller.signal });
    if (controller.signal.aborted) return;
    rainfallKalurahanData.value = data;
    renderRainfallKalurahanLayer(data);
  } catch (err) {
    if (err?.name === 'AbortError' || controller.signal.aborted) return;
    rainfallKalurahanError.value = `Gagal memuat curah hujan Kalurahan: ${err?.message || 'Error'}`;
  } finally {
    if (rainfallKalurahanAbort === controller) {
      rainfallKalurahanAbort = null;
      rainfallKalurahanLoading.value = false;
    }
  }
}

function afterLayerStateChange() {
  if (effectiveLayers.value.hujan_kalurahan) {
    loadRainfallKalurahanLayer();
  } else {
    rainfallKalurahanAbort?.abort();
    rainfallKalurahanAbort = null;
    rainfallKalurahanLoading.value = false;
  }
  syncLayersVisibility();
}

function destroyMainMap() {
  if (mapResizeObserver) {
    mapResizeObserver.disconnect();
    mapResizeObserver = null;
  }
  rainfallKalurahanAbort?.abort();
  rainfallKalurahanAbort = null;
  rainfallKalurahanLoading.value = false;
  if (rainfallKalurahanLayerGroup) { rainfallKalurahanLayerGroup.remove(); rainfallKalurahanLayerGroup = null; }
  if (riskLayerGroup) { riskLayerGroup.remove(); riskLayerGroup = null; }
  if (settlementLayerGroup) { settlementLayerGroup.remove(); settlementLayerGroup = null; }
  if (stationLayerGroup) { stationLayerGroup.remove(); stationLayerGroup = null; }
  if (mainMap) {
    mainMap.remove();
    mainMap = null;
  }
}

async function renderMap() {
  await nextTick();
  const container = document.getElementById('district-map');
  if (!container) return;

  mapLayersLoading.value = true;
  mapLayersError.value = null;

  try {
    destroyMainMap();

    mainMap = L.map(container, {
      scrollWheelZoom: false,
      zoomControl: false
    }).setView([-7.91, 110.36], 11);

    // Pane khusus agar poligon curah hujan selalu di bawah layer lain.
    if (!mainMap.getPane('hujanPane')) {
      const hujanPane = mainMap.createPane('hujanPane');
      hujanPane.style.zIndex = '390';
    }

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(mainMap);

    L.control.scale({ imperial: false, position: 'bottomleft' }).addTo(mainMap);

    setTimeout(() => {
      mainMap?.invalidateSize();
    }, 150);

    const [riskData, settleData, stationData] = await Promise.all([
      loadLayerData('risk'),
      loadLayerData('settlement'),
      loadLayerData('stations')
    ]);

    if (!mainMap) return;

    // 1. LAYER 1: CURAH HUJAN - hanya 9 titik stasiun resmi WFS yang ditampilkan.

    // 2. LAYER 2: RISIKO BANJIR (WFS GEONODE:TRISK_BANJIR — 249 ZONA POLIGON)
    if (riskData && riskData.features?.length) {
      riskLayerGroup = L.geoJSON(riskData, {
        style: (feature) => {
          const p = feature.properties ?? {};
          const skor = Number(p.skor_trisk) || (p.trisk >= 5 ? 3 : p.trisk >= 4 ? 2 : 1);
          let fillColor = '#FDD835';
          if (skor === 3) fillColor = '#E53935';
          else if (skor === 2) fillColor = '#FB8C00';

          return {
            color: isDarkMode.value ? '#1E293B' : '#7F1D1D',
            weight: 1.2,
            opacity: 0.9,
            fillColor,
            fillOpacity: isDarkMode.value ? 0.6 : 0.55
          };
        },
        onEachFeature: (feature, layer) => {
          const p = feature.properties ?? {};
          const desa = p.desa_23 || p.desa || p.nama_kalurahan_standar || 'Desa';
          const kec = p.kecamatan || p.nama_kapanewon_standar || '';
          const riskId = p.risk_record_id || feature.id || 'RISK';
          const skor = Number(p.skor_trisk) || (p.trisk >= 5 ? 3 : p.trisk >= 4 ? 2 : 1);
          const kat = skor === 3 ? 'Tinggi' : skor === 2 ? 'Sedang' : 'Rendah';
          const badgeClass = skor === 3 ? 'badge-risk-high' : skor === 2 ? 'badge-risk-medium' : 'badge-risk-verylow';
          const luasRaw = p.luas_23 ?? p.luas;
          const luasNum = Number(luasRaw);
          const luas = Number.isFinite(luasNum) && luasNum > 0
            ? `${formatNumber(luasNum / 10000, 2)} ha`
            : 'Data belum tersedia';
          const ipt = p.ipt_1 || p.ipt || '-';
          const tkap = p.tkap || '-';

          layer.bindTooltip(`⚠️ <b>Zona ${riskId} (${desa})</b><br/>Risiko: <b>${kat} (Skor ${skor})</b>`, { sticky: true });

          layer.bindPopup(`
            <div class="custom-popup-content">
              <div class="popup-title">⚠️ Zona Risiko Banjir (${riskId})</div>
              <div class="popup-row"><span>Wilayah:</span> <strong>${desa}</strong>, Kapanewon ${kec}</div>
              <div class="popup-row"><span>Tingkat Risiko:</span> <span class="badge-risk ${badgeClass}">${kat} (Skor ${skor})</span></div>
              <div class="popup-row"><span>Luas Zona:</span> <strong>${luas}</strong></div>
              <div class="popup-row"><span>Indeks (IPT / TKAP):</span> <strong>${ipt} / ${tkap}</strong></div>
              <div class="popup-row"><span>Sumber Data:</span> <strong>WFS geonode:trisk_banjir</strong></div>
              <div class="popup-row"><span>Status Data:</span> <span class="badge-status-pill">Data Statis WFS (Geoportal Bantul)</span></div>
              <div class="popup-row"><span>Sistem Koordinat:</span> <strong>EPSG:4326</strong></div>
            </div>
          `);

          layer.on({
            mouseover: () => layer.setStyle({ fillOpacity: 0.85, weight: 2.5, color: '#B91C1C' }),
            mouseout: () => riskLayerGroup?.resetStyle(layer),
            click: () => {
              selectKalurahanFromMap(desa);
            }
          });
        }
      });
    }

    // 3. LAYER 3: PERMUKIMAN RAWAN BANJIR (WFS STATISTIK — 75 KALURAHAN)
    if (settleData && settleData.features?.length) {
      settlementLayerGroup = L.geoJSON(settleData, {
        style: (feature) => styleSettlementFeature(feature),
        onEachFeature: (feature, layer) => {
          const p = feature.properties ?? {};
          const name = p.wilayah || p.namobj || 'Kalurahan';

          layer.bindTooltip(buildSettlementTooltip(p), { sticky: true });
          layer.bindPopup(buildSettlementPopup(p));

          layer.on({
            mouseover: () => layer.setStyle({ fillOpacity: 0.8, weight: 2.5, color: '#4C1D95' }),
            mouseout: () => settlementLayerGroup?.resetStyle(layer),
            click: () => {
              selectKalurahanFromMap(name);
            }
          });
        }
      });
    }

    // 4. LAYER 4: STASIUN/POS HUJAN (WFS GEONODE:POSHUJAN_PT_5K — 9 TITIK)
    if (stationData && stationData.features?.length) {
      stationLayerGroup = L.geoJSON(stationData, {
        pointToLayer: (_, latlng) =>
          L.circleMarker(latlng, {
            radius: 8,
            fillColor: '#06B6D4',
            color: '#FFFFFF',
            weight: 2.5,
            opacity: 1,
            fillOpacity: 0.95
          }),
        onEachFeature: (feature, layer) => {
          const p = feature.properties ?? {};
          const name = p.namobj || p.nama_stasiun || 'Stasiun Hujan';
          const lat = feature.geometry?.coordinates?.[1]?.toFixed(5) || '-';
          const lng = feature.geometry?.coordinates?.[0]?.toFixed(5) || '-';

          layer.bindTooltip(`📡 <b>${name}</b><br/>Pos Pemantau Hujan`, { sticky: true });

          layer.bindPopup(`
            <div class="custom-popup-content">
              <div class="popup-title">📡 ${name}</div>
              <div class="popup-row"><span>Tipe:</span> <strong>Pos Pemantau Curah Hujan</strong></div>
              <div class="popup-row"><span>Koordinat:</span> <strong>${lat}, ${lng}</strong></div>
              <div class="popup-row"><span>Sumber Data:</span> <strong>WFS geonode:poshujan_pt_5k</strong></div>
              <div class="popup-row"><span>Jenis Data:</span> <span class="badge-status-pill">Lokasi Pos Hujan (WFS Geoportal)</span></div>
              <div class="popup-row"><span>Sistem Koordinat:</span> <strong>EPSG:4326</strong></div>
            </div>
          `);
        }
      });
    }

    syncLayersVisibility();
    updateRiskMapLayer();
    updateStationMapLayer();

    if (effectiveLayers.value.hujan_kalurahan) {
      loadRainfallKalurahanLayer();
    }

    setTimeout(() => {
      mainMap?.invalidateSize();
    }, 250);

    if (window.ResizeObserver) {
      mapResizeObserver = new ResizeObserver(() => {
        if (mainMap) {
          mainMap.invalidateSize();
        }
      });
      mapResizeObserver.observe(container);
    }
  } catch (err) {
    console.error('[Leaflet mainMap Error]', err);
    mapLayersError.value = 'Gagal memuat sebagian data spasial peta: ' + (err?.message || 'Error');
  } finally {
    mapLayersLoading.value = false;
  }
}

function resolveSettlementFeatureMetrics(props = {}) {
  const targetYear = selectedYear.value === 'all' ? (latestSettlementYear.value || '') : String(selectedYear.value);
  const yearLabel = targetYear
    ? (selectedYear.value === 'all' ? `${targetYear} (Data Terbaru)` : targetYear)
    : 'Tahun belum tersedia';
  const raw = props[`tahun_${targetYear}`];
  const isValid = raw !== null && raw !== undefined && raw !== '' && Number.isFinite(Number(raw));
  const luas = isValid ? Number(raw) : null;
  const displayText = isValid ? `${formatNumber(luas, 2)} ha` : 'Data belum tersedia';

  const raw2020 = props.tahun_2020;
  const has2020 = raw2020 !== null && raw2020 !== undefined && raw2020 !== '' && Number.isFinite(Number(raw2020));
  const display2020 = has2020 ? `${formatNumber(Number(raw2020), 2)} ha` : 'Data belum tersedia';

  return { targetYear, yearLabel, luas, displayText, display2020 };
}

function styleSettlementFeature(feature) {
  const p = feature?.properties ?? {};
  const { luas } = resolveSettlementFeatureMetrics(p);
  if (luas === null) {
    return {
      color: '#64748B',
      weight: 1.2,
      opacity: 0.75,
      fillColor: '#94A3B8',
      fillOpacity: isDarkMode.value ? 0.25 : 0.22
    };
  }
  let fillColor = '#C4B5FD';
  if (luas > 10) fillColor = '#6D28D9';
  else if (luas > 5) fillColor = '#8B5CF6';
  else if (luas > 0) fillColor = '#A78BFA';

  return {
    color: '#5B21B6',
    weight: 1.5,
    opacity: 0.85,
    fillColor,
    fillOpacity: isDarkMode.value ? 0.5 : 0.45
  };
}

function buildSettlementTooltip(p = {}) {
  const name = p.wilayah || p.namobj || 'Kalurahan';
  const { yearLabel, displayText } = resolveSettlementFeatureMetrics(p);
  return `🏘️ <b>Kalurahan ${name}</b><br/>Permukiman Rawan (${yearLabel}): <b>${displayText}</b>`;
}

function buildSettlementPopup(p = {}) {
  const name = p.wilayah || p.namobj || 'Kalurahan';
  const { targetYear, yearLabel, displayText, display2020 } = resolveSettlementFeatureMetrics(p);
  const fcode = p.fcode || 'BA03080040';
  const baselineRow = targetYear !== '2020'
    ? `<div class="popup-row"><span>Luas Rawan (2020 Baseline):</span> <strong>${display2020}</strong></div>`
    : '';

  return `
    <div class="custom-popup-content">
      <div class="popup-title">🏘️ Permukiman Rawan — Kalurahan ${name}</div>
      <div class="popup-row"><span>Luas Rawan (${yearLabel}):</span> <strong>${displayText}</strong></div>
      ${baselineRow}
      <div class="popup-row"><span>FCode Geospasial:</span> <strong>${fcode}</strong></div>
      <div class="popup-row"><span>Sumber Data:</span> <strong>WFS Geoportal Bantul (Statistik Permukiman)</strong></div>
      <div class="popup-row"><span>Jenis Data:</span> <span class="badge-status-pill">Data Historis &amp; Berjalan (WFS)</span></div>
      <div class="popup-row"><span>Sistem Koordinat:</span> <strong>EPSG:4326</strong></div>
    </div>
  `;
}

function updateSettlementMapLayer() {
  if (!settlementLayerGroup) return;
  settlementLayerGroup.eachLayer(layer => {
    const feature = layer.feature;
    const p = feature?.properties ?? {};
    layer.setStyle(styleSettlementFeature(feature));
    if (layer.getTooltip()) {
      layer.setTooltipContent(buildSettlementTooltip(p));
    }
    if (layer.getPopup()) {
      layer.setPopupContent(buildSettlementPopup(p));
    }
  });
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

function updateRiskMapLayer() {
  if (!riskLayerGroup) return;

  const activeClasses = selectedRiskClasses.value;
  const targetKalNorm = selectedKalurahan.value !== 'all' ? normKey(selectedKalurahan.value) : '';
  const targetKapNorm = selectedKapanewon.value !== 'all' ? normKey(selectedKapanewon.value) : '';

  let visibleCount = 0;

  riskLayerGroup.eachLayer(layer => {
    const p = layer.feature?.properties ?? {};
    const trisk = Number(p.trisk);
    const skor = Number(p.skor_trisk);
    let kat = 'Rendah';
    if (skor >= 3 || trisk >= 5) kat = 'Tinggi';
    else if (skor === 2 || trisk === 4) kat = 'Sedang';

    const classMatch = activeClasses.includes(kat);

    const kal = normKey(p.desa_23 || p.desa || p.nama_kalurahan_standar);
    const kec = normKey(p.kecamatan || p.nama_kapanewon_standar);
    let regionMatch = true;
    if (targetKalNorm) {
      regionMatch = (kal === targetKalNorm);
    } else if (targetKapNorm) {
      regionMatch = (kec === targetKapNorm || kec.includes(targetKapNorm));
    }

    const isVisible = classMatch && regionMatch;

    if (isVisible) {
      visibleCount++;
      const fillColor = getRiskColor(kat);

      layer.setStyle({
        fillColor,
        fillOpacity: isDarkMode.value ? 0.6 : 0.55,
        opacity: 0.9,
        weight: 1.2,
        color: isDarkMode.value ? '#1E293B' : '#7F1D1D'
      });
      if (layer._path) {
        layer._path.style.display = '';
        layer._path.style.pointerEvents = 'auto';
      }
    } else {
      layer.setStyle({
        fillOpacity: 0,
        opacity: 0,
        weight: 0
      });
      if (layer._path) {
        layer._path.style.display = 'none';
        layer._path.style.pointerEvents = 'none';
      }
    }
  });

  activeRiskFeaturesCount.value = visibleCount;
}

function updateStationMapLayer() {
  if (!stationLayerGroup) return;

  const targetStationNorm = selectedStation.value !== 'all' ? normKey(selectedStation.value) : '';
  let visibleCount = 0;

  stationLayerGroup.eachLayer(layer => {
    const p = layer.feature?.properties ?? {};
    const name = p.namobj || p.nama_stasiun || '';
    const isMatch = !targetStationNorm || normKey(name) === targetStationNorm;

    if (isMatch) {
      visibleCount++;
      const isFocused = Boolean(targetStationNorm);
      layer.setStyle?.({
        radius: isFocused ? 11 : 8,
        fillColor: '#06B6D4',
        color: '#FFFFFF',
        weight: isFocused ? 3 : 2.5,
        opacity: 1,
        fillOpacity: 0.95
      });
      if (layer._path) {
        layer._path.style.display = '';
        layer._path.style.pointerEvents = 'auto';
      }
    } else {
      layer.setStyle?.({
        fillOpacity: 0,
        opacity: 0,
        weight: 0
      });
      if (layer._path) {
        layer._path.style.display = 'none';
        layer._path.style.pointerEvents = 'none';
      }
    }
  });

  activeStationFeaturesCount.value = visibleCount;
}

function flyToActiveRegion() {
  if (!mainMap) return;
  if (selectedKalurahan.value === 'all' && selectedKapanewon.value === 'all') {
    if (selectedAnalysisType.value === 'stations' && selectedStation.value !== 'all' && stationLayerGroup) {
      const targetStationNorm = normKey(selectedStation.value);
      let matchedStationLayer = null;
      stationLayerGroup.eachLayer(layer => {
        const p = layer.feature?.properties ?? {};
        const name = p.namobj || p.nama_stasiun || '';
        if (normKey(name) === targetStationNorm) {
          matchedStationLayer = layer;
        }
      });
      if (matchedStationLayer?.getLatLng) {
        mainMap.setView(matchedStationLayer.getLatLng(), 13, { animate: true });
        return;
      }
    }
    resetMapHome();
    return;
  }

  const targetKalNorm = selectedKalurahan.value !== 'all' ? normKey(selectedKalurahan.value) : null;
  const targetKapNorm = selectedKapanewon.value !== 'all' ? normKey(selectedKapanewon.value) : null;
  let matchingLayer = null;
  const latlngs = [];

  if (settlementLayerGroup) {
    settlementLayerGroup.eachLayer(layer => {
      const p = layer.feature?.properties ?? {};
      const kal = normKey(p.wilayah || p.namobj || p.desa);
      if (targetKalNorm && kal === targetKalNorm) {
        matchingLayer = layer;
      }
    });
  }

  if (riskLayerGroup) {
    riskLayerGroup.eachLayer(layer => {
      const p = layer.feature?.properties ?? {};
      const kal = normKey(p.desa_23 || p.desa || p.nama_kalurahan_standar);
      const kec = normKey(p.kecamatan || p.nama_kapanewon_standar);
      if (targetKalNorm && kal === targetKalNorm) {
        if (!matchingLayer) matchingLayer = layer;
        if (layer.getBounds) {
          const b = layer.getBounds();
          latlngs.push(b.getSouthWest());
          latlngs.push(b.getNorthEast());
        }
      } else if (!targetKalNorm && targetKapNorm && (kec === targetKapNorm || kec.includes(targetKapNorm))) {
        if (layer.getBounds) {
          const b = layer.getBounds();
          latlngs.push(b.getSouthWest());
          latlngs.push(b.getNorthEast());
        }
      }
    });
  }

  if (matchingLayer && matchingLayer.getBounds) {
    mainMap.fitBounds(matchingLayer.getBounds().pad(0.2), { maxZoom: 13, animate: true });
    matchingLayer.openPopup();
  } else if (latlngs.length > 0) {
    const groupBounds = L.latLngBounds(latlngs);
    if (groupBounds.isValid()) {
      mainMap.fitBounds(groupBounds.pad(0.15), { maxZoom: 13, animate: true });
    }
  }
}

function flyToKalurahan(kalName) {
  selectKalurahanFromMap(kalName);
}

// -----------------------------------------------------------------------------
// CHART RENDERING (Chart.js) — 4 GRAFIK BERANDA
// -----------------------------------------------------------------------------
function renderDonutChart() {
  const bd = riskBreakdown.value;
  if (bd.total === 0) {
    destroyChart('risk-donut-chart');
    return;
  }

  const donutSliceLabelsPlugin = {
    id: 'donutSliceLabels',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      const meta = chart.getDatasetMeta(0);
      const data = chart.data.datasets[0]?.data || [];
      const total = data.reduce((a, b) => a + (Number(b) || 0), 0);
      if (!total || !meta?.data?.length) return;

      const pctKeys = ['tinggi', 'sedang', 'rendah'];

      ctx.save();
      ctx.font = '700 10.5px "Plus Jakarta Sans", sans-serif';
      ctx.textBaseline = 'middle';

      meta.data.forEach((arc, idx) => {
        const val = Number(data[idx] || 0);
        if (val <= 0) return;
        const pct = bd.percentages[pctKeys[idx]] ?? ((val / total) * 100).toFixed(1);
        const label = `${val} (${pct}%)`;
        const midAngle = (arc.startAngle + arc.endAngle) / 2;
        const rStart = arc.outerRadius;
        const rMid = arc.outerRadius + 11;
        const x1 = arc.x + Math.cos(midAngle) * rStart;
        const y1 = arc.y + Math.sin(midAngle) * rStart;
        const x2 = arc.x + Math.cos(midAngle) * rMid;
        const y2 = arc.y + Math.sin(midAngle) * rMid;
        const isRight = Math.cos(midAngle) >= 0;
        const x3 = x2 + (isRight ? 10 : -10);

        ctx.strokeStyle = isDarkMode.value ? '#94A3B8' : '#475569';
        ctx.lineWidth = 1.2;
        ctx.beginPath();
        ctx.moveTo(x1, y1);
        ctx.lineTo(x2, y2);
        ctx.lineTo(x3, y2);
        ctx.stroke();

        ctx.fillStyle = isDarkMode.value ? '#F8FAFC' : '#0F172A';
        ctx.textAlign = isRight ? 'left' : 'right';
        ctx.fillText(label, x3 + (isRight ? 3 : -3), y2);
      });
      ctx.restore();
    }
  };

  replaceChart('risk-donut-chart', {
    type: 'pie',
    data: {
      labels: ['Tinggi', 'Sedang', 'Rendah'],
      datasets: [{
        data: [bd.counts.tinggi, bd.counts.sedang, bd.counts.rendah],
        backgroundColor: ['#E53935', '#FB8C00', '#FDD835'],
        borderWidth: 2,
        borderColor: isDarkMode.value ? '#111D2E' : '#FFFFFF',
        hoverOffset: 4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 24, bottom: 24, left: 80, right: 80 }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label(ctx) {
              const label = ctx.label || '';
              const val = ctx.raw || 0;
              const pct = bd.percentages[label === 'Tinggi' ? 'tinggi' : label === 'Sedang' ? 'sedang' : 'rendah'];
              return ` ${label}: ${val} record (${pct}%)`;
            }
          }
        }
      }
    },
    plugins: [donutSliceLabelsPlugin]
  });
}

function getValidRainfallNum(record) {
  if (!record) return null;
  if (String(record.status_data || '').trim().toLowerCase() === 'tidakada') return null;
  const raw = record.curah_hujan_mm;
  if (raw === null || raw === undefined || raw === '') return null;
  const num = Number(raw);
  return Number.isFinite(num) ? num : null;
}

const homeRainfallTrendContext = computed(() => {
  const allRecords = sources.value.rainfallRecords ?? [];
  const parentKap = selectedKapanewon.value !== 'all'
    ? selectedKapanewon.value
    : (selectedKalurahan.value !== 'all'
        ? ((sources.value.dimWilayah ?? []).find(d => normKey(d.desa) === normKey(selectedKalurahan.value))?.kecamatan || '')
        : '');

  if (selectedStation.value && selectedStation.value !== 'all') {
    return {
      mode: 'station',
      hasObservationTrend: true,
      titleLabel: `Tren Observasi ${selectedStation.value}`,
      subtitle: `${selectedStation.value} · Observasi Tahunan`,
      foot: `${selectedStation.value} · BMKG/DPUPKP`
    };
  }
  if (selectedKalurahan.value !== 'all') {
    const kapNorm = normKey(parentKap);
    const hasKapStation = kapNorm && allRecords.some(r => r.kapanewon && normKey(r.kapanewon) === kapNorm);
    const labelText = `Tren Observasi Kapanewon ${parentKap} — Konteks Kalurahan ${selectedKalurahan.value}`;
    if (!hasKapStation) {
      return {
        mode: 'unvalidated_kapanewon',
        hasObservationTrend: false,
        parentKapanewon: parentKap,
        titleLabel: labelText,
        subtitle: labelText,
        foot: `Kapanewon ${parentKap} belum memiliki stasiun observasi tervalidasi`
      };
    }
    return {
      mode: 'kapanewon',
      hasObservationTrend: true,
      parentKapanewon: parentKap,
      titleLabel: labelText,
      subtitle: labelText,
      foot: `Konteks observasi Kapanewon ${parentKap} · Bukan pengukuran langsung Kalurahan ${selectedKalurahan.value}`
    };
  }
  if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    const hasKapStation = allRecords.some(r => r.kapanewon && normKey(r.kapanewon) === kapNorm);
    const labelText = `Tren Observasi Stasiun — Kapanewon ${selectedKapanewon.value}`;
    if (hasKapStation) {
      return {
        mode: 'kapanewon',
        hasObservationTrend: true,
        parentKapanewon: selectedKapanewon.value,
        titleLabel: labelText,
        subtitle: labelText,
        foot: `Kapanewon ${selectedKapanewon.value} · Observasi Stasiun/Pos Tervalidasi`
      };
    }
    return {
      mode: 'unvalidated_kapanewon',
      hasObservationTrend: false,
      parentKapanewon: selectedKapanewon.value,
      titleLabel: labelText,
      subtitle: labelText,
      foot: `Kapanewon ${selectedKapanewon.value} belum memiliki stasiun observasi tervalidasi`
    };
  }
  return {
    mode: 'spatial9',
    hasObservationTrend: true,
    parentKapanewon: '',
    titleLabel: 'Rata-rata Stasiun Spasial Kabupaten Bantul',
    subtitle: 'Rata-rata Stasiun Spasial Kabupaten Bantul',
    foot: 'Agregasi Kabupaten Bantul · Observasi 9 Stasiun Spasial'
  };
});

const rainfallPartialCoverageNote = computed(() => {
  const ctxInfo = homeRainfallTrendContext.value;
  if (!ctxInfo.hasObservationTrend || ctxInfo.mode !== 'kapanewon') return '';
  const allRecords = sources.value.rainfallRecords ?? [];
  const kapNorm = normKey(ctxInfo.parentKapanewon);
  const yrs = rainfallYears.value;
  const avail = [];
  const missing = [];
  yrs.forEach(yr => {
    const hasVal = allRecords.some(r =>
      r.kapanewon && normKey(r.kapanewon) === kapNorm &&
      String(r.tahun) === yr && r.jenis_periode === 'TAHUNAN' &&
      getValidRainfallNum(r) !== null
    );
    if (hasVal) avail.push(yr);
    else missing.push(yr);
  });
  if (avail.length > 0 && missing.length > 0) {
    return `Catatan cakupan Kapanewon ${ctxInfo.parentKapanewon}: data observasi tersedia untuk tahun ${avail.join(', ')} (tahun ${missing.join(', ')} berstatus tidak tersedia pada sumber sehingga ditampilkan sebagai celah tanpa interpolasi).`;
  }
  return '';
});

function renderRainfallTrendChart() {
  const ctxInfo = homeRainfallTrendContext.value;
  if (!ctxInfo.hasObservationTrend) {
    destroyChart('rainfall-trend-chart');
    return;
  }

  const allRecords = sources.value.rainfallRecords ?? [];
  const annual = analytics.value.annual ?? [];

  const yearSet = new Set();
  allRecords.forEach(r => {
    const y = Number(r.tahun);
    if (y >= 2000) yearSet.add(String(y));
  });
  const fallbackYears = (props.yearList ?? [])
    .map(entry => String(entry?.value ?? entry))
    .filter(Boolean);
  const years = yearSet.size > 0
    ? Array.from(yearSet).sort((a, b) => Number(a) - Number(b))
    : (fallbackYears.length > 0
      ? fallbackYears.sort((a, b) => Number(a) - Number(b))
      : [...rainfallYears.value]);

  const labels = years.map(y => `Tahun ${y}`);
  let data = [];
  let datasetLabel = 'Rata-rata Stasiun Spasial Kabupaten Bantul (mm/tahun)';

  if (ctxInfo.mode === 'station') {
    datasetLabel = `${selectedStation.value} (mm/tahun)`;
    const targetClean = normKey(selectedStation.value.replace(/^Stasiun\s+/i, ''));
    const matchesStation = (r) => {
      if (r.spatial_station_name && normKey(r.spatial_station_name) === normKey(selectedStation.value)) return true;
      return normKey(r.nama_stasiun) === targetClean && !String(r.base_id_data || r.id_data || '').startsWith('9.29.');
    };

    data = years.map(yr => {
      const rec = allRecords.find(r =>
        matchesStation(r) &&
        Number(r.tahun) === Number(yr) &&
        r.jenis_periode === 'TAHUNAN'
      );
      const annVal = getValidRainfallNum(rec);
      if (annVal !== null) return Number(annVal.toFixed(1));

      // Fallback ke bulanan hanya jika seluruh 12 bulan (1..12) lengkap valid
      const monthMap = new Map();
      allRecords.forEach(r => {
        if (matchesStation(r) && Number(r.tahun) === Number(yr) && r.jenis_periode === 'BULANAN') {
          const v = getValidRainfallNum(r);
          const b = Number(r.bulan);
          if (v !== null && b >= 1 && b <= 12) monthMap.set(b, v);
        }
      });
      if (monthMap.size === 12) {
        let sum = 0;
        monthMap.forEach(v => { sum += v; });
        return Number(sum.toFixed(1));
      }
      return null;
    });
  } else if (ctxInfo.mode === 'kapanewon') {
    const kapNorm = normKey(ctxInfo.parentKapanewon);
    datasetLabel = `${ctxInfo.titleLabel} (mm/tahun)`;
    data = years.map(yr => {
      const vals = allRecords
        .filter(r => r.kapanewon && normKey(r.kapanewon) === kapNorm && Number(r.tahun) === Number(yr) && r.jenis_periode === 'TAHUNAN')
        .map(r => getValidRainfallNum(r))
        .filter(v => v !== null);
      if (vals.length === 0) return null;
      return Number((vals.reduce((a, b) => a + b, 0) / vals.length).toFixed(1));
    });
  } else {
    // Rata-rata Stasiun Spasial Kabupaten Bantul
    data = years.map(yr => {
      const spatialVals = allRecords
        .filter(r => r.is_spatial_station === true && Number(r.tahun) === Number(yr) && r.jenis_periode === 'TAHUNAN')
        .map(r => getValidRainfallNum(r))
        .filter(v => v !== null);
      if (spatialVals.length > 0) {
        return Number((spatialVals.reduce((a, b) => a + b, 0) / spatialVals.length).toFixed(1));
      }
      const match = annual.find(r => String(r.tahun) === String(yr));
      return match ? Number(Number(match.rata_rata_mm).toFixed(1)) : null;
    });
  }

  const lineValueLabelsPlugin = {
    id: 'lineValueLabels',
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const meta = chart.getDatasetMeta(0);
      const values = chart.data.datasets[0]?.data || [];
      if (!meta?.data?.length) return;

      ctx.save();
      ctx.font = '700 10px "Plus Jakarta Sans", sans-serif';
      ctx.fillStyle = isDarkMode.value ? '#F8FAFC' : '#0F172A';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'bottom';

      meta.data.forEach((pt, idx) => {
        const raw = values[idx];
        if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) return;
        const txt = formatNumber(Number(raw), 1);
        const yPos = Math.max(pt.y - 8, chartArea.top + 12);
        const xPos = Math.min(Math.max(pt.x, chartArea.left + 20), chartArea.right - 20);
        ctx.fillText(txt, xPos, yPos);
      });
      ctx.restore();
    }
  };

  replaceChart('rainfall-trend-chart', {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: datasetLabel,
        data,
        borderColor: '#2563EB',
        backgroundColor: 'rgba(37, 99, 235, 0.1)',
        borderWidth: 2.5,
        pointBackgroundColor: '#2563EB',
        pointRadius: 6,
        pointHoverRadius: 8,
        tension: 0.35,
        fill: true,
        spanGaps: false
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 36, right: 16, left: 10 }
      },
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grace: '20%',
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    },
    plugins: [
      createLineLabelsPlugin({
        id: 'homeRainfallLineLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 1)
      })
    ]
  });
}

function renderSettlementTrendChart() {
  const stats = props.settlementAnalysisStats;
  if (!stats.hasData) {
    destroyChart('settlement-trend-chart');
    return;
  }

  const longKal = sources.value.settlementKalurahanLong ?? [];
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const labels = settlementTrendYears.value;
  let data = [];

  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    const kalRows = longKal.filter(r => normKey(r.wilayah || r.namobj || r.desa) === kalNorm);
    data = labels.map(yr => {
      const match = kalRows.find(r => String(r.tahun) === yr);
      return match ? Number(Number(match.luas_permukiman_raw || match.luas || 0).toFixed(2)) : null;
    });
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    const kapRows = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm);
    data = labels.map(yr => {
      const match = kapRows.find(r => String(r.tahun) === yr);
      if (match) return Number(Number(match.luas_permukiman_raw || match.luas || 0).toFixed(2));
      const kalInKap = (sources.value.dimWilayah ?? []).filter(w => normKey(w.kecamatan) === kapNorm).map(w => normKey(w.desa));
      const matchKalRows = longKal.filter(r => kalInKap.includes(normKey(r.wilayah || r.namobj || r.desa)) && String(r.tahun) === yr);
      if (matchKalRows.length > 0) {
        return Number(matchKalRows.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0).toFixed(2));
      }
      return null;
    });
  } else {
    const sett = analytics.value.settlement ?? [];
    data = labels.map(yr => {
      const match = sett.find(r => String(r.tahun) === yr);
      return match ? Number(match.total_nilai) : null;
    });
  }

  const settlementBarLabelsPlugin = {
    id: 'settlementBarLabels',
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const meta = chart.getDatasetMeta(0);
      const values = chart.data.datasets[0]?.data || [];
      if (!meta?.data?.length) return;

      ctx.save();
      ctx.font = '700 10px "Plus Jakarta Sans", sans-serif';
      ctx.fillStyle = isDarkMode.value ? '#F8FAFC' : '#0F172A';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'bottom';

      meta.data.forEach((bar, idx) => {
        const raw = values[idx];
        if (raw === null || raw === undefined || !Number.isFinite(Number(raw))) return;
        const txt = `${formatNumber(Number(raw), 1)} ha`;
        const yPos = Math.max(bar.y - 4, chartArea.top + 12);
        ctx.fillText(txt, bar.x, yPos);
      });
      ctx.restore();
    }
  };

  replaceChart('settlement-trend-chart', {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: 'Permukiman Rawan (ha)',
        data,
        backgroundColor: labels.map(yr => (selectedYear.value === yr ? '#1D4ED8' : '#3B82F6')),
        borderRadius: 4,
        maxBarThickness: 32
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 22, right: 8, left: 8 }
      },
      plugins: {
        legend: { display: false }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grace: '14%',
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    },
    plugins: [settlementBarLabelsPlugin]
  });
}

function renderKapanewonRiskStackedChart() {
  const dist = sources.value.riskKapanewonClassDist ?? [];
  let kaps = kapanewonList.value;
  if (selectedKapanewon.value !== 'all') {
    kaps = [selectedKapanewon.value];
  }

  const datasetHigh = [];
  const datasetMedium = [];
  const datasetLow = [];

  kaps.forEach(k => {
    const kNorm = normKey(k);
    const rows = dist.filter(r => normKey(r.kecamatan) === kNorm || normKey(r.key_kapanewon) === kNorm);

    let high = 0, med = 0, low = 0;
    rows.forEach(r => {
      const kat = getRiskCategory({ trisk: Number(r.trisk) });
      const count = Number(r.jumlah_record) || 0;
      if (kat === 'Tinggi') high += count;
      else if (kat === 'Sedang') med += count;
      else low += count;
    });

    datasetHigh.push(high);
    datasetMedium.push(med);
    datasetLow.push(low);
  });

  const stackedLabelMode = resolveStackedLabelMode({
    kapanewon: selectedKapanewon.value,
    kalurahan: selectedKalurahan.value
  });

  const stackedBarLabelsPlugin = {
    id: 'stackedBarLabels',
    afterDatasetsDraw(chart) {
      const { ctx, chartArea } = chart;
      const segTextColors = ['#FFFFFF', '#0F172A', '#0F172A'];
      const outsideOffsets = new Array(kaps.length).fill(0);

      ctx.save();
      ctx.font = '700 9.5px "Plus Jakarta Sans", sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';

      chart.data.datasets.forEach((ds, dsIdx) => {
        const meta = chart.getDatasetMeta(dsIdx);
        if (!meta?.data?.length) return;
        meta.data.forEach((bar, barIdx) => {
          if (stackedLabelMode !== 'full') return;
          const val = Number(ds.data[barIdx] || 0);
          if (val <= 0) return;
          const segH = Math.abs(bar.base - bar.y);
          if (segH >= 13) {
            const yMid = (bar.y + bar.base) / 2;
            ctx.fillStyle = segTextColors[dsIdx] || '#0F172A';
            ctx.fillText(String(val), bar.x, yMid);
          } else {
            // Segmen kecil: tampilkan di atas ujung atas batang bertumpuk tanpa bertumpuk
            let topY = bar.y;
            chart.data.datasets.forEach((stackDs, stackIdx) => {
              if ((Number(stackDs?.data?.[barIdx]) || 0) <= 0) return;
              const el = chart.getDatasetMeta(stackIdx)?.data?.[barIdx];
              if (el && Number.isFinite(el.y)) topY = Math.min(topY, el.y);
            });
            const yOut = Math.max(topY - 10 - outsideOffsets[barIdx] * 12, chartArea.top + 8);
            outsideOffsets[barIdx] += 1;

            const color = typeof ds.backgroundColor === 'string'
              ? ds.backgroundColor
              : (isDarkMode.value ? '#F8FAFC' : '#0F172A');
            ctx.lineWidth = 3;
            ctx.strokeStyle = isDarkMode.value ? 'rgba(15, 23, 42, 0.9)' : 'rgba(255, 255, 255, 0.95)';
            ctx.strokeText(String(val), bar.x, yOut);
            ctx.fillStyle = color;
            ctx.fillText(String(val), bar.x, yOut);
          }
        });
      });
      ctx.restore();

      // Total per tumpukan di atas batang (label segmen tetap dipertahankan).
      ctx.save();
      kaps.forEach((_, idx) => {
        const total = computeStackTotals(chart.data.datasets, idx);
        if (total <= 0) return;

        let topY = chartArea.bottom;
        chart.data.datasets.forEach((ds, dsIdx) => {
          if ((Number(ds?.data?.[idx]) || 0) <= 0) return;
          const element = chart.getDatasetMeta(dsIdx)?.data?.[idx];
          if (element && Number.isFinite(element.y)) topY = Math.min(topY, element.y);
        });

        const x = chart.getDatasetMeta(0)?.data?.[idx]?.x;
        if (! Number.isFinite(topY) || ! Number.isFinite(x)) return;

        const y = Math.max(topY - 8 - outsideOffsets[idx] * 10, chartArea.top + 10);
        ctx.fillStyle = isDarkMode.value ? '#F8FAFC' : '#0F172A';
        ctx.font = '800 10px "Plus Jakarta Sans", sans-serif';
        ctx.fillText(String(total), x, y);
      });
      ctx.restore();
    }
  };

  replaceChart('kapanewon-stacked-chart', {
    type: 'bar',
    data: {
      labels: kaps,
      datasets: [
        { label: 'Tinggi', data: datasetHigh, backgroundColor: getRiskColor('Tinggi') },
        { label: 'Sedang', data: datasetMedium, backgroundColor: getRiskColor('Sedang') },
        { label: 'Rendah', data: datasetLow, backgroundColor: getRiskColor('Rendah') }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 16 }
      },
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
    },
    plugins: [stackedBarLabelsPlugin]
  });
}

function refreshOverviewCharts() {
  try {
    renderDonutChart();
    renderRainfallTrendChart();
    renderSettlementTrendChart();
    renderKapanewonRiskStackedChart();
  } catch (err) {
    console.error('[HomeView Refresh Charts Error]', err);
  }
}

function handleExternalFilterChange() {
  if (mainMap) {
    syncLayersVisibility();
  }
  updateRiskMapLayer();
  updateSettlementMapLayer();
  updateStationMapLayer();
  nextTick(() => {
    refreshOverviewCharts();
  });
  flyToActiveRegion();
}

function handleWindowResize() {
  if (mainMap) {
    mainMap.invalidateSize();
  }
}

// -----------------------------------------------------------------------------
// LIFECYCLE & WATCHERS
// -----------------------------------------------------------------------------
watch(selectedAnalysisType, () => {
  if (mainMap) {
    syncLayersVisibility();
  }
});

watch(isDarkMode, () => {
  nextTick(() => {
    refreshOverviewCharts();
    updateRiskMapLayer();
    updateSettlementMapLayer();
  });
});

watch(loading, (isLoading) => {
  if (!isLoading) {
    nextTick(() => {
      renderMap();
      refreshOverviewCharts();
    });
  }
});

onMounted(() => {
  document.addEventListener('click', handleRiskDropdownClickOutside);
  document.addEventListener('keydown', handleRiskDropdownKeydown);
  window.addEventListener('resize', handleWindowResize);
  unsubscribeFilter = onFilterChange(handleExternalFilterChange);

  nextTick(() => {
    renderMap();
    refreshOverviewCharts();
    setTimeout(() => {
      mainMap?.invalidateSize();
    }, 200);
  });
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleRiskDropdownClickOutside);
  document.removeEventListener('keydown', handleRiskDropdownKeydown);
  window.removeEventListener('resize', handleWindowResize);
  if (unsubscribeFilter) {
    unsubscribeFilter();
    unsubscribeFilter = null;
  }
  destroyChart('risk-donut-chart');
  destroyChart('rainfall-trend-chart');
  destroyChart('settlement-trend-chart');
  destroyChart('kapanewon-stacked-chart');
  destroyMainMap();
});
</script>

<template>
  <!-- Hero Banner Beranda (Menggunakan PageHero Reusable) -->
  <PageHero
    :is-overview="true"
    eyebrow="DISKOMINFO KABUPATEN BANTUL · INFORMASI PUBLIK & ANALITIK HISTORIS"
    title="Ikhtisar Risiko & Hidrometeorologi Banjir Kabupaten Bantul"
    :description="`Ringkasan kondisi risiko banjir, curah hujan historis (${rainfallPeriodRange}), dan arsip permukiman terdampak (${settlementPeriodRange}) untuk mendukung pemahaman publik serta mitigasi bencana.`"
    :metrics="heroMetricsOverview"
    :wallpaper-url="wallpaperUrl"
  />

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

  <!-- B.1 Ringkasan Eksekutif & Status Metodologi -->
  <section class="executive-summary-card" aria-label="Ringkasan Eksekutif dan Status Metodologi">
    <div class="exec-summary-header">
      <div class="exec-summary-title-wrap">
        <Info :size="16" class="exec-summary-icon" />
        <h2 class="exec-summary-title">Ringkasan Kondisi Dashboard &amp; Cara Membaca Data</h2>
      </div>
      <span class="exec-status-badge">
        Historis &amp; Deskriptif · Bukan Peringatan Dini Real-Time
      </span>
    </div>
    <div class="exec-summary-grid">
      <div class="exec-summary-item">
        <span class="exec-item-label">Risiko Banjir (Statis)</span>
        <p class="exec-item-text">
          Terdapat <strong>{{ riskBreakdown.total || 249 }} zona/poligon</strong> pemodelan risiko banjir dari Geoportal Bantul
          (<strong>{{ riskBreakdown.counts.tinggi }}</strong> Tinggi, <strong>{{ riskBreakdown.counts.sedang }}</strong> Sedang, <strong>{{ riskBreakdown.counts.rendah }}</strong> Rendah).
          Angka ini menunjukkan pembagian zona teknis, bukan jumlah kejadian banjir.
        </p>
      </div>
      <div class="exec-summary-item">
        <span class="exec-item-label">Curah Hujan (Observasi &amp; Estimasi)</span>
        <p class="exec-item-text">
          Data pengamatan stasiun tersedia untuk periode <strong>{{ rainfallPeriodRange }}</strong> ({{ indicatorCount }} indikator API; 9 stasiun berkoordinat spasial).
          Nilai curah hujan disajikan sebagai <strong>observasi stasiun resmi</strong> Satu Data Bantul; estimasi area per Kalurahan <strong>tidak tersedia</strong> dari sumber resmi.
        </p>
      </div>
      <div class="exec-summary-item">
        <span class="exec-item-label">Permukiman Rawan (Arsip Historis)</span>
        <p class="exec-item-text">
          Data luasan kawasan permukiman rawan banjir tersedia untuk periode <strong>{{ settlementPeriodRange }}</strong> (75 Kalurahan · 17 Kapanewon, data terbaru {{ latestSettlementYear || 'belum tersedia' }}).
        </p>
      </div>
    </div>
  </section>

  <!-- B.2 Empat Indikator Utama Publik -->
  <section class="kpi-section kpi-four-col" aria-label="Empat Indikator Utama Publik">
    <article class="kpi-card kpi-card-high-risk">
      <div class="kpi-top-row">
        <span class="kpi-label">Zona Risiko Tinggi</span>
        <span class="kpi-icon-pill kpi-icon-red"><ShieldAlert :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!kpiData.hasRiskData ? 'font-size: 15px; color: var(--text-muted);' : 'color: var(--risk-high)'">
          {{ kpiData.hasRiskData ? kpiData.highRiskValue : 'N/A' }}
        </span>
        <span v-if="kpiData.hasRiskData" class="kpi-unit">
          dari {{ riskBreakdown.total || 249 }} poligon ({{ kpiData.highRiskPct }}%)
        </span>
      </div>
      <div class="kpi-subtext">
        <span>Data risiko statis WFS (bukan jumlah kejadian banjir)</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-top-row">
        <span class="kpi-label">{{ annualStats.label }}</span>
        <span class="kpi-icon-pill"><CloudRain :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!annualStats.hasData ? 'font-size: 15px; color: var(--text-muted);' : ''">{{ annualStats.peakYear }}</span>
        <span v-if="annualStats.hasData" class="kpi-unit">· {{ annualStats.peakVal }} mm/tahun</span>
      </div>
      <div class="kpi-subtext">
        <span>{{ annualStats.scopeNote }}</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-top-row">
        <span class="kpi-label">Puncak Musim Hujan</span>
        <span class="kpi-icon-pill"><Calendar :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!monthlyPeakStats.hasData ? 'font-size: 15px; color: var(--text-muted);' : ''">{{ monthlyPeakStats.peakMonth }}</span>
        <span v-if="monthlyPeakStats.hasData" class="kpi-unit">· {{ monthlyPeakStats.peakVal }} mm/bulan</span>
      </div>
      <div class="kpi-subtext">
        <span>{{ monthlyPeakStats.scopeNote }}</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-top-row">
        <span class="kpi-label">Status Arsip Permukiman</span>
        <span class="kpi-icon-pill kpi-icon-amber"><Building2 :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!kpiData.hasSettlementData ? 'font-size: 15px; color: var(--text-muted);' : ''">{{ kpiData.settlementHa }}</span>
        <span v-if="kpiData.settlementUnit" class="kpi-unit">{{ kpiData.settlementUnit }}</span>
      </div>
      <div class="kpi-subtext">
        <span>{{ kpiData.settlementSub || ('Periode tersedia: ' + settlementPeriodRange) }}</span>
      </div>
    </article>
  </section>

  <!-- Ringkasan Terkait (Proporsi Risiko & Top 10 Kalurahan Rawan) -->
  <section class="overview-summary-stack" aria-label="Ringkasan Proporsi Risiko dan Kalurahan Prioritas">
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
        <p style="font-size: 11.5px; color: var(--text-muted); margin: 0 0 8px; line-height: 1.5;">
          Komposisi kalurahan menurut kelas risiko banjir TRISK pada wilayah terpilih.
        </p>
        <div v-if="riskBreakdown.total === 0" class="empty-data-alert" style="margin: 16px 0; padding: 20px 14px;">
          <div style="display: flex; align-items: center; gap: 6px; color: #D97706; font-size: 13px; font-weight: 700;">
            <AlertTriangle :size="16" />
            <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
          </div>
        </div>
        <template v-else>
          <div class="donut-chart-container">
            <canvas id="risk-donut-chart" aria-label="Grafik Pie Komposisi Risiko"></canvas>
          </div>
          <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:trisk_banjir" period="Data statis" style="margin: 6px 0;" />
          <button type="button" class="module-link-btn" style="margin: 0 0 8px 0;" @click="$emit('navigate', 'risk')">
            <span>Lihat detail di halaman Risiko Banjir</span>
            <ArrowRight :size="12" />
          </button>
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
          </div>
          <p class="static-note-caption">
            Klasifikasi berasal dari data risiko statis (249 poligon WFS Geoportal Bantul).
          </p>
        </template>
      </article>

      <article class="top10-card">
        <div class="panel-header-row">
          <span class="panel-title">
            <Building2 :size="15" />
            <span>Top 10 Kalurahan Rawan</span>
          </span>
          <button type="button" class="module-link-btn" @click="$emit('navigate', 'risk')">
            <span>Detail Risiko</span>
            <ArrowRight :size="13" />
          </button>
        </div>
        <p style="font-size: 11.5px; color: var(--text-muted); margin: 0 0 8px; line-height: 1.5;">
          Sepuluh kalurahan dengan jumlah record banjir terbanyak; kelas menunjukkan risiko TRISK.
        </p>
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
              <tr v-if="top10KalurahanList.length === 0">
                <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 18px 12px; font-size: 12px;">
                  Data tidak tersedia untuk wilayah/periode yang dipilih.
                </td>
              </tr>
              <tr
                v-for="(item, idx) in top10KalurahanList"
                :key="item.kalurahan"
                tabindex="0"
                role="button"
                :aria-label="`Zoom peta ke Kalurahan ${item.kalurahan}, Kapanewon ${item.kapanewon}`"
                title="Klik atau tekan Enter/Spasi untuk zoom ke peta"
                @click="flyToKalurahan(item.kalurahan)"
                @keydown.enter.prevent="flyToKalurahan(item.kalurahan)"
                @keydown.space.prevent="flyToKalurahan(item.kalurahan)"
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
  </section>

  <!-- Komponen Peta Geospasial Kabupaten Bantul (Lebar Penuh & 3 Layer Independen) -->
  <section class="map-card full-width" aria-label="Peta Geospasial 3 Layer Independen">
    <div class="map-topbar-multilayers">
      <div class="map-title-wrap">
        <span class="map-title">
          <Layers :size="16" />
          <span>Pemetaan Spasial 3 Layer Independen</span>
        </span>
        <span class="map-subtitle">
          {{ activeRegionName }} · Layer risiko bersifat statis; layer hujan berupa titik stasiun resmi WFS; filter tahun berlaku untuk curah hujan &amp; permukiman.
        </span>
      </div>

      <div class="map-topbar-actions">
        <!-- Kontrol Kelas Risiko Banjir di Area Peta -->
        <div ref="riskDropdownRef" class="risk-dropdown-container map-risk-dropdown">
          <button
            type="button"
            class="layer-action-btn risk-map-trigger"
            :class="{ 'is-open': isRiskDropdownOpen, 'has-filter': selectedRiskClasses.length < 3 }"
            aria-haspopup="dialog"
            :aria-expanded="isRiskDropdownOpen"
            title="Filter kelas risiko banjir pada peta dan ringkasan"
            @click="toggleRiskDropdown"
          >
            <ShieldAlert :size="13" />
            <span>{{ riskFilterSummary }}</span>
            <ChevronUp v-if="isRiskDropdownOpen" :size="12" />
            <ChevronDown v-else :size="12" />
          </button>

          <div
            v-if="isRiskDropdownOpen"
            class="risk-dropdown-popup map-risk-popup"
            role="dialog"
            aria-label="Filter Kelas Risiko Banjir"
            @click.stop
          >
            <div class="risk-popup-header">
              <div class="risk-popup-title-wrap">
                <span class="risk-popup-title">Pilih Kelas Risiko</span>
                <span class="risk-popup-sub">Data aktual WFS Geoportal Bantul</span>
              </div>
              <button
                type="button"
                class="btn-popup-select-all"
                @click="selectAllTempRiskClasses"
              >
                Pilih Semua
              </button>
            </div>

            <div class="risk-popup-list">
              <label
                v-for="cat in availableRiskCategories"
                :key="cat.id"
                class="risk-popup-option"
                :class="{ 'is-checked': tempSelectedRiskClasses.includes(cat.id) }"
              >
                <div class="risk-option-left">
                  <input
                    type="checkbox"
                    class="risk-option-checkbox"
                    :checked="tempSelectedRiskClasses.includes(cat.id)"
                    @change="toggleTempRiskClass(cat.id)"
                  />
                  <span class="risk-color-dot" :class="cat.dotClass"></span>
                  <div class="risk-option-text">
                    <span class="risk-option-name">{{ cat.label }}</span>
                    <span class="risk-option-desc">{{ cat.scoreDesc }}</span>
                  </div>
                </div>
                <span class="risk-option-badge">
                  {{ riskCategoryCounts[cat.id] ?? cat.count }} Zona
                </span>
              </label>
            </div>

            <div class="risk-popup-footer">
              <button
                type="button"
                class="btn-risk-popup-reset"
                @click="resetRiskClassesFilter"
              >
                <RotateCcw :size="12" /> Reset
              </button>
              <button
                type="button"
                class="btn-risk-popup-apply"
                @click="applyRiskClassesFilter"
              >
                <Filter :size="12" /> Terapkan Filter
              </button>
            </div>
          </div>
        </div>

        <button type="button" class="layer-action-btn" @click="toggleAllLayers(true)" title="Aktifkan seluruh 3 layer spasial">
          Semua Aktif
        </button>
        <button type="button" class="layer-action-btn" @click="showLayerMetadataModal = !showLayerMetadataModal" title="Lihat rincian metadata 3 layer">
          <Info :size="13" />
          <span>Metadata 3 Layer</span>
        </button>
      </div>
    </div>

    <!-- Bar 3 Layer Independen dengan Toggle, Sumber, & Jumlah Fitur -->
    <div class="layer-chips-grid" role="group" aria-label="Kontrol Layer Geospasial Independen">
      <div
        v-for="layer in homeLayerMetadataList"
        :key="layer.key"
        class="layer-chip-card"
        :class="{ 'is-active': effectiveLayers[layer.key] }"
      >
        <div class="layer-chip-header">
          <label class="layer-switch-label" :title="effectiveLayers[layer.key] ? 'Nonaktifkan ' + layer.title : 'Aktifkan ' + layer.title">
            <input
              type="checkbox"
              :checked="effectiveLayers[layer.key]"
              @change="toggleLayer(layer.key)"
              class="layer-checkbox-input"
            />
            <span class="layer-indicator-dot" :style="{ background: layer.themeColor }"></span>
            <span class="layer-chip-name">{{ layer.number }}: {{ layer.title }}</span>
          </label>
          <button
            type="button"
            class="layer-focus-btn"
            @click="focusOnlyLayer(layer.key)"
            title="Fokus hanya pada layer ini"
          >
            Fokus
          </button>
        </div>
        <div class="layer-chip-meta">
          <span class="layer-meta-badge" title="Jumlah fitur peta">{{ layer.featureCount }} Fitur</span>
          <span class="layer-meta-badge" title="Periode referensi data">{{ layer.period }}</span>
          <span v-if="layerSourceShort(layer.key)" class="layer-meta-badge" title="Sistem sumber data">{{ layerSourceShort(layer.key) }}</span>
          <span v-if="layer.syncStatus" class="layer-meta-badge" title="Status sinkronisasi sumber">{{ layer.syncStatus }}</span>
          <span v-if="layer.lastUpdated" class="layer-meta-badge" title="Waktu pembaruan terakhir">{{ String(layer.lastUpdated).slice(0, 16) }}</span>
          <span class="layer-meta-badge layer-source-badge" :title="layer.source + ' (' + layer.crs + ' · ' + layer.typeName + ')'">
            {{ layer.statusLabel }}
          </span>
        </div>
        <div v-if="layer.key === 'hujan_kalurahan'" class="layer-status-row">
          <span v-if="rainfallKalurahanLoading" class="layer-meta-badge">Memuat...</span>
          <span v-else-if="rainfallKalurahanData" class="layer-meta-badge">
            {{ rainfallKalurahanData.meta.kalurahan_observed }} langsung · {{ rainfallKalurahanData.meta.kalurahan_kapanewon_context }} konteks · {{ rainfallKalurahanData.meta.kalurahan_no_data }} NO_DATA
          </span>
          <span class="layer-meta-badge">Multi-tahun {{ rainfallKalurahanMeta?.periode_multi_tahun || '2021–2025' }}</span>
          <button v-if="rainfallKalurahanError" type="button" class="btn-retry-sm" @click="loadRainfallKalurahanLayer()">
            Coba lagi
          </button>
        </div>
        <p v-if="layer.key === 'hujan_kalurahan' && rainfallKalurahanError" class="layer-status-error">
          {{ rainfallKalurahanError }}
        </p>
      </div>
    </div>

    <div class="map-canvas-container">
      <div id="district-map"></div>

      <!-- Indikator Loading Layer Spasial -->
      <div v-if="mapLayersLoading" class="map-layer-loading-badge" aria-live="polite">
        <span class="spinner-sm"></span>
        <span>Memuat layer spasial peta...</span>
      </div>

      <!-- Indikator Error Layer Spasial -->
      <div v-if="mapLayersError" class="map-layer-error-badge" role="alert">
        <span>{{ mapLayersError }}</span>
        <button class="btn-retry-sm" @click="renderMap">Muat Ulang Peta</button>
      </div>

      

      <div class="map-floating-controls">
        <button class="map-control-btn" title="Perbesar" aria-label="Zoom in" @click="zoomInMap">+</button>
        <button class="map-control-btn" title="Perkecil" aria-label="Zoom out" @click="zoomOutMap">−</button>
        <button class="map-control-btn" title="Reset Tampilan ke Bantul" aria-label="Home" @click="resetMapHome">
          <Home :size="14" />
        </button>
      </div>

      <!-- Legenda Dinamis Mengikuti Layer yang Aktif -->
      <div class="map-floating-legend" v-if="hasActiveLayers">
        <span class="legend-title">Legenda Layer Aktif</span>

        <!-- Legenda Layer 1: Curah Hujan per Kalurahan (multi-tahun) -->
        <div v-if="effectiveLayers.hujan_kalurahan" class="legend-group">
          <span class="legend-group-title">Curah Hujan per Kalurahan (mm/tahun)</span>
          <div class="legend-items-row">
            <span class="legend-item"><span class="legend-gradient" aria-hidden="true"></span> Nilai curah hujan</span>
            <span class="legend-item"><span class="legend-line legend-line--observed" aria-hidden="true"></span> Observasi langsung</span>
            <span class="legend-item"><span class="legend-line legend-line--context" aria-hidden="true"></span> Konteks Kapanewon</span>
            <span class="legend-item"><span class="legend-dot" style="background: #CBD5E1"></span> Tidak ada data</span>
          </div>
          <span class="legend-note">Rata-rata multi-tahun 2021–2025. Nilai konteks Kapanewon bukan pengukuran langsung Kalurahan.</span>
        </div>

        <!-- Legenda Layer 2: Risiko Banjir -->
        <div v-if="effectiveLayers.risk" class="legend-group">
          <div class="legend-group-header">
            <span class="legend-group-title">⚠️ Risiko Banjir (WFS {{ activeRiskFeaturesCount }} Zona)</span>
            <span v-if="selectedRiskClasses.length < 3" class="legend-filter-badge">
              {{ selectedRiskClasses.length }}/3 Kelas Aktif
            </span>
          </div>
          <div class="legend-items-row">
            <span class="legend-item" :class="{ 'is-dimmed': !selectedRiskClasses.includes('Tinggi') }">
              <span class="legend-dot" style="background: #E53935"></span> Tinggi (Skor &ge; 3 / TRISK &ge; 5)
            </span>
            <span class="legend-item" :class="{ 'is-dimmed': !selectedRiskClasses.includes('Sedang') }">
              <span class="legend-dot" style="background: #FB8C00"></span> Sedang (Skor 2 / TRISK 4)
            </span>
            <span class="legend-item" :class="{ 'is-dimmed': !selectedRiskClasses.includes('Rendah') }">
              <span class="legend-dot" style="background: #FDD835"></span> Rendah (Skor 1 / TRISK 2–3)
            </span>
          </div>
        </div>

        <!-- Legenda Layer 3: Permukiman Rawan -->
        <div v-if="effectiveLayers.settlement" class="legend-group">
          <span class="legend-group-title">🏘️ Permukiman Rawan (WFS 75 Kal)</span>
          <div class="legend-items-row">
            <span class="legend-item"><span class="legend-dot" style="background: #6D28D9"></span> &gt; 10 ha</span>
            <span class="legend-item"><span class="legend-dot" style="background: #8B5CF6"></span> 5–10 ha</span>
            <span class="legend-item"><span class="legend-dot" style="background: #A78BFA"></span> 1–5 ha</span>
            <span class="legend-item"><span class="legend-dot" style="background: #C4B5FD"></span> 0 ha</span>
          </div>
        </div>

        <!-- Legenda Layer 4: Stasiun/Pos Hujan -->
        <div v-if="effectiveLayers.stations" class="legend-group">
          <span class="legend-group-title">📡 Stasiun Spasial (WFS {{ activeStationFeaturesCount }} Titik)</span>
          <div class="legend-items-row">
            <span class="legend-item"><span class="legend-dot" style="background: #06B6D4"></span> Pos Hujan Terpetakan (9 dari 22 Indikator)</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal Inspeksi Metadata 3 Layer Independen -->
    <div v-if="showLayerMetadataModal" class="metadata-modal-overlay" @click.self="showLayerMetadataModal = false">
      <div class="metadata-modal-card" role="dialog" aria-modal="true" aria-label="Metadata 3 Layer Geospasial">
        <div class="modal-header">
          <span class="modal-title"><Layers :size="16" /> Spesifikasi Metadata Layer Geospasial</span>
          <div style="display: flex; align-items: center; gap: 10px;">
            <label style="display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; cursor: pointer;">
              <input v-model="showOnlyActiveLayersInModal" type="checkbox" />
              <span>Hanya Layer Aktif ({{ homeActiveLayerMetadataList.length }})</span>
            </label>
            <button type="button" class="modal-close-btn" aria-label="Tutup" @click="showLayerMetadataModal = false">
              <X :size="16" />
            </button>
          </div>
        </div>
        <div class="modal-body">
          <div class="metadata-table-responsive">
            <table class="metadata-table">
              <thead>
                <tr>
                  <th>Layer</th>
                  <th>Sumber &amp; TypeName</th>
                  <th>Periode</th>
                  <th>Format &amp; CRS</th>
                  <th>Satuan</th>
                  <th>Metode Pengolahan</th>
                  <th>Status &amp; Kategori</th>
                  <th>Pembaruan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="l in (showOnlyActiveLayersInModal && homeActiveLayerMetadataList.length > 0 ? activeLayerMetadataList : layerMetadataList)" :key="l.key">
                  <td>
                    <div style="display: flex; align-items: center; gap: 6px;">
                      <span class="layer-indicator-dot" :style="{ background: l.themeColor }"></span>
                      <strong>{{ l.number }}: {{ l.shortName }}</strong>
                    </div>
                    <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">{{ l.featureCount }} Fitur &middot; {{ l.geometryType }}</div>
                  </td>
                  <td>
                    <div>{{ l.source }}</div>
                    <code style="font-size: 10.5px;">{{ l.typeName }}</code>
                  </td>
                  <td>{{ l.period }}</td>
                  <td>
                    <div>{{ l.dataFormat }}</div>
                    <span class="badge-crs">{{ l.crs }}</span>
                  </td>
                  <td>{{ l.unit }}</td>
                  <td style="max-width: 220px; font-size: 11.5px;">{{ l.method }}</td>
                  <td>
                    <span class="badge-status-pill">{{ l.status }}</span>
                    <div style="font-size: 10.5px; color: var(--text-muted); margin-top: 2px;">{{ l.dataCategory }}</div>
                  </td>
                  <td style="font-size: 11px;">{{ l.lastUpdated || 'Waktu pembaruan layer tidak tersedia' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Bottom 3 Analytics Charts -->
  <section class="bottom-charts-row" aria-label="Grafik Analitik Lanjutan">
    <article class="analytics-chart-card">
      <div class="chart-card-header">
        <div class="chart-title-group">
          <span class="chart-card-title">Tren Curah Hujan Tahunan</span>
          <span class="chart-card-sub">
            {{ homeRainfallTrendContext.subtitle }} &middot; {{ rainfallPeriodRange }} (mm)
          </span>
        </div>
        <div class="custom-select-wrap">
          <label for="home-station-filter" class="sr-only">Filter Stasiun Tren Curah Hujan</label>
          <select
            id="home-station-filter"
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
      <div v-if="selectedKalurahan !== 'all'" style="margin: 8px 16px 0; padding: 8px 12px; border-radius: 8px; background: rgba(59, 130, 246, 0.08); border-left: 3px solid #3B82F6; font-size: 11px; line-height: 1.45;">
        <div>
          <strong>Catatan Konteks Kalurahan:</strong> Tren pada grafik merupakan <strong>konteks observasi Kapanewon {{ homeRainfallTrendContext.parentKapanewon }}</strong> dan <strong>bukan pengukuran langsung Kalurahan {{ selectedKalurahan }}</strong> (relasi stasiun &rarr; Kalurahan belum tervalidasi).
        </div>
        
      </div>
      <div v-if="!homeRainfallTrendContext.hasObservationTrend" class="empty-data-alert" style="margin: 16px; padding: 20px 14px;">
        <span style="font-size: 12px; font-weight: 700; color: #D97706;">Data observasi stasiun tidak tersedia untuk Kapanewon {{ homeRainfallTrendContext.parentKapanewon }}.</span>
        <span class="empty-data-sub" style="font-size: 11px; margin-top: 4px;">Tidak terdapat indikator observasi untuk Kapanewon {{ homeRainfallTrendContext.parentKapanewon }} pada 22 indikator API Satu Data maupun 9 titik spasial WFS; grafik tidak menampilkan tren observasi buatan.</span>
      </div>
      <div v-else class="chart-canvas-wrap" style="height: 240px">
        <canvas id="rainfall-trend-chart" aria-label="Tren Curah Hujan"></canvas>
      </div>
      <p v-if="rainfallPartialCoverageNote" class="chart-scope-note" style="color: #B45309;">
        {{ rainfallPartialCoverageNote }}
      </p>
      <p class="chart-scope-note">
        Catatan cakupan: KPI Beranda menghitung rata-rata 22 indikator API, sedangkan grafik tren menggunakan 9 titik spasial WFS (perbedaan cakupan dapat menghasilkan angka berbeda, mis. 2022: 3.098,28 mm/tahun vs 3.121,4 mm/tahun).
      </p>
      <div class="chart-card-foot">
        <span>{{ homeRainfallTrendContext.foot }} · Satuan: mm/tahun</span>
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'rainfall')">
          <span>Eksplorasi Curah Hujan</span>
          <ArrowRight :size="12" />
        </button>
      </div>
      <SourceMeta system="Satu Data Bantul (API resmi)" dataset="Observasi curah hujan stasiun" :period="rainfallPeriodRange" style="margin-top: 6px;" />
    </article>

    <article class="analytics-chart-card">
      <div class="chart-card-header">
        <div class="chart-title-group">
          <span class="chart-card-title">Estimasi Permukiman Rawan</span>
          <span class="chart-card-sub">Arsip luasan terdampak {{ settlementPeriodRange }} (ha) · 75 Kalurahan</span>
        </div>
      </div>
      <div v-if="!settlementAnalysisStats.hasData" class="empty-data-alert" style="margin: 16px; padding: 20px 14px;">
        <span style="font-size: 12px; font-weight: 700; color: #D97706;">Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
        <span class="empty-data-sub" style="font-size: 11px; margin-top: 4px;">{{ settlementAnalysisStats.reason }}</span>
      </div>
      <div v-else class="chart-canvas-wrap">
        <canvas id="settlement-trend-chart" aria-label="Tren Permukiman Rawan"></canvas>
      </div>
      <div class="chart-card-foot">
        <span>Arsip 75 Kalurahan · Satuan: Hektar (ha)</span>
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'geospatial')">
          <span>Eksplorasi Permukiman</span>
          <ArrowRight :size="12" />
        </button>
      </div>
      <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="Data permukiman per Kalurahan/Kapanewon" :period="settlementPeriodRange" style="margin-top: 6px;" />
    </article>

    <article class="analytics-chart-card">
      <div class="chart-card-header">
        <div class="chart-title-group">
          <span class="chart-card-title">Sebaran Risiko per Kapanewon</span>
          <span class="chart-card-sub">Komposisi 17 Kapanewon · Data statis 249 poligon TRISK</span>
        </div>
      </div>
      <div class="chart-canvas-wrap">
        <canvas id="kapanewon-stacked-chart" aria-label="Sebaran Risiko Kapanewon"></canvas>
      </div>
      <div class="chart-card-foot">
        <span>Statis WFS · 3 Kelas Risiko (Tinggi/Sedang/Rendah)</span>
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'risk')">
          <span>Eksplorasi Risiko</span>
          <ArrowRight :size="12" />
        </button>
      </div>
      <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:trisk_banjir" period="Data statis" style="margin-top: 6px;" />
    </article>
  </section>

  <!-- B.6 Informasi Sumber Data & Keterbatasan Sistem -->
  <section class="sources-limitations-card" aria-label="Informasi Sumber Data dan Keterbatasan Sistem">
    <div class="sources-lim-header">
      <div class="exec-summary-title-wrap">
        <Info :size="17" class="methodology-icon" />
        <h2 class="methodology-title">Informasi Sumber Data &amp; Keterbatasan Sistem</h2>
        <p class="methodology-text" style="margin-top: 4px;">Ringkasan sumber resmi, arsip lokal, dan batas interpretasi dashboard.</p>
      </div>
      <div class="sources-lim-actions">
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'analytics')">
          <span>Analisis Lintas Indikator</span>
          <ArrowRight :size="12" />
        </button>
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'quality')">
          <span>Buka Sumber Data</span>
          <ArrowRight :size="12" />
        </button>
      </div>
    </div>

    <div class="sources-lim-grid">
      <div class="sources-lim-item">
        <strong>Curah Hujan (Observasi):</strong> {{ indicatorCount }} indikator API Satu Data Bantul periode {{ rainfallPeriodRange }} (13 DPUPKP, 9 BPP) dengan 9 stasiun berkoordinat spasial WFS.
      </div>
      
      <div class="sources-lim-item">
        <strong>Risiko Banjir (Statis):</strong> 249 poligon zona risiko dari WFS Geoportal Bantul tanpa dimensi waktu tahunan (klasifikasi 3 kelas: Tinggi, Sedang, Rendah).
      </div>
      <div class="sources-lim-item">
        <strong>Permukiman Rawan (Arsip):</strong> Data periode {{ settlementPeriodRange }} untuk 75 Kalurahan dan 17 Kapanewon (terbaru {{ latestSettlementYear || 'belum tersedia' }}).
      </div>
      <div class="sources-lim-item sources-lim-item-wide">
        <strong>Keterbatasan Data &amp; Informasi:</strong> Dashboard ini belum mencakup data elevasi DEM rinci, jaringan sungai terintegrasi, data genangan aktual historis, serta belum terhubung ke sumber/API berita resmi instansi. Visualisasi bersifat historis deskriptif dan <strong>bukan sistem peringatan dini banjir waktu nyata</strong>.
      </div>
    </div>
  </section>
</template>

<style scoped>
/* Indikator Loading & Error Layer Peta */
.map-layer-loading-badge {
  position: absolute;
  top: 14px;
  left: 14px;
  z-index: 1000;
  background: rgba(15, 23, 42, 0.88);
  backdrop-filter: blur(6px);
  border: 1px solid rgba(59, 130, 246, 0.4);
  color: #93C5FD;
  font-size: 11.5px;
  font-weight: 600;
  padding: 6px 12px;
  border-radius: 20px;
  display: flex;
  align-items: center;
  gap: 8px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
  pointer-events: none;
}

.map-layer-loading-badge .spinner-sm {
  width: 12px;
  height: 12px;
  border: 2px solid rgba(147, 197, 253, 0.3);
  border-top-color: #60A5FA;
  border-radius: 50%;
  animation: map-spin 0.75s linear infinite;
}

@keyframes map-spin {
  to { transform: rotate(360deg); }
}

.map-layer-error-badge {
  position: absolute;
  top: 14px;
  left: 14px;
  z-index: 1000;
  background: rgba(127, 29, 29, 0.92);
  backdrop-filter: blur(6px);
  border: 1px solid rgba(239, 68, 68, 0.5);
  color: #FEE2E2;
  font-size: 11.5px;
  font-weight: 500;
  padding: 6px 12px;
  border-radius: 20px;
  display: flex;
  align-items: center;
  gap: 10px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
}

.map-layer-error-badge .btn-retry-sm {
  background: #EF4444;
  color: #FFFFFF;
  border: none;
  font-size: 10.5px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 12px;
  cursor: pointer;
  transition: background 0.15s;
}

.map-layer-error-badge .btn-retry-sm:hover {
  background: #DC2626;
}

.chart-scope-note {
  margin: 0 16px 10px;
  padding: 7px 10px;
  border-radius: 6px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  font-size: 11px;
  line-height: 1.45;
  color: var(--text-muted);
}

/* Layer curah hujan per Kalurahan */
.layer-status-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 8px;
}

.layer-status-error {
  margin: 6px 0 0;
  font-size: 10.5px;
  color: #DC2626;
  line-height: 1.4;
}

.legend-gradient {
  display: inline-block;
  width: 42px;
  height: 10px;
  border-radius: 3px;
  border: 1px solid rgba(30, 64, 175, 0.25);
  background: linear-gradient(90deg, rgb(219, 234, 254), rgb(30, 64, 175));
}

.legend-line {
  display: inline-block;
  width: 22px;
  height: 0;
  border-top: 2px solid #1D4ED8;
}

.legend-line--context {
  border-top: 2px dashed #3B82F6;
}

.legend-note {
  display: block;
  margin-top: 4px;
  font-size: 10px;
  color: var(--text-muted);
  line-height: 1.4;
}
</style>
