import { computed, ref } from 'vue';
import { useDashboardFilters } from './useDashboardFilters.js';
import { useDashboardData } from './useDashboardData.js';

// Module-scoped singleton state
const activeLayers = ref({
  rainfall: true,   // Layer 1: Curah Hujan (API Satu Data Bantul)
  risk: true,       // Layer 2: Risiko Banjir (WFS geonode:trisk_banjir)
  settlement: false,// Layer 3: Permukiman Rawan Banjir (WFS statistik)
  stations: true,   // Layer 4: Stasiun/Pos Hujan (WFS geonode:poshujan_pt_5k)
});

const showLayerMetadataModal = ref(false);
const activeRiskFeaturesCount = ref(249);
const activeStationFeaturesCount = ref(9);

export function useMapLayers() {
  const { selectedAnalysisType } = useDashboardFilters();
  const { geospatial } = useDashboardData();

  function getEffectiveLayerVisibility() {
    return {
      rainfall: Boolean(activeLayers.value.rainfall || selectedAnalysisType.value === 'rainfall'),
      risk: Boolean(activeLayers.value.risk || selectedAnalysisType.value === 'risk'),
      settlement: Boolean(activeLayers.value.settlement || selectedAnalysisType.value === 'settlement'),
      stations: Boolean(activeLayers.value.stations || selectedAnalysisType.value === 'stations')
    };
  }

  const effectiveLayers = computed(() => getEffectiveLayerVisibility());

  const hasActiveLayers = computed(() => {
    return Object.values(effectiveLayers.value).some(Boolean);
  });

  const layerMetadataList = computed(() => {
    const geoLayers = geospatial.value?.layers || {};
    return [
      {
        key: 'rainfall',
        number: 'Layer 1',
        title: 'Curah Hujan',
        fullName: 'Estimasi Curah Hujan Wilayah (API Satu Data)',
        source: geoLayers.rainfall?.source || 'API Satu Data Bantul (data.bantulkab.go.id)',
        typeName: geoLayers.rainfall?.typeName || 'satu_data:curah_hujan_bulanan',
        featureCount: geoLayers.rainfall?.featureCount || geospatial.value?.rainfall?.features?.length || 75,
        status: geoLayers.rainfall?.status || 'API_PRIMARY (VALIDATED)',
        crs: geoLayers.rainfall?.crs || 'EPSG:4326',
        geometryType: 'MultiPolygon',
        themeColor: '#2563EB',
        description: 'Estimasi curah hujan tahunan (mm) per Kalurahan hasil interpolasi data stasiun terintegrasi.',
      },
      {
        key: 'risk',
        number: 'Layer 2',
        title: 'Risiko Banjir',
        fullName: 'Tingkat Risiko Banjir (249 Zona Poligon)',
        source: geoLayers.risk?.source || 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
        typeName: geoLayers.risk?.typeName || 'geonode:trisk_banjir',
        featureCount: geoLayers.risk?.featureCount || geospatial.value?.risk?.features?.length || 249,
        status: geoLayers.risk?.status || 'API_PRIMARY',
        crs: geoLayers.risk?.crs || 'EPSG:4326',
        geometryType: 'MultiPolygon',
        themeColor: '#E53935',
        description: '249 zona poligon tingkat risiko banjir resmi Kabupaten Bantul (grain poligon zona risiko, tanpa deduplikasi).',
      },
      {
        key: 'settlement',
        number: 'Layer 3',
        title: 'Permukiman Rawan',
        fullName: 'Kawasan Permukiman Rawan Banjir',
        source: geoLayers.settlement?.source || 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
        typeName: geoLayers.settlement?.typeName || 'statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan',
        featureCount: geoLayers.settlement?.featureCount || geospatial.value?.kalurahan?.features?.length || 75,
        status: geoLayers.settlement?.status || 'API_PRIMARY',
        crs: geoLayers.settlement?.crs || 'EPSG:4326',
        geometryType: 'MultiPolygon',
        themeColor: '#8B5CF6',
        description: 'Luas kawasan permukiman rawan banjir menurut 75 Kalurahan Kabupaten Bantul.',
      },
      {
        key: 'stations',
        number: 'Layer 4',
        title: 'Stasiun Hujan',
        fullName: 'Pos & Stasiun Pemantau Curah Hujan',
        source: geoLayers.stations?.source || 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
        typeName: geoLayers.stations?.typeName || 'geonode:poshujan_pt_5k',
        featureCount: geoLayers.stations?.featureCount || geospatial.value?.stations?.features?.length || 9,
        status: geoLayers.stations?.status || 'API_PRIMARY',
        crs: geoLayers.stations?.crs || 'EPSG:4326',
        geometryType: 'Point',
        themeColor: '#06B6D4',
        description: '9 titik sebaran pos dan stasiun pemantau curah hujan terpetakan spasial.',
      },
    ];
  });

  function toggleLayer(key, onSync) {
    const nextVal = !effectiveLayers.value[key];
    activeLayers.value[key] = nextVal;
    if (!nextVal && selectedAnalysisType.value === key) {
      selectedAnalysisType.value = 'all';
    }
    if (typeof onSync === 'function') {
      onSync();
    }
  }

  function focusOnlyLayer(key, onSync) {
    selectedAnalysisType.value = 'all';
    Object.keys(activeLayers.value).forEach(k => {
      activeLayers.value[k] = (k === key);
    });
    if (typeof onSync === 'function') {
      onSync();
    }
  }

  function toggleAllLayers(state = true, onSync) {
    if (!state) {
      selectedAnalysisType.value = 'all';
    }
    Object.keys(activeLayers.value).forEach(k => {
      activeLayers.value[k] = state;
    });
    if (typeof onSync === 'function') {
      onSync();
    }
  }

  function syncLayersWithMap(mainMap, layerGroups = {}) {
    if (!mainMap) return;
    const eff = getEffectiveLayerVisibility();
    const { rainfall, risk, settlement, stations } = layerGroups;

    if (rainfall) {
      if (eff.rainfall && !mainMap.hasLayer(rainfall)) mainMap.addLayer(rainfall);
      else if (!eff.rainfall && mainMap.hasLayer(rainfall)) mainMap.removeLayer(rainfall);
    }

    if (risk) {
      if (eff.risk && !mainMap.hasLayer(risk)) mainMap.addLayer(risk);
      else if (!eff.risk && mainMap.hasLayer(risk)) mainMap.removeLayer(risk);
    }

    if (settlement) {
      if (eff.settlement && !mainMap.hasLayer(settlement)) mainMap.addLayer(settlement);
      else if (!eff.settlement && mainMap.hasLayer(settlement)) mainMap.removeLayer(settlement);
    }

    if (stations) {
      if (eff.stations && !mainMap.hasLayer(stations)) mainMap.addLayer(stations);
      else if (!eff.stations && mainMap.hasLayer(stations)) mainMap.removeLayer(stations);
    }
  }

  return {
    activeLayers,
    effectiveLayers,
    hasActiveLayers,
    activeRiskFeaturesCount,
    activeStationFeaturesCount,
    showLayerMetadataModal,
    layerMetadataList,
    toggleLayer,
    focusOnlyLayer,
    toggleAllLayers,
    syncLayersWithMap,
    getEffectiveLayerVisibility
  };
}
