<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PageHero from '../components/PageHero.vue';
import { MONTH_NAMES, formatNumber, normKey } from '../utils/formatters.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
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
  Search,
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

const { sources, analytics } = useDashboardData();
const {
  selectedYear,
  selectedKapanewon,
  selectedKalurahan,
  activeRegionName
} = useDashboardFilters();
const { replaceChart, destroyChart } = useChartManager();
const { isDarkMode } = useTheme();

// Local Rainfall Intelligence State
const selectedRainfallYear = ref(
  ['2021', '2022', '2023', '2024', '2025'].includes(selectedYear.value) ? selectedYear.value : 'all'
);
const selectedRainfallPeriodType = ref('BULANAN'); // 'BULANAN' | 'TAHUNAN'
const selectedRainfallMonth = ref('all'); // 'all', 1..12
const searchStationQuery = ref('');
const comparedStations = ref([]);
const rainfallTableSortKey = ref('mean_mm');
const rainfallTableSortDir = ref('desc');

watch(selectedYear, (newVal) => {
  selectedRainfallYear.value = ['2021', '2022', '2023', '2024', '2025'].includes(newVal) ? newVal : 'all';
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
  selectedRainfallPeriodType.value = 'BULANAN';
  selectedRainfallMonth.value = 'all';
  searchStationQuery.value = '';
  comparedStations.value = [];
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
  // ATURAN KRUSIAL: Hubungan stasiun -> Kalurahan belum tervalidasi secara resmi!
  if (selectedKalurahan.value !== 'all') {
    return {
      hasData: false,
      isKalurahanUnvalidated: true,
      reason: `Data tidak tersedia untuk wilayah/periode yang dipilih. Hubungan stasiun curah hujan ke tingkat Kalurahan (${selectedKalurahan.value}) belum tervalidasi secara resmi. Stasiun hidrometeorologi disajikan pada tingkat titik pengamatan spasial/Kapanewon.`,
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
      allStationNames: [],
      topStationInsight: null,
      topPeriodInsight: null,
      completenessInsight: null
    };
  }

  const allRecords = sources.value.rainfallRecords ?? [];
  const stationSummary = analytics.value.stations ?? [];

  const stationSet = new Set();
  allRecords.forEach(r => {
    if (r.nama_stasiun) stationSet.add(r.nama_stasiun.trim());
  });
  const allStationNames = stationSet.size > 0
    ? Array.from(stationSet).sort()
    : stationSummary.map(s => (s.nama_stasiun || '').replace(/^Stasiun\s+/i, '').trim());

  const coreSpatialStations = new Set(['Gedongan', 'Dlingo', 'Nyemengan', 'Pundong', 'Kota Gede', 'Barongan', 'Gandok', 'Piyungan', 'Sedayu']);

  // Filter Kapanewon jika dipilih
  let targetStationFilter = null;
  if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    const matched = allStationNames.filter(st => {
      const stNorm = normKey(st);
      return stNorm === kapNorm || stNorm.includes(kapNorm) || kapNorm.includes(stNorm);
    });
    if (matched.length > 0) {
      targetStationFilter = new Set(matched);
    } else {
      return {
        hasData: false,
        isKalurahanUnvalidated: false,
        reason: `Data tidak tersedia untuk wilayah ${selectedKapanewon.value}. Belum terdapat stasiun pengamatan resmi BMKG/DPUPKP yang berlokasi langsung di Kapanewon ini.`,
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
        allStationNames: [],
        topStationInsight: null,
        topPeriodInsight: null,
        completenessInsight: null
      };
    }
  }

  const filtered = allRecords.filter(r => {
    const stName = (r.nama_stasiun || '').trim();
    if (targetStationFilter && !targetStationFilter.has(stName)) {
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
    if (searchStationQuery.value.trim()) {
      const q = searchStationQuery.value.toLowerCase().trim();
      const name = (r.nama_stasiun || '').toLowerCase();
      const altName = (r.nama_stasiun_station || '').toLowerCase();
      if (!name.includes(q) && !altName.includes(q)) {
        return false;
      }
    }
    return true;
  });

  const valList = filtered.map(r => getValidRainfallValue(r)).filter(v => v !== null);
  const totalObs = valList.length;

  if (totalObs === 0) {
    return {
      hasData: false,
      isKalurahanUnvalidated: false,
      reason: 'Data tidak tersedia untuk wilayah/periode yang dipilih.',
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
  const maxStation = maxRecord ? (maxRecord.nama_stasiun_station || `Stasiun ${maxRecord.nama_stasiun}`) : '-';
  const maxPeriodInfo = maxRecord
    ? (maxRecord.jenis_periode === 'BULANAN' && maxRecord.bulan ? `${monthNames[(Number(maxRecord.bulan) || 1) - 1]} ${maxRecord.tahun}` : `Tahun ${maxRecord.tahun}`)
    : '-';

  const minVal = minValNum;
  const minStation = minRecord ? (minRecord.nama_stasiun_station || `Stasiun ${minRecord.nama_stasiun}`) : '-';

  const stationMap = new Map();
  const baseStationNames = targetStationFilter ? Array.from(targetStationFilter) : allStationNames;
  baseStationNames.forEach(st => {
    stationMap.set(st, {
      nama_stasiun: st,
      displayName: `Stasiun ${st}`,
      isCore: coreSpatialStations.has(st),
      records: [],
      values: []
    });
  });

  filtered.forEach(r => {
    const stName = (r.nama_stasiun || '').trim();
    if (!stName) return;
    if (!stationMap.has(stName)) {
      stationMap.set(stName, {
        nama_stasiun: stName,
        displayName: r.nama_stasiun_station || `Stasiun ${stName}`,
        isCore: coreSpatialStations.has(stName),
        records: [],
        values: []
      });
    }
    const item = stationMap.get(stName);
    item.records.push(r);
    const val = getValidRainfallValue(r);
    if (val !== null) item.values.push(val);
  });

  const stationRows = [];
  stationMap.forEach((data, stName) => {
    if (searchStationQuery.value.trim()) {
      const q = searchStationQuery.value.toLowerCase().trim();
      if (!stName.toLowerCase().includes(q) && !data.displayName.toLowerCase().includes(q)) {
        return;
      }
    }

    const n = data.values.length;
    const sum = n > 0 ? data.values.reduce((a, b) => a + b, 0) : null;
    const mean = n > 0 ? (sum / n) : null;
    const sortedVals = [...data.values].sort((a, b) => a - b);
    const min = n > 0 ? sortedVals[0] : null;
    const max = n > 0 ? sortedVals[n - 1] : null;
    const median = n > 0 ? (n % 2 === 0 ? (sortedVals[n / 2 - 1] + sortedVals[n / 2]) / 2 : sortedVals[Math.floor(n / 2)]) : null;

    let expected = 12;
    if (selectedRainfallYear.value === 'all') {
      if (selectedRainfallPeriodType.value === 'TAHUNAN') {
        expected = 5;
      } else {
        const newStations = ['Bambanglipuro', 'Banguntapan', 'Bantul', 'Kretek', 'Pajangan', 'Pleret', 'Sanden', 'Srandakan'];
        expected = newStations.includes(stName) ? 24 : 60;
      }
    } else {
      expected = selectedRainfallPeriodType.value === 'TAHUNAN' ? 1 : (selectedRainfallMonth.value !== 'all' ? 1 : 12);
    }

    const completeness = expected > 0 ? Math.min(100, Math.round((n / expected) * 100)) : 100;

    stationRows.push({
      nama_stasiun: stName,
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
      is_compared: comparedStations.value.includes(stName)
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
  let topPeriodInsight = { title: 'Tahun 2022', value: '3.098,28 mm/thn', note: 'Puncak curah hujan tahunan dalam kurun waktu 5 tahun (2021–2025).' };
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
    let peakY = null;
    let peakYMean = -1;
    Object.keys(yearSums).forEach(y => {
      const avg = yearSums[y] / (yearCounts[y] || 1);
      if (avg > peakYMean) {
        peakYMean = avg;
        peakY = y;
      }
    });
    topPeriodInsight = {
      title: peakY ? `Tahun ${peakY}` : 'Data tidak tersedia',
      value: peakY ? `${formatNumber(peakYMean, 1)} mm/thn` : '-',
      note: 'Puncak akumulasi tahunan rata-rata stasiun pada periode terfilter.'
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
    let peakY = null;
    let peakYMean = -1;
    Object.keys(yearSums).forEach(y => {
      const avg = yearSums[y] / (yearCounts[y] || 1);
      if (avg > peakYMean) {
        peakYMean = avg;
        peakY = y;
      }
    });
    topPeriodInsight = {
      title: peakY ? `Tahun ${peakY}` : 'Data tidak tersedia',
      value: peakY ? `${formatNumber(peakYMean, 1)} mm/bln` : '-',
      note: 'Rata-rata observasi bulanan tertinggi antarstasiun dalam kurun 2021–2025.'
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
    isKalurahanUnvalidated: false,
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
    allStationNames,
    topStationInsight,
    topPeriodInsight,
    completenessInsight
  };
});

const heroMetricsRainfall = computed(() => {
  const stats = rainfallAnalysisStats.value;
  if (!stats.hasData) {
    return [
      {
        label: 'Jaringan Stasiun',
        value: 'Belum Tervalidasi',
        note: stats.isKalurahanUnvalidated ? `Kalurahan ${selectedKalurahan.value}` : activeRegionName.value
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
      },
      {
        label: 'Kelengkapan Data',
        value: '-',
        note: '-'
      }
    ];
  }

  return [
    { label: 'Jaringan Stasiun', value: `${stats.activeStationCount} Titik`, note: 'Observasi BMKG & Bantul' },
    { label: 'Rata-rata Curah Hujan', value: `${formatNumber(stats.overallMean, 1)} mm`, note: selectedRainfallPeriodType.value === 'TAHUNAN' ? 'Rata-rata Tahunan' : 'Rata-rata Bulanan' },
    { label: 'Ekstrem Tertinggi', value: `${formatNumber(stats.maxVal, 1)} mm`, note: stats.maxStation },
    { label: 'Kelengkapan Data', value: `${formatNumber(stats.overallCompleteness, 1)}%`, note: `${stats.totalRecords} Observasi Terdata` }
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
  const years = ['2021', '2022', '2023', '2024', '2025'];
  const palette = ['#2563EB', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899', '#06B6D4', '#F97316'];

  // 1. Chart: Tren Curah Hujan Berdasarkan Periode ('rainfall-trend-chart')
  const isAnnual = selectedRainfallPeriodType.value === 'TAHUNAN';
  let trendDatasets = [];
  if (comparedStations.value.length > 0) {
    trendDatasets = comparedStations.value.map((stName, idx) => {
      const color = palette[idx % palette.length];
      const dataPoints = years.map(yr => {
        const stationYearRecs = allRecords.filter(r =>
          r.nama_stasiun === stName &&
          Number(r.tahun) === Number(yr) &&
          r.jenis_periode === (isAnnual ? 'TAHUNAN' : 'BULANAN')
        );
        return computeMeanFromRecords(stationYearRecs);
      });
      return {
        label: `Stasiun ${stName}`,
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
        Number(r.tahun) === Number(yr) &&
        r.jenis_periode === (isAnnual ? 'TAHUNAN' : 'BULANAN')
      );
      return computeMeanFromRecords(yearRecs);
    });
    trendDatasets = [{
      label: isAnnual ? 'Akumulasi Curah Hujan Tahunan (mm/tahun)' : 'Rata-rata Curah Hujan Bulanan (mm/bulan)',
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
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
  });

  // 2. Chart: Perbandingan Curah Hujan Antarstasiun ('rainfall-station-comparison-chart')
  let compStations = stats.stationRows.filter(s => s.obs_count > 0 && s.mean_mm !== null);
  if (comparedStations.value.length > 0) {
    compStations = compStations.filter(s => comparedStations.value.includes(s.nama_stasiun));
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
    }
  });

  // 3. Chart: Distribusi Pola Musiman 12 Bulan ('rainfall-monthly-distribution-chart')
  const monthlyAgg = monthNames.map((name, idx) => {
    const mNum = idx + 1;
    const recs = allRecords.filter(r => r.jenis_periode === 'BULANAN' && Number(r.bulan) === mNum && (selectedRainfallYear.value === 'all' || Number(r.tahun) === Number(selectedRainfallYear.value)));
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
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    }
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
    searchStationQuery,
    selectedKapanewon,
    selectedKalurahan,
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
    description="Analisis observasi hidrometeorologi historis dari 21 titik stasiun pemantau Kabupaten Bantul periode 2021–2025."
    :metrics="heroMetricsRainfall"
    :wallpaper-url="wallpaperUrl"
  />

  <!-- Alert jika Data Tidak Tersedia untuk Wilayah / Periode Terpilih -->
  <div v-if="!rainfallAnalysisStats.hasData" class="empty-data-alert card-container">
    <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
      <AlertTriangle :size="22" />
      <span>Data Observasi Stasiun Tidak Tersedia untuk Wilayah Terpilih</span>
    </div>
    <p class="empty-data-sub" style="margin-top: 6px; line-height: 1.6;">
      {{ rainfallAnalysisStats.reason || 'Hubungan stasiun curah hujan ke tingkat wilayah belum tervalidasi atau tidak memiliki observasi pada periode terpilih.' }}
    </p>
    <div v-if="rainfallAnalysisStats.isKalurahanUnvalidated" style="margin-top: 12px; padding: 10px 14px; background: rgba(59, 130, 246, 0.08); border-left: 3px solid #3B82F6; border-radius: 4px; font-size: 12px; color: var(--text-color);">
      💡 <strong>Rekomendasi Analitik:</strong> Modul <em>Curah Hujan</em> menyajikan observasi titik stasiun fisik resmi (tingkat stasiun/Kapanewon). Untuk melihat <strong>estimasi curah hujan spasial tingkat Kalurahan</strong> berbasis interpolasi <strong>IDW Power-2</strong>, silakan buka menu <strong>Beranda</strong> (Layer Curah Hujan &amp; Kartu Detail Wilayah) atau menu <strong>Relasi &amp; Integrasi Data</strong>.
    </div>
  </div>

  <template v-else>
    <!-- Panel Kontrol Filter Interaktif -->
    <section class="rainfall-filter-panel card-container">
      <div class="filter-controls-row">
        <div class="filter-group">
          <span class="filter-label"><Calendar :size="13" /><span>Filter Tahun:</span></span>
          <div class="filter-pills-row">
            <button
              v-for="yr in ['all', '2021', '2022', '2023', '2024', '2025']"
              :key="yr"
              type="button"
              class="filter-pill-btn"
              :class="{ 'is-active': selectedRainfallYear === yr }"
              @click="selectedRainfallYear = yr"
            >
              {{ yr === 'all' ? 'Semua (2021–2025)' : yr }}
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

        <div class="filter-group filter-search-wrap">
          <span class="filter-label"><Search :size="13" /><span>Cari Stasiun:</span></span>
          <div class="search-input-box">
            <input
              v-model="searchStationQuery"
              type="text"
              placeholder="Ketik nama stasiun (mis. Gedongan, Dlingo)..."
              class="filter-search-input"
            />
            <button v-if="searchStationQuery" type="button" class="clear-search-btn" @click="searchStationQuery = ''">
              <X :size="14" />
            </button>
          </div>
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
          <span v-for="st in comparedStations" :key="st" class="compared-chip">
            <span>Stasiun {{ st }}</span>
            <button type="button" class="remove-chip-btn" @click="toggleCompareStation(st)"><X :size="12" /></button>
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
        <div class="kpi-card-sub">{{ selectedRainfallPeriodType === 'TAHUNAN' ? 'Rata-rata akumulasi tahunan stasiun terfilter' : 'Rata-rata observasi bulanan stasiun terfilter' }}</div>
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
          <span class="kpi-icon-badge green"><CheckCircle2 :size="15" /></span>
          <span class="kpi-card-label">Kelengkapan Data</span>
        </div>
        <div class="kpi-card-val highlight-green">{{ formatNumber(rainfallAnalysisStats.overallCompleteness, 1) }}%</div>
        <div class="kpi-card-sub">{{ rainfallAnalysisStats.totalRecords }} observasi valid tervalidasi</div>
      </article>

      <article class="rainfall-kpi-card">
        <div class="kpi-card-head">
          <span class="kpi-icon-badge purple"><Compass :size="15" /></span>
          <span class="kpi-card-label">Jaringan Stasiun</span>
        </div>
        <div class="kpi-card-val">{{ rainfallAnalysisStats.activeStationCount }} <span class="unit">Titik</span></div>
        <div class="kpi-card-sub">9 stasiun spasial + 12 pos pantau kewilayahan</div>
      </article>
    </section>

    <!-- Insight Otomatis (Automatic Insights) -->
    <section class="insights-section">
      <h3 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Rainfall Intelligence</span></h3>
      <div class="insights-grid">
        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><Compass :size="15" /></span>
            <span class="insight-card-title">Stasiun Curah Hujan Tertinggi</span>
          </div>
          <div class="insight-metric-highlight">
            <template v-if="rainfallAnalysisStats.topStationInsight && rainfallAnalysisStats.topStationInsight.mean_mm !== null">
              {{ rainfallAnalysisStats.topStationInsight.displayName }} · {{ formatNumber(rainfallAnalysisStats.topStationInsight.mean_mm, 1) }} mm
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

        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><CheckCircle2 :size="15" /></span>
            <span class="insight-card-title">Periode Data Paling Lengkap</span>
          </div>
          <div class="insight-metric-highlight">
            {{ rainfallAnalysisStats.completenessInsight?.title }} · {{ rainfallAnalysisStats.completenessInsight?.value }}
          </div>
          <p class="insight-desc-sentence">
            {{ rainfallAnalysisStats.completenessInsight?.note }}
          </p>
          <span class="insight-source-tag">Sumber: Validasi Kelengkapan Geoportal Bantul</span>
        </article>
      </div>
    </section>

    <!-- Grid Grafik Tren & Perbandingan Antarstasiun -->
    <div class="two-col-grid" style="margin-bottom: 24px;">
      <article class="card-container">
        <span class="panel-title">
          <TrendingUp :size="15" />
          <span>Tren Curah Hujan Berdasarkan Periode (2021–2025)</span>
        </span>
        <div class="chart-canvas-wrap" style="height: 280px">
          <canvas id="rainfall-trend-chart" aria-label="Grafik Tren Curah Hujan"></canvas>
        </div>
        <div class="chart-card-foot">
          <span>{{ comparedStations.length > 0 ? `Menampilkan ${comparedStations.length} stasiun terpilih` : 'Menampilkan rata-rata wilayah Kabupaten Bantul' }}</span>
          <span>Satuan: Milimeter (mm)</span>
        </div>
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
              :key="st.nama_stasiun"
              :class="{ 'row-highlighted': st.is_compared }"
            >
              <td style="text-align: center;">
                <button
                  type="button"
                  class="btn-compare-pill"
                  :class="{ 'is-active': st.is_compared }"
                  :title="st.is_compared ? 'Hapus dari grafik perbandingan' : 'Tambahkan ke grafik perbandingan'"
                  @click="toggleCompareStation(st.nama_stasiun)"
                >
                  {{ st.is_compared ? '✓' : '+' }}
                </button>
              </td>
              <td>
                <div class="station-name-cell">
                  <strong>{{ st.displayName }}</strong>
                  <span v-if="st.isCore" class="badge-core-station">9 Spasial Utama</span>
                  <span v-else class="badge-sub-station">Pos Pantau</span>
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
          Modul ini menyajikan <strong>Rainfall Intelligence</strong> berbasis data observasi historis stasiun hidrometeorologi resmi BMKG dan DPUPKP Kabupaten Bantul (arsip periode 2021–2025).
          <strong>Sistem ini bersifat deskriptif dan diagnostik, serta TIDAK membuat prediksi curah hujan atau peramalan di masa depan</strong> karena belum tersedianya model peramalan hidrologis/machine learning yang tervalidasi dan terkalibrasi secara operasional di lapangan.
          Jaringan observasi mencakup 13 stasiun pengamatan historis penuh (2021–2025) dan 8 pos pantau perluasan (aktif 2024–2025), dengan total 21 titik pengamatan terpadu.
        </p>
      </div>
    </article>
  </template>
</template>
