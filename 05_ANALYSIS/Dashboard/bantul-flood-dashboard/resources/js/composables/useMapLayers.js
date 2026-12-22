import { computed, ref } from 'vue';
import { useDashboardFilters } from './useDashboardFilters.js';
import { useDashboardData } from './useDashboardData.js';
import { normKey } from '../utils/formatters.js';
import { summarizeLayerSources } from '../utils/layerSourceMetadata.js';

// Module-scoped singleton state
const activeLayers = ref({
  hujan_kalurahan: false, // Layer 1: Observasi curah hujan stasiun per Kalurahan (API analytics)
  risk: true,       // Layer 2: Risiko Banjir (WFS geonode:trisk_banjir)
  settlement: false,// Layer 3: Permukiman Rawan Banjir (WFS statistik)
  stations: true,   // Layer 4: Stasiun/Pos Hujan (WFS geonode:poshujan_pt_5k)
});

const showLayerMetadataModal = ref(false);
const activeRiskFeaturesCount = ref(249);
const activeStationFeaturesCount = ref(9);

export function useMapLayers() {
  const { selectedAnalysisType, selectedYear, selectedKapanewon, selectedKalurahan } = useDashboardFilters();
  const { geospatial, sources, meta } = useDashboardData();

  function getEffectiveLayerVisibility() {
    return {
      hujan_kalurahan: Boolean(activeLayers.value.hujan_kalurahan),
      risk: Boolean(activeLayers.value.risk || selectedAnalysisType.value === 'risk'),
      settlement: Boolean(activeLayers.value.settlement || selectedAnalysisType.value === 'settlement'),
      stations: Boolean(activeLayers.value.stations || selectedAnalysisType.value === 'stations')
    };
  }

  const effectiveLayers = computed(() => getEffectiveLayerVisibility());

  const hasActiveLayers = computed(() => {
    return Object.values(effectiveLayers.value).some(Boolean);
  });

  const filteredKalurahanFeatureCount = computed(() => {
    if (selectedKalurahan.value !== 'all') return 1;
    if (selectedKapanewon.value !== 'all') {
      const kapNorm = normKey(selectedKapanewon.value);
      const count = (sources.value.dimWilayah ?? []).filter(d => normKey(d.kecamatan) === kapNorm).length;
      if (count > 0) return count;
    }
    return geospatial.value?.kalurahan?.features?.length || 75;
  });

  const layerMetadataList = computed(() => {
    const geoLayers = geospatial.value?.layers || {};
    const defs = [
      {
        key: 'hujan_kalurahan',
        number: 'Layer 1',
        title: 'Curah Hujan per Kalurahan',
        shortName: 'Curah Hujan Kalurahan',
        fullName: 'Observasi Curah Hujan Stasiun per Kalurahan (75 Poligon)',
        source: 'Satu Data Bantul + WFS Geoportal Bantul',
        typeName: 'dim_kalurahan + fact_curah_hujan',
        featureCount: 75,
        status: 'API_PRIMARY',
        statusLabel: 'Observasi Resmi',
        dataCategory: 'Observasi Stasiun Curah Hujan',
        period: '2021–2025 (multi-tahun)',
        dataFormat: 'Vector (GeoJSON)',
        crs: 'EPSG:4326',
        geometryType: 'MultiPolygon',
        unit: 'Milimeter (mm/tahun)',
        method: 'Stasiun di dalam poligon Kalurahan (ST_Contains); tanpa interpolasi',
        lastUpdated: null,
        themeColor: '#2563EB',
        description: 'Nilai curah hujan tahunan dari stasiun yang berada di dalam poligon Kalurahan; Kalurahan tanpa stasiun berstatus NO_DATA.',
      },
      {
        key: 'risk',
        number: 'Layer 2',
        title: 'Risiko Banjir',
        shortName: 'Risiko Banjir',
        fullName: 'Tingkat Risiko Banjir (249 Zona Poligon)',
        source: 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
        typeName: 'geonode:trisk_banjir',
        featureCount: activeRiskFeaturesCount.value || geospatial.value?.risk?.features?.length || 249,
        status: 'API_PRIMARY',
        statusLabel: 'Data Statis WFS',
        dataCategory: 'Hasil Pemodelan / Zonasi Statis',
        period: 'Statis (tanpa tahun referensi)',
        dataFormat: 'Vector (GeoJSON)',
        crs: 'EPSG:4326',
        geometryType: 'MultiPolygon',
        unit: 'Skor / Kelas Risiko (TRISK 2–6), Luas (ha)',
        method: 'Zonasi poligon mikro langsung dari GeoServer WFS tanpa deduplikasi',
        lastUpdated: null,
        themeColor: '#E53935',
        description: '249 zona poligon tingkat risiko banjir dari WFS Geoportal Bantul (data statis tanpa tahun referensi, grain poligon zona risiko).',
      },
      {
        key: 'settlement',
        number: 'Layer 3',
        title: 'Permukiman Rawan Banjir',
        shortName: 'Permukiman Rawan',
        fullName: 'Kawasan Permukiman Rawan Banjir',
        source: 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
        typeName: 'statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan',
        featureCount: filteredKalurahanFeatureCount.value,
        status: 'API_PRIMARY',
        statusLabel: 'Data Historis & Berjalan',
        dataCategory: 'Data Historis & Analisis Statistik Resmi',
        period: selectedYear.value !== 'all' ? `Tahun ${selectedYear.value}` : (geoLayers.settlement?.period || 'Historis'),
        dataFormat: 'Vector (GeoJSON)',
        crs: 'EPSG:4326',
        geometryType: 'MultiPolygon',
        unit: 'Hektar (ha)',
        method: `Agregasi luas kawasan permukiman rawan banjir menurut ${filteredKalurahanFeatureCount.value} Kalurahan (WFS statistik)`,
        lastUpdated: null,
        themeColor: '#8B5CF6',
        description: geoLayers.settlement?.description || `Luas kawasan permukiman rawan banjir menurut ${filteredKalurahanFeatureCount.value} Kalurahan Kabupaten Bantul.`,
      },
      {
        key: 'stations',
        number: 'Layer 4',
        title: 'Stasiun Hujan Spasial',
        shortName: 'Stasiun Hujan',
        fullName: 'Pos & Stasiun Pemantau Curah Hujan Spasial (9 Titik)',
        source: 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
        typeName: 'geonode:poshujan_pt_5k',
        featureCount: activeStationFeaturesCount.value || geospatial.value?.stations?.features?.length || 9,
        status: 'API_PRIMARY',
        statusLabel: 'Titik Referensi Aktual',
        dataCategory: 'Data Referensi Lokasi Aktual',
        period: 'Statis (lokasi titik pengamatan)',
        dataFormat: 'Vector (GeoJSON)',
        crs: 'EPSG:4326',
        geometryType: 'Point',
        unit: 'Koordinat Geografis (WGS 84)',
        method: '9 titik spasial resmi WFS (bagian dari 22 indikator observasi API Satu Data)',
        lastUpdated: null,
        themeColor: '#06B6D4',
        description: '9 titik stasiun/pos hujan berkoordinat spasial WFS Geoportal (berbeda dari total 22 indikator observasi curah hujan pada API Satu Data Bantul).',
      },
    ];

    return defs.map(def => {
      const apiMeta = geoLayers[def.key] || {};
      const sync = summarizeLayerSources(meta.value?.dataSources ?? [], def.key);
      const apiStatusLabel = String(apiMeta.statusLabel || '').trim();
      const apiYearStatus = String(apiMeta.yearStatus || '').toUpperCase();
      const yearStatusNote = (def.key === 'settlement' && apiMeta.yearCoverage)
        ? `Cakupan ${apiMeta.yearCoverage.year}: ${apiMeta.yearCoverage.covered}/${apiMeta.yearCoverage.total} Kapanewon`
        : (apiYearStatus ? `Status tahun: ${apiYearStatus}` : '');
      const baseStatusLabel = apiStatusLabel || def.statusLabel;
      return {
        ...def,
        shortName: apiMeta.shortName || def.shortName,
        source: apiMeta.source || def.source,
        typeName: apiMeta.typeName || def.typeName,
        featureCount: apiMeta.available === false
          ? 0
          : (apiMeta.mapFeatureCount ?? apiMeta.featureCount ?? def.featureCount),
        status: apiMeta.status || def.status,
        statusLabel: yearStatusNote ? `${baseStatusLabel} · ${yearStatusNote}` : baseStatusLabel,
        dataCategory: apiMeta.dataCategory || def.dataCategory,
        period: apiMeta.period || def.period,
        dataFormat: apiMeta.dataFormat || def.dataFormat,
        crs: apiMeta.crs || def.crs,
        geometryType: apiMeta.geometryType || def.geometryType,
        unit: apiMeta.unit || def.unit,
        method: apiMeta.method || def.method,
        lastUpdated: apiMeta.lastUpdated ?? sync.lastSync ?? def.lastUpdated,
        syncStatus: sync.status || null,
        syncSources: sync.sourceNames,
        description: apiMeta.description || def.description,
      };
    });
  });

  const activeLayerMetadataList = computed(() => {
    const eff = effectiveLayers.value;
    return layerMetadataList.value.filter(l => eff[l.key]);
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
    const { hujan_kalurahan, risk, settlement, stations } = layerGroups;

    if (hujan_kalurahan) {
      if (eff.hujan_kalurahan && !mainMap.hasLayer(hujan_kalurahan)) mainMap.addLayer(hujan_kalurahan);
      else if (!eff.hujan_kalurahan && mainMap.hasLayer(hujan_kalurahan)) mainMap.removeLayer(hujan_kalurahan);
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
    activeLayerMetadataList,
    toggleLayer,
    focusOnlyLayer,
    toggleAllLayers,
    syncLayersWithMap,
    getEffectiveLayerVisibility
  };
}
