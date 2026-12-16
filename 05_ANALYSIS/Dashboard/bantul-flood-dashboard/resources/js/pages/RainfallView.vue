<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PageHero from '../components/PageHero.vue';
import SourceMeta from '../components/SourceMeta.vue';
import { MONTH_NAMES, formatNumber, normKey } from '../utils/formatters.js';
import { extractPartialYearsFromRecords, extractPortalRainfallYears, extractRainfallYears, findAreaEstimate, formatPeriodRange, getAnnualYearStatusMap, getIdwYear, getIndicatorCount, getPeakAnnualRainfall, resolveIdwDisplayYear, resolveRainfallYearState, summarizePortalMonths, syncRainfallYearFromGlobal } from '../utils/periodMetadata.js';
import { createBarLabelsPlugin, createLineLabelsPlugin } from '../utils/chartDataLabels.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useRainfallLocalFilters } from '../composables/useRainfallLocalFilters.js';
import { useChartManager } from '../composables/useChartManager.js';
import { useTheme } from '../composables/useTheme.js';
import {
  AlertTriangle,
  ArrowDownRight,
  ArrowUpRight,
  BarChart2,
  Calendar,
  CheckCircle2,
  CloudRain,
  Compass,
  Info,
  RotateCcw,
  SlidersHorizontal,
  TrendingUp,
  X
} from '@lucide/vue';

const props = defineProps({
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  }
});

const RAINFALL_CHART_IDS = [
  'rainfall-trend-chart',
  'rainfall-station-comparison-chart',
  'rainfall-monthly-distribution-chart'
];

const monthNames = MONTH_NAMES;

const { sources, analytics, geospatial, meta } = useDashboardData();
const {
  selectedYear
} = useDashboardFilters();
const {
  kapanewon: rainfallFilterKapanewon,
  kalurahan: rainfallFilterKalurahan,
  kapanewonOptions: rainfallKapanewonOptions,
  kalurahanOptions: rainfallKalurahanOptions,
  reset: resetRainfallLocalFilters
} = useRainfallLocalFilters();

const localRegionName = computed(() => {
  if (rainfallFilterKalurahan.value !== 'all') return `Kalurahan ${rainfallFilterKalurahan.value}`;
  if (rainfallFilterKapanewon.value !== 'all') return `Kapanewon ${rainfallFilterKapanewon.value}`;

  return 'Kabupaten Bantul';
});
const { replaceChart, destroyChart } = useChartManager();
const { isDarkMode } = useTheme();

// Local Rainfall Intelligence State
const availableRainfallYears = computed(() => {
  const dynamicYears = extractRainfallYears(sources.value, analytics.value);
  return dynamicYears.length > 0 ? dynamicYears : [];
});

const selectedRainfallYear = ref(syncRainfallYearFromGlobal(selectedYear.value));
const rainfallYearState = computed(() =>
  resolveRainfallYearState(selectedRainfallYear.value, availableRainfallYears.value)
);
const rainfallAllYearsLabel = computed(() => {
  const years = rainfallYearState.value.available;
  if (years.length === 0) return 'Semua';
  return years.length === 1
    ? `Semua (${years[0]})`
    : `Semua (${years[0]}–${years[years.length - 1]})`;
});
const selectedRainfallPeriodType = ref('TAHUNAN'); // 'TAHUNAN' | 'BULANAN'
const selectedRainfallMonth = ref('all'); // 'all', 1..12
const comparedStations = ref([]); // array of base_id_data or stationKey
const rainfallTableSortKey = ref('mean_mm');
const rainfallTableSortDir = ref('desc');
const trendScopeMode = ref('auto'); // 'auto' | 'spatial9' | 'all22'

const rainfallPeriodRange = computed(() => formatPeriodRange(availableRainfallYears.value, 'Belum tersedia'));
const annualYearStatusMap = computed(() => getAnnualYearStatusMap(analytics.value));

function isPartialYear(year) {
  return annualYearStatusMap.value.get(String(year)) === 'PARTIAL';
}

function pickPeakYear(yearSums, yearCounts) {
  const candidates = Object.keys(yearSums);
  const fullCandidates = candidates.filter((y) => !isPartialYear(y));
  const pool = fullCandidates.length > 0 ? fullCandidates : candidates;
  let peakY = null;
  let peakMean = -1;
  pool.forEach((y) => {
    const avg = yearSums[y] / (yearCounts[y] || 1);
    if (avg > peakMean) {
      peakMean = avg;
      peakY = y;
    }
  });
  return { peakY, peakMean, fromFullOnly: fullCandidates.length > 0 };
}
const idwYear = computed(() => getIdwYear(geospatial.value, sources.value, ''));
const idwYearStatusLabel = computed(() => {
  const status = String(geospatial.value?.layers?.rainfall?.yearStatus ?? '').toUpperCase();
  return status === 'PARTIAL' ? 'PARTIAL' : (status === 'FULL' ? 'FULL' : '');
});
// Tahun IDW yang benar-benar ditampilkan: tahun lokal yang dipilih hanya dipakai jika
// estimasinya tersedia; jika tidak, panel menampilkan empty-state (bukan tahun lain).
const idwDisplayYear = computed(() =>
  resolveIdwDisplayYear(geospatial.value, sources.value, selectedRainfallYear.value, idwYear.value)
);
const indicatorCount = computed(() => getIndicatorCount(meta.value, sources.value, 22));
const portalRainfall = computed(() => sources.value.portalRainfall ?? null);
const portalYears = computed(() => extractPortalRainfallYears(sources.value));
const portalYear = computed(() => {
  if (portalYears.value.length === 0) return '';
  const selected = String(selectedRainfallYear.value);
  if (selected === 'all') return portalYears.value[portalYears.value.length - 1];

  return portalYears.value.includes(selected) ? selected : '';
});
const portalMonthSummary = computed(() => summarizePortalMonths(portalRainfall.value?.indicators ?? {}));
const portalYearStatus = computed(() =>
  String(portalRainfall.value?.year_status?.[portalYear.value] ?? 'PARTIAL').toUpperCase()
);
const portalIsAvailable = computed(() =>
  Boolean(portalRainfall.value?.available) && portalYear.value !== '' && portalMonthSummary.value.length > 0
);
const spatialStationCount = computed(() =>
  (geospatial.value?.stations?.features ?? []).length
  || (analytics.value.stations ?? []).length
  || 0
);

watch(selectedYear, (newVal) => {
  // Tidak ada fallback senyap: tahun global selalu dipertahankan di filter lokal.
  selectedRainfallYear.value = syncRainfallYearFromGlobal(newVal);
});

const idwEstimateInfo = computed(() => {
  const estimates = sources.value.areaRainfallEstimates ?? [];
  if (estimates.length === 0) return null;

  if (rainfallFilterKalurahan.value !== 'all') {
    const match = findAreaEstimate(estimates, {
      tingkatWilayah: 'KALURAHAN',
      wilayah: rainfallFilterKalurahan.value,
      tahun: idwDisplayYear.value
    });
    if (match) {
      return {
        ...match,
        scopeLabel: `Kalurahan ${match.wilayah}`,
        tingkatLabel: 'Tingkat Kalurahan (75 Kalurahan)'
      };
    }
  } else if (rainfallFilterKapanewon.value !== 'all') {
    const match = findAreaEstimate(estimates, {
      tingkatWilayah: 'KAPANEWON',
      wilayah: rainfallFilterKapanewon.value,
      tahun: idwDisplayYear.value
    });
    if (match) {
      return {
        ...match,
        scopeLabel: `Kapanewon ${match.wilayah}`,
        tingkatLabel: 'Tingkat Kapanewon (17 Kapanewon)'
      };
    }
  }
  return null;
});

function toggleCompareStation(stName) {
  const idx = comparedStations.value.indexOf(stName);
  if (idx >= 0) {
    comparedStations.value.splice(idx, 1);
  } else {
    if (comparedStations.value.length >= 6) {
      comparedStations.value.shift();
    }
    comparedStations.value.push(stName);
  }
}

function clearComparedStations() {
  comparedStations.value = [];
}

function resetRainfallFilters() {
  selectedRainfallYear.value = 'all';
  selectedRainfallPeriodType.value = 'TAHUNAN';
  selectedRainfallMonth.value = 'all';
  resetRainfallLocalFilters();
  comparedStations.value = [];
  trendScopeMode.value = 'auto';
  rainfallTableSortKey.value = 'mean_mm';
  rainfallTableSortDir.value = 'desc';
}

function setRainfallSort(key) {
  if (rainfallTableSortKey.value === key) {
    rainfallTableSortDir.value = rainfallTableSortDir.value === 'asc' ? 'desc' : 'asc';
  } else {
    rainfallTableSortKey.value = key;
    rainfallTableSortDir.value = 'desc';
  }
}

function getValidRainfallValue(record) {
  if (!record) return null;
  if (String(record.status_data || '').trim().toLowerCase() === 'tidakada') {
    return null;
  }
  const raw = record.curah_hujan_mm;
  if (raw === null || raw === undefined || raw === '') {
    return null;
  }
  const num = Number(raw);
  return Number.isFinite(num) ? num : null;
}

function computeMeanFromRecords(records) {
  const validVals = records.map(r => getValidRainfallValue(r)).filter(v => v !== null);
  if (validVals.length === 0) return null;
  const sum = validVals.reduce((acc, v) => acc + v, 0);
  return Number((sum / validVals.length).toFixed(1));
}

const rainfallAnalysisStats = computed(() => {
  const allRecords = sources.value.rainfallRecords ?? [];
  const isKalurahanSelected = rainfallFilterKalurahan.value !== 'all';
  const resolvedParentKapanewon = rainfallFilterKapanewon.value !== 'all'
    ? rainfallFilterKapanewon.value
    : (isKalurahanSelected
        ? ((sources.value.dimWilayah ?? []).find(d => normKey(d.desa) === normKey(rainfallFilterKalurahan.value))?.kecamatan || '')
        : '');
  const isRegionSelected = resolvedParentKapanewon !== '' && resolvedParentKapanewon !== 'all';

  // Pada level Kabupaten (all), 'auto' memakai 9 stasiun spasial (konsisten dengan Beranda & Tahap 4B).
  // Pada level Kapanewon/Kalurahan, 'auto' memakai stasiun tervalidasi Kapanewon induk (konteks Kapanewon).
  const useSpatial9Scope = trendScopeMode.value === 'spatial9'
    || (trendScopeMode.value === 'auto' && !isRegionSelected);

  let dynamicChartLabel = 'Rata-rata Stasiun Spasial Kabupaten Bantul';
  if (trendScopeMode.value === 'all22' && !isRegionSelected) {
    dynamicChartLabel = 'Rata-rata 22 Indikator Pemantau Kabupaten Bantul';
  } else if (trendScopeMode.value === 'spatial9') {
    dynamicChartLabel = 'Rata-rata Stasiun Spasial Kabupaten Bantul';
  } else if (isKalurahanSelected && resolvedParentKapanewon) {
    dynamicChartLabel = `Tren Observasi Kapanewon ${resolvedParentKapanewon} — Konteks Kalurahan ${rainfallFilterKalurahan.value}`;
  } else if (isRegionSelected) {
    dynamicChartLabel = `Tren Observasi Stasiun — Kapanewon ${resolvedParentKapanewon}`;
  }

  const getRecordKey = (r) => String(r.base_id_data || r.id_data || r.nama_stasiun || '').trim();

  // Bangun peta identitas 22 indikator berbasis id_data
  const indicatorMetaMap = new Map();
  allRecords.forEach(r => {
    const key = getRecordKey(r);
    if (!key || indicatorMetaMap.has(key)) return;
    const rawName = (r.nama_stasiun || '').trim();
    indicatorMetaMap.set(key, {
      key,
      baseId: String(r.base_id_data || r.id_data || ''),
      nama_stasiun: rawName,
      displayName: rawName.startsWith('BPP ') ? `Pos Hujan ${rawName}` : `Stasiun ${rawName}`,
      kapanewon: r.kapanewon || null,
      isCore: Boolean(r.is_spatial_station)
    });
  });

  // Tentukan filter stasiun berdasarkan cakupan wilayah yang valid
  let targetStationFilter = null;
  if (useSpatial9Scope) {
    const spatialKeys = Array.from(indicatorMetaMap.values())
      .filter(m => m.isCore)
      .map(m => m.key);
    targetStationFilter = new Set(spatialKeys);
  } else if (isRegionSelected) {
    const kapNorm = normKey(resolvedParentKapanewon);
    const matchedKeys = Array.from(indicatorMetaMap.values())
      .filter(m => m.kapanewon && normKey(m.kapanewon) === kapNorm)
      .map(m => m.key);

    if (matchedKeys.length > 0) {
      targetStationFilter = new Set(matchedKeys);
    } else {
      return {
        hasData: false,
        isKalurahanUnvalidated: isKalurahanSelected,
        parentKapanewon: resolvedParentKapanewon,
        useSpatial9Scope: false,
        dynamicChartLabel,
        reason: `Data observasi stasiun tidak tersedia untuk Kapanewon ${resolvedParentKapanewon}. Belum terdapat stasiun/pos pengamatan tervalidasi pada Kapanewon ini.`,
        activeStationCount: 0,
        totalRecords: 0,
        overallMean: null,
        maxVal: null,
        maxStation: '-',
        maxPeriodInfo: '-',
        minVal: null,
        minStation: '-',
        overallCompleteness: 0,
        stationRows: [],
        filteredStationKeys: [],
        allStationNames: [],
        topStationInsight: null,
        topPeriodInsight: null,
        completenessInsight: null
      };
    }
  }

  const filtered = allRecords.filter(r => {
    const key = getRecordKey(r);
    if (targetStationFilter && !targetStationFilter.has(key)) {
      return false;
    }
    if (selectedRainfallYear.value !== 'all' && Number(r.tahun) !== Number(selectedRainfallYear.value)) {
      return false;
    }
    if (r.jenis_periode !== selectedRainfallPeriodType.value) {
      return false;
    }
    if (selectedRainfallPeriodType.value === 'BULANAN' && selectedRainfallMonth.value !== 'all') {
      if (Number(r.bulan) !== Number(selectedRainfallMonth.value)) {
        return false;
      }
    }
    return true;
  });

  const valList = filtered.map(r => getValidRainfallValue(r)).filter(v => v !== null);
  const totalObs = valList.length;

  if (totalObs === 0) {
    const yearUnavailable = rainfallYearState.value.isUnavailable;
    return {
      hasData: false,
      isKalurahanUnvalidated: isKalurahanSelected,
      useSpatial9Scope,
      reason: yearUnavailable
        ? `Data curah hujan untuk tahun ${selectedRainfallYear.value} belum tersedia pada sumber. Tahun tersedia: ${formatPeriodRange(availableRainfallYears.value, 'Belum tersedia')}. Nilai tahun lain tidak ditampilkan sebagai pengganti.`
        : 'Data tidak tersedia untuk wilayah/periode yang dipilih.',
      activeStationCount: 0,
      totalRecords: 0,
      overallMean: null,
      maxVal: null,
      maxStation: '-',
      maxPeriodInfo: '-',
      minVal: null,
      minStation: '-',
      overallCompleteness: 0,
      stationRows: [],
      filteredStationKeys: [],
      allStationNames: [],
      topStationInsight: null,
      topPeriodInsight: null,
      completenessInsight: null
    };
  }

  const overallSum = valList.reduce((acc, v) => acc + v, 0);
  const overallMean = totalObs > 0 ? (overallSum / totalObs) : null;

  let maxRecord = null;
  let minRecord = null;
  let maxValNum = null;
  let minValNum = null;
  filtered.forEach(r => {
    const v = getValidRainfallValue(r);
    if (v !== null) {
      if (maxValNum === null || v > maxValNum) {
        maxValNum = v;
        maxRecord = r;
      }
      if (minValNum === null || v < minValNum) {
        minValNum = v;
        minRecord = r;
      }
    }
  });

  const maxVal = maxValNum;
  const maxStation = maxRecord
    ? (String(maxRecord.nama_stasiun || '').startsWith('BPP ') ? `Pos Hujan ${maxRecord.nama_stasiun}` : `Stasiun ${maxRecord.nama_stasiun}`)
    : '-';
  const maxPeriodInfo = maxRecord
    ? (maxRecord.jenis_periode === 'BULANAN' && maxRecord.bulan ? `${monthNames[(Number(maxRecord.bulan) || 1) - 1]} ${maxRecord.tahun}` : `Tahun ${maxRecord.tahun}`)
    : '-';

  const minVal = minValNum;
  const minStation = minRecord
    ? (String(minRecord.nama_stasiun || '').startsWith('BPP ') ? `Pos Hujan ${minRecord.nama_stasiun}` : `Stasiun ${minRecord.nama_stasiun}`)
    : '-';

  const stationMap = new Map();
  const baseKeys = targetStationFilter ? Array.from(targetStationFilter) : Array.from(indicatorMetaMap.keys());
  baseKeys.forEach(key => {
    const meta = indicatorMetaMap.get(key);
    if (!meta) return;
    stationMap.set(key, {
      key,
      baseId: meta.baseId,
      nama_stasiun: meta.nama_stasiun,
      displayName: meta.displayName,
      isCore: meta.isCore,
      records: [],
      values: []
    });
  });

  filtered.forEach(r => {
    const key = getRecordKey(r);
    if (!key) return;
    if (!stationMap.has(key)) {
      const rawName = (r.nama_stasiun || '').trim();
      stationMap.set(key, {
        key,
        baseId: String(r.base_id_data || r.id_data || ''),
        nama_stasiun: rawName,
        displayName: rawName.startsWith('BPP ') ? `Pos Hujan ${rawName}` : `Stasiun ${rawName}`,
        isCore: Boolean(r.is_spatial_station),
        records: [],
        values: []
      });
    }
    const item = stationMap.get(key);
    item.records.push(r);
    const val = getValidRainfallValue(r);
    if (val !== null) item.values.push(val);
  });

  const stationRows = [];
  stationMap.forEach((data, key) => {
    const n = data.values.length;
    const sum = n > 0 ? data.values.reduce((a, b) => a + b, 0) : null;
    const mean = n > 0 ? (sum / n) : null;
    const sortedVals = [...data.values].sort((a, b) => a - b);
    const min = n > 0 ? sortedVals[0] : null;
    const max = n > 0 ? sortedVals[n - 1] : null;
    const median = n > 0 ? (n % 2 === 0 ? (sortedVals[n / 2 - 1] + sortedVals[n / 2]) / 2 : sortedVals[Math.floor(n / 2)]) : null;

    const isBppPos = data.baseId.startsWith('9.29.') || data.nama_stasiun.startsWith('BPP ');
    let expected = 12;
    if (selectedRainfallYear.value === 'all') {
      if (selectedRainfallPeriodType.value === 'TAHUNAN') {
        expected = isBppPos ? 2 : availableRainfallYears.value.length;
      } else {
        expected = isBppPos ? 24 : (availableRainfallYears.value.length * 12);
      }
    } else {
      expected = selectedRainfallPeriodType.value === 'TAHUNAN' ? 1 : (selectedRainfallMonth.value !== 'all' ? 1 : 12);
    }

    const completeness = expected > 0 ? Math.min(100, Math.round((n / expected) * 100)) : 100;
    const partialYears = extractPartialYearsFromRecords(data.records, analytics.value);

    stationRows.push({
      stationKey: key,
      baseId: data.baseId,
      nama_stasiun: data.nama_stasiun,
      displayName: data.displayName,
      isCore: data.isCore,
      obs_count: n,
      expected_count: expected,
      mean_mm: mean,
      median_mm: median,
      min_mm: min,
      max_mm: max,
      sum_mm: sum,
      completeness_pct: completeness,
      partial_years: partialYears,
      has_partial_records: partialYears.length > 0,
      is_compared: comparedStations.value.includes(key)
    });
  });

  stationRows.sort((a, b) => {
    let factor = rainfallTableSortDir.value === 'asc' ? 1 : -1;
    if (rainfallTableSortKey.value === 'nama_stasiun') {
      return a.displayName.localeCompare(b.displayName) * factor;
    }
    const rawA = a[rainfallTableSortKey.value];
    const rawB = b[rainfallTableSortKey.value];
    const valA = (rawA === null || rawA === undefined) ? -1 : rawA;
    const valB = (rawB === null || rawB === undefined) ? -1 : rawB;
    return (valA - valB) * factor;
  });

  let totalObsExpected = 0;
  let totalObsActual = 0;
  stationRows.forEach(sr => {
    totalObsActual += sr.obs_count;
    totalObsExpected += sr.expected_count;
  });
  const overallCompleteness = totalObsExpected > 0 ? Math.min(100, Math.round((totalObsActual / totalObsExpected) * 100)) : 100;

  // Insight A: Stasiun dengan rata-rata tertinggi
  const sortedByMean = [...stationRows].filter(s => s.obs_count > 0).sort((a, b) => b.mean_mm - a.mean_mm);
  const topStationInsight = sortedByMean.length > 0 ? sortedByMean[0] : null;

  // Insight B: Periode dengan curah hujan tertinggi
  const apiPeak = getPeakAnnualRainfall(analytics.value);
  let topPeriodInsight = apiPeak
    ? {
        title: `Tahun ${apiPeak.tahun}`,
        value: `${formatNumber(apiPeak.rata_rata_mm, 2)} mm/thn`,
        note: `Puncak curah hujan tahunan pada periode observasi (${rainfallPeriodRange.value}).${apiPeak.is_partial ? ' Seluruh tahun tersedia masih berstatus parsial.' : ''}`
      }
    : {
        title: 'Data Belum Tersedia',
        value: '-',
        note: 'Menunggu ketersediaan data tahunan.'
      };
  if (selectedRainfallPeriodType.value === 'TAHUNAN') {
    const yearSums = {};
    const yearCounts = {};
    filtered.forEach(r => {
      const y = r.tahun;
      const v = getValidRainfallValue(r);
      if (v !== null) {
        yearSums[y] = (yearSums[y] || 0) + v;
        yearCounts[y] = (yearCounts[y] || 0) + 1;
      }
    });
    const peak = pickPeakYear(yearSums, yearCounts);
    topPeriodInsight = {
      title: peak.peakY ? `Tahun ${peak.peakY}` : 'Data tidak tersedia',
      value: peak.peakY ? `${formatNumber(peak.peakMean, 1)} mm/thn` : '-',
      note: `Puncak akumulasi tahunan rata-rata stasiun pada periode terfilter.${peak.fromFullOnly ? ' Dipilih dari tahun berstatus FULL.' : (peak.peakY ? ' Seluruh tahun tersedia masih berstatus parsial.' : '')}`
    };
  } else if (selectedRainfallYear.value === 'all') {
    const yearSums = {};
    const yearCounts = {};
    filtered.forEach(r => {
      const y = r.tahun;
      const v = getValidRainfallValue(r);
      if (v !== null) {
        yearSums[y] = (yearSums[y] || 0) + v;
        yearCounts[y] = (yearCounts[y] || 0) + 1;
      }
    });
    const peak = pickPeakYear(yearSums, yearCounts);
    topPeriodInsight = {
      title: peak.peakY ? `Tahun ${peak.peakY}` : 'Data tidak tersedia',
      value: peak.peakY ? `${formatNumber(peak.peakMean, 1)} mm/bln` : '-',
      note: `Rata-rata observasi bulanan tertinggi antarstasiun dalam kurun ${rainfallPeriodRange.value}.${peak.fromFullOnly ? ' Dipilih dari tahun berstatus FULL.' : (peak.peakY ? ' Tahun puncak berstatus parsial.' : '')}`
    };
  } else {
    const monthSums = {};
    const monthCounts = {};
    filtered.forEach(r => {
      if (r.bulan) {
        const m = Number(r.bulan);
        const v = getValidRainfallValue(r);
        if (v !== null) {
          monthSums[m] = (monthSums[m] || 0) + v;
          monthCounts[m] = (monthCounts[m] || 0) + 1;
        }
      }
    });
    let peakM = null;
    let peakMMean = -1;
    Object.keys(monthSums).forEach(m => {
      const avg = monthSums[m] / (monthCounts[m] || 1);
      if (avg > peakMMean) {
        peakMMean = avg;
        peakM = Number(m);
      }
    });
    topPeriodInsight = {
      title: peakM ? `${monthNames[peakM - 1]} ${selectedRainfallYear.value}` : 'Data tidak tersedia',
      value: peakM ? `${formatNumber(peakMMean, 1)} mm/bln` : '-',
      note: `Bulan terbasah pada tahun ${selectedRainfallYear.value} untuk stasiun terfilter.`
    };
  }

  // Insight C: Periode dengan data paling lengkap
  const completenessInsight = {
    title: 'Tahun 2024 & 2025',
    value: `${stationRows.length} Titik Pantau`,
    note: `${overallCompleteness}% kelengkapan observasi terdata.`
  };

  return {
    hasData: true,
    isKalurahanUnvalidated: isKalurahanSelected,
    parentKapanewon: resolvedParentKapanewon,
    useSpatial9Scope,
    dynamicChartLabel,
    activeStationCount: stationRows.length,
    totalRecords: totalObs,
    overallMean,
    maxVal,
    maxStation,
    maxPeriodInfo,
    minVal,
    minStation,
    overallCompleteness,
    stationRows,
    filteredStationKeys: stationRows.map(s => s.stationKey),
    allStationNames: Array.from(indicatorMetaMap.values()).map(m => m.nama_stasiun),
    topStationInsight,
    topPeriodInsight,
    completenessInsight
  };
});

function formatYearListId(yearsList) {
  if (yearsList.length === 0) return '';
  if (yearsList.length === 1) return yearsList[0];
  if (yearsList.length === 2) return `${yearsList[0]} dan ${yearsList[1]}`;
  return `${yearsList.slice(0, -1).join(', ')}, dan ${yearsList[yearsList.length - 1]}`;
}

const trendCoverageNote = computed(() => {
  const stats = rainfallAnalysisStats.value;
  if (!stats || !stats.hasData) return null;

  const allRecords = sources.value.rainfallRecords ?? [];
  const years = availableRainfallYears.value;
  const activeKeySet = new Set(stats.filteredStationKeys ?? []);
  const getRecordKey = (r) => String(r.base_id_data || r.id_data || r.nama_stasiun || '').trim();
  const periodType = selectedRainfallPeriodType.value === 'TAHUNAN' ? 'TAHUNAN' : 'BULANAN';

  let targetKeys = activeKeySet;
  if (comparedStations.value.length > 0) {
    targetKeys = new Set(comparedStations.value);
  }

  const availableYears = [];
  const missingYears = [];
  years.forEach((yr) => {
    const yearRecs = allRecords.filter(r =>
      targetKeys.has(getRecordKey(r)) &&
      Number(r.tahun) === Number(yr) &&
      r.jenis_periode === periodType
    );
    const val = computeMeanFromRecords(yearRecs);
    if (val === null) {
      missingYears.push(String(yr));
    } else {
      availableYears.push(String(yr));
    }
  });

  if (missingYears.length === 0) return null;

  let regionLabel = 'Kabupaten Bantul';
  if (comparedStations.value.length > 0) {
    regionLabel = `${comparedStations.value.length} stasiun terpilih`;
  } else if (rainfallFilterKalurahan.value !== 'all' && stats.parentKapanewon) {
    regionLabel = `${rainfallFilterKalurahan.value} (Kapanewon ${stats.parentKapanewon})`;
  } else if (rainfallFilterKapanewon.value !== 'all') {
    regionLabel = rainfallFilterKapanewon.value;
  }

  if (availableYears.length === 0) {
    return `Catatan cakupan ${regionLabel}: seluruh data tahun ${formatYearListId(missingYears)} berstatus tidak tersedia pada sumber sehingga ditampilkan sebagai celah tanpa interpolasi.`;
  }

  return `Catatan cakupan ${regionLabel}: data observasi tersedia untuk tahun ${formatYearListId(availableYears)}. Data tahun ${formatYearListId(missingYears)} berstatus tidak tersedia pada sumber sehingga ditampilkan sebagai celah tanpa interpolasi.`;
});

const heroMetricsRainfall = computed(() => {
  const stats = rainfallAnalysisStats.value;
  if (!stats.hasData) {
    return [
      {
        label: 'Jaringan Stasiun',
        value: 'Belum Tervalidasi',
        note: stats.isKalurahanUnvalidated ? `Kalurahan ${rainfallFilterKalurahan.value}` : localRegionName.value
      },
      {
        label: 'Rata-rata Curah Hujan',
        value: 'Data tidak tersedia',
        note: stats.isKalurahanUnvalidated ? 'Hubungan stasiun → Kalurahan belum tervalidasi' : 'Tidak ada stasiun di wilayah ini'
      },
      {
        label: 'Ekstrem Tertinggi',
        value: '-',
        note: '-'
      }
    ];
  }

  return [
    { label: 'Jaringan Stasiun', value: `${stats.activeStationCount} Titik`, note: 'Observasi BMKG & Bantul' },
    { label: 'Rata-rata Curah Hujan', value: `${formatNumber(stats.overallMean, 1)} mm`, note: selectedRainfallPeriodType.value === 'TAHUNAN' ? 'Rata-rata Tahunan' : 'Rata-rata Bulanan' },
    { label: 'Ekstrem Tertinggi', value: `${formatNumber(stats.maxVal, 1)} mm`, note: stats.maxStation }
  ];
});

function destroyRainfallCharts() {
  RAINFALL_CHART_IDS.forEach(id => destroyChart(id));
}

function renderRainfallDetailCharts() {
  const stats = rainfallAnalysisStats.value;
  if (!stats || !stats.hasData) {
    destroyRainfallCharts();
    return;
  }
  const allRecords = sources.value.rainfallRecords ?? [];
  const years = availableRainfallYears.value;
  const palette = ['#2563EB', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899', '#06B6D4', '#F97316'];
  const getRecordKey = (r) => String(r.base_id_data || r.id_data || r.nama_stasiun || '').trim();
  const activeKeySet = new Set(stats.filteredStationKeys ?? []);

  // 1. Chart: Tren Curah Hujan Berdasarkan Periode ('rainfall-trend-chart')
  const isAnnual = selectedRainfallPeriodType.value === 'TAHUNAN';
  let trendDatasets = [];
  if (comparedStations.value.length > 0) {
    trendDatasets = comparedStations.value.map((stKey, idx) => {
      const color = palette[idx % palette.length];
      const matchedRow = stats.stationRows.find(s => s.stationKey === stKey);
      const labelName = matchedRow ? matchedRow.displayName : `Stasiun ${stKey}`;
      const dataPoints = years.map(yr => {
        const stationYearRecs = allRecords.filter(r =>
          getRecordKey(r) === stKey &&
          Number(r.tahun) === Number(yr) &&
          r.jenis_periode === (isAnnual ? 'TAHUNAN' : 'BULANAN')
        );
        return computeMeanFromRecords(stationYearRecs);
      });
      return {
        label: labelName,
        data: dataPoints,
        borderColor: color,
        backgroundColor: color,
        tension: 0.3,
        pointRadius: 5,
        pointHoverRadius: 7,
        spanGaps: false
      };
    });
  } else {
    const regionalData = years.map(yr => {
      const yearRecs = allRecords.filter(r =>
        activeKeySet.has(getRecordKey(r)) &&
        Number(r.tahun) === Number(yr) &&
        r.jenis_periode === (isAnnual ? 'TAHUNAN' : 'BULANAN')
      );
      return computeMeanFromRecords(yearRecs);
    });
    const seriesLabel = isAnnual
      ? `${stats.dynamicChartLabel} (mm/tahun)`
      : `${stats.dynamicChartLabel} (mm/bulan)`;
    trendDatasets = [{
      label: seriesLabel,
      data: regionalData,
      borderColor: '#2563EB',
      backgroundColor: isDarkMode.value ? 'rgba(37, 99, 235, 0.2)' : 'rgba(37, 99, 235, 0.1)',
      fill: true,
      tension: 0.35,
      pointRadius: 6,
      pointHoverRadius: 8,
      pointBackgroundColor: '#2563EB',
      spanGaps: false
    }];
  }

  replaceChart('rainfall-trend-chart', {
    type: 'line',
    data: {
      labels: years.map(y => `Tahun ${y}`),
      datasets: trendDatasets
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 22, right: 16, left: 8 }
      },
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: {
          display: comparedStations.value.length > 0,
          position: 'top',
          labels: { color: isDarkMode.value ? '#94A3B8' : '#64748B', font: { size: 11 } }
        },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              const val = ctx.parsed?.y;
              if (val === null || val === undefined) {
                return `${ctx.dataset.label}: Data tidak tersedia`;
              }
              return `${ctx.dataset.label}: ${formatNumber(val, 1)} mm`;
            }
          }
        }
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
    plugins: [
      createLineLabelsPlugin({
        id: 'rainfallTrendLineLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 1)
      })
    ]
  });

  // 2. Chart: Perbandingan Curah Hujan Antarstasiun ('rainfall-station-comparison-chart')
  let compStations = stats.stationRows.filter(s => s.obs_count > 0 && s.mean_mm !== null);
  if (comparedStations.value.length > 0) {
    compStations = compStations.filter(s => comparedStations.value.includes(s.stationKey));
  }
  compStations = [...compStations].sort((a, b) => b.mean_mm - a.mean_mm).slice(0, 15);

  const barColors = compStations.map((s, idx) => {
    if (idx === 0) return '#0284C7';
    if (idx === 1) return '#0369A1';
    return '#3B82F6';
  });

  replaceChart('rainfall-station-comparison-chart', {
    type: 'bar',
    data: {
      labels: compStations.map(s => s.displayName),
      datasets: [{
        label: selectedRainfallPeriodType.value === 'TAHUNAN' ? 'Rata-rata Tahunan (mm)' : 'Rata-rata Bulanan (mm)',
        data: compStations.map(s => Number(s.mean_mm.toFixed(1))),
        backgroundColor: barColors,
        borderRadius: 4
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { right: 48 }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => `${ctx.dataset.label}: ${formatNumber(ctx.parsed?.x, 1)} mm`
          }
        }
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
    },
    plugins: [
      createBarLabelsPlugin({
        id: 'rainfallStationBarLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 1)
      })
    ]
  });

  // 3. Chart: Distribusi Pola Musiman 12 Bulan ('rainfall-monthly-distribution-chart')
  const monthlyAgg = monthNames.map((name, idx) => {
    const mNum = idx + 1;
    const recs = allRecords.filter(r =>
      activeKeySet.has(getRecordKey(r)) &&
      r.jenis_periode === 'BULANAN' &&
      Number(r.bulan) === mNum &&
      (selectedRainfallYear.value === 'all' || Number(r.tahun) === Number(selectedRainfallYear.value))
    );
    return computeMeanFromRecords(recs);
  });

  const validMonthVals = monthlyAgg.filter(v => v !== null);
  const maxMonthVal = validMonthVals.length > 0 ? Math.max(...validMonthVals) : null;
  const minMonthVal = validMonthVals.length > 0 ? Math.min(...validMonthVals) : null;
  const monthColors = monthlyAgg.map(v => {
    if (v === null) return '#CBD5E1';
    if (maxMonthVal !== null && v === maxMonthVal) return '#EF4444';
    if (minMonthVal !== null && v === minMonthVal) return '#F59E0B';
    return '#3B82F6';
  });

  replaceChart('rainfall-monthly-distribution-chart', {
    type: 'bar',
    data: {
      labels: monthNames,
      datasets: [{
        label: 'Rata-rata Curah Hujan (mm)',
        data: monthlyAgg,
        backgroundColor: monthColors,
        borderRadius: 4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 22 }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              const val = ctx.parsed?.y;
              if (val === null || val === undefined) {
                return `${ctx.dataset.label}: Data tidak tersedia`;
              }
              return `${ctx.dataset.label}: ${formatNumber(val, 1)} mm`;
            }
          }
        }
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B', font: { size: 10 } }
        },
        y: {
          grace: '14%',
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    },
    plugins: [
      createBarLabelsPlugin({
        id: 'rainfallMonthlyBarLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 0)
      })
    ]
  });
}

onMounted(() => {
  nextTick(() => {
    renderRainfallDetailCharts();
  });
});

watch(
  [
    selectedRainfallYear,
    selectedRainfallPeriodType,
    selectedRainfallMonth,
    comparedStations,
    trendScopeMode,
    rainfallFilterKapanewon,
    rainfallFilterKalurahan,
    isDarkMode,
    () => sources.value.rainfallRecords
  ],
  () => {
    nextTick(() => {
      renderRainfallDetailCharts();
    });
  },
  { deep: true }
);

onBeforeUnmount(() => {
  destroyRainfallCharts();
});
</script>

<template>
  <PageHero
    eyebrow="RAINFALL INTELLIGENCE"
    title="Karakteristik & Dinamika Curah Hujan"
    :description="`Analisis observasi hidrometeorologi historis dari ${indicatorCount} indikator stasiun pemantau dan pos hujan BPP Kabupaten Bantul periode ${rainfallPeriodRange}.`"
    :metrics="heroMetricsRainfall"
    :wallpaper-url="wallpaperUrl"
  />

  <!-- Banner Non-Blokir Keterbatasan Relasi Kalurahan -->
  <div
    v-if="rainfallAnalysisStats.isKalurahanUnvalidated"
    class="card-container"
    style="margin-bottom: 16px; padding: 14px 18px; border-left: 4px solid #3B82F6; background: rgba(59, 130, 246, 0.06);"
  >
    <div style="display: flex; align-items: center; gap: 8px; color: var(--blue-600, #2563EB); font-weight: 700; font-size: 13.5px;">
      <Info :size="18" />
      <span>Catatan Cakupan Observasi — Kalurahan {{ rainfallFilterKalurahan }}</span>
    </div>
    <p style="margin: 6px 0 0; font-size: 12.5px; line-height: 1.55; color: var(--text-secondary);">
      Hubungan stasiun observasi fisik ke tingkat Kalurahan (<strong>{{ rainfallFilterKalurahan }}</strong>) belum tervalidasi secara resmi.
      Tren pada grafik di bawah merupakan <strong>konteks observasi Kapanewon {{ rainfallAnalysisStats.parentKapanewon || rainfallFilterKapanewon }}</strong> dan <strong>bukan pengukuran langsung Kalurahan {{ rainfallFilterKalurahan }}</strong>, sementara estimasi spasial Kalurahan disajikan terpisah pada panel IDW {{ idwDisplayYear || 'terbaru' }}.
    </p>
  </div>

  <!-- Panel Terpisah: Estimasi Spasial IDW Power-2 (Tahun {{ idwDisplayYear || 'terbaru' }}) -->
  <section
    v-if="idwEstimateInfo"
    class="card-container"
    :aria-label="`Estimasi Spasial IDW Power-2 Tahun ${idwDisplayYear || 'terbaru'}`"
    style="margin-bottom: 16px; padding: 16px 20px; border: 1px solid rgba(14, 165, 233, 0.35); background: rgba(14, 165, 233, 0.05);"
  >
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 12px;">
      <div>
        <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 14px; color: #0284C7;">
          <CloudRain :size="17" />
          <span>Estimasi Spasial IDW Power-2 &middot; {{ idwEstimateInfo.scopeLabel }} (Tahun {{ idwEstimateInfo.tahun }})</span>
        </div>
        <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 20px; align-items: baseline;">
          <div>
            <span style="font-size: 22px; font-weight: 800; color: var(--text-primary);">{{ formatNumber(idwEstimateInfo.curah_hujan_estimasi_mm, 2) }}</span>
            <span style="font-size: 13px; font-weight: 600; color: var(--text-muted); margin-left: 4px;">mm/tahun</span>
          </div>
          <div style="font-size: 12px; color: var(--text-secondary);">
            Jarak Stasiun Terdekat: <strong>{{ formatNumber(idwEstimateInfo.jarak_stasiun_terdekat_km, 2) }} km</strong>
            &middot; Stasiun Pengamat: <strong>{{ idwEstimateInfo.jumlah_lokasi_stasiun }} Titik</strong>
            &middot; Cakupan: <strong>{{ idwEstimateInfo.tingkatLabel }}</strong>
          </div>
        </div>
      </div>
      <span style="font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; background: rgba(245, 158, 11, 0.14); color: #B45309; border: 1px solid rgba(245, 158, 11, 0.35);">
        ESTIMASI SPASIAL TAHUN {{ idwDisplayYear || 'TERBARU' }}
      </span>
    </div>
    <p style="margin: 8px 0 0; font-size: 11.5px; color: var(--text-muted); line-height: 1.5;">
      <strong>Keterangan Metodologis:</strong> Nilai di atas adalah <em>Estimasi Spasial IDW Power-2</em> untuk tahun <strong>{{ idwDisplayYear || 'terbaru' }}</strong> (bukan tren historis {{ rainfallPeriodRange }}) dan <strong>bukan pengukuran langsung atau data observasi resmi pada setiap wilayah</strong>.
      <br />
      <strong>Kelayakan interpolasi IDW:</strong> {{ idwYearStatusLabel || 'tidak tersedia' }}. Status ini terpisah dari kelengkapan statistik tahunan (FULL/PARTIAL) pada filter tahun di atas.
    </p>
  </section>
  <section
    v-else-if="rainfallFilterKalurahan !== 'all' || rainfallFilterKapanewon !== 'all'"
    class="card-container"
    style="margin-bottom: 16px; padding: 16px 20px; border: 1px dashed rgba(100, 116, 139, 0.45); background: rgba(100, 116, 139, 0.05);"
  >
    <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 14px; color: var(--text-secondary);">
      <CloudRain :size="17" />
      <span>Estimasi Spasial IDW Belum Tersedia</span>
    </div>
    <p style="margin: 8px 0 0; font-size: 12px; color: var(--text-muted); line-height: 1.55;">
      Tidak ada estimasi IDW untuk tahun <strong>{{ idwDisplayYear || idwYear || 'terbaru' }}</strong> pada wilayah terpilih.
      Nilai dari tahun lain tidak ditampilkan sebagai pengganti.
    </p>
  </section>

  <!-- Panel pelengkap Portal HTML (selalu PARTIAL; bukan API resmi) -->
  <section
    v-if="portalIsAvailable"
    class="card-container"
    style="margin-bottom: 16px; padding: 16px 20px; border: 1px solid rgba(139, 92, 246, 0.35); background: rgba(139, 92, 246, 0.06);"
  >
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px; align-items: flex-start;">
      <div>
        <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 14px; color: #6D28D9;">
          <CloudRain :size="17" />
          <span>Data Portal HTML {{ portalYear }}</span>
        </div>
        <p style="margin: 6px 0 0; font-size: 11.5px; color: var(--text-muted); line-height: 1.5;">
          Sumber: halaman statistik Satu Data Bantul. <strong>Bukan API resmi</strong>; tidak dipakai untuk statistik tahunan resmi maupun perhitungan IDW.
        </p>
      </div>
      <div style="display: flex; gap: 6px; flex-wrap: wrap;">
        <span style="font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; background: rgba(139, 92, 246, 0.14); color: #6D28D9; border: 1px solid rgba(139, 92, 246, 0.35);">
          Portal HTML (bukan API resmi)
        </span>
        <span style="font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; background: rgba(245, 158, 11, 0.14); color: #B45309; border: 1px solid rgba(245, 158, 11, 0.35);">
          Status {{ portalYearStatus }} (PARTIAL)
        </span>
      </div>
    </div>

    <div class="top10-table-wrap" style="margin-top: 12px;">
      <table class="top10-table">
        <thead>
          <tr>
            <th>Bulan</th>
            <th style="text-align: right;">Indikator Tersedia</th>
            <th style="text-align: right;">Missing</th>
            <th style="text-align: right;">Rata-rata (mm)</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in portalMonthSummary" :key="'portal-' + row.bulan">
            <td>{{ MONTH_NAMES[row.bulan - 1] }}</td>
            <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ row.tersedia }} / {{ row.total }}</td>
            <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ row.missing }}</td>
            <td style="text-align: right; font-variant-numeric: tabular-nums;">
              <span v-if="row.tersedia === 0" style="color: var(--text-muted);">Tidak tersedia</span>
              <template v-else>{{ formatNumber(row.rata_rata, 2) }}</template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p style="margin: 8px 0 0; font-size: 11px; color: var(--text-muted);">
      Bulan tanpa data ditampilkan sebagai “Tidak tersedia”, bukan nol. Nilai nol dari sumber tetap ditampilkan sebagai 0.
    </p>
  </section>

  <!-- Alert jika Data Tidak Tersedia untuk Wilayah / Periode Terpilih -->
  <div v-if="!rainfallAnalysisStats.hasData" class="empty-data-alert card-container">
    <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
      <AlertTriangle :size="22" />
      <span>{{ rainfallYearState.isUnavailable ? `Data Curah Hujan Tahun ${selectedRainfallYear} Belum Tersedia` : 'Data Observasi Stasiun Tidak Tersedia untuk Wilayah Terpilih' }}</span>
    </div>
    <p class="empty-data-sub" style="margin-top: 6px; line-height: 1.6;">
      {{ rainfallAnalysisStats.reason || 'Stasiun/pos pengamatan tervalidasi tidak tersedia pada cakupan atau periode yang dipilih.' }}
    </p>
    <button
      type="button"
      class="btn-reset-filters"
      style="margin-top: 10px;"
      @click="resetRainfallFilters"
    >
      <RotateCcw :size="13" />
      <span>Reset Filter Curah Hujan</span>
    </button>
  </div>

  <template v-else>
    <!-- Panel Kontrol Filter Interaktif -->
    <section class="rainfall-filter-panel card-container">
      <div class="filter-controls-row">
        <div class="filter-group">
          <span class="filter-label"><Calendar :size="13" /><span>Filter Tahun:</span></span>
          <div class="filter-pills-row">
            <button
              v-for="yr in ['all', ...rainfallYearState.options]"
              :key="yr"
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': selectedRainfallYear === yr }"
              @click="selectedRainfallYear = yr"
            >
              {{ yr === 'all' ? rainfallAllYearsLabel : yr }}
            </button>
          </div>
        </div>

        <div class="filter-group">
          <span class="filter-label"><Compass :size="13" /><span>Wilayah:</span></span>
          <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
            <select v-model="rainfallFilterKapanewon" class="custom-select" style="padding: 5px 22px 5px 10px;" aria-label="Filter Kapanewon Curah Hujan">
              <option value="all">Semua Kapanewon</option>
              <option v-for="k in rainfallKapanewonOptions" :key="k" :value="k">{{ k }}</option>
            </select>
            <select v-model="rainfallFilterKalurahan" class="custom-select" style="padding: 5px 22px 5px 10px;" aria-label="Filter Kalurahan Curah Hujan">
              <option value="all">Semua Kalurahan</option>
              <option v-for="k in rainfallKalurahanOptions" :key="k" :value="k">{{ k }}</option>
            </select>
            <button type="button" class="filter-pill-btn" @click="resetRainfallLocalFilters">Reset Wilayah</button>
          </div>
        </div>

        <div class="filter-group">
          <span class="filter-label"><Compass :size="13" /><span>Cakupan Tren:</span></span>
          <div class="filter-pills-row">
            <button
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': trendScopeMode === 'auto' }"
              @click="trendScopeMode = 'auto'"
            >
              {{ rainfallFilterKapanewon !== 'all' ? `Kapanewon ${rainfallFilterKapanewon}` : 'Rata-rata 9 Stasiun Spasial' }}
            </button>
            <button
              v-if="rainfallFilterKapanewon === 'all' && rainfallFilterKalurahan === 'all'"
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': trendScopeMode === 'all22' }"
              @click="trendScopeMode = 'all22'"
            >
              Semua 22 Indikator
            </button>
            <button
              v-else
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': trendScopeMode === 'spatial9' }"
              @click="trendScopeMode = 'spatial9'"
            >
              Rata-rata 9 Stasiun Kabupaten
            </button>
          </div>
        </div>

        <div class="filter-group">
          <span class="filter-label"><SlidersHorizontal :size="13" /><span>Jenis Periode:</span></span>
          <div class="filter-pills-row">
            <button
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': selectedRainfallPeriodType === 'BULANAN' }"
              @click="selectedRainfallPeriodType = 'BULANAN'"
            >
              Bulanan (Observasi)
            </button>
            <button
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': selectedRainfallPeriodType === 'TAHUNAN' }"
              @click="selectedRainfallPeriodType = 'TAHUNAN'"
            >
              Tahunan (Akumulasi)
            </button>
          </div>
        </div>

        <div v-if="selectedRainfallPeriodType === 'BULANAN'" class="filter-group">
          <span class="filter-label"><Calendar :size="13" /><span>Pilih Bulan:</span></span>
          <select v-model="selectedRainfallMonth" class="filter-select">
            <option value="all">Semua Bulan (12 Bulan)</option>
            <option v-for="(mName, idx) in monthNames" :key="idx" :value="idx + 1">
              {{ mName }}
            </option>
          </select>
        </div>

        <div class="filter-group filter-reset-group">
          <button type="button" class="btn-reset-filters" @click="resetRainfallFilters">
            <RotateCcw :size="13" />
            <span>Reset Filter</span>
          </button>
        </div>
      </div>

      <!-- Stasiun Dibandingkan Chips -->
      <div v-if="comparedStations.length > 0" class="compared-stations-bar">
        <span class="compared-label"><TrendingUp :size="13" /><span>Stasiun Dibandingkan di Grafik ({{ comparedStations.length }}):</span></span>
        <div class="compared-chips-wrap">
          <span v-for="stKey in comparedStations" :key="stKey" class="compared-chip">
            <span>{{ rainfallAnalysisStats.stationRows.find(s => s.stationKey === stKey)?.displayName || stKey }}</span>
            <button type="button" class="remove-chip-btn" @click="toggleCompareStation(stKey)"><X :size="12" /></button>
          </span>
          <button type="button" class="btn-clear-compared" @click="clearComparedStations">Bersihkan Pilihan</button>
        </div>
      </div>
    </section>

    <!-- 5 Kartu KPI Utama -->
    <section class="rainfall-kpi-summary-grid">
      <article class="rainfall-kpi-card">
        <div class="kpi-card-head">
          <span class="kpi-icon-badge blue"><CloudRain :size="15" /></span>
          <span class="kpi-card-label">Rata-rata Curah Hujan</span>
        </div>
        <div class="kpi-card-val">
          <template v-if="rainfallAnalysisStats.overallMean !== null">
            {{ formatNumber(rainfallAnalysisStats.overallMean, 1) }} <span class="unit">{{ selectedRainfallPeriodType === 'TAHUNAN' ? 'mm/thn' : 'mm/bln' }}</span>
          </template>
          <span v-else class="text-muted" style="font-size: 16px;">Data tidak tersedia</span>
        </div>
        <div class="kpi-card-sub">{{ selectedRainfallPeriodType === 'TAHUNAN' ? 'Rata-rata akumulasi tahunan antarindikator (NULL diabaikan, 0 valid)' : 'Rata-rata observasi bulanan antarindikator (NULL diabaikan, 0 valid)' }}</div>
      </article>

      <article class="rainfall-kpi-card">
        <div class="kpi-card-head">
          <span class="kpi-icon-badge red"><ArrowUpRight :size="15" /></span>
          <span class="kpi-card-label">Maksimum Observasi</span>
        </div>
        <div class="kpi-card-val highlight-red">
          <template v-if="rainfallAnalysisStats.maxVal !== null">
            {{ formatNumber(rainfallAnalysisStats.maxVal, 1) }} <span class="unit">mm</span>
          </template>
          <span v-else class="text-muted" style="font-size: 16px;">Data tidak tersedia</span>
        </div>
        <div class="kpi-card-sub">{{ rainfallAnalysisStats.maxStation }} · {{ rainfallAnalysisStats.maxPeriodInfo }}</div>
      </article>

      <article class="rainfall-kpi-card">
        <div class="kpi-card-head">
          <span class="kpi-icon-badge amber"><ArrowDownRight :size="15" /></span>
          <span class="kpi-card-label">Minimum Observasi</span>
        </div>
        <div class="kpi-card-val">
          <template v-if="rainfallAnalysisStats.minVal !== null">
            {{ formatNumber(rainfallAnalysisStats.minVal, 1) }} <span class="unit">mm</span>
          </template>
          <span v-else class="text-muted" style="font-size: 16px;">Data tidak tersedia</span>
        </div>
        <div class="kpi-card-sub">{{ rainfallAnalysisStats.minStation }} · {{ rainfallAnalysisStats.minVal === 0 ? 'Kemarau / Nihil Hujan' : 'Observasi Terendah Valid' }}</div>
      </article>

      <article class="rainfall-kpi-card">
        <div class="kpi-card-head">
          <span class="kpi-icon-badge purple"><Compass :size="15" /></span>
          <span class="kpi-card-label">Cakupan Indikator</span>
        </div>
        <div class="kpi-card-val">{{ rainfallAnalysisStats.activeStationCount }} <span class="unit">Indikator</span></div>
        <div class="kpi-card-sub">
          {{ rainfallAnalysisStats.useSpatial9Scope
            ? '9 stasiun berkoordinat spasial WFS (dari 22 indikator)'
            : (rainfallFilterKapanewon !== 'all'
                ? `Indikator tervalidasi di Kapanewon ${rainfallAnalysisStats.parentKapanewon || rainfallFilterKapanewon}`
                : '13 Stasiun Pemantau DPUPKP + 9 Pos Hujan BPP (22 total)') }}
        </div>
      </article>
    </section>

    <!-- Insight Otomatis (Automatic Insights) -->
    <section class="insights-section">
      <h2 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Rainfall Intelligence</span></h2>
      <div class="insights-grid">
        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><Compass :size="15" /></span>
            <span class="insight-card-title">Stasiun Curah Hujan Tertinggi</span>
          </div>
          <div class="insight-metric-highlight">
            <template v-if="rainfallAnalysisStats.topStationInsight && rainfallAnalysisStats.topStationInsight.mean_mm !== null">
              {{ rainfallAnalysisStats.topStationInsight.displayName }} · {{ formatNumber(rainfallAnalysisStats.topStationInsight.mean_mm, 1) }} {{ selectedRainfallPeriodType === 'TAHUNAN' ? 'mm/tahun' : 'mm/bulan' }}
            </template>
            <template v-else>
              Data tidak tersedia
            </template>
          </div>
          <p class="insight-desc-sentence">
            Mencatat intensitas rata-rata pengamatan tertinggi di wilayah Kabupaten Bantul untuk lingkup filter yang dipilih.
          </p>
          <span class="insight-source-tag">Sumber: Observasi Stasiun Hidrometeorologi</span>
        </article>

        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><CloudRain :size="15" /></span>
            <span class="insight-card-title">Periode Curah Hujan Tertinggi</span>
          </div>
          <div class="insight-metric-highlight">
            {{ rainfallAnalysisStats.topPeriodInsight?.title }} · {{ rainfallAnalysisStats.topPeriodInsight?.value }}
          </div>
          <p class="insight-desc-sentence">
            {{ rainfallAnalysisStats.topPeriodInsight?.note }}
          </p>
          <span class="insight-source-tag">Sumber: Rekapitulasi Observasi Historis</span>
        </article>
      </div>
    </section>

    <!-- Grid Grafik Tren & Perbandingan Antarstasiun -->
    <div class="two-col-grid" style="margin-bottom: 24px;">
      <article class="card-container">
        <span class="panel-title">
          <TrendingUp :size="15" />
          <span>Tren Curah Hujan Berdasarkan Periode ({{ rainfallPeriodRange }})</span>
        </span>
        <div class="chart-canvas-wrap" style="height: 280px">
          <canvas id="rainfall-trend-chart" aria-label="Grafik Tren Curah Hujan"></canvas>
        </div>
        <div
          v-if="trendCoverageNote"
          id="rainfall-trend-coverage-note"
          role="note"
          style="margin-top: 12px; padding: 10px 12px; border-radius: 6px; border-left: 3px solid #D97706; background: rgba(217, 119, 6, 0.08); color: var(--text-default); font-size: 12.5px; line-height: 1.5; display: flex; align-items: flex-start; gap: 8px;"
        >
          <Info :size="15" style="color: #D97706; flex-shrink: 0; margin-top: 2px;" />
          <span>{{ trendCoverageNote }}</span>
        </div>
        <div class="chart-card-foot">
          <span>{{ comparedStations.length > 0 ? `Menampilkan ${comparedStations.length} stasiun terpilih` : rainfallAnalysisStats.dynamicChartLabel }}</span>
          <span>Satuan: {{ selectedRainfallPeriodType === 'TAHUNAN' ? 'Milimeter/tahun (mm/tahun)' : 'Milimeter/bulan (mm/bulan)' }}</span>
        </div>
        <SourceMeta
          system="Satu Data Bantul (API resmi)"
          dataset="Observasi curah hujan stasiun"
          :period="rainfallPeriodRange"
          style="margin-top: 6px;"
        />
      </article>

      <article class="card-container">
        <span class="panel-title">
          <BarChart2 :size="15" />
          <span>Perbandingan Curah Hujan Antarstasiun</span>
        </span>
        <div class="chart-canvas-wrap" style="height: 280px">
          <canvas id="rainfall-station-comparison-chart" aria-label="Perbandingan Stasiun"></canvas>
        </div>
        <div class="chart-card-foot">
          <span>Diurutkan berdasarkan rata-rata observasi tertinggi</span>
          <span>Satuan: Milimeter (mm)</span>
        </div>
        <SourceMeta
          system="Satu Data Bantul (API resmi)"
          dataset="Observasi curah hujan antarstasiun"
          :period="rainfallPeriodRange"
          style="margin-top: 6px;"
        />
      </article>
    </div>

    <!-- Grafik Pola Musiman 12 Bulan -->
    <div class="card-container" style="margin-bottom: 24px;">
      <span class="panel-title">
        <Calendar :size="15" />
        <span>Distribusi Pola Musiman Curah Hujan Bulanan (Januari s.d. Desember)</span>
      </span>
      <div class="chart-canvas-wrap" style="height: 240px">
        <canvas id="rainfall-monthly-distribution-chart" aria-label="Grafik Distribusi Bulanan"></canvas>
      </div>
      <div class="chart-card-foot">
        <span>Warna Merah: Bulan Puncak Terbasah (Januari) · Kuning: Bulan Terkering</span>
        <span>Satuan: Milimeter (mm)</span>
      </div>
      <SourceMeta
        system="Satu Data Bantul (API resmi)"
        dataset="Observasi curah hujan bulanan"
        :period="rainfallPeriodRange"
        style="margin-top: 6px;"
      />
    </div>

    <!-- Tabel Interaktif Perbandingan Stasiun -->
    <div class="card-container">
      <div class="table-header-flex">
        <div>
          <span class="panel-title">
            <CloudRain :size="15" />
            <span>Tabel Perbandingan Curah Hujan Stasiun Pemantau ({{ rainfallAnalysisStats.stationRows.length }} Titik)</span>
          </span>
          <p class="table-subtitle-text">
            Gunakan tombol <strong>+ / ✓</strong> pada kolom grafik untuk membandingkan stasiun secara berdampingan di grafik tren.
          </p>
          <p class="table-subtitle-text" style="margin-top: 4px;">
            <strong>Catatan nilai 0 &amp; data kosong:</strong> Nilai <strong>0,00 mm</strong> merupakan observasi valid ketika tidak ada hujan yang tercatat, sedangkan <strong>Tidak tersedia</strong> berarti data tidak dilaporkan atau tidak tersedia pada sumber.
          </p>
          <p class="table-subtitle-text" style="margin-top: 4px;">
            <strong>Cakupan 6 Pos Hujan BPP (2024–2025):</strong> Pos BPP pada Kapanewon Banguntapan, Kretek, Pajangan, Pleret, Sanden, dan Srandakan hanya memiliki data observasi pada periode <strong>2024–2025</strong> (periode 2021–2023 belum tersedia pada sumber resmi). Dari total <strong>22 indikator API</strong>, hanya <strong>9 stasiun</strong> yang memiliki koordinat spasial WFS resmi.
          </p>
        </div>
      </div>

      <div class="top10-table-wrap">
        <table class="top10-table">
          <thead>
            <tr>
              <th style="width: 50px; text-align: center;">Grafik</th>
              <th style="cursor: pointer;" @click="setRainfallSort('nama_stasiun')">
                Nama Stasiun
                <span v-if="rainfallTableSortKey === 'nama_stasiun'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
              <th style="text-align: right; cursor: pointer;" @click="setRainfallSort('obs_count')">
                Observasi
                <span v-if="rainfallTableSortKey === 'obs_count'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
              <th style="text-align: center; cursor: pointer;" @click="setRainfallSort('completeness_pct')">
                Kelengkapan
                <span v-if="rainfallTableSortKey === 'completeness_pct'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
              <th style="text-align: right; cursor: pointer;" @click="setRainfallSort('mean_mm')">
                Rata-rata (mm)
                <span v-if="rainfallTableSortKey === 'mean_mm'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
              <th style="text-align: right; cursor: pointer;" @click="setRainfallSort('median_mm')">
                Median (mm)
                <span v-if="rainfallTableSortKey === 'median_mm'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
              <th style="text-align: right; cursor: pointer;" @click="setRainfallSort('min_mm')">
                Minimum (mm)
                <span v-if="rainfallTableSortKey === 'min_mm'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
              <th style="text-align: right; cursor: pointer;" @click="setRainfallSort('max_mm')">
                Maksimum (mm)
                <span v-if="rainfallTableSortKey === 'max_mm'">{{ rainfallTableSortDir === 'asc' ? '▲' : '▼' }}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="rainfallAnalysisStats.stationRows.length === 0">
              <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 32px; font-size: 13px;">
                Tidak ada stasiun yang cocok dengan kriteria pencarian atau filter yang dipilih.
              </td>
            </tr>
            <tr
              v-for="st in rainfallAnalysisStats.stationRows"
              :key="st.stationKey"
              :class="{ 'row-highlighted': st.is_compared }"
            >
              <td style="text-align: center;">
                <button
                  type="button"
                  class="btn-compare-pill"
                  :class="{ 'is-active': st.is_compared }"
                  :title="st.is_compared ? 'Hapus dari grafik perbandingan' : 'Tambahkan ke grafik perbandingan'"
                  @click="toggleCompareStation(st.stationKey)"
                >
                  {{ st.is_compared ? '✓' : '+' }}
                </button>
              </td>
              <td>
                <div class="station-name-cell">
                  <strong>{{ st.displayName }}</strong>
                  <span v-if="st.isCore" class="badge-core-station">9 Spasial Utama</span>
                  <span v-else class="badge-sub-station">Pos Pantau</span>
                  <span
                    v-if="st.has_partial_records"
                    class="badge-sub-station"
                    style="background: rgba(245, 158, 11, 0.14); color: #B45309; border-color: rgba(245, 158, 11, 0.35);"
                    title="Record dari tahun yang belum lengkap ikut terhitung pada baris ini"
                  >
                    Parsial: {{ st.partial_years.join(', ') }}
                  </span>
                </div>
              </td>
              <td style="text-align: right; font-variant-numeric: tabular-nums;">
                {{ st.obs_count }} / {{ st.expected_count }}
              </td>
              <td style="text-align: center;">
                <div class="completeness-cell">
                  <div class="mini-progress-bar">
                    <div class="mini-progress-fill" :style="{ width: st.completeness_pct + '%' }"></div>
                  </div>
                  <span class="completeness-pct-text">{{ st.completeness_pct }}%</span>
                </div>
              </td>
              <td style="text-align: right; font-weight: 700; color: var(--blue-600); font-variant-numeric: tabular-nums;">
                <span v-if="st.mean_mm === null" style="color: var(--text-muted); font-weight: 400; font-size: 12px;">Tidak tersedia</span>
                <template v-else>{{ formatNumber(st.mean_mm, 2) }}</template>
              </td>
              <td style="text-align: right; font-variant-numeric: tabular-nums;">
                <span v-if="st.median_mm === null" style="color: var(--text-muted); font-size: 12px;">Tidak tersedia</span>
                <template v-else>{{ formatNumber(st.median_mm, 2) }}</template>
              </td>
              <td style="text-align: right; color: var(--text-muted); font-variant-numeric: tabular-nums;">
                <span v-if="st.min_mm === null" style="font-size: 12px;">Tidak tersedia</span>
                <template v-else>{{ formatNumber(st.min_mm, 2) }}</template>
              </td>
              <td style="text-align: right; font-weight: 600; color: var(--risk-high); font-variant-numeric: tabular-nums;">
                <span v-if="st.max_mm === null" style="color: var(--text-muted); font-weight: 400; font-size: 12px;">Tidak tersedia</span>
                <template v-else>{{ formatNumber(st.max_mm, 2) }}</template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Peringatan Metodologi & Tanpa Prediksi -->
    <article class="methodology-notice-card">
      <Info :size="18" class="methodology-icon" />
      <div class="methodology-body">
        <span class="methodology-title">Catatan Metodologi & Karakteristik Data (Rainfall Intelligence)</span>
        <p class="methodology-text">
          Modul ini menyajikan <strong>Rainfall Intelligence</strong> berbasis data observasi historis stasiun hidrometeorologi resmi BMKG dan DPUPKP Kabupaten Bantul (arsip periode {{ rainfallPeriodRange }}).
          <strong>Sistem ini bersifat deskriptif dan diagnostik, serta TIDAK membuat prediksi curah hujan atau peramalan di masa depan</strong> karena belum tersedianya model peramalan hidrologis/machine learning yang tervalidasi dan terkalibrasi secara operasional di lapangan.
          Jaringan observasi mencakup {{ indicatorCount }} indikator pemantau pada periode {{ rainfallPeriodRange }}; {{ spatialStationCount }} di antaranya memiliki titik spasial WFS resmi dan sisanya disajikan tabular tanpa koordinat perkiraan.
        </p>
      </div>
    </article>
  </template>
</template>

<style scoped>
/* 4 kartu KPI mengisi lebar penuh setelah kartu kelengkapan dihapus. */
.rainfall-kpi-summary-grid {
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}
</style>
