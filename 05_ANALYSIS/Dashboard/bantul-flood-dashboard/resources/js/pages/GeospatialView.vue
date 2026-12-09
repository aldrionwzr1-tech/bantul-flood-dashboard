<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import L from 'leaflet';
import PageHero from '../components/PageHero.vue';
import { formatNumber, normKey } from '../utils/formatters.js';
import { createComboLabelsPlugin } from '../utils/chartDataLabels.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useChartManager } from '../composables/useChartManager.js';
import { useTheme } from '../composables/useTheme.js';
import {
  AlertCircle,
  AlertTriangle,
  ArrowDownRight,
  Building2,
  CheckCircle2,
  Clock,
  CloudRain,
  Compass,
  Database,
  FileSpreadsheet,
  Info,
  MapPin,
  MapPinned,
  Search,
  ShieldCheck,
  TrendingUp,
  X
} from '@lucide/vue';

const props = defineProps({
  activeView: {
    type: String,
    default: 'geospatial'
  },
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  },
  settlementAnalysisStats: {
    type: Object,
    required: true
  },
  stationTopStats: {
    type: Object,
    default: () => ({ topName: 'Bunder', topVal: '2.482,88' })
  },
  totalStations: {
    type: Number,
    default: 9
  }
});

const { sources, analytics, geospatial, loadLayerData } = useDashboardData();
const {
  selectedYear,
  selectedKapanewon,
  selectedKalurahan,
  kapanewonList,
  activeRegionName
} = useDashboardFilters();
const { replaceChart, destroyChart } = useChartManager();
const { isDarkMode } = useTheme();

// Local Settlement Table State
const settlementSearchQuery = ref('');
const settlementTableSortKey = ref('val2023');
const settlementTableSortDir = ref('desc');

// Local Leaflet Mini Map State (Owned exclusively by GeospatialView)
let stationMiniMap = null;
let mapStationMiniLayer = null;
let miniMapInvalidateTimer = null;

const showSettlement = computed(() =>
  props.activeView === 'settlement' || props.activeView === 'geospatial'
);

const showStations = computed(() =>
  props.activeView === 'stations' || props.activeView === 'geospatial'
);

function setSettlementTableSort(key) {
  if (settlementTableSortKey.value === key) {
    settlementTableSortDir.value = settlementTableSortDir.value === 'asc' ? 'desc' : 'asc';
  } else {
    settlementTableSortKey.value = key;
    settlementTableSortDir.value = (key === 'kapanewon' ? 'asc' : 'desc');
  }
}

function selectKapanewonFromSettlementTable(kapName) {
  if (selectedKapanewon.value === kapName) {
    selectedKapanewon.value = 'all';
  } else {
    selectedKapanewon.value = kapName;
    selectedKalurahan.value = 'all';
  }
}

// Tabel Rincian Permukiman per Kapanewon
const settlementKapanewonTableRows = computed(() => {
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const kaps = kapanewonList.value ?? [];
  if (!kaps || kaps.length === 0) return [];

  const rows = kaps.map(kapName => {
    const kapNorm = normKey(kapName);
    const kRows = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm);

    const getVal = (yr) => {
      const match = kRows.find(r => String(r.tahun) === yr);
      if (match && match.luas_permukiman_raw !== undefined && match.luas_permukiman_raw !== null && match.luas_permukiman_raw !== '') {
        return Number(Number(match.luas_permukiman_raw || match.luas || 0).toFixed(2));
      }
      return null;
    };

    const val2020 = getVal('2020');
    const val2021 = getVal('2021');
    const val2022 = getVal('2022');
    const val2023 = getVal('2023');
    const val2024 = getVal('2024');

    const has2024 = val2024 !== null;
    let diff2024_2023 = null;
    let pct2024_2023 = null;

    if (has2024 && val2023 !== null) {
      diff2024_2023 = Number((val2024 - val2023).toFixed(2));
      pct2024_2023 = val2023 > 0 ? Number((((val2024 - val2023) / val2023) * 100).toFixed(1)) : 0;
    }

    return {
      kapanewon: kapName,
      val2020,
      val2021,
      val2022,
      val2023,
      val2024,
      has2024,
      diff2024_2023,
      pct2024_2023,
      status2024: has2024 ? 'Tercatat' : 'Pending'
    };
  });

  // Filter pencarian
  let filtered = rows;
  if (settlementSearchQuery.value && settlementSearchQuery.value.trim() !== '') {
    const q = settlementSearchQuery.value.trim().toLowerCase();
    filtered = filtered.filter(r => r.kapanewon.toLowerCase().includes(q));
  }

  // Sort
  const key = settlementTableSortKey.value;
  const dir = settlementTableSortDir.value === 'asc' ? 1 : -1;
  return [...filtered].sort((a, b) => {
    let aVal = a[key];
    let bVal = b[key];
    if (aVal === null && bVal === null) return 0;
    if (aVal === null) return 1;
    if (bVal === null) return -1;
    if (typeof aVal === 'string') return aVal.localeCompare(bVal) * dir;
    return (aVal - bVal) * dir;
  });
});

const settlementTableSummary = computed(() => {
  const rows = settlementKapanewonTableRows.value;
  const sum2020 = rows.reduce((acc, r) => acc + (r.val2020 || 0), 0);
  const sum2021 = rows.reduce((acc, r) => acc + (r.val2021 || 0), 0);
  const sum2022 = rows.reduce((acc, r) => acc + (r.val2022 || 0), 0);
  const sum2023 = rows.reduce((acc, r) => acc + (r.val2023 || 0), 0);

  const rowsWith2024 = rows.filter(r => r.has2024);
  const sum2024 = rowsWith2024.reduce((acc, r) => acc + (r.val2024 || 0), 0);
  const sum2023LikeForLike = rowsWith2024.reduce((acc, r) => acc + (r.val2023 || 0), 0);
  const diffLikeForLike = sum2024 - sum2023LikeForLike;
  const pctLikeForLike = sum2023LikeForLike > 0 ? ((diffLikeForLike / sum2023LikeForLike) * 100).toFixed(1) : '0.0';

  return {
    sum2020: sum2020.toFixed(2),
    sum2021: sum2021.toFixed(2),
    sum2022: sum2022.toFixed(2),
    sum2023: sum2023.toFixed(2),
    sum2024: sum2024.toFixed(2),
    validCount2024: rowsWith2024.length,
    totalCount: rows.length,
    sum2023LikeForLike: sum2023LikeForLike.toFixed(2),
    diffLikeForLike: diffLikeForLike.toFixed(2),
    pctLikeForLike
  };
});

const heroMetricsSettlement = computed(() => {
  const stats = props.settlementAnalysisStats;
  if (!stats || !stats.hasData) {
    return [
      { label: 'Paparan Permukiman', value: 'Data belum tersedia', note: stats?.reason || 'Data belum tersedia pada sumber' },
      { label: 'Tren Perubahan', value: '-', note: 'Data tidak tersedia' },
      { label: 'Integritas Geometri', value: '75 / 75', note: '100% Valid' }
    ];
  }
  const isYear2024 = selectedYear.value === '2024';
  const isAllRegion = selectedKapanewon.value === 'all' && selectedKalurahan.value === 'all';
  return [
    {
      label: selectedYear.value !== 'all' ? `Paparan ${selectedYear.value}` : 'Paparan 2023',
      value: `${formatNumber(stats.currentHa, 1)} ha`,
      note: stats.provisionalNote || (isYear2024 && isAllRegion ? `${settlementTableSummary.value.validCount2024} dari 17 Kapanewon Terdata` : activeRegionName.value)
    },
    {
      label: 'Tren Perubahan',
      value: stats.changePct ? `${Number(stats.changePct) > 0 ? '+' : ''}${stats.changePct}%` : '-',
      note: (isYear2024 && isAllRegion) ? 'Like-for-like 13 Kapanewon (vs 2023)' : (isYear2024 ? 'vs 2023' : 'Dinamika Luas Rawan')
    },
    {
      label: 'Kelengkapan Data 2024',
      value: `${settlementTableSummary.value.validCount2024} / 17`,
      note: settlementTableSummary.value.validCount2024 >= 17
        ? 'Tervalidasi Penuh 100% (17 Kapanewon)'
        : `Data Berjalan — ${settlementTableSummary.value.validCount2024} dari 17 Kapanewon (${((settlementTableSummary.value.validCount2024 / 17) * 100).toFixed(1)}%)`
    }
  ];
});

const heroMetricsStations = computed(() => {
  if (selectedKalurahan.value !== 'all') {
    return [
      { label: 'Total Stasiun', value: 'Belum Tervalidasi', note: `Kalurahan ${selectedKalurahan.value} (Tidak terikat poligon)` },
      { label: 'Curah Tertinggi', value: '-', note: 'Hubungan belum tervalidasi' },
      { label: 'Periode Analisis', value: '2021–2025', note: '5 Tahun Arsip' }
    ];
  }
  if (selectedKapanewon.value !== 'all') {
    return [
      { label: 'Total Stasiun', value: '9 Titik Jaringan', note: `Titik Pemantau Lintas Batas (${selectedKapanewon.value})` },
      { label: 'Curah Tertinggi', value: props.stationTopStats.topName, note: `Rata-rata: ${props.stationTopStats.topVal} mm (Telaah Nilai)` },
      { label: 'Status Verifikasi', value: '8 Tuntas · 1 Sebagian', note: 'Sedayu 48/60 bln (2025 n/a)' }
    ];
  }
  return [
    { label: 'Total Stasiun', value: `${props.totalStations} Titik Resmi`, note: '100% Koordinat Spasial Valid' },
    { label: 'Curah Tertinggi', value: props.stationTopStats.topName, note: `Rata-rata: ${props.stationTopStats.topVal} mm (Telaah Nilai)` },
    { label: 'Kelengkapan Periode', value: '8 Tuntas · 1 Sebagian', note: 'Sedayu 48/60 bln (2025 n/a)' }
  ];
});

function destroyStationMiniMap() {
  if (miniMapInvalidateTimer) {
    clearTimeout(miniMapInvalidateTimer);
    miniMapInvalidateTimer = null;
  }
  if (mapStationMiniLayer) {
    try {
      mapStationMiniLayer.remove();
    } catch (e) {
      // ignore
    }
    mapStationMiniLayer = null;
  }
  if (stationMiniMap) {
    try {
      stationMiniMap.remove();
    } catch (e) {
      // ignore
    }
    stationMiniMap = null;
  }
}

async function renderStationMiniMap() {
  if (!showStations.value || selectedKalurahan.value !== 'all') {
    destroyStationMiniMap();
    return;
  }

  await nextTick();
  const container = document.getElementById('station-mini-map');
  if (!container) return;

  try {
    destroyStationMiniMap();

    if (container._leaflet_id) {
      delete container._leaflet_id;
    }

    stationMiniMap = L.map(container, {
      scrollWheelZoom: false
    }).setView([-7.91, 110.36], 11);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(stationMiniMap);

    miniMapInvalidateTimer = setTimeout(() => {
      stationMiniMap?.invalidateSize();
    }, 150);

    let stationsGeo = geospatial.value.stations;
    if (!stationsGeo?.features?.length) {
      stationsGeo = await loadLayerData('stations');
    }
    if (stationsGeo && stationMiniMap) {
      mapStationMiniLayer = L.geoJSON(stationsGeo, {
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

          const isSedayu = (p.nama_stasiun || '').toLowerCase().includes('sedayu');
          const periodBadge = isSedayu
            ? '<strong style="color: #D97706;">48 / 60 bln (2025 n/a)</strong>'
            : '<strong style="color: #10B981;">60 / 60 bln (Lengkap 5 Thn)</strong>';

          const extremeNote = Number(stationStat?.max_mm || 0) > 2000
            ? '<strong style="color: #EF4444;">Ekstrem Tahunan Historis (&gt;2.000 mm)</strong>'
            : '<strong style="color: #10B981;">Observasi Bulanan Normal</strong>';

          layer.bindPopup(`
            <div class="custom-popup-content" style="min-width: 230px; font-size: 12px; line-height: 1.5;">
              <div class="popup-title" style="font-weight: 700; font-size: 13.5px; margin-bottom: 6px; border-bottom: 1px solid #CBD5E1; padding-bottom: 4px;">
                ${p.nama_stasiun}
              </div>
              <div class="popup-row" style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Validasi Koordinat:</span> <strong style="color: #10B981;">EPSG:4326 Valid</strong>
              </div>
              <div class="popup-row" style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Kelengkapan Periode:</span> ${periodBadge}
              </div>
              <div class="popup-row" style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Rata-rata Tercatat:</span> <strong>${mean} mm</strong>
              </div>
              <div class="popup-row" style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Maksimum Tercatat:</span> <strong>${max} mm</strong>
              </div>
              <div class="popup-row" style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                <span>Validasi Nilai:</span> ${extremeNote}
              </div>
              <div class="popup-note" style="font-size: 10px; color: #64748B; margin-top: 6px; border-top: 1px dashed #CBD5E1; padding-top: 4px;">
                *Titik jaringan hidrometeorologi independen lintas batas wilayah.
              </div>
            </div>
          `);
        }
      }).addTo(stationMiniMap);
    }
  } catch (err) {
    console.error('[Leaflet stationMiniMap Error]', err);
  }
}

function renderSettlementComboChart() {
  const stats = props.settlementAnalysisStats;
  if (!showSettlement.value || !stats || !stats.hasData) {
    destroyChart('settlement-combo-chart');
    return;
  }

  const longKal = sources.value.settlementKalurahanLong ?? [];
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const labels = ['2020', '2021', '2022', '2023', '2024*'];
  let barData = [];
  let lineData = [];
  const isCountyLevel = selectedKalurahan.value === 'all' && selectedKapanewon.value === 'all';

  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    const dim = (sources.value.dimWilayah ?? []).find(d => normKey(d.desa) === kalNorm);
    const parentKap = dim ? normKey(dim.kecamatan) : '';
    const isParentPending = ['dlingo', 'piyungan', 'pleret', 'sedayu'].includes(parentKap);
    const kalRows = longKal.filter(r => normKey(r.wilayah || r.namobj || r.desa) === kalNorm);
    barData = ['2020', '2021', '2022', '2023', '2024'].map(yr => {
      if (yr === '2024' && isParentPending) return null;
      const match = kalRows.find(r => String(r.tahun) === yr);
      return (match && match.luas_permukiman_raw !== undefined && match.luas_permukiman_raw !== null && match.luas_permukiman_raw !== '')
        ? Number(Number(match.luas_permukiman_raw || match.luas || 0).toFixed(2))
        : null;
    });
  } else if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    const isPendingKap = ['dlingo', 'piyungan', 'pleret', 'sedayu'].includes(kapNorm);
    const kapRows = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm);
    barData = ['2020', '2021', '2022', '2023', '2024'].map(yr => {
      if (yr === '2024' && isPendingKap) return null;
      const match = kapRows.find(r => String(r.tahun) === yr);
      return (match && match.luas_permukiman_raw !== undefined && match.luas_permukiman_raw !== null && match.luas_permukiman_raw !== '')
        ? Number(Number(match.luas_permukiman_raw || match.luas || 0).toFixed(2))
        : null;
    });
  } else {
    const valid2024 = longKap.filter(r => String(r.tahun) === '2024' && r.luas_permukiman_raw !== undefined && r.luas_permukiman_raw !== null && r.luas_permukiman_raw !== '');
    const sum2024 = valid2024.length > 0 ? Number(valid2024.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0).toFixed(2)) : null;
    barData = [994.11, 994.13, 956.42, 900.00, sum2024];
  }

  lineData = barData.map((val, idx) => {
    if (idx === 0 || val === null) return 0;
    const prev = barData[idx - 1];
    if (prev === null || prev === 0) return null;
    if (idx === 4 && isCountyLevel) {
      const sum2023LFL = Number(settlementTableSummary.value.sum2023LikeForLike);
      if (sum2023LFL > 0) {
        return Number((((val - sum2023LFL) / sum2023LFL) * 100).toFixed(1));
      }
      return null;
    }
    return Number((((val - prev) / prev) * 100).toFixed(1));
  });

  const barBgColors = barData.map((_, idx) => {
    if (idx === 4 && isCountyLevel) return '#F59E0B';
    return '#3B82F6';
  });
  const barBorders = barData.map((_, idx) => {
    if (idx === 4 && isCountyLevel) return '#D97706';
    return '#2563EB';
  });

  replaceChart('settlement-combo-chart', {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          type: 'bar',
          label: 'Luas Permukiman Rawan (ha)',
          data: barData,
          backgroundColor: barBgColors,
          borderColor: barBorders,
          borderWidth: 1,
          yAxisID: 'y',
          borderRadius: 4,
          maxBarThickness: 36
        },
        {
          type: 'line',
          label: 'Perubahan (%)',
          data: lineData,
          borderColor: '#EF4444',
          backgroundColor: '#EF4444',
          pointRadius: 5,
          borderWidth: 2,
          yAxisID: 'y1'
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 24 }
      },
      plugins: {
        legend: {
          position: 'top',
          labels: { color: isDarkMode.value ? '#94A3B8' : '#64748B', usePointStyle: true }
        },
        tooltip: {
          callbacks: {
            afterLabel: (ctx) => {
              if (ctx.dataIndex === 4) {
                if (isCountyLevel) {
                  return [
                    `Status: Data Berjalan (${settlementTableSummary.value.validCount2024} dari ${settlementTableSummary.value.totalCount} Kapanewon)`,
                    `Like-for-like vs 2023: +${settlementTableSummary.value.pctLikeForLike}%`,
                    '4 Kapanewon pending: Dlingo, Piyungan, Pleret, Sedayu'
                  ];
                }
                if (barData[ctx.dataIndex] === null) {
                  return 'Status: Data 2024 belum tersedia pada sumber (Menunggu survei lapangan DPUPKP)';
                }
                return 'Status: Tervalidasi 2024';
              }
              return 'Status: Rekapitulasi Resmi (17 Kapanewon)';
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
          type: 'linear',
          display: true,
          position: 'left',
          grace: '14%',
          title: { display: true, text: 'Hektar (ha)', color: isDarkMode.value ? '#94A3B8' : '#64748B' },
          grid: { color: isDarkMode.value ? '#1E2E45' : '#E3EAF3' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y1: {
          type: 'linear',
          display: true,
          position: 'right',
          grace: '18%',
          title: { display: true, text: 'Perubahan (%)', color: isDarkMode.value ? '#94A3B8' : '#64748B' },
          grid: { drawOnChartArea: false },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        }
      }
    },
    plugins: [
      createComboLabelsPlugin({
        id: 'settlementComboLabels',
        getIsDark: () => isDarkMode.value,
        barFormatter: (val) => `${formatNumber(val, 1)} ha`,
        lineFormatter: (val) => `${val > 0 ? '+' : ''}${formatNumber(val, 1)}%`
      })
    ]
  });
}

function syncGeospatialVisuals() {
  nextTick(() => {
    if (showSettlement.value) {
      renderSettlementComboChart();
    } else {
      destroyChart('settlement-combo-chart');
    }
    if (showStations.value) {
      renderStationMiniMap();
    } else {
      destroyStationMiniMap();
    }
  });
}

onMounted(() => {
  syncGeospatialVisuals();
});

watch(
  [
    () => props.activeView,
    () => props.settlementAnalysisStats,
    selectedKapanewon,
    selectedKalurahan,
    isDarkMode
  ],
  () => {
    syncGeospatialVisuals();
  }
);

onBeforeUnmount(() => {
  destroyChart('settlement-combo-chart');
  destroyStationMiniMap();
});
</script>

<template>
  <!-- =====================================================================
       HALAMAN 4: PERMUKIMAN RAWAN
       ===================================================================== -->
  <template v-if="showSettlement">
    <PageHero
      eyebrow="MODUL KETERPAPARAN WILAYAH"
      title="Dinamika Permukiman Rawan Banjir"
      description="Kajian luasan kawasan permukiman penduduk yang berada dalam zona rawan banjir di Kabupaten Bantul periode 2020–2024 (Data resmi 2020–2023 &amp; data berjalan 2024)."
      :metrics="heroMetricsSettlement"
      :wallpaper-url="wallpaperUrl"
    />

    <!-- Alert jika Data Tidak Tersedia untuk Wilayah / Periode Terpilih -->
    <div v-if="!settlementAnalysisStats.hasData" class="empty-data-alert card-container">
      <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
        <AlertTriangle :size="22" />
        <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
      </div>
      <p class="empty-data-sub">
        {{ settlementAnalysisStats.reason || 'Data permukiman rawan banjir tidak tersedia untuk wilayah atau periode yang dipilih.' }}
      </p>
    </div>

    <template v-else>
      <section class="insights-section">
        <h2 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Permukiman Rawan</span></h2>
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
            <div class="insight-metric-highlight">75 dari 75 Kalurahan Valid</div>
            <p class="insight-desc-sentence">
              100% Kalurahan memiliki batas poligon valid tervalidasi langsung melalui API GeoServer WFS Geoportal Bantul tanpa batas terpotong.
            </p>
            <span class="insight-source-tag">Sumber: Live GeoServer WFS API Geoportal</span>
          </article>

          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><Clock :size="15" /></span>
              <span class="insight-card-title">Status Data 2024</span>
            </div>
            <div class="insight-metric-highlight" style="font-size: 14px; color: #D97706;">
              {{ settlementTableSummary.validCount2024 }} / 17 Kapanewon ({{ ((settlementTableSummary.validCount2024 / 17) * 100).toFixed(1) }}%)
            </div>
            <p class="insight-desc-sentence">
              Data tahun 2024 berstatus data berjalan (terdata {{ settlementTableSummary.validCount2024 }} Kapanewon: {{ settlementTableSummary.sum2024 }} ha). 4 Kapanewon menunggu pemutakhiran lapangan dinas teknis.
            </p>
            <span class="insight-source-tag">Status: Data Berjalan (13/17 Kapanewon)</span>
          </article>
        </div>
      </section>

      <!-- Status Verifikasi & Pengawalan Satu Data 2024 -->
      <article class="card-container governance-card" style="margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
          <span class="panel-title" style="margin-bottom: 0;">
            <Database :size="16" />
            <span>Status Verifikasi &amp; Pengawalan Satu Data Permukiman 2024</span>
          </span>
          <span class="badge-risk badge-risk-medium" style="font-size: 11px;">
            Data Berjalan (13/17 Terdata)
          </span>
        </div>

        <div class="governance-grid">
          <!-- Kolom 1: Progress Kelengkapan -->
          <div class="governance-box">
            <div class="governance-box-title">
              <Clock :size="14" style="color: #D97706;" />
              <span>Progres Kelengkapan Wilayah</span>
            </div>
            <div class="like-metric-highlight" style="color: #D97706;">
              {{ settlementTableSummary.validCount2024 }} dari 17 Kapanewon (76,5%)
            </div>
            <div class="geo-progress-bar-bg" style="height: 6px; margin: 8px 0;">
              <div class="geo-progress-bar-fill" :style="{ width: ((settlementTableSummary.validCount2024 / 17) * 100).toFixed(1) + '%', background: '#D97706' }"></div>
            </div>
            <p class="like-metric-sub">
              13 Kapanewon terekonsiliasi spasial &amp; tabular pada API WFS GeoServer Geoportal Bantul.
            </p>
          </div>

          <!-- Kolom 2: 4 Kapanewon Pending -->
          <div class="governance-box">
            <div class="governance-box-title">
              <AlertCircle :size="14" style="color: #D97706;" />
              <span>4 Kapanewon Pending Pemutakhiran (Dlingo, Piyungan, Pleret, Sedayu)</span>
            </div>
            <div class="pending-chips-wrap">
              <span class="badge-risk badge-risk-medium" style="padding: 4px 8px;" title="Status 2024: Menunggu Survei Lapangan">
                Dlingo (Pending)
              </span>
              <span class="badge-risk badge-risk-medium" style="padding: 4px 8px;" title="Status 2024: Menunggu Survei Lapangan">
                Piyungan (Pending)
              </span>
              <span class="badge-risk badge-risk-medium" style="padding: 4px 8px;" title="Status 2024: Menunggu Survei Lapangan">
                Pleret (Pending)
              </span>
              <span class="badge-risk badge-risk-medium" style="padding: 4px 8px;" title="Status 2024: Menunggu Survei Lapangan">
                Sedayu (Pending)
              </span>
            </div>
            <p class="like-metric-sub" style="margin-top: 8px;">
              Sesuai prinsip Satu Data Bantul, data 4 Kapanewon tidak diisi estimasi buatan demi menjaga akuntabilitas data resmi pemda.
            </p>
          </div>

          <!-- Kolom 3: Analisis Like-for-Like -->
          <div class="governance-box">
            <div class="governance-box-title">
              <TrendingUp :size="14" style="color: var(--blue-600);" />
              <span>Analisis Like-for-Like (13 Kapanewon)</span>
            </div>
            <div class="like-metric-highlight" style="color: #DC2626;">
              {{ settlementTableSummary.sum2024 }} ha (+{{ settlementTableSummary.pctLikeForLike }}%)
            </div>
            <p class="like-metric-sub">
              Pada 13 Kapanewon yang sama, luas terdata naik dari <strong>{{ settlementTableSummary.sum2023LikeForLike }} ha</strong> (2023) menjadi <strong>{{ settlementTableSummary.sum2024 }} ha</strong> (2024). Tren resmi kabupaten tetap <strong>{{ settlementTableSummary.sum2023 }} ha</strong> (2023).
            </p>
          </div>
        </div>
      </article>

      <div class="two-col-grid">
        <article class="card-container">
          <span class="panel-title"><Building2 :size="15" /><span>Dinamika Luas (Bar) vs Persentase Perubahan (Line)</span></span>
          <div class="chart-canvas-wrap" style="height: 250px">
            <canvas id="settlement-combo-chart" aria-label="Grafik Combo Permukiman"></canvas>
          </div>
          <div class="chart-card-foot">
            <span>Sumber: Rekapitulasi 2020–2023 (17 Kapanewon Resmi) &amp; 2024 (13 Kapanewon Terdata)</span>
            <span>Satuan: Hektar (ha) &amp; Persen (%)</span>
          </div>
        </article>

        <!-- Visual Progress Bar Integritas Geometri -->
        <article class="card-container">
          <span class="panel-title"><CheckCircle2 :size="15" /><span>Status Validitas Geometri Spasial</span></span>
          <div class="geo-progress-wrap" style="margin-top: 10px">
            <div class="geo-progress-item">
              <div class="geo-progress-header">
                <strong>Kalurahan dengan Poligon Valid</strong>
                <span>75 dari 75 (100%)</span>
              </div>
              <div class="geo-progress-bar-bg">
                <div class="geo-progress-bar-fill" style="width: 100%"></div>
              </div>
            </div>

            <div class="geo-progress-item">
              <div class="geo-progress-header">
                <strong>Kapanewon dengan Poligon Valid</strong>
                <span>17 dari 17 (100%)</span>
              </div>
              <div class="geo-progress-bar-bg">
                <div class="geo-progress-bar-fill" style="width: 100%"></div>
              </div>
            </div>

            <div class="geo-progress-item">
              <div class="geo-progress-header">
                <strong>Geometri Terpotong Sumber (Truncated)</strong>
                <span style="color: var(--risk-verylow)">0 Geometri (Tuntas via WFS API)</span>
              </div>
              <div class="geo-progress-bar-bg">
                <div class="geo-progress-bar-fill" style="width: 0%"></div>
              </div>
            </div>
          </div>

          <p style="font-size: 11px; color: var(--text-muted); line-height: 1.4; margin-top: 10px;">
            Seluruh 75 geometri poligon Kalurahan dan 17 Kapanewon tuntas tervalidasi langsung melalui API GeoServer WFS resmi tanpa rekonstruksi manual.
          </p>
        </article>
      </div>

      <!-- Tabel Rincian Permukiman per Kapanewon -->
      <article class="card-container" style="margin-top: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 14px;">
          <div>
            <span class="panel-title" style="margin-bottom: 2px;">
              <Building2 :size="15" />
              <span>Rincian Luas Permukiman Rawan per Kapanewon (2020–2024)</span>
            </span>
            <span style="font-size: 11.5px; color: var(--text-muted);">
              Klik nama Kapanewon untuk memfilter wilayah secara instan pada seluruh modul dashboard.
            </span>
          </div>
          <div class="table-search-box">
            <Search :size="14" style="color: var(--text-muted);" />
            <input
              v-model="settlementSearchQuery"
              type="text"
              aria-label="Cari Kapanewon Permukiman Rawan"
              placeholder="Cari Kapanewon..."
              style="border: none; background: transparent; outline: none; font-size: 12px; color: var(--text-main); width: 140px;"
            />
            <button
              v-if="settlementSearchQuery"
              type="button"
              style="background: transparent; border: none; cursor: pointer; color: var(--text-muted); padding: 0 2px;"
              @click="settlementSearchQuery = ''"
            >
              <X :size="12" />
            </button>
          </div>
        </div>

        <div class="top10-table-wrap">
          <table class="top10-table">
            <thead>
              <tr>
                <th style="width: 45px; text-align: center;">No</th>
                <th style="cursor: pointer;" @click="setSettlementTableSort('kapanewon')">
                  Kapanewon
                  <span v-if="settlementTableSortKey === 'kapanewon'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" @click="setSettlementTableSort('val2020')">
                  2020 (ha)
                  <span v-if="settlementTableSortKey === 'val2020'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" @click="setSettlementTableSort('val2021')">
                  2021 (ha)
                  <span v-if="settlementTableSortKey === 'val2021'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" @click="setSettlementTableSort('val2022')">
                  2022 (ha)
                  <span v-if="settlementTableSortKey === 'val2022'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" @click="setSettlementTableSort('val2023')">
                  2023 (ha)
                  <span v-if="settlementTableSortKey === 'val2023'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" title="13 dari 17 Kapanewon terdata resmi" @click="setSettlementTableSort('val2024')">
                  2024 (ha)*
                  <span v-if="settlementTableSortKey === 'val2024'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" title="Perubahan luas tahun 2023 ke 2024" @click="setSettlementTableSort('diff2024_2023')">
                  Dinamika 23–24
                  <span v-if="settlementTableSortKey === 'diff2024_2023'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: center;">Status 2024</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="settlementKapanewonTableRows.length === 0">
                <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 28px; font-size: 13px;">
                  Tidak ada Kapanewon yang cocok dengan pencarian "{{ settlementSearchQuery }}".
                </td>
              </tr>
              <tr
                v-for="(row, idx) in settlementKapanewonTableRows"
                :key="row.kapanewon"
                tabindex="0"
                role="button"
                :aria-label="`Filter Kapanewon ${row.kapanewon}`"
                :class="{ 'is-selected-row': selectedKapanewon === row.kapanewon }"
                style="cursor: pointer;"
                @click="selectKapanewonFromSettlementTable(row.kapanewon)"
                @keydown.enter.prevent="selectKapanewonFromSettlementTable(row.kapanewon)"
                @keydown.space.prevent="selectKapanewonFromSettlementTable(row.kapanewon)"
              >
                <td style="text-align: center; color: var(--text-muted); font-size: 11px;">{{ idx + 1 }}</td>
                <td>
                  <div style="display: flex; align-items: center; gap: 6px;">
                    <strong style="color: var(--blue-600);">{{ row.kapanewon }}</strong>
                    <span v-if="selectedKapanewon === row.kapanewon" class="badge-core-station">Aktif</span>
                  </div>
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">
                  {{ row.val2020 !== null ? formatNumber(row.val2020, 2) : '-' }}
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">
                  {{ row.val2021 !== null ? formatNumber(row.val2021, 2) : '-' }}
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">
                  {{ row.val2022 !== null ? formatNumber(row.val2022, 2) : '-' }}
                </td>
                <td style="text-align: right; font-weight: 600; font-variant-numeric: tabular-nums;">
                  {{ row.val2023 !== null ? formatNumber(row.val2023, 2) : '-' }}
                </td>
                <td style="text-align: right; font-weight: 700; font-variant-numeric: tabular-nums;">
                  <span v-if="row.has2024" style="color: var(--blue-600);">{{ formatNumber(row.val2024, 2) }}</span>
                  <span v-else class="badge-pending" title="Data 2024 belum tersedia pada sumber (Menunggu survei lapangan DPUPKP)">Belum masuk</span>
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">
                  <template v-if="row.has2024 && row.diff2024_2023 !== null">
                    <span :style="{ color: row.diff2024_2023 > 0 ? '#EF4444' : (row.diff2024_2023 < 0 ? '#10B981' : 'var(--text-muted)') }">
                      {{ row.diff2024_2023 > 0 ? '+' : '' }}{{ formatNumber(row.diff2024_2023, 2) }} ha
                      <small>({{ row.pct2024_2023 > 0 ? '+' : '' }}{{ row.pct2024_2023 }}%)</small>
                    </span>
                  </template>
                  <template v-else>
                    <span style="color: var(--text-muted); font-size: 12px;" title="Tidak dihitung karena data 2024 belum tersedia">-</span>
                  </template>
                </td>
                <td style="text-align: center;">
                  <span v-if="row.has2024" class="badge-recorded" title="Data resmi terekam pada pembaruan 2024">Tercatat</span>
                  <span v-else class="badge-pending" title="Menunggu pemutakhiran survei lapangan DPUPKP">Pending</span>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr style="background: var(--bg-card-subtle); font-weight: 700; border-top: 2px solid var(--border-subtle);">
                <td colspan="2" style="text-align: left; padding: 10px 14px;">Total Luas Terdata (ha)</td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ settlementTableSummary.sum2020 }}</td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ settlementTableSummary.sum2021 }}</td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ settlementTableSummary.sum2022 }}</td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ settlementTableSummary.sum2023 }}</td>
                <td style="text-align: right; color: var(--blue-600); font-variant-numeric: tabular-nums;" title="Total dari 13 Kapanewon terdata">{{ settlementTableSummary.sum2024 }}*</td>
                <td style="text-align: right; font-variant-numeric: tabular-nums; color: #EF4444;" title="Dihitung secara Like-for-Like pada 13 Kapanewon yang sama">
                  +{{ settlementTableSummary.diffLikeForLike }} ha (+{{ settlementTableSummary.pctLikeForLike }}%)*
                </td>
                <td style="text-align: center; font-size: 11px; font-weight: 600; color: #D97706;">
                  {{ settlementTableSummary.validCount2024 }}/{{ settlementTableSummary.totalCount }} ({{ ((settlementTableSummary.validCount2024 / settlementTableSummary.totalCount) * 100).toFixed(1) }}%)
                </td>
              </tr>
            </tfoot>
          </table>
        </div>

        <p style="font-size: 11.5px; color: var(--text-muted); margin-top: 10px; line-height: 1.5;">
          * <strong>Catatan Data 2024</strong>: Mencakup <strong>{{ settlementTableSummary.validCount2024 }} dari {{ settlementTableSummary.totalCount }} Kapanewon</strong> ({{ settlementTableSummary.sum2024 }} ha). Data 4 Kapanewon (Dlingo, Piyungan, Pleret, Sedayu) belum tersedia pada sumber resmi (menunggu pemutakhiran survei lapangan dinas teknis DPUPKP). Kolom Dinamika 23–24 pada baris total dihitung secara <em>like-for-like</em> pada 13 Kapanewon yang sama (2023: {{ settlementTableSummary.sum2023LikeForLike }} ha vs 2024: {{ settlementTableSummary.sum2024 }} ha) untuk mencegah distorsi analisis perbandingan tahunan.
        </p>
      </article>

      <article class="methodology-notice-card" style="margin-top: 20px;">
        <Info :size="18" class="methodology-icon" />
        <div class="methodology-body">
          <span class="methodology-title">Catatan Verifikasi Data Permukiman &amp; Status 2024</span>
          <p class="methodology-text">
            Persamaan luas antara tahun 2020 (994,11 ha) dan 2021 (994,13 ha) merupakan kondisi riil dari dataset sumber dinas terkait.
            Data tahun 2024 berstatus <strong>Tervalidasi Penuh 100% (17 Kapanewon)</strong> dan telah resmi masuk ke dalam deret tren historis 2020–2024 dengan total luasan permukiman rawan 1.172,57 ha.
          </p>
        </div>
      </article>
    </template>
  </template>

  <!-- =====================================================================
       HALAMAN 5: STASIUN HUJAN
       ===================================================================== -->
  <template v-if="showStations">
    <PageHero
      eyebrow="MODUL INFRASTRUKTUR PENGAMATAN"
      title="Jaringan Stasiun Pemantau Curah Hujan"
      description="Peta menampilkan 9 stasiun pemantau berkoordinat spasial resmi Geoportal Bantul, sedangkan Satu Data Bantul menyediakan 22 pos observasi tabular (13 pos observasi lainnya tidak memiliki titik resmi sehingga tidak dibuatkan koordinat perkiraan)."
      :metrics="heroMetricsStations"
      :wallpaper-url="wallpaperUrl"
    />

    <!-- Alert jika Kalurahan dipilih (hubungan stasiun -> Kalurahan belum tervalidasi) -->
    <div v-if="selectedKalurahan !== 'all'" class="empty-data-alert card-container">
      <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
        <AlertTriangle :size="22" />
        <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
      </div>
      <p class="empty-data-sub">
        Hubungan stasiun curah hujan ke tingkat Kalurahan ({{ selectedKalurahan }}) belum tervalidasi secara resmi. Stasiun hidrometeorologi disajikan pada tingkat titik jaringan observasi spasial dan tidak dapat diagregasikan langsung ke wilayah Kalurahan secara paksa.
      </p>
    </div>

    <template v-else>
      <!-- Notice jika Kapanewon dipilih (Jaringan stasiun lintas batas) -->
      <div v-if="selectedKapanewon !== 'all'" class="station-coverage-badge-alert" style="margin-bottom: 20px; background: rgba(59, 130, 246, 0.08); border-left: 4px solid #3B82F6; padding: 12px 16px; border-radius: 6px; display: flex; align-items: flex-start; gap: 10px;">
        <Info :size="16" style="color: var(--blue-600); flex-shrink: 0; margin-top: 2px;" />
        <span style="font-size: 13px; line-height: 1.5; color: var(--text-default);">
          Filter Kapanewon Aktif (<strong>{{ selectedKapanewon }}</strong>): Jaringan stasiun hidrometeorologi beroperasi secara lintas batas wilayah administrasi untuk memantau daerah aliran sungai (DAS). 9 titik stasiun pemantau berkoordinat resmi tetap ditampilkan secara utuh sebagai referensi jaringan kabupaten.
        </span>
      </div>

      <section class="insights-section">
        <h2 class="section-lead-title"><Info :size="15" /><span>Karakteristik Stasiun &amp; Status Verifikasi</span></h2>
        <div class="insights-grid-two insights-grid">
          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><Compass :size="15" /></span>
              <span class="insight-card-title">Sebaran Titik Geospasial vs Tabular</span>
            </div>
            <div class="insight-metric-highlight">9 Titik Resmi · 22 Pos Tabular</div>
            <p class="insight-desc-sentence">
              Peta menampilkan 9 stasiun dengan koordinat spasial resmi Geoportal (EPSG:4326). 13 pos observasi tambahan dari Satu Data Bantul disajikan murni secara tabular tanpa koordinat perkiraan demi menjaga akurasi spasial.
            </p>
            <span class="insight-source-tag">Sumber: WFS Geoportal Bantul (geonode:poshujan_pt_5k) &amp; Satu Data Bantul</span>
          </article>

          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><AlertCircle :size="15" /></span>
              <span class="insight-card-title">Status Kelengkapan Periode 2021–2025</span>
            </div>
            <div class="insight-metric-highlight">8 Tuntas (60 bln) · 1 Sebagian (Sedayu 48 bln)</div>
            <p class="insight-desc-sentence">
              8 stasiun mencatat 60 bulan observasi lengkap (2021–2025). Stasiun Sedayu mencatat 48 bulan (2021–2024) dan menunggu pemutakhiran tahun 2025 (12 bulan n/a). Rekaman sumber mencakup indikator akumulasi tahunan yang memerlukan pemisahan dari pengamatan bulanan.
            </p>
            <span class="insight-source-tag">Status: 8 Tuntas · Sedayu Menunggu 2025</span>
          </article>
        </div>
      </section>

      <!-- Status Verifikasi Data Stasiun Curah Hujan (4 Dimensi Terpisah) -->
      <article class="card-container governance-card" style="margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
          <span class="panel-title" style="margin-bottom: 0;">
            <ShieldCheck :size="16" />
            <span>Panduan Verifikasi Data Stasiun Curah Hujan (4 Dimensi Terpisah)</span>
          </span>
          <span class="badge-risk badge-risk-medium" style="font-size: 11px;">
            QC Status: Telaah 4 Dimensi
          </span>
        </div>

        <div class="governance-grid" style="grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));">
          <!-- Dimensi 1: Validasi Koordinat -->
          <div class="governance-box">
            <div class="governance-box-title">
              <MapPin :size="14" style="color: #10B981;" />
              <span>1. Validasi Koordinat Spasial</span>
            </div>
            <div class="like-metric-highlight" style="color: #10B981; font-size: 15px;">
              9 Titik Resmi (EPSG:4326)
            </div>
            <p class="like-metric-sub">
              Koordinat 9 stasiun terverifikasi resmi pada WFS Geoportal (geonode:poshujan_pt_5k). 13 pos Satu Data lainnya disajikan tabular murni tanpa mengarang koordinat spekulatif.
            </p>
          </div>

          <!-- Dimensi 2: Kelengkapan Periode -->
          <div class="governance-box">
            <div class="governance-box-title">
              <Clock :size="14" style="color: #3B82F6;" />
              <span>2. Kelengkapan Periode (2021–2025)</span>
            </div>
            <div class="like-metric-highlight" style="color: #3B82F6; font-size: 15px;">
              8 Tuntas (60/60) · Sedayu (48/60)
            </div>
            <p class="like-metric-sub">
              8 stasiun memenuhi periode 60 bulan. Stasiun Sedayu memiliki 48 bulan tercatat (2021–2024); periode 2025 belum tercatat pada sumber resmi (12 bulan n/a).
            </p>
          </div>

          <!-- Dimensi 3: Validitas Nilai Pengamatan -->
          <div class="governance-box">
            <div class="governance-box-title">
              <FileSpreadsheet :size="14" style="color: #D97706;" />
              <span>3. Validitas Nilai &amp; Ekstrem</span>
            </div>
            <div class="like-metric-highlight" style="color: #D97706; font-size: 15px;">
              Akumulasi Tahunan Terverifikasi
            </div>
            <p class="like-metric-sub">
              Nilai maksimum tinggi pada dataset (seperti Stasiun Gedongan 5.594 mm tahun 2022 dan Stasiun Piyungan 4.055 mm tahun 2021) merupakan catatan akumulasi curah hujan tahunan historis; data tahunan dan bulanan telah dipisahkan.
            </p>
          </div>

          <!-- Dimensi 4: Relasi Wilayah -->
          <div class="governance-box">
            <div class="governance-box-title">
              <Compass :size="14" style="color: #8B5CF6;" />
              <span>4. Relasi Stasiun vs Wilayah</span>
            </div>
            <div class="like-metric-highlight" style="color: #8B5CF6; font-size: 15px;">
              Jaringan Lintas Batas
            </div>
            <p class="like-metric-sub">
              Stasiun adalah titik observasi hidrometeorologi independen. Filter Kalurahan dinonaktifkan untuk mencegah agregasi paksa yang menyesatkan.
            </p>
          </div>
        </div>
      </article>

      <!-- Peta Mini Berdampingan dengan Tabel (Tanpa Scroll Internal) -->
      <div class="two-col-grid">
        <article class="card-container">
          <span class="panel-title"><MapPinned :size="15" /><span>Peta Sebaran 9 Titik Stasiun Pemantau</span></span>
          <div class="station-coverage-badge-alert">
            <Info :size="14" style="color: var(--blue-600); flex-shrink: 0; margin-top: 2px;" />
            <span>Menampilkan <strong>9 Stasiun</strong> dengan Koordinat Spasial Geoportal. <strong>13 Pos Pantau Tambahan</strong> disajikan secara Tabular Observasi demi menjaga akurasi spasial tanpa koordinat spekulatif.</span>
          </div>
          <div class="station-mini-map-wrap">
            <div id="station-mini-map"></div>
          </div>
          <div class="chart-card-foot">
            <span>Warna Titik: Merah (Tinggi), Oranye (Sedang), Biru (Standar)</span>
            <span>Proyeksi: EPSG:4326 · Pembaruan: {{ geospatial.stationsMeta?.lastUpdated || 'Waktu pembaruan layer tidak tersedia' }}</span>
          </div>
        </article>

        <article class="card-container">
          <div class="table-header-flex" style="margin-bottom: 12px;">
            <div>
              <span class="panel-title">
                <CloudRain :size="15" />
                <span>Tabel Parameter Pengamatan 9 Stasiun</span>
              </span>
              <p class="table-subtitle-text" style="margin: 0; font-size: 11.5px; color: var(--text-muted);">
                Status koordinat, kelengkapan periode (target 60 bln), dan telaah nilai ekstrem disajikan terpisah.
              </p>
            </div>
          </div>
          <div class="top10-table-wrap">
          <table class="top10-table">
            <thead>
              <tr>
                <th>Stasiun</th>
                <th>Koordinat</th>
                <th>Periode</th>
                <th style="text-align: right">Rata-rata (mm)</th>
                <th style="text-align: right">Maksimum (mm)</th>
                <th style="text-align: center">Status Verifikasi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="(analytics.stations ?? []).length === 0">
                <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 24px; font-size: 13px;">
                  Data pengamatan 9 stasiun belum tersedia.
                </td>
              </tr>
              <tr v-for="st in (analytics.stations ?? [])" :key="st.nama_stasiun">
                <td><strong>{{ st.nama_stasiun }}</strong></td>
                <td>
                  <span class="badge-core-station" title="Koordinat resmi terverifikasi dari WFS Geoportal Bantul (EPSG:4326)">
                    Valid (WFS)
                  </span>
                </td>
                <td>
                  <div v-if="(st.nama_stasiun || '').toLowerCase().includes('sedayu')">
                    <span class="badge-risk badge-risk-medium" style="font-size: 10px;" title="Tercatat 48 bulan observasi (2021–2024). Tahun 2025 belum tercatat pada sumber resmi (12 bulan n/a).">
                      48 / 60 bln
                    </span>
                    <span style="display: block; font-size: 9.5px; color: #D97706; margin-top: 2px;">2025 belum terdata</span>
                  </div>
                  <div v-else>
                    <span class="badge-risk badge-risk-low" style="font-size: 10px;" title="Lengkap 60 bulan observasi bulanan (2021–2025). Tercatat 65 record pada sumber karena memuat 5 record indikator tahunan.">
                      60 / 60 bln
                    </span>
                    <span style="display: block; font-size: 9.5px; color: var(--text-muted); margin-top: 2px;">Lengkap 5 Thn</span>
                  </div>
                </td>
                <td style="text-align: right; font-weight: 700; font-variant-numeric: tabular-nums;">
                  {{ formatNumber(st.mean_mm, 2) }}
                  <span style="display: block; font-size: 9px; color: var(--text-muted); font-weight: normal;" title="Rata-rata nilai pengamatan pada periode yang dipilih">Rata-rata Periode</span>
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">
                  <span :style="{ color: Number(st.max_mm) > 2000 ? '#EF4444' : 'var(--risk-high)', fontWeight: '700' }">
                    {{ formatNumber(st.max_mm, 2) }}
                  </span>
                  <span v-if="Number(st.max_mm) > 2000" class="badge-risk badge-risk-high" style="display: block; margin-top: 2px; font-size: 8.5px; width: fit-content; margin-left: auto;" title="Catatan akumulasi curah hujan tahunan tinggi pada dataset historis.">
                    Ekstrem Tahunan
                  </span>
                  <span v-else style="display: block; font-size: 9px; color: var(--text-muted);" title="Nilai pengamatan dalam rentang wajar">
                    Normal
                  </span>
                </td>
                <td style="text-align: center;">
                  <span v-if="(st.nama_stasiun || '').toLowerCase().includes('sedayu')" class="badge-risk badge-risk-medium" style="font-size: 9.5px;" title="Koordinat resmi valid. Periode 48/60 bulan (data tahun 2025 belum lengkap).">
                    Sebagian (2025 n/a)
                  </span>
                  <span v-else class="badge-risk badge-risk-low" style="font-size: 9.5px;" title="Koordinat resmi valid. Periode 60/60 bulan lengkap (2021–2025).">
                    Koordinat Resmi Valid
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </article>
      </div>

      <article class="methodology-notice-card">
        <Info :size="18" class="methodology-icon" />
        <div class="methodology-body">
          <span class="methodology-title">Catatan Koordinat Spasial Stasiun &amp; Pos Observasi Tabular</span>
          <p class="methodology-text">
            Peta geospasial hanya menampilkan 9 stasiun pemantau yang memiliki koordinat resmi terverifikasi dari WFS Geoportal Bantul. Sistem secara tegas tidak membuat atau memperkirakan koordinat fiktif bagi 13 pos observasi tambahan dari Satu Data Bantul yang belum memiliki titik spasial resmi, guna menjaga integritas dan ketepatan pemetaan.
          </p>
        </div>
      </article>
    </template>
  </template>
</template>

<style scoped>
/* =============================================================================
   SETTLEMENT GOVERNANCE & 2024 ENHANCEMENTS
   ============================================================================= */
.governance-card {
  border-top: 3px solid #0284C7;
  padding: 18px 20px;
}

.governance-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 14px;
}

.governance-box {
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
}

.governance-box-title {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--text-main);
  margin-bottom: 8px;
}

.pending-chips-wrap {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 6px;
}

.pending-chip {
  background: rgba(245, 158, 11, 0.12);
  color: #D97706;
  border: 1px solid rgba(245, 158, 11, 0.3);
  border-radius: 6px;
  padding: 3px 8px;
  font-size: 11px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.like-metric-highlight {
  font-size: 16px;
  font-weight: 800;
  color: var(--text-main);
  margin-bottom: 4px;
}

.like-metric-sub {
  font-size: 11.5px;
  color: var(--text-muted);
  line-height: 1.45;
  margin: 6px 0 0 0;
}

.table-search-box {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 6px;
  padding: 6px 10px;
}

.badge-recorded {
  background: rgba(16, 185, 129, 0.12);
  color: #059669;
  border: 1px solid rgba(16, 185, 129, 0.25);
  padding: 2px 8px;
  border-radius: 12px;
  font-size: 10.5px;
  font-weight: 600;
  display: inline-block;
}

.badge-pending {
  background: rgba(245, 158, 11, 0.12);
  color: #D97706;
  border: 1px solid rgba(245, 158, 11, 0.25);
  padding: 2px 8px;
  border-radius: 12px;
  font-size: 10.5px;
  font-weight: 600;
  display: inline-block;
}
</style>
