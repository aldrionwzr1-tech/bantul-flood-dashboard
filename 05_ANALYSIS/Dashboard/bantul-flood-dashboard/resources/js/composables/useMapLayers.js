import { computed, ref } from 'vue';
import { useDashboardFilters } from './useDashboardFilters.js';
import { useDashboardData } from './useDashboardData.js';
import { normKey } from '../utils/formatters.js';
import { getIdwYear } from '../utils/periodMetadata.js';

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
  const { selectedAnalysisType, selectedYear, selectedKapanewon, selectedKalurahan } = useDashboardFilters();
  const { geospatial, sources } = useDashboardData();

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
    const idwYear = getIdwYear(geospatial.value, sources.value, '');
    const idwLabel = idwYear || 'Belum tersedia';
    const idwYearStatus = String(geoLayers?.rainfall?.yearStatus ?? '').toUpperCase();
    const idwPartialNote = idwYearStatus === 'PARTIAL' ? ' (status tahun: PARSIAL)' : '';
    const defs = [
      {
        key: 'rainfall',
        number: 'Layer 1',
        title: 'Estimasi Curah Hujan Wilayah',
        shortName: 'Curah Hujan (IDW)',
        fullName: `Estimasi Curah Hujan Wilayah (IDW Power-2 Tahun ${idwLabel})`,
        source: 'API Satu Data Bantul (data.bantulkab.go.id)',
        typeName: idwYear ? `derived:idw_curah_hujan_tahunan_${idwYear}` : 'derived:idw_curah_hujan_tahunan',
        featureCount: filteredKalurahanFeatureCount.value,
        status: 'ESTIMASI_SPASIAL_IDW',
        statusLabel: `Estimasi Spasial IDW${idwPartialNote}`,
        dataCategory: 'Hasil Pemodelan / Estimasi Spasial',
        period: idwLabel,
        dataFormat: 'Vector (GeoJSON)',
        crs: 'EPSG:4326',
        geometryType: 'MultiPolygon',
        unit: 'mm/tahun',
        method: idwYear ? `Interpolasi IDW Power-2 tahun ${idwYear}${idwPartialNote}` : 'Interpolasi IDW Power-2 (data belum tersedia)',
        lastUpdated: null,
        themeColor: '#2563EB',
        description: idwYear
          ? `Estimasi spasial curah hujan tahunan tahun ${idwYear} (mm/tahun) per ${filteredKalurahanFeatureCount.value} Kalurahan hasil interpolasi IDW Power-2 (bukan pengukuran langsung pada setiap Kalurahan).${idwPartialNote}`
          : 'Estimasi spasial curah hujan tahunan belum tersedia pada database.',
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
      const apiStatusLabel = String(apiMeta.statusLabel || '').trim();
      const apiYearStatus = String(apiMeta.yearStatus || '').toUpperCase();
      const yearStatusNote = def.key === 'rainfall'
        ? (apiYearStatus ? `Kelayakan IDW: ${apiYearStatus}` : '')
        : (def.key === 'settlement' && apiMeta.yearCoverage
          ? `Cakupan ${apiMeta.yearCoverage.year}: ${apiMeta.yearCoverage.covered}/${apiMeta.yearCoverage.total} Kapanewon`
          : (apiYearStatus ? `Status tahun: ${apiYearStatus}` : ''));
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
        lastUpdated: apiMeta.lastUpdated ?? def.lastUpdated,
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
    activeLayerMetadataList,
    toggleLayer,
    focusOnlyLayer,
    toggleAllLayers,
    syncLayersWithMap,
    getEffectiveLayerVisibility
  };
}
