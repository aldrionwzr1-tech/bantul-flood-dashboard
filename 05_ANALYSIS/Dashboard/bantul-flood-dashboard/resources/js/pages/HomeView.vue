<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import L from 'leaflet';
import PageHero from '../components/PageHero.vue';
import { normKey, formatNumber } from '../utils/formatters.js';
import { AVAILABLE_RISK_CATEGORIES, getRiskCategory } from '../utils/riskCalculators.js';
import { useTheme } from '../composables/useTheme.js';
import { useChartManager } from '../composables/useChartManager.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useMapLayers } from '../composables/useMapLayers.js';
import {
  AlertTriangle,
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

const { isDarkMode } = useTheme();
const { replaceChart, destroyChart, centerTextPlugin } = useChartManager();
const { sources, analytics, loading, loadLayerData } = useDashboardData();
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
const mapLayersLoading = ref(false);
const mapLayersError = ref(null);

let mainMap = null;
let rainfallLayerGroup = null;
let riskLayerGroup = null;
let settlementLayerGroup = null;
let stationLayerGroup = null;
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
    note: props.kpiData.hasStationData ? '100% Aktif' : 'Stasiun → Kalurahan belum tervalidasi'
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
  mapToggleLayer(key, () => syncLayersVisibility());
}

function focusOnlyLayer(key) {
  mapFocusOnlyLayer(key, () => syncLayersVisibility());
}

function toggleAllLayers(state = true) {
  mapToggleAllLayers(state, () => syncLayersVisibility());
}

function syncLayersVisibility() {
  syncLayersWithMap(mainMap, {
    rainfall: rainfallLayerGroup,
    risk: riskLayerGroup,
    settlement: settlementLayerGroup,
    stations: stationLayerGroup
  });
}

function destroyMainMap() {
  if (mapResizeObserver) {
    mapResizeObserver.disconnect();
    mapResizeObserver = null;
  }
  if (rainfallLayerGroup) { rainfallLayerGroup.remove(); rainfallLayerGroup = null; }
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

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(mainMap);

    L.control.scale({ imperial: false, position: 'bottomleft' }).addTo(mainMap);

    setTimeout(() => {
      mainMap?.invalidateSize();
    }, 150);

    const [rainfallData, riskData, settleData, stationData] = await Promise.all([
      loadLayerData('rainfall'),
      loadLayerData('risk'),
      loadLayerData('settlement'),
      loadLayerData('stations')
    ]);

    if (!mainMap) return;

    // 1. LAYER 1: CURAH HUJAN (API SATU DATA BANTUL — VALIDATED)
    if (rainfallData && rainfallData.features?.length) {
      rainfallLayerGroup = L.geoJSON(rainfallData, {
        style: (feature) => {
          const ch = Number(feature.properties?.curah_hujan_mm) || 2200;
          let fillColor = '#93C5FD';
          if (ch >= 2800) fillColor = '#1E3A8A';
          else if (ch >= 2400) fillColor = '#1D4ED8';
          else if (ch >= 2000) fillColor = '#3B82F6';
          return {
            color: '#1E3A8A',
            weight: 1.2,
            opacity: 0.8,
            fillColor,
            fillOpacity: isDarkMode.value ? 0.4 : 0.35
          };
        },
        onEachFeature: (feature, layer) => {
          const p = feature.properties ?? {};
          const name = p.wilayah || p.namobj || 'Kalurahan';
          const ch = p.curah_hujan_mm ?? '-';
          const kat = p.kategori_curah_hujan ?? 'Sedang';
          const dist = p.jarak_stasiun_km ?? '-';

          layer.bindTooltip(`🌧️ <b>Kalurahan ${name}</b><br/>Curah Hujan: <b>${ch} mm</b> (${kat})`, { sticky: true });

          layer.bindPopup(`
            <div class="custom-popup-content">
              <div class="popup-title">🌧️ Curah Hujan — Kalurahan ${name}</div>
              <div class="popup-row"><span>Estimasi Hujan:</span> <strong>${ch} mm</strong> (${kat})</div>
              <div class="popup-row"><span>Stasiun Terdekat:</span> <strong>${dist} km</strong></div>
              <div class="popup-row"><span>Sumber Data:</span> <strong>API Satu Data Bantul</strong></div>
              <div class="popup-row"><span>Status Data:</span> <span class="badge-status-pill">VALIDATED_API</span></div>
              <div class="popup-row"><span>Sistem Koordinat:</span> <strong>EPSG:4326</strong></div>
            </div>
          `);

          layer.on({
            mouseover: () => layer.setStyle({ fillOpacity: 0.7, weight: 2.5, color: '#1D4ED8' }),
            mouseout: () => rainfallLayerGroup?.resetStyle(layer),
            click: () => {
              selectKalurahanFromMap(name);
            }
          });
        }
      });
    }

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
          const luas = p.luas_23 || p.luas || '-';
          const ipt = p.ipt_1 || p.ipt || '-';
          const tkap = p.tkap || '-';

          layer.bindTooltip(`⚠️ <b>Zona ${riskId} (${desa})</b><br/>Risiko: <b>${kat} (Skor ${skor})</b>`, { sticky: true });

          layer.bindPopup(`
            <div class="custom-popup-content">
              <div class="popup-title">⚠️ Zona Risiko Banjir (${riskId})</div>
              <div class="popup-row"><span>Wilayah:</span> <strong>${desa}</strong>, Kapanewon ${kec}</div>
              <div class="popup-row"><span>Tingkat Risiko:</span> <span class="badge-risk ${badgeClass}">${kat} (Skor ${skor})</span></div>
              <div class="popup-row"><span>Luas Zona:</span> <strong>${luas} ha</strong></div>
              <div class="popup-row"><span>Indeks (IPT / TKAP):</span> <strong>${ipt} / ${tkap}</strong></div>
              <div class="popup-row"><span>Sumber Data:</span> <strong>WFS geonode:trisk_banjir</strong></div>
              <div class="popup-row"><span>Status Data:</span> <span class="badge-status-pill">API_PRIMARY</span></div>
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
        style: (feature) => {
          const p = feature.properties ?? {};
          const luas = Number(p.tahun_2023 || p.luas_permukiman || 0);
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
        },
        onEachFeature: (feature, layer) => {
          const p = feature.properties ?? {};
          const name = p.wilayah || p.namobj || 'Kalurahan';
          const luas2023 = p.tahun_2023 ?? p.luas_permukiman ?? 0;
          const luas2020 = p.tahun_2020 ?? 0;
          const fcode = p.fcode || 'BA03080040';

          layer.bindTooltip(`🏘️ <b>Kalurahan ${name}</b><br/>Permukiman Rawan: <b>${luas2023} ha</b>`, { sticky: true });

          layer.bindPopup(`
            <div class="custom-popup-content">
              <div class="popup-title">🏘️ Permukiman Rawan — Kalurahan ${name}</div>
              <div class="popup-row"><span>Luas Rawan 2023:</span> <strong>${luas2023} ha</strong></div>
              <div class="popup-row"><span>Luas Rawan 2020:</span> <strong>${luas2020} ha</strong></div>
              <div class="popup-row"><span>FCode Geospasial:</span> <strong>${fcode}</strong></div>
              <div class="popup-row"><span>Sumber Data:</span> <strong>WFS statistik:stk_Luas_kwsn_permukiman...</strong></div>
              <div class="popup-row"><span>Status Data:</span> <span class="badge-status-pill">API_PRIMARY</span></div>
              <div class="popup-row"><span>Sistem Koordinat:</span> <strong>EPSG:4326</strong></div>
            </div>
          `);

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
              <div class="popup-row"><span>Status Data:</span> <span class="badge-status-pill">API_PRIMARY</span></div>
              <div class="popup-row"><span>Sistem Koordinat:</span> <strong>EPSG:4326</strong></div>
            </div>
          `);
        }
      });
    }

    syncLayersVisibility();
    updateRiskMapLayer();
    updateStationMapLayer();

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
      let fillColor = '#43A047';
      if (kat === 'Tinggi') fillColor = '#E53935';
      else if (kat === 'Sedang') fillColor = '#FB8C00';
      else if (kat === 'Rendah') fillColor = '#FDD835';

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

  if (!matchingLayer && rainfallLayerGroup) {
    rainfallLayerGroup.eachLayer(layer => {
      const p = layer.feature?.properties ?? {};
      const kal = normKey(p.wilayah || p.namobj);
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
  replaceChart('risk-donut-chart', {
    type: 'doughnut',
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
      cutout: '72%',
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
    plugins: [centerTextPlugin]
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

const homeIdwEstimate = computed(() => {
  const estimates = sources.value.areaRainfallEstimates ?? [];
  if (selectedKalurahan.value !== 'all') {
    const kalNorm = normKey(selectedKalurahan.value);
    return estimates.find(e => (e.tingkat_wilayah || '').toUpperCase() === 'KALURAHAN' && normKey(e.wilayah) === kalNorm) || null;
  }
  if (selectedKapanewon.value !== 'all') {
    const kapNorm = normKey(selectedKapanewon.value);
    return estimates.find(e => (e.tingkat_wilayah || '').toUpperCase() === 'KAPANEWON' && normKey(e.wilayah) === kapNorm) || null;
  }
  return null;
});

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
  const years = yearSet.size > 0
    ? Array.from(yearSet).sort((a, b) => Number(a) - Number(b))
    : ['2021', '2022', '2023', '2024', '2025'];

  const labels = years;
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
        pointRadius: 4,
        tension: 0.3,
        fill: true,
        spanGaps: true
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
  const stats = props.settlementAnalysisStats;
  if (!stats.hasData) {
    destroyChart('settlement-trend-chart');
    return;
  }

  const longKal = sources.value.settlementKalurahanLong ?? [];
  const longKap = sources.value.settlementKapanewonLong ?? [];
  const labels = ['2020', '2021', '2022', '2023'];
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
  let kaps = kapanewonList.value;
  if (selectedKapanewon.value !== 'all') {
    kaps = [selectedKapanewon.value];
  }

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
        <div class="insight-metric-highlight">Tahun {{ annualStats.peakYear }} · {{ annualStats.peakVal }} mm</div>
        <p class="insight-desc-sentence">
          Curah hujan tahunan mencapai puncaknya pada tahun {{ annualStats.peakYear }}, dengan rata-rata tahunan lima tahunan sebesar {{ annualStats.meanVal }} mm.
        </p>
        <span class="insight-source-tag">Sumber: Observasi 9 Stasiun (2021–2025)</span>
      </article>

      <article class="insight-card">
        <div class="insight-card-top">
          <span class="insight-icon-pill"><Calendar :size="15" /></span>
          <span class="insight-card-title">Puncak Musim Hujan</span>
        </div>
        <div class="insight-metric-highlight">Bulan {{ monthlyPeakStats.peakMonth }} · {{ monthlyPeakStats.peakVal }} mm</div>
        <p class="insight-desc-sentence">
          Pola bulanan konsisten menempatkan {{ monthlyPeakStats.peakMonth }} sebagai bulan paling basah, sementara {{ monthlyPeakStats.minMonth }} tercatat terendah ({{ monthlyPeakStats.minVal }} mm).
        </p>
        <span class="insight-source-tag">Sumber: Rekapitulasi Observasi Bulanan</span>
      </article>

      <article class="insight-card">
        <div class="insight-card-top">
          <span class="insight-icon-pill"><ShieldAlert :size="15" /></span>
          <span class="insight-card-title">Konsentrasi Risiko Tertinggi</span>
        </div>
        <div class="insight-metric-highlight">Kapanewon {{ riskAnalysisStats.topRecordKapanewon.name }} · {{ riskAnalysisStats.topRecordKapanewon.count }} Record</div>
        <p class="insight-desc-sentence">
          Kapanewon {{ riskAnalysisStats.topRecordKapanewon.name }} mencatat konsentrasi record risiko terbanyak dengan rata-rata skor indeks {{ riskAnalysisStats.topMeanKapanewon.meanScore }}.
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
        <span class="kpi-label">Cakupan Kalurahan</span>
        <span class="kpi-icon-pill"><MapPin :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number">{{ kpiData.totalKalValue }}</span>
        <span class="kpi-unit">{{ kpiData.totalKalUnit }}</span>
      </div>
      <div class="kpi-subtext">
        <CheckCircle2 :size="12" color="#3B82F6" />
        <span>{{ kpiData.totalKalSub }}</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-top-row">
        <span class="kpi-label">Total Kapanewon</span>
        <span class="kpi-icon-pill"><Compass :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number">{{ selectedKapanewon !== 'all' ? '1' : kpiData.totalKap }}</span>
        <span class="kpi-unit">Kapanewon</span>
      </div>
      <div class="kpi-subtext">
        <span>{{ selectedKapanewon !== 'all' ? `Kapanewon ${selectedKapanewon}` : '100% Wilayah Administratif' }}</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-top-row">
        <span class="kpi-label">Stasiun Hujan</span>
        <span class="kpi-icon-pill"><CloudRain :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!kpiData.hasStationData ? 'font-size: 15px; color: var(--text-muted);' : ''">{{ kpiData.stationValue }}</span>
        <span v-if="kpiData.stationUnit" class="kpi-unit">{{ kpiData.stationUnit }}</span>
      </div>
      <div class="kpi-subtext">
        <span>{{ kpiData.stationSub }}</span>
      </div>
    </article>

    <article class="kpi-card kpi-card-high-risk">
      <div class="kpi-top-row">
        <span class="kpi-label">Wilayah Risiko Tinggi</span>
        <span class="kpi-icon-pill kpi-icon-red"><ShieldAlert :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!kpiData.hasRiskData ? 'font-size: 15px; color: var(--text-muted);' : 'color: var(--risk-high)'">{{ kpiData.highRiskValue }}</span>
        <span v-if="kpiData.highRiskUnit" class="kpi-unit">{{ kpiData.highRiskUnit }}</span>
      </div>
      <div class="kpi-subtext">
        <span>{{ kpiData.highRiskSub }}</span>
      </div>
    </article>

    <article class="kpi-card">
      <div class="kpi-top-row">
        <span class="kpi-label">Estimasi Permukiman</span>
        <span class="kpi-icon-pill kpi-icon-amber"><Building2 :size="17" /></span>
      </div>
      <div class="kpi-value-row">
        <span class="kpi-number" :style="!kpiData.hasSettlementData ? 'font-size: 15px; color: var(--text-muted);' : ''">{{ kpiData.settlementHa }}</span>
        <span v-if="kpiData.settlementUnit" class="kpi-unit">{{ kpiData.settlementUnit }}</span>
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

  <!-- Baris Filter Wilayah & Ringkasan Terkait (Proporsi Risiko & Top 10 Kalurahan Rawan) -->
  <div class="overview-filter-summary-row">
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
            @change="onGlobalYearChange"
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
          <label class="radio-pill-item" :class="{ 'is-selected': selectedAnalysisType === 'risk' }">
            <input v-model="selectedAnalysisType" type="radio" value="risk" class="radio-pill-input" @change="applyFilters" />
            <span class="radio-custom-dot"></span>
            <span>Fokus Risiko Banjir</span>
          </label>
          <label class="radio-pill-item" :class="{ 'is-selected': selectedAnalysisType === 'stations' }">
            <input v-model="selectedAnalysisType" type="radio" value="stations" class="radio-pill-input" @change="applyFilters" />
            <span class="radio-custom-dot"></span>
            <span>Fokus Stasiun Hujan</span>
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
            @click="handleGrainChange('kalurahan')"
          >
            Kalurahan
          </button>
          <button
            type="button"
            class="grain-toggle-btn"
            :class="{ 'is-active': selectedGrain === 'kapanewon' }"
            @click="handleGrainChange('kapanewon')"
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

      <!-- Dropdown / Popup Kelas Risiko Banjir -->
      <div v-if="selectedAnalysisType === 'all' || selectedAnalysisType === 'risk'" ref="riskDropdownRef" class="filter-group risk-filter-group">
        <div class="filter-group-header-row">
          <span class="filter-group-label">Kelas Risiko Banjir</span>
          <span v-if="selectedRiskClasses.length < 3" class="filter-status-pill">
            {{ selectedRiskClasses.length }} Terpilih
          </span>
        </div>

        <div class="risk-dropdown-container">
          <button
            type="button"
            class="risk-dropdown-trigger"
            :class="{ 'is-open': isRiskDropdownOpen, 'has-filter': selectedRiskClasses.length < 3 }"
            aria-haspopup="dialog"
            :aria-expanded="isRiskDropdownOpen"
            @click="toggleRiskDropdown"
          >
            <div class="risk-trigger-left">
              <ShieldAlert :size="14" class="risk-trigger-icon" />
              <span class="risk-trigger-text">{{ riskFilterSummary }}</span>
              <div class="risk-trigger-dots" title="Kelas risiko aktif">
                <span
                  v-for="cat in availableRiskCategories"
                  :key="cat.id"
                  class="risk-color-dot"
                  :class="[cat.dotClass, { 'is-inactive': !selectedRiskClasses.includes(cat.id) }]"
                ></span>
              </div>
            </div>
            <ChevronUp v-if="isRiskDropdownOpen" :size="14" class="custom-select-chevron" />
            <ChevronDown v-else :size="14" class="custom-select-chevron" />
          </button>

          <div
            v-if="isRiskDropdownOpen"
            class="risk-dropdown-popup"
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
      </div>

      <!-- Filter Stasiun Hujan -->
      <div v-if="selectedAnalysisType === 'stations'" class="filter-group">
        <div class="filter-group-header-row">
          <label class="filter-group-label" for="filter-station-focus">Stasiun Hujan</label>
          <span v-if="selectedStation !== 'all'" class="filter-status-pill">1 Terpilih</span>
        </div>
        <div class="custom-select-wrap">
          <select
            id="filter-station-focus"
            v-model="selectedStation"
            class="custom-select"
            style="width: 100%"
            @change="applyFilters"
          >
            <option value="all">Semua Stasiun ({{ stationList.length || 9 }})</option>
            <option v-for="st in stationList" :key="st" :value="st">{{ st }}</option>
          </select>
          <ChevronDown :size="14" class="custom-select-chevron" />
        </div>
      </div>

      <div class="filter-action-buttons">
        <button type="button" class="btn-apply-filter" title="Terapkan filter ke peta dan grafik" @click="applyFilters">
          <Filter :size="13" /> Terapkan Filter
        </button>
        <button
          type="button"
          class="btn-reset-filter-beranda"
          title="Kembalikan semua filter Beranda ke kondisi default"
          :disabled="!isGlobalFilterActive"
          @click="resetGlobalFilters"
        >
          <RotateCcw :size="13" />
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
          <div class="info-data-item"><strong>Geospasial:</strong> 75/75 poligon Kalurahan EPSG:4326 (100% Valid).</div>
        </div>
      </div>
    </aside>

    <!-- Ringkasan Terkait: Proporsi Risiko & Top 10 Kalurahan Rawan -->
    <div class="overview-summary-stack right-column-stack">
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
        <div v-if="riskBreakdown.total === 0" class="empty-data-alert" style="margin: 16px 0; padding: 20px 14px;">
          <div style="display: flex; align-items: center; gap: 6px; color: #D97706; font-size: 13px; font-weight: 700;">
            <AlertTriangle :size="16" />
            <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
          </div>
        </div>
        <template v-else>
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
          </div>
        </template>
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
              <tr v-if="top10KalurahanList.length === 0">
                <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 18px 12px; font-size: 12px;">
                  Data tidak tersedia untuk wilayah/periode yang dipilih.
                </td>
              </tr>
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

  <!-- Komponen Peta Geospasial Kabupaten Bantul (Lebar Penuh & 4 Layer Independen) -->
  <section class="map-card full-width" aria-label="Peta Geospasial 4 Layer Independen">
    <div class="map-topbar-multilayers">
      <div class="map-title-wrap">
        <span class="map-title">
          <Layers :size="16" />
          <span>Pemetaan Spasial 4 Layer Independen</span>
        </span>
        <span class="map-subtitle">{{ activeRegionName }} · Sumber API/WFS terpisah, dapat diaktifkan & diinspeksi mandiri</span>
      </div>

      <div class="map-topbar-actions">
        <button type="button" class="layer-action-btn" @click="toggleAllLayers(true)" title="Aktifkan seluruh 4 layer spasial">
          Semua Aktif
        </button>
        <button type="button" class="layer-action-btn" @click="showLayerMetadataModal = !showLayerMetadataModal" title="Lihat rincian metadata 4 layer">
          <Info :size="13" />
          <span>Metadata 4 Layer</span>
        </button>
      </div>
    </div>

    <!-- Bar 4 Layer Independen dengan Toggle, Sumber, & Jumlah Fitur -->
    <div class="layer-chips-grid" role="group" aria-label="Kontrol Layer Geospasial Independen">
      <div
        v-for="layer in layerMetadataList"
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
          <span class="layer-meta-badge" title="Jumlah fitur">{{ layer.featureCount }} Fitur</span>
          <span class="layer-meta-badge" title="Sistem Koordinat Spasial">{{ layer.crs }}</span>
          <span class="layer-meta-badge layer-source-badge" :title="layer.source + ' (' + layer.typeName + ')'">
            {{ layer.shortName }} ({{ layer.status.split(' ')[0] }})
          </span>
        </div>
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

        <!-- Legenda Layer 1: Curah Hujan -->
        <div v-if="effectiveLayers.rainfall" class="legend-group">
          <span class="legend-group-title">🌧️ Curah Hujan (API Validated)</span>
          <div class="legend-items-row">
            <span class="legend-item"><span class="legend-dot" style="background: #1E3A8A"></span> &ge; 2.800 mm</span>
            <span class="legend-item"><span class="legend-dot" style="background: #1D4ED8"></span> 2.400–2.800</span>
            <span class="legend-item"><span class="legend-dot" style="background: #3B82F6"></span> 2.000–2.400</span>
            <span class="legend-item"><span class="legend-dot" style="background: #93C5FD"></span> &lt; 2.000</span>
          </div>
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
          <span class="legend-group-title">📡 Stasiun Pemantau (WFS {{ activeStationFeaturesCount }} Titik)</span>
          <div class="legend-items-row">
            <span class="legend-item"><span class="legend-dot" style="background: #06B6D4"></span> Pos Hujan Terpetakan (Point)</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal Inspeksi Metadata 4 Layer Independen -->
    <div v-if="showLayerMetadataModal" class="metadata-modal-overlay" @click.self="showLayerMetadataModal = false">
      <div class="metadata-modal-card" role="dialog" aria-modal="true" aria-label="Metadata 4 Layer Geospasial">
        <div class="modal-header">
          <span class="modal-title"><Layers :size="16" /> Spesifikasi 4 Layer Geospasial Independen</span>
          <button type="button" class="modal-close-btn" aria-label="Tutup" @click="showLayerMetadataModal = false">
            <X :size="16" />
          </button>
        </div>
        <div class="modal-body">
          <div class="metadata-table-responsive">
            <table class="metadata-table">
              <thead>
                <tr>
                  <th>Layer</th>
                  <th>Sumber Data</th>
                  <th>WFS TypeName / Endpoint</th>
                  <th>Jumlah Fitur</th>
                  <th>Tipe Geometri</th>
                  <th>CRS</th>
                  <th>Status Data</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="l in layerMetadataList" :key="l.key">
                  <td>
                    <div style="display: flex; align-items: center; gap: 6px;">
                      <span class="layer-indicator-dot" :style="{ background: l.themeColor }"></span>
                      <strong>{{ l.number }}: {{ l.title }}</strong>
                    </div>
                  </td>
                  <td>{{ l.source }}</td>
                  <td><code>{{ l.typeName }}</code></td>
                  <td><span class="badge-count">{{ l.featureCount }} Fitur</span></td>
                  <td>{{ l.geometryType }}</td>
                  <td><span class="badge-crs">{{ l.crs }}</span></td>
                  <td><span class="badge-status-pill">{{ l.status }}</span></td>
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
            {{ homeRainfallTrendContext.subtitle }} &middot; 2021–2025 (mm)
          </span>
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
      <div v-if="selectedKalurahan !== 'all'" style="margin: 8px 16px 0; padding: 8px 12px; border-radius: 8px; background: rgba(59, 130, 246, 0.08); border-left: 3px solid #3B82F6; font-size: 11px; line-height: 1.45;">
        <div>
          <strong>Catatan Konteks Kalurahan:</strong> Tren pada grafik merupakan <strong>konteks observasi Kapanewon {{ homeRainfallTrendContext.parentKapanewon }}</strong> dan <strong>bukan pengukuran langsung Kalurahan {{ selectedKalurahan }}</strong> (relasi stasiun &rarr; Kalurahan belum tervalidasi).
        </div>
        <div v-if="homeIdwEstimate" style="margin-top: 4px; color: var(--text-muted);">
          <strong>Estimasi Spasial IDW Power-2 (Tahun {{ homeIdwEstimate.tahun }}):</strong>
          <strong>{{ formatNumber(homeIdwEstimate.curah_hujan_estimasi_mm, 2) }} mm/tahun</strong>
          (jarak stasiun terdekat {{ formatNumber(homeIdwEstimate.jarak_stasiun_terdekat_km, 2) }} km) &middot;
          <em>Bukan pengukuran langsung atau data observasi resmi pada setiap wilayah.</em>
        </div>
      </div>
      <div v-if="!homeRainfallTrendContext.hasObservationTrend" class="empty-data-alert" style="margin: 16px; padding: 20px 14px;">
        <span style="font-size: 12px; font-weight: 700; color: #D97706;">Data observasi stasiun tidak tersedia untuk Kapanewon {{ homeRainfallTrendContext.parentKapanewon }}.</span>
        <span class="empty-data-sub" style="font-size: 11px; margin-top: 4px;">Kapanewon ini belum memiliki stasiun/pos pengamatan tervalidasi; grafik tidak menampilkan tren observasi buatan.</span>
      </div>
      <div v-else class="chart-canvas-wrap">
        <canvas id="rainfall-trend-chart" aria-label="Tren Curah Hujan"></canvas>
      </div>
      <div class="chart-card-foot">
        <span>{{ homeRainfallTrendContext.foot }}</span>
        <span>Satuan: Milimeter (mm/tahun)</span>
      </div>
    </article>

    <article class="analytics-chart-card">
      <div class="chart-card-header">
        <div class="chart-title-group">
          <span class="chart-card-title">Estimasi Permukiman Rawan</span>
          <span class="chart-card-sub">Dinamika luasan zona banjir 2020–2023</span>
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
</style>
