import { ref } from 'vue';
import { fetchDashboardData, fetchGeospatialLayer } from '../services/dashboardApi.js';

const MAX_LOAD_ATTEMPTS = 3;

// Module-scoped singleton state
const sources = ref({});
const analytics = ref({});
const meta = ref({});
const geospatial = ref({});
const limitations = ref({});
const stage6Quality = ref([]);
const loading = ref(true);
const loadError = ref('');
const loadAttempt = ref(0);
const dataRevision = ref(0);

export function useDashboardData() {
  async function loadDashboard(options = {}) {
    const { maxAttempts = MAX_LOAD_ATTEMPTS, onPostLoad } = options;
    loading.value = true;
    loadError.value = '';

    try {
      const payload = await fetchDashboardData({
        maxAttempts,
        onAttempt: (attempt) => {
          loadAttempt.value = attempt;
        }
      });

      sources.value = payload.sources ?? {};
      analytics.value = payload.analytics ?? {};
      meta.value = payload.meta ?? {};
      geospatial.value = payload.geospatial ?? {};
      limitations.value = payload.limitations ?? {};
      stage6Quality.value = payload.stage6Quality ?? [];

      loading.value = false;
      dataRevision.value += 1;

      if (typeof onPostLoad === 'function') {
        await onPostLoad(payload);
      }
      return payload;
    } catch (err) {
      loadError.value = `Gagal memuat data analitik: ${err.message}.`;
      loading.value = false;
      throw err;
    }
  }

  async function loadLayerData(layerKey) {
    const fallback = layerKey === 'settlement'
      ? geospatial.value?.kalurahan
      : (layerKey === 'stations' ? geospatial.value?.stations : null);

    const data = await fetchGeospatialLayer(layerKey, fallback);
    if (data) {
      if (layerKey === 'settlement' && !geospatial.value?.kalurahan?.features?.length) {
        geospatial.value = { ...geospatial.value, kalurahan: data };
      }
      if (layerKey === 'stations' && !geospatial.value?.stations?.features?.length) {
        geospatial.value = { ...geospatial.value, stations: data };
      }
    }
    return data;
  }

  return {
    sources,
    analytics,
    meta,
    geospatial,
    limitations,
    stage6Quality,
    loading,
    loadError,
    loadAttempt,
    dataRevision,
    loadDashboard,
    loadLayerData
  };
}
