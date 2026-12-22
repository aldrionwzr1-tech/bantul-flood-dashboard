<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import L from 'leaflet';
import PageHero from '../components/PageHero.vue';
import { formatNumber, normKey } from '../utils/formatters.js';
import { extractRainfallYears, extractSettlementYears, formatPeriodRange, getLatestYear } from '../utils/periodMetadata.js';
import { buildSettlementTargetSummary, buildSettlementYearOptions, buildTargetOutsideRangeNote, classifyTargetYearAvailability, extractSettlementDataYears, resolveEffectiveTargetYear, resolveNoDataLiveRole, resolveScopeDefaultYear, resolveSelectedTargetYear, resolveTargetSelectValue, settlementPendingNote, settlementStatusLabel } from '../utils/settlementTarget.js';
import { createComboLabelsPlugin } from '../utils/chartDataLabels.js';
import SourceMeta from '../components/SourceMeta.vue';
import { MAP_LAYER_SOURCES } from '../utils/dataSourceCatalog.js';
import { buildSettlementFindings } from '../utils/settlementFindings.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useStationLocalFilters } from '../composables/useStationLocalFilters.js';
import { useSettlementLocalFilters } from '../composables/useSettlementLocalFilters.js';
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
  stationTopStats: {
    type: Object,
    default: () => ({ topName: 'Data tidak tersedia', topVal: null })
  },
  totalStations: {
    type: Number,
    default: 9
  }
});

const { sources, analytics, geospatial, loadLayerData } = useDashboardData();
const { kapanewonList } = useDashboardFilters();
const {
  kapanewon: stationFilterKapanewon,
  kalurahan: stationFilterKalurahan,
  kapanewonOptions: stationKapanewonOptions,
  kalurahanOptions: stationKalurahanOptions,
  reset: resetStationLocalFilters
} = useStationLocalFilters();
const { replaceChart, destroyChart } = useChartManager();
const { isDarkMode } = useTheme();

const rainfallPeriodRange = computed(() =>
  formatPeriodRange(extractRainfallYears(sources.value, analytics.value), 'Belum tersedia')
);
const settlementYears = computed(() =>
  extractSettlementYears(sources.value, analytics.value, geospatial.value)
);
const settlementDataYears = computed(() =>
  extractSettlementDataYears(sources.value.settlementKapanewonLong ?? [])
);
const settlementPeriodRange = computed(() => formatPeriodRange(settlementYears.value, 'Belum tersedia'));
const settlementTrendPeriodRange = computed(() => {
  const trendYears = (analytics.value.settlement ?? [])
    .map(r => String(r.tahun))
    .filter(y => /^\d{4}$/.test(y));
  return formatPeriodRange(trendYears, 'Belum tersedia');
});
const latestSettlementYear = computed(() => getLatestYear(settlementYears.value, ''));
// Lima tahun terakhir yang tersedia; seluruh kolom tabel mengikuti daftar ini.
const settlementDisplayYears = computed(() => {
  const years = [...new Set(settlementYears.value.map(String))]
    .filter(y => /^\d{4}$/.test(y))
    .sort((a, b) => Number(a) - Number(b));
  return years.slice(-5);
});

// Filter wilayah LOKAL halaman Permukiman Rawan (tidak menyentuh filter global).
const {
  kapanewon: settlementFilterKapanewon,
  kalurahan: settlementFilterKalurahan,
  kalurahanOptions: settlementKalurahanFilterOptions,
  reset: resetSettlementLocalFilters
} = useSettlementLocalFilters();
const settlementChartCoverage = ref([]);
const settlementTargetYear = ref(null);

// Cakupan bulan observasi per stasiun dari record bulanan aktual (bukan asumsi).
const stationMonthlyCoverage = computed(() => {
  const years = extractRainfallYears(sources.value, analytics.value);
  const span = years.length * 12;
  const byKey = new Map();

  (sources.value.rainfallRecords ?? []).forEach(r => {
    if (r.jenis_periode !== 'BULANAN') return;
    const raw = r.curah_hujan_mm;
    if (raw === null || raw === undefined || raw === '') return;
    if (String(r.status_data || '').trim().toLowerCase() === 'tidakada') return;
    const bulan = Number(r.bulan);
    if (!(bulan >= 1 && bulan <= 12)) return;

    const rawName = String(r.nama_stasiun || r.base_id_data || '').trim();
    const key = normKey(rawName.replace(/^(Stasiun|Pos Hujan)\s+/i, ''));
    if (!byKey.has(key)) byKey.set(key, { name: rawName, months: new Set() });
    byKey.get(key).months.add(`${r.tahun}-${bulan}`);
  });

  const rows = [...byKey.entries()].map(([key, v]) => {
    const yearsWith = [...new Set([...v.months].map(m => m.split('-')[0]))]
      .sort((a, b) => Number(a) - Number(b));
    return { key, name: v.name, months: v.months.size, years: yearsWith };
  });

  return {
    span,
    rows,
    complete: rows.filter(r => span > 0 && r.months >= span),
    partial: rows.filter(r => r.months > 0 && r.months < span),
    byKey: new Map(rows.map(r => [r.key, r]))
  };
});

function getStationCoverage(name) {
  const key = normKey(String(name || '').replace(/^(Stasiun|Pos Hujan)\s+/i, ''));
  return stationMonthlyCoverage.value.byKey.get(key) ?? null;
}

// Local Settlement Table State
const settlementSearchQuery = ref('');
const settlementTableSortKey = ref('latestVal');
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
  if (settlementFilterKapanewon.value === kapName) {
    settlementFilterKapanewon.value = 'all';
  } else {
    settlementFilterKapanewon.value = kapName;
    settlementFilterKalurahan.value = 'all';
  }
}

// Scope Kapanewon yang sama untuk tabel dan ringkasan tahun target.
const settlementScopedKapanewon = computed(() => {
  let kaps = [...(kapanewonList.value ?? [])];

  if (settlementFilterKapanewon.value !== 'all') {
    kaps = kaps.filter(k => normKey(k) === normKey(settlementFilterKapanewon.value));
  } else if (settlementFilterKalurahan.value !== 'all') {
    const parent = (sources.value.dimWilayah ?? []).find(
      d => normKey(d.desa) === normKey(settlementFilterKalurahan.value)
    )?.kecamatan;
    if (parent) kaps = kaps.filter(k => normKey(k) === normKey(parent));
  }

  return kaps;
});

// Tabel Rincian Permukiman per Kapanewon
const settlementKapanewonTableRows = computed(() => {
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const kaps = settlementScopedKapanewon.value;
  const years = settlementDisplayYears.value;
  if (!kaps || kaps.length === 0 || years.length === 0) return [];

  const rows = kaps.map(kapName => {
    const kapNorm = normKey(kapName);
    const kRows = longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === kapNorm);

    const values = years.map(yr => {
      const match = kRows.find(r => String(r.tahun) === yr);
      if (match && match.luas_permukiman_raw !== undefined && match.luas_permukiman_raw !== null && match.luas_permukiman_raw !== '') {
        return Number(Number(match.luas_permukiman_raw || match.luas || 0).toFixed(2));
      }
      return null;
    });

    const latestIdx = values.length - 1;
    const latestVal = latestIdx >= 0 ? values[latestIdx] : null;
    const prevVal = latestIdx > 0 ? values[latestIdx - 1] : null;
    const hasLatest = latestVal !== null;
    const diffLatest = (hasLatest && prevVal !== null) ? Number((latestVal - prevVal).toFixed(2)) : null;
    const pctLatest = (diffLatest !== null && prevVal > 0) ? Number(((diffLatest / prevVal) * 100).toFixed(1)) : null;

    return { kapanewon: kapName, values, latestVal, prevVal, hasLatest, diffLatest, pctLatest };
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
  const yearIdx = key.startsWith('y:') ? years.indexOf(key.slice(2)) : -1;

  return [...filtered].sort((a, b) => {
    let aVal;
    let bVal;
    if (key === 'kapanewon') {
      aVal = a.kapanewon;
      bVal = b.kapanewon;
    } else if (key === 'latestVal') {
      aVal = a.latestVal;
      bVal = b.latestVal;
    } else if (key === 'diffLatest') {
      aVal = a.diffLatest;
      bVal = b.diffLatest;
    } else if (yearIdx >= 0) {
      aVal = a.values[yearIdx];
      bVal = b.values[yearIdx];
    } else {
      aVal = null;
      bVal = null;
    }

    if (aVal === null && bVal === null) return 0;
    if (aVal === null) return 1;
    if (bVal === null) return -1;
    if (typeof aVal === 'string') return aVal.localeCompare(bVal) * dir;
    return (aVal - bVal) * dir;
  });
});

// Kapanewon yang belum memiliki nilai valid pada tahun terbaru.
const settlementPendingKapanewon = computed(() => {
  const years = settlementDisplayYears.value;
  const latest = years[years.length - 1];
  if (!latest) return [];

  const validSet = new Set(
    (sources.value.settlementKapanewonLong ?? [])
      .filter(r => String(r.tahun) === latest
        && r.luas_permukiman_raw !== undefined
        && r.luas_permukiman_raw !== null
        && r.luas_permukiman_raw !== '')
      .map(r => normKey(r.wilayah || r.namobj || r.kapanewon))
  );

  let scope = kapanewonList.value ?? [];
  if (settlementFilterKapanewon.value !== 'all') {
    scope = scope.filter(name => normKey(name) === normKey(settlementFilterKapanewon.value));
  } else if (settlementFilterKalurahan.value !== 'all') {
    const parent = (sources.value.dimWilayah ?? []).find(
      d => normKey(d.desa) === normKey(settlementFilterKalurahan.value)
    )?.kecamatan;
    if (parent) scope = scope.filter(name => normKey(name) === normKey(parent));
  }

  return scope.filter(name => !validSet.has(normKey(name)));
});

const settlementLatestStatusLabel = computed(() =>
  settlementTableSummary.value.totalCount > 0
    && settlementTableSummary.value.latestCount >= settlementTableSummary.value.totalCount
    ? 'Tervalidasi Penuh'
    : 'Data Berjalan'
);

const settlementTableSummary = computed(() => {
  const years = settlementDisplayYears.value;
  const rows = settlementKapanewonTableRows.value;

  const perYear = years.map((yr, idx) => {
    const vals = rows.map(r => r.values[idx]).filter(v => v !== null && v !== undefined);
    return {
      tahun: yr,
      sum: Number(vals.reduce((acc, v) => acc + v, 0).toFixed(2)),
      count: vals.length
    };
  });

  const latest = perYear[perYear.length - 1] ?? { tahun: '', sum: 0, count: 0 };
  const prev = perYear[perYear.length - 2] ?? { tahun: '', sum: 0, count: 0 };

  const rowsWithLatest = rows.filter(r => r.latestVal !== null);
  const sumLatest = Number(rowsWithLatest.reduce((acc, r) => acc + (r.latestVal || 0), 0).toFixed(2));
  const sumPrevLikeForLike = Number(rowsWithLatest.reduce((acc, r) => acc + (r.prevVal || 0), 0).toFixed(2));
  const diffLikeForLike = Number((sumLatest - sumPrevLikeForLike).toFixed(2));
  const pctLikeForLike = sumPrevLikeForLike > 0
    ? ((diffLikeForLike / sumPrevLikeForLike) * 100).toFixed(1)
    : '0.0';

  return {
    perYear,
    latestYear: latest.tahun,
    prevYear: prev.tahun,
    latestSum: latest.sum.toFixed(2),
    latestCount: latest.count,
    totalCount: rows.length,
    sumPrevLikeForLike: sumPrevLikeForLike.toFixed(2),
    diffLikeForLike: diffLikeForLike.toFixed(2),
    pctLikeForLike
  };
});

const settlementScopeDefaultYear = computed(() => resolveScopeDefaultYear(
  sources.value.settlementKapanewonLong ?? [],
  settlementScopedKapanewon.value
));

const settlementEffectiveTargetYear = computed(
  () => resolveEffectiveTargetYear(settlementTargetYear.value, settlementScopeDefaultYear.value)
);

const settlementTargetAvailability = computed(() => classifyTargetYearAvailability({
  explicitYear: settlementTargetYear.value,
  dataYears: settlementDataYears.value,
  longRows: sources.value.settlementKapanewonLong ?? [],
  scopeKapanewon: settlementScopedKapanewon.value
}));

const settlementSelectValue = computed(() => resolveTargetSelectValue(
  settlementTargetAvailability.value,
  settlementEffectiveTargetYear.value
));

const settlementYearOptions = computed(() => buildSettlementYearOptions({
  dataYears: settlementDataYears.value,
  longRows: sources.value.settlementKapanewonLong ?? [],
  scopeKapanewon: settlementScopedKapanewon.value
}));

const settlementTargetOutsideRangeNote = computed(() => buildTargetOutsideRangeNote(
  settlementEffectiveTargetYear.value,
  settlementDisplayYears.value
));

const settlementNoDataLiveRole = computed(() => resolveNoDataLiveRole(settlementTargetAvailability.value));

const settlementTargetSummary = computed(() => buildSettlementTargetSummary({
  longRows: sources.value.settlementKapanewonLong ?? [],
  targetYear: settlementEffectiveTargetYear.value,
  latestYear: settlementTableSummary.value.latestYear,
  scopeKapanewon: settlementScopedKapanewon.value
}));

function resetSettlementTargetYear() {
  settlementTargetYear.value = null;
}

function onSettlementTargetYearChange(event) {
  const value = String(event?.target?.value ?? '').trim();
  settlementTargetYear.value = resolveSelectedTargetYear(value, settlementScopeDefaultYear.value);
}

const settlementTargetPending = computed(() => settlementTargetSummary.value.pending);

const settlementFindings = computed(() => {
  const isKalurahan = settlementFilterKalurahan.value !== 'all';
  const isKapanewon = settlementFilterKapanewon.value !== 'all';

  return buildSettlementFindings({
    longRows: isKalurahan
      ? (sources.value.settlementKalurahanLong ?? [])
      : (sources.value.settlementKapanewonLong ?? []),
    scopeName: isKalurahan
      ? settlementFilterKalurahan.value
      : (isKapanewon ? settlementFilterKapanewon.value : ''),
    years: settlementDisplayYears.value
  });
});

const settlementLocalScope = computed(() => {
  const summary = settlementTableSummary.value;
  const latest = summary.perYear[summary.perYear.length - 1] ?? { tahun: '', sum: 0, count: 0 };
  const hasData = latest.count > 0;
  const pct = Number(summary.pctLikeForLike);

  return {
    hasData,
    latestYear: latest.tahun,
    latestCount: latest.count,
    totalCount: summary.totalCount,
    currentHa: hasData ? Number(latest.sum.toFixed(2)) : null,
    changePct: Number(summary.sumPrevLikeForLike) > 0 && Number.isFinite(pct) ? pct.toFixed(1) : null,
    reason: hasData ? null : 'Data permukiman rawan banjir tidak tersedia untuk wilayah yang dipilih.'
  };
});

const heroMetricsSettlement = computed(() => {
  const target = settlementTargetSummary.value;
  const statusLabel = settlementStatusLabel(target.status);
  const regionLabel = settlementFilterKalurahan.value !== 'all'
    ? `Kalurahan ${settlementFilterKalurahan.value}`
    : (settlementFilterKapanewon.value !== 'all' ? `Kapanewon ${settlementFilterKapanewon.value}` : 'Kabupaten Bantul');
  const pendingNote = settlementPendingNote(target.tahun, target.totalCount, settlementTargetPending.value);

  return [
    {
      label: `Paparan ${target.tahun || 'tahun target'}`,
      value: target.hasData ? `${formatNumber(target.sumHa, 1)} ha` : 'Tidak tersedia',
      note: target.hasData
        ? `${target.validCount} dari ${target.totalCount} Kapanewon · ${regionLabel}`
        : `Tidak ada nilai permukiman pada tahun ${target.tahun || '-'}`
    },
    {
      label: 'Cakupan Wilayah',
      value: `${target.validCount} / ${target.totalCount}`,
      note: `${formatNumber(target.coverage, 1)}% Kapanewon terdata`
    },
    {
      label: `Status Data ${target.tahun || ''}`.trim(),
      value: statusLabel,
      note: pendingNote
    }
  ];
});

const heroMetricsStations = computed(() => {
  if (stationFilterKalurahan.value !== 'all') {
    return [
      { label: 'Total Stasiun', value: 'Belum Tervalidasi', note: `Kalurahan ${stationFilterKalurahan.value} (Tidak terikat poligon)` },
      { label: 'Curah Tertinggi', value: '-', note: 'Hubungan belum tervalidasi' },
      { label: 'Periode Analisis', value: rainfallPeriodRange.value, note: `${extractRainfallYears(sources.value, analytics.value).length} Tahun Arsip` }
    ];
  }
  if (stationFilterKapanewon.value !== 'all') {
    return [
      { label: 'Total Stasiun', value: '9 Titik Jaringan', note: `Titik Pemantau Lintas Batas (${stationFilterKapanewon.value})` },
      { label: 'Curah Tertinggi', value: props.stationTopStats.topName, note: `Rata-rata: ${props.stationTopStats.topVal ?? '-'} mm (Telaah Nilai)` },
      { label: 'Status Verifikasi', value: `${stationMonthlyCoverage.value.complete.length} Tuntas · ${stationMonthlyCoverage.value.partial.length} Sebagian`, note: stationMonthlyCoverage.value.partial.length > 0 ? stationMonthlyCoverage.value.partial.map(p => `${p.name} ${p.months}/${stationMonthlyCoverage.value.span} bln`).join(' · ') : 'Seluruh stasiun lengkap' }
    ];
  }
  return [
    { label: 'Total Stasiun', value: `${props.totalStations} Titik Resmi`, note: '100% Koordinat Spasial Valid' },
    { label: 'Curah Tertinggi', value: props.stationTopStats.topName, note: `Rata-rata: ${props.stationTopStats.topVal ?? '-'} mm (Telaah Nilai)` },
    { label: 'Kelengkapan Periode', value: `${stationMonthlyCoverage.value.complete.length} Tuntas · ${stationMonthlyCoverage.value.partial.length} Sebagian`, note: stationMonthlyCoverage.value.partial.length > 0 ? stationMonthlyCoverage.value.partial.map(p => `${p.name} ${p.months}/${stationMonthlyCoverage.value.span} bln`).join(' · ') : 'Seluruh stasiun lengkap' }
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
  if (!showStations.value || stationFilterKalurahan.value !== 'all') {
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

          const coverage = getStationCoverage(p.nama_stasiun);
          const periodBadge = coverage
            ? `<strong style="color: ${coverage.months >= stationMonthlyCoverage.value.span ? '#10B981' : '#D97706'};">${coverage.months} / ${stationMonthlyCoverage.value.span} bln${coverage.months < stationMonthlyCoverage.value.span ? ' (belum lengkap)' : ' (Lengkap)'}</strong>`
            : '<strong style="color: var(--text-muted);">Periode tidak tersedia</strong>';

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
  if (!showSettlement.value || !settlementLocalScope.value.hasData) {
    destroyChart('settlement-combo-chart');
    return;
  }

  const longKal = sources.value.settlementKalurahanLong ?? [];
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const years = settlementDisplayYears.value;
  if (years.length === 0) {
    destroyChart('settlement-combo-chart');
    return;
  }

  const isCountyLevel = settlementFilterKalurahan.value === 'all' && settlementFilterKapanewon.value === 'all';
  const scopeRows = settlementFilterKalurahan.value !== 'all'
    ? longKal.filter(r => normKey(r.wilayah || r.namobj || r.desa) === normKey(settlementFilterKalurahan.value))
    : settlementFilterKapanewon.value !== 'all'
      ? longKap.filter(r => normKey(r.wilayah || r.namobj || r.kapanewon) === normKey(settlementFilterKapanewon.value))
      : longKap;

  const expectedRegions = isCountyLevel
    ? new Set(longKap.map(r => normKey(r.wilayah || r.namobj || r.kapanewon))).size
    : 1;

  const yearMaps = years.map(yr => {
    const map = new Map();
    scopeRows.filter(r => String(r.tahun) === yr).forEach(r => {
      const raw = r.luas_permukiman_raw;
      if (raw === undefined || raw === null || raw === '') return;
      const key = normKey(r.wilayah || r.namobj || r.kapanewon || '');
      map.set(key, Number(Number(raw || r.luas || 0).toFixed(2)));
    });
    return map;
  });

  const barData = yearMaps.map(map => map.size > 0
    ? Number([...map.values()].reduce((a, b) => a + b, 0).toFixed(2))
    : null);

  // Informasi cakupan per tahun (bukan persentase perubahan).
  settlementChartCoverage.value = years.map((yr, idx) => ({
    tahun: yr,
    total: barData[idx],
    covered: yearMaps[idx].size,
    expected: expectedRegions,
    unitLabel: isCountyLevel ? 'Kapanewon' : 'wilayah'
  }));

  const isPartialIdx = yearMaps.map(map => map.size > 0 && map.size < expectedRegions);
  const labels = years.map((yr, idx) => isPartialIdx[idx] ? `${yr}*` : yr);

  const barBgColors = isPartialIdx.map(isPartial => isPartial ? '#F59E0B' : '#3B82F6');
  const barBorders = isPartialIdx.map(isPartial => isPartial ? '#D97706' : '#2563EB');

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
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 40 }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            afterLabel: (ctx) => {
              const idx = ctx.dataIndex;
              const yr = years[idx];
              if (barData[idx] === null) {
                return `Status: Data ${yr} belum tersedia pada sumber`;
              }
              const coverage = settlementChartCoverage.value[idx];
              const lines = [`Cakupan: ${coverage?.covered ?? 0} dari ${coverage?.expected ?? 0} ${coverage?.unitLabel ?? 'wilayah'}`];
              if (isPartialIdx[idx]) {
                lines.push('Data tahun ini belum lengkap; tidak sebanding penuh dengan tahun lain.');
              }

              return lines;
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
    settlementFilterKapanewon,
    settlementFilterKalurahan,
    stationFilterKapanewon,
    stationFilterKalurahan,
    () => sources.value.settlementKapanewonLong,
    () => sources.value.settlementKalurahanLong,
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
      :description="`Kajian luasan kawasan permukiman penduduk yang berada dalam zona rawan banjir di Kabupaten Bantul periode ${settlementTrendPeriodRange}.`"
      :metrics="heroMetricsSettlement"
      :wallpaper-url="wallpaperUrl"
    />

    <!-- Filter wilayah LOKAL halaman Permukiman Rawan (tidak mengubah filter global) -->
    <div class="card-container settlement-filter-bar" aria-label="Filter lokal Permukiman Rawan">
      <label class="settlement-filter-field">
        <span class="filter-label"><Compass :size="13" /><span>Kapanewon</span></span>
        <select v-model="settlementFilterKapanewon" class="custom-select">
          <option value="all">Semua Kapanewon (17)</option>
          <option v-for="k in kapanewonList" :key="k" :value="k">{{ k }}</option>
        </select>
      </label>

      <label class="settlement-filter-field">
        <span class="filter-label"><MapPin :size="13" /><span>Kalurahan</span></span>
        <select v-model="settlementFilterKalurahan" class="custom-select">
          <option value="all">Semua Kalurahan{{ settlementFilterKapanewon !== 'all' ? ` (${settlementKalurahanFilterOptions.length})` : '' }}</option>
          <option v-for="k in settlementKalurahanFilterOptions" :key="k" :value="k">{{ k }}</option>
        </select>
      </label>

      <label class="settlement-filter-field">
        <span class="filter-label"><Clock :size="13" /><span>Tahun</span></span>
        <select
          class="custom-select"
          :value="settlementSelectValue"
          aria-label="Tahun analisis permukiman"
          @change="onSettlementTargetYearChange"
        >
          <option value="" disabled>{{ settlementScopeDefaultYear === '' ? 'Tidak ada tahun pada cakupan' : 'Pilih tahun…' }}</option>
          <option v-for="y in settlementYearOptions" :key="y.value" :value="y.value">{{ y.label }}</option>
        </select>
      </label>

      <div class="settlement-filter-actions">
        <button type="button" class="filter-pill-btn" @click="resetSettlementLocalFilters">Reset Wilayah</button>
        <button type="button" class="filter-pill-btn" @click="resetSettlementTargetYear">Reset Tahun</button>
      </div>

      <div class="settlement-filter-notes">
        <span>Tahun aktif: <strong>{{ settlementEffectiveTargetYear || '-' }}</strong></span>
        <span v-if="settlementTargetAvailability === 'UNAVAILABLE_GLOBAL'" role="status" style="color: #B45309;">
          Tahun {{ settlementTargetYear }} tidak tersedia pada sumber. Pilih tahun lain atau Reset Tahun.
        </span>
        <span v-else-if="settlementTargetAvailability === 'UNAVAILABLE_SCOPE'" role="status" style="color: #B45309;">
          Tahun {{ settlementTargetYear }} tersedia di kabupaten, tetapi tidak memiliki data pada cakupan {{ settlementFilterKalurahan !== 'all' ? settlementKalurahan : (settlementFilterKapanewon !== 'all' ? settlementFilterKapanewon : 'Kabupaten Bantul') }}.
        </span>
      </div>
    </div>

    <div v-if="settlementTargetSummary.status === 'NO_DATA'" :role="settlementNoDataLiveRole" :aria-live="settlementNoDataLiveRole ? 'assertive' : 'off'" class="empty-data-alert card-container" style="margin-bottom: 16px;">
      <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 15px;">
        <AlertTriangle :size="20" />
        <span>Data permukiman tahun {{ settlementTargetSummary.tahun || '-' }} tidak tersedia.</span>
      </div>
      <p class="empty-data-sub">
        Pilih tahun lain pada filter. Nilai tahun terbaru tidak dipakai sebagai pengganti.
      </p>
    </div>

    <!-- Alert jika Data Tidak Tersedia untuk Wilayah / Periode Terpilih -->
    <div v-if="!settlementLocalScope.hasData" class="empty-data-alert card-container">
      <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
        <AlertTriangle :size="22" />
        <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
      </div>
      <p class="empty-data-sub">
        {{ settlementLocalScope.reason || 'Data permukiman rawan banjir tidak tersedia untuk wilayah atau periode yang dipilih.' }}
      </p>
    </div>

    <template v-else>

<section class="insights-section">
        <h2 class="section-lead-title"><Info :size="15" /><span>Temuan Utama Permukiman Rawan</span></h2>
        <p style="font-size: 12px; color: var(--text-muted); margin: 4px 0 12px; line-height: 1.5;">
          Ringkasan perubahan luas permukiman rawan dan sebarannya antarwilayah.
        </p>
        <div class="insights-grid">
          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><ArrowDownRight :size="15" /></span>
              <span class="insight-card-title">Penurunan Total 2020–2023</span>
            </div>
            <p class="insight-desc-sentence">
              <template v-if="settlementFindings.changeHa !== null">
                Luas tercatat {{ formatNumber(settlementFindings.firstVal, 2) }} ha ({{ settlementFindings.firstYear }}) → {{ formatNumber(settlementFindings.lastFullVal, 2) }} ha ({{ settlementFindings.lastFullYear }}) pada {{ settlementFindings.scopeName }}.
              </template>
              <template v-else>Data luas tidak tersedia untuk {{ settlementFindings.scopeName }} pada tahun pembanding.</template>
            </p>
            <div class="insight-metric-highlight">
              <template v-if="settlementFindings.changeHa !== null">
                {{ Number(settlementFindings.changeHa) > 0 ? '+' : '' }}{{ formatNumber(settlementFindings.changeHa, 2) }} ha · {{ Number(settlementFindings.changePct) > 0 ? '+' : '' }}{{ formatNumber(settlementFindings.changePct, 2) }}%
              </template>
              <template v-else>Data tidak tersedia</template>
            </div>
            <span class="insight-source-tag">Sumber: Rekapitulasi Tahunan Settlement · {{ settlementFindings.scopeName }}</span>
          </article>

          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><AlertTriangle :size="15" /></span>
              <span class="insight-card-title">Anomali Nilai 2020 vs 2021</span>
            </div>
            <p class="insight-desc-sentence">
              <template v-if="settlementFindings.anomalyHa !== null">
                Selisih nilai tahun {{ settlementFindings.firstYear }} ({{ formatNumber(settlementFindings.firstVal, 2) }} ha) dan {{ settlementFindings.secondYear }} ({{ formatNumber(settlementFindings.secondVal, 2) }} ha) pada {{ settlementFindings.scopeName }}.
              </template>
              <template v-else>Data kedua tahun pembanding tidak tersedia untuk {{ settlementFindings.scopeName }}.</template>
            </p>
            <div class="insight-metric-highlight">
              <template v-if="settlementFindings.anomalyHa !== null">
                Perubahan {{ formatNumber(settlementFindings.anomalyPct, 2) }}% ({{ Number(settlementFindings.anomalyHa) > 0 ? '+' : '' }}{{ formatNumber(settlementFindings.anomalyHa, 2) }} ha)
              </template>
              <template v-else>Data tidak tersedia</template>
            </div>
            <span class="insight-source-tag">Sumber: Audit Data Tabular Stage 2 · {{ settlementFindings.scopeName }}</span>
          </article>

          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><CheckCircle2 :size="15" /></span>
              <span class="insight-card-title">Integritas Geometri</span>
            </div>
            <p class="insight-desc-sentence">
              100% Kalurahan memiliki batas poligon valid tervalidasi langsung melalui API GeoServer WFS Geoportal Bantul tanpa batas terpotong.
            </p>
            <div class="insight-metric-highlight">75 dari 75 Kalurahan Valid</div>
            <span class="insight-source-tag">Sumber: Live GeoServer WFS API Geoportal</span>
          </article>

          <article class="insight-card">
            <div class="insight-card-top">
              <span class="insight-icon-pill"><Clock :size="15" /></span>
              <span class="insight-card-title">Status Data {{ settlementTargetSummary.tahun }}</span>
            </div>
            <p class="insight-desc-sentence">
              Data tahun {{ settlementTargetSummary.tahun }} berstatus {{ settlementStatusLabel(settlementTargetSummary.status).toLowerCase() }} (terdata {{ settlementTargetSummary.validCount }} Kapanewon: {{ formatNumber(settlementTargetSummary.sumHa, 2) }} ha). <template v-if="settlementTargetPending.length > 0">{{ settlementTargetPending.length }} Kapanewon belum tersedia.</template>
            </p>
            <div class="insight-metric-highlight" style="font-size: 14px; color: #D97706;">
              {{ settlementTargetSummary.validCount }} / {{ settlementTargetSummary.totalCount }} Kapanewon ({{ formatNumber(settlementTargetSummary.coverage, 1) }}%)
            </div>
            <span class="insight-source-tag">Status: {{ settlementStatusLabel(settlementTargetSummary.status) }} ({{ settlementTargetSummary.validCount }}/{{ settlementTargetSummary.totalCount }} Kapanewon) · {{ settlementTargetSummary.tahun }}</span>
          </article>
        </div>
      </section>

      <!-- Status Verifikasi & Pengawalan Satu Data 2024 -->
      <article class="card-container governance-card" style="margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
          <div>
            <span class="panel-title" style="margin-bottom: 0;">
              <Database :size="16" />
              <span>Status Verifikasi &amp; Pengawalan Satu Data Permukiman {{ settlementTableSummary.latestYear }}</span>
            </span>
            <p style="font-size: 11.5px; color: var(--text-muted); margin: 4px 0 0; line-height: 1.5;">
              Kelengkapan dan status verifikasi data luas permukiman rawan pada tahun terbaru.
            </p>
          </div>
          <span class="badge-risk badge-risk-medium" style="font-size: 11px;">
            {{ settlementLatestStatusLabel }} ({{ settlementTableSummary.latestCount }}/{{ settlementTableSummary.totalCount }} Terdata)
          </span>
        </div>

        <div class="governance-grid">
          <!-- Kolom 1: Progress Kelengkapan -->
          <div class="governance-box">
            <div class="governance-box-title">
              <Clock :size="14" style="color: #D97706;" />
              <span>Progres Kelengkapan Wilayah</span>
            </div>
            <p class="like-metric-sub" style="margin-top: 0;">
              {{ settlementTableSummary.latestCount }} Kapanewon terekonsiliasi spasial &amp; tabular pada API WFS GeoServer Geoportal Bantul.
            </p>
            <div class="like-metric-highlight" style="color: #D97706;">
              {{ settlementTableSummary.latestCount }} dari {{ settlementTableSummary.totalCount }} Kapanewon ({{ settlementTableSummary.totalCount > 0 ? ((settlementTableSummary.latestCount / settlementTableSummary.totalCount) * 100).toFixed(1) : '0.0' }}%)
            </div>
            <div class="geo-progress-bar-bg" style="height: 6px; margin: 8px 0;">
              <div class="geo-progress-bar-fill" :style="{ width: (settlementTableSummary.totalCount > 0 ? (settlementTableSummary.latestCount / settlementTableSummary.totalCount) * 100 : 0) + '%', background: '#D97706' }"></div>
            </div>
          </div>

          <!-- Kolom 2: Kapanewon Pending -->
          <div class="governance-box">
            <div class="governance-box-title">
              <AlertCircle :size="14" style="color: #D97706;" />
              <span v-if="settlementPendingKapanewon.length > 0">{{ settlementPendingKapanewon.length }} Kapanewon Pending Pemutakhiran ({{ settlementPendingKapanewon.join(', ') }})</span>
              <span v-else>Tidak Ada Kapanewon Pending</span>
            </div>
            <p class="like-metric-sub" style="margin-top: 0;">
              Data tahun {{ settlementTableSummary.latestYear }} belum tersedia atau belum berhasil direkonsiliasi pada hasil pemutakhiran sumber yang diperiksa; masih memerlukan pemeriksaan dan pelengkapan dari sumber resmi.
            </p>
            <div class="pending-chips-wrap">
              <span
                v-for="kap in settlementPendingKapanewon"
                :key="kap"
                class="badge-risk badge-risk-medium"
                style="padding: 4px 8px;"
                :title="`Status ${settlementTableSummary.latestYear}: belum tersedia atau belum terekonsiliasi`"
              >
                {{ kap }} (Pending)
              </span>
            </div>
            <p class="like-metric-sub" style="margin-top: 8px;">
              Sesuai prinsip Satu Data Bantul, data Kapanewon yang belum tersedia tidak diisi estimasi buatan demi menjaga akuntabilitas data resmi pemda.
            </p>
          </div>

          <!-- Kolom 3: Luas & cakupan per tahun -->
          <div class="governance-box">
            <div class="governance-box-title">
              <Layers :size="14" style="color: var(--blue-600);" />
              <span>Luas &amp; Cakupan Terdata per Tahun</span>
            </div>
            <p class="like-metric-sub" style="margin-top: 0;">
              <template v-for="(col, idx) in settlementTableSummary.perYear" :key="`gov-${col.tahun}`">
                {{ col.tahun }}: {{ col.sum.toFixed(2) }} ha ({{ col.count }}/{{ settlementTableSummary.totalCount }}){{ idx < settlementTableSummary.perYear.length - 1 ? ' · ' : '' }}
              </template>
            </p>
            <div class="like-metric-highlight" style="color: var(--blue-600);">
              {{ settlementTableSummary.latestSum }} ha · {{ settlementTableSummary.latestCount }}/{{ settlementTableSummary.totalCount }} Kapanewon ({{ settlementTableSummary.latestYear }})
            </div>
          </div>
        </div>
      </article>

      <div class="two-col-grid">
        <article class="card-container">
          <span class="panel-title"><Building2 :size="15" /><span>Dinamika Luas Permukiman Rawan per Tahun</span></span>
          <p style="font-size: 11.5px; color: var(--text-muted); margin: 2px 0 8px; line-height: 1.5;">
            Perubahan total luas permukiman rawan banjir setiap tahun berdasarkan data arsip permukiman.
          </p>
          <div class="chart-canvas-wrap" style="height: 250px">
            <canvas id="settlement-combo-chart" aria-label="Grafik Luas Permukiman Rawan per Tahun"></canvas>
          </div>
          <div class="chart-card-foot">
            <SourceMeta
              system="Geoportal Bantul (GeoServer WFS)"
              dataset="Data permukiman per Kalurahan/Kapanewon"
              :period="settlementDisplayYears.length ? `${settlementDisplayYears[0]}–${settlementDisplayYears[settlementDisplayYears.length - 1]}` : ''"
            />
            <span>Satuan: Hektar (ha)</span>
          </div>

          <div
            v-if="settlementChartCoverage.length"
            style="margin-top: 10px; display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 4px 14px; font-size: 11.5px; color: var(--text-muted);"
          >
            <span v-for="row in settlementChartCoverage" :key="row.tahun">
              <strong>{{ row.tahun }}</strong>:
              {{ row.total !== null ? formatNumber(row.total, 2) + ' ha' : 'tidak tersedia' }} —
              {{ row.covered }}/{{ row.expected }} {{ row.unitLabel }}
            </span>
          </div>
          <p v-if="settlementChartCoverage.some(r => r.covered < r.expected)" class="exec-note-muted" style="margin-top: 8px; font-size: 11px;">
            Data tahun {{ settlementTableSummary.latestYear }} hanya mencakup {{ settlementTableSummary.latestCount }}/{{ settlementTableSummary.totalCount }} Kapanewon sehingga tidak sepenuhnya sebanding dengan tahun sebelumnya.
            <template v-if="settlementPendingKapanewon.length">
              {{ settlementPendingKapanewon.length }} Kapanewon belum memiliki data: {{ settlementPendingKapanewon.join(', ') }}.
            </template>
          </p>
          <p class="exec-note-muted" style="margin-top: 4px; font-size: 11px;">
            Angka merupakan luas permukiman rawan per tahun, bukan tren kenaikan/penurunan aktual; cakupan dan basis data historis belum sepenuhnya terverifikasi.
          </p>
        </article>

        <!-- Visual Progress Bar Integritas Geometri -->
        <article class="card-container">
          <span class="panel-title"><CheckCircle2 :size="15" /><span>Status Validitas Geometri Spasial</span></span>
          <p style="font-size: 11.5px; color: var(--text-muted); margin: 2px 0 8px; line-height: 1.5;">
            Persentase poligon kalurahan yang lolos pemeriksaan geometri valid.
          </p>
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
              <span>Rincian Luas Permukiman Rawan per Kapanewon ({{ settlementTrendPeriodRange }})</span>
            </span>
            <p style="font-size: 11.5px; color: var(--text-muted); margin: 0 0 2px; line-height: 1.5;">
              Luas permukiman rawan banjir tiap Kapanewon pada periode yang dipilih.
            </p>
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
                <th
                  v-for="yr in settlementDisplayYears"
                  :key="`th-${yr}`"
                  style="text-align: right; cursor: pointer;"
                  @click="setSettlementTableSort('y:' + yr)"
                >
                  {{ yr }} (ha)
                  <span v-if="settlementTableSortKey === 'y:' + yr">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: right; cursor: pointer;" :title="`Perubahan luas tahun ${settlementTableSummary.prevYear} ke ${settlementTableSummary.latestYear}`" @click="setSettlementTableSort('diffLatest')">
                  Luas {{ settlementTableSummary.latestYear }}
                  <span v-if="settlementTableSortKey === 'diffLatest'">{{ settlementTableSortDir === 'asc' ? '▲' : '▼' }}</span>
                </th>
                <th style="text-align: center;">Status {{ settlementTableSummary.latestYear }}</th>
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
                :class="{ 'is-selected-row': settlementFilterKapanewon === row.kapanewon }"
                style="cursor: pointer;"
                @click="selectKapanewonFromSettlementTable(row.kapanewon)"
                @keydown.enter.prevent="selectKapanewonFromSettlementTable(row.kapanewon)"
                @keydown.space.prevent="selectKapanewonFromSettlementTable(row.kapanewon)"
              >
                <td style="text-align: center; color: var(--text-muted); font-size: 11px;">{{ idx + 1 }}</td>
                <td>
                  <div style="display: flex; align-items: center; gap: 6px;">
                    <strong style="color: var(--blue-600);">{{ row.kapanewon }}</strong>
                    <span v-if="settlementFilterKapanewon === row.kapanewon" class="badge-core-station">Aktif</span>
                  </div>
                </td>
                <td
                  v-for="(val, yIdx) in row.values"
                  :key="`v-${row.kapanewon}-${yIdx}`"
                  style="text-align: right; font-variant-numeric: tabular-nums;"
                  :style="yIdx === row.values.length - 1 ? 'font-weight: 700; color: var(--blue-600);' : ''"
                >
                  <template v-if="val !== null">{{ formatNumber(val, 2) }}</template>
                  <span v-else-if="yIdx === row.values.length - 1" class="badge-pending" :title="'Data ' + settlementDisplayYears[yIdx] + ' belum tersedia pada sumber (menunggu pemutakhiran)'">Belum masuk</span>
                  <span v-else>-</span>
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums;">
                  <template v-if="row.hasLatest && row.diffLatest !== null">
                    <span :style="{ color: row.diffLatest > 0 ? '#EF4444' : (row.diffLatest < 0 ? '#10B981' : 'var(--text-muted)') }">
                      {{ row.diffLatest > 0 ? '+' : '' }}{{ formatNumber(row.diffLatest, 2) }} ha
                      <small>({{ row.pctLatest > 0 ? '+' : '' }}{{ row.pctLatest }}%)</small>
                    </span>
                  </template>
                  <template v-else>
                    <span style="color: var(--text-muted); font-size: 12px;" title="Tidak dihitung karena data tahun terbaru belum tersedia">-</span>
                  </template>
                </td>
                <td style="text-align: center;">
                  <span v-if="row.hasLatest" class="badge-recorded" :title="'Data resmi terekam pada pembaruan ' + settlementTableSummary.latestYear">Tercatat</span>
                  <span v-else class="badge-pending" title="Menunggu pemutakhiran survei lapangan DPUPKP">Pending</span>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr style="background: var(--bg-card-subtle); font-weight: 700; border-top: 2px solid var(--border-subtle);">
                <td colspan="2" style="text-align: left; padding: 10px 14px;">Total Luas Terdata (ha)</td>
                <td
                  v-for="(col, idx) in settlementTableSummary.perYear"
                  :key="`sum-${col.tahun}`"
                  style="text-align: right; font-variant-numeric: tabular-nums;"
                  :style="idx === settlementTableSummary.perYear.length - 1 ? 'color: var(--blue-600);' : ''"
                  :title="`${col.count} Kapanewon terdata pada ${col.tahun}`"
                >
                  {{ col.sum.toFixed(2) }}{{ idx === settlementTableSummary.perYear.length - 1 && col.count < settlementTableSummary.totalCount ? '*' : '' }}
                </td>
                <td style="text-align: right; font-variant-numeric: tabular-nums; color: var(--blue-600);" :title="`Total luas dari ${settlementTableSummary.latestCount} Kapanewon terdata pada ${settlementTableSummary.latestYear}`">
                  {{ settlementTableSummary.latestSum }} ha
                </td>
                <td style="text-align: center; font-size: 11px; font-weight: 600; color: #D97706;">
                  {{ settlementTableSummary.latestCount }}/{{ settlementTableSummary.totalCount }} ({{ ((settlementTableSummary.latestCount / settlementTableSummary.totalCount) * 100).toFixed(1) }}%)
                </td>
              </tr>
            </tfoot>
          </table>
        </div>

        <p style="font-size: 11.5px; color: var(--text-muted); margin-top: 10px; line-height: 1.5;">
          * <strong>Catatan Data {{ settlementTableSummary.latestYear }}</strong>: Mencakup <strong>{{ settlementTableSummary.latestCount }} dari {{ settlementTableSummary.totalCount }} Kapanewon</strong> ({{ settlementTableSummary.latestSum }} ha).
          <template v-if="settlementPendingKapanewon.length > 0">
            Pending {{ settlementTableSummary.latestYear }}: {{ settlementPendingKapanewon.length }} Kapanewon ({{ settlementPendingKapanewon.join(', ') }}) belum tersedia pada sumber resmi (menunggu pemutakhiran survei lapangan dinas teknis DPUPKP).
          </template>
          Kolom Luas {{ settlementTableSummary.latestYear }} merupakan total dari {{ settlementTableSummary.latestCount }} Kapanewon yang telah terdata; {{ settlementTableSummary.totalCount - settlementTableSummary.latestCount }} Kapanewon belum tersedia sehingga angka ini tidak sebanding penuh dengan tahun sebelumnya.
        </p>

        <p v-if="settlementTargetOutsideRangeNote" style="font-size: 11.5px; color: #B45309; margin-top: 6px; line-height: 1.5;">
          {{ settlementTargetOutsideRangeNote }}
        </p>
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

    <!-- Filter wilayah LOKAL modul stasiun (terisolasi dari global & permukiman) -->
    <div class="card-container settlement-filter-bar is-two-col" aria-label="Filter lokal Stasiun Hujan">
      <label class="settlement-filter-field">
        <span class="filter-label"><Compass :size="13" /><span>Kapanewon</span></span>
        <select v-model="stationFilterKapanewon" class="custom-select">
          <option value="all">Semua Kapanewon</option>
          <option v-for="k in stationKapanewonOptions" :key="k" :value="k">{{ k }}</option>
        </select>
      </label>

      <label class="settlement-filter-field">
        <span class="filter-label"><MapPin :size="13" /><span>Kalurahan</span></span>
        <select v-model="stationFilterKalurahan" class="custom-select">
          <option value="all">Semua Kalurahan</option>
          <option v-for="k in stationKalurahanOptions" :key="k" :value="k">{{ k }}</option>
        </select>
      </label>

      <div class="settlement-filter-actions">
        <button type="button" class="filter-pill-btn" @click="resetStationLocalFilters">Reset Filter</button>
      </div>
    </div>

    <!-- Alert jika Kalurahan dipilih (hubungan stasiun -> Kalurahan belum tervalidasi) -->
    <div v-if="stationFilterKalurahan !== 'all'" class="empty-data-alert card-container">
      <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
        <AlertTriangle :size="22" />
        <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
      </div>
      <p class="empty-data-sub">
        Hubungan stasiun curah hujan ke tingkat Kalurahan ({{ stationFilterKalurahan }}) belum tervalidasi secara resmi. Stasiun hidrometeorologi disajikan pada tingkat titik jaringan observasi spasial dan tidak dapat diagregasikan langsung ke wilayah Kalurahan secara paksa.
      </p>
    </div>

    <template v-else>
      <!-- Notice jika Kapanewon dipilih (Jaringan stasiun lintas batas) -->
      <div v-if="stationFilterKapanewon !== 'all'" class="station-coverage-badge-alert" style="margin-bottom: 20px; background: rgba(59, 130, 246, 0.08); border-left: 4px solid #3B82F6; padding: 12px 16px; border-radius: 6px; display: flex; align-items: flex-start; gap: 10px;">
        <Info :size="16" style="color: var(--blue-600); flex-shrink: 0; margin-top: 2px;" />
        <span style="font-size: 13px; line-height: 1.5; color: var(--text-default);">
          Filter Kapanewon Aktif (<strong>{{ stationFilterKapanewon }}</strong>): Jaringan stasiun hidrometeorologi beroperasi secara lintas batas wilayah administrasi untuk memantau daerah aliran sungai (DAS). 9 titik stasiun pemantau berkoordinat resmi tetap ditampilkan secara utuh sebagai referensi jaringan kabupaten.
        </span>
      </div>

      


      <!-- Peta Mini Berdampingan dengan Tabel (Tanpa Scroll Internal) -->
      <div class="two-col-grid station-detail-grid">
        <article class="card-container">
          <span class="panel-title"><MapPinned :size="15" /><span>Peta Sebaran 9 Titik Stasiun Pemantau</span></span>
          <p style="font-size: 11.5px; color: var(--text-muted); margin: 2px 0 8px; line-height: 1.5;">
            Sebaran spasial stasiun pemantau yang memiliki koordinat resmi dari Geoportal Bantul.
          </p>
          <div class="station-coverage-badge-alert">
            <Info :size="14" style="color: var(--blue-600); flex-shrink: 0; margin-top: 2px;" />
            <span>Menampilkan <strong>9 Stasiun</strong> dengan Koordinat Spasial Geoportal. <strong>13 Pos Pantau Tambahan</strong> disajikan secara Tabular Observasi demi menjaga akurasi spasial tanpa koordinat spekulatif.</span>
          </div>
          <div class="station-mini-map-wrap">
            <div id="station-mini-map"></div>
          </div>
          <div class="chart-card-foot">
            <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:poshujan_pt_5k" period="Data statis" />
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
                Status koordinat, kelengkapan periode (target {{ stationMonthlyCoverage.span }} bln), dan telaah nilai ekstrem disajikan terpisah.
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
                  <span
                    v-if="getStationCoverage(st.nama_stasiun)"
                    class="badge-risk"
                    :class="getStationCoverage(st.nama_stasiun).months >= stationMonthlyCoverage.span ? 'badge-risk-low' : 'badge-risk-medium'"
                    style="font-size: 10px;"
                    :title="'Tercatat ' + getStationCoverage(st.nama_stasiun).months + ' bulan observasi pada tahun ' + getStationCoverage(st.nama_stasiun).years.join(', ') + ' dari target ' + stationMonthlyCoverage.span + ' bulan.'"
                  >
                    {{ getStationCoverage(st.nama_stasiun).months }} / {{ stationMonthlyCoverage.span }} bln
                  </span>
                  <span v-else style="font-size: 10px; color: var(--text-muted);">Tidak tersedia</span>
                  <span v-if="getStationCoverage(st.nama_stasiun) && getStationCoverage(st.nama_stasiun).months < stationMonthlyCoverage.span" style="display: block; font-size: 9.5px; color: #D97706; margin-top: 2px;">
                    {{ stationMonthlyCoverage.span - getStationCoverage(st.nama_stasiun).months }} bln belum terdata
                  </span>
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
                  <span v-if="getStationCoverage(st.nama_stasiun) && getStationCoverage(st.nama_stasiun).months >= stationMonthlyCoverage.span" class="badge-risk badge-risk-low" style="font-size: 9.5px;" :title="'Koordinat resmi valid. Periode ' + stationMonthlyCoverage.span + '/' + stationMonthlyCoverage.span + ' bulan lengkap.'">
                    Koordinat Resmi Valid
                  </span>
                  <span v-else-if="getStationCoverage(st.nama_stasiun)" class="badge-risk badge-risk-medium" style="font-size: 9.5px;" :title="'Koordinat resmi valid. Periode ' + getStationCoverage(st.nama_stasiun).months + '/' + stationMonthlyCoverage.span + ' bulan.'">
                    Sebagian ({{ getStationCoverage(st.nama_stasiun).months }}/{{ stationMonthlyCoverage.span }} bln)
                  </span>
                  <span v-else class="badge-risk badge-risk-medium" style="font-size: 9.5px;" title="Koordinat resmi valid, namun record bulanan tidak ditemukan.">
                    Periode Tidak Tersedia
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

/* Filter lokal Permukiman: satu baris horizontal, proporsional, responsif. */
.settlement-filter-bar {
  display: grid;
  grid-template-columns: repeat(3, minmax(150px, 1fr)) auto;
  gap: 10px 14px;
  align-items: end;
  margin-bottom: 16px;
  padding: 12px 16px;
}

.settlement-filter-bar.is-two-col {
  grid-template-columns: repeat(2, minmax(150px, 1fr)) auto;
}

.settlement-filter-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.settlement-filter-field .custom-select {
  width: 100%;
  padding: 5px 22px 5px 10px;
}

.settlement-filter-actions {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  align-items: end;
}

.settlement-filter-notes {
  grid-column: 1 / -1;
  display: flex;
  gap: 6px 16px;
  flex-wrap: wrap;
  font-size: 11.5px;
  color: var(--text-muted);
  line-height: 1.4;
}

@media (max-width: 900px) {
  .settlement-filter-bar {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .settlement-filter-actions {
    grid-column: 1 / -1;
  }
}

@media (max-width: 560px) {
  .settlement-filter-bar {
    grid-template-columns: 1fr;
  }
}

/* Tabel Parameter Pengamatan 9 Stasiun: satu kolom penuh. */
.station-detail-grid {
  grid-template-columns: 1fr;
}

.station-detail-grid > .card-container {
  width: 100%;
  min-width: 0;
}

.station-detail-grid .top10-table-wrap {
  overflow-x: auto;
}

@media (max-width: 900px) {
  .station-detail-grid {
    gap: 12px;
  }

  .station-detail-grid > .card-container {
    padding: 12px;
  }
}
</style>
