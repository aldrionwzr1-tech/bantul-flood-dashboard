/**
 * dashboardApi.js
 * Service terpusat untuk komunikasi HTTP API Bantul Flood Intelligence Dashboard.
 * 
 * Modul ini menangani:
 * 1. Pengambilan payload analitik agregat (/api/dashboard) dengan retry & exponential/linear backoff.
 * 2. Pengambilan GeoJSON 4 layer independen (/api/geospatial/layers/*) dengan in-memory cache dan in-flight promise deduplication.
 * 3. Pengecekan single-shot status siklus sinkronisasi background (/api/dashboard).
 * 
 * Catatan Arsitektur:
 * Berkas ini terisolasi murni dari state reaktif Vue maupun DOM/Leaflet agar mudah diuji secara modular.
 */

export const MAX_LOAD_ATTEMPTS = 3;
export const DEFAULT_BACKOFF_BASE_MS = 500;

// In-memory runtime cache untuk 4 layer GeoJSON (rainfall, risk, settlement, stations)
const layerGeoJsonCache = {};

// Map promise aktif untuk mencegah race-condition atau request duplikat in-flight
const inFlightLayerPromises = {};

// Cache untuk layer observasi curah hujan per Kalurahan (agregasi multi-tahun).
// Dataset tunggal: tidak ada key tahun karena layer tidak memiliki filter tahun.
let rainfallKalurahanCache = null;
let inFlightRainfallKalurahan = null;
let rainfallKalurahanMetaCache = null;
let inFlightRainfallKalurahanMeta = null;

/**
 * Mengambil payload data analitik agregat dari /api/dashboard.
 * Dilengkapi mekanisme retry dan linear backoff.
 * 
 * @param {Object} options
 * @param {number} [options.maxAttempts=3]
 * @param {number} [options.backoffBaseMs=500]
 * @param {Function} [options.onAttempt] Callback untuk melacak attempt saat ini: (attempt: number) => void
 * @returns {Promise<Object>} Payload data dari endpoint /api/dashboard
 */
export async function fetchDashboardData(options = {}) {
  const maxAttempts = options.maxAttempts || MAX_LOAD_ATTEMPTS;
  const backoffBaseMs = options.backoffBaseMs || DEFAULT_BACKOFF_BASE_MS;
  const onAttempt = typeof options.onAttempt === 'function' ? options.onAttempt : null;

  for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
    if (onAttempt) {
      onAttempt(attempt);
    }

    try {
      const res = await fetch('/api/dashboard', {
        headers: { Accept: 'application/json' }
      });

      if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
      }

      const payload = await res.json();
      return payload;
    } catch (err) {
      if (attempt === maxAttempts) {
        throw err;
      }
      await new Promise(resolve => setTimeout(resolve, backoffBaseMs * attempt));
    }
  }
}

/**
 * Melakukan pengecekan satu kali (single-shot) terhadap status siklus sinkronisasi data API di latar belakang.
 * 
 * @returns {Promise<Object|null>} Objek meta.sync_cycle jika tersedia dan request berhasil, atau null jika gagal.
 */
export async function checkSyncCycleStatus() {
  try {
    const checkRes = await fetch('/api/dashboard', {
      headers: { Accept: 'application/json' }
    });

    if (checkRes.ok) {
      const fresh = await checkRes.json();
      return fresh?.meta?.sync_cycle ?? null;
    }
    return null;
  } catch (_) {
    return null;
  }
}

/**
 * Mengambil data GeoJSON layer spasial dari endpoint /api/geospatial/layers/{layerKey}.
 * Menggunakan in-memory cache dan in-flight promise deduplication.
 * 
 * @param {string} layerKey Nama layer ('rainfall' | 'risk' | 'settlement' | 'stations')
 * @param {Object|null} [fallbackData=null] Data GeoJSON fallback in-memory jika endpoint gagal
 * @returns {Promise<Object|null>} Objek GeoJSON layer atau fallbackData jika terjadi error
 */
export async function fetchGeospatialLayer(layerKey, fallbackData = null) {
  // 1. Periksa cache in-memory runtime
  if (layerGeoJsonCache[layerKey]) {
    return layerGeoJsonCache[layerKey];
  }

  // 2. Hindari request duplikat berulang jika request ke layer ini sedang berjalan (in-flight)
  if (inFlightLayerPromises[layerKey]) {
    return inFlightLayerPromises[layerKey];
  }

  // 3. Jika fallback sudah tersedia untuk stasiun point data, simpan ke cache dan kembalikan
  if (layerKey === 'stations' && fallbackData?.features?.length) {
    layerGeoJsonCache[layerKey] = fallbackData;
    return fallbackData;
  }

  // 4. Ambil data layer secara independen (lazy-load) dari endpoint layer dengan proteksi in-flight
  inFlightLayerPromises[layerKey] = (async () => {
    try {
      const res = await fetch(`/api/geospatial/layers/${layerKey}`);
      if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
      }
      const data = await res.json();
      layerGeoJsonCache[layerKey] = data;
      return data;
    } catch (err) {
      console.warn(`[dashboardApi Gagal fetch layer ${layerKey}]`, err);
      if (fallbackData?.features?.length) {
        return fallbackData;
      }
      return null;
    } finally {
      delete inFlightLayerPromises[layerKey];
    }
  })();

  return inFlightLayerPromises[layerKey];
}

/**
 * Membersihkan cache in-memory untuk layer geospasial.
 * 
 * @param {string|null} [layerKey=null] Jika ditentukan, hanya menghapus layer tersebut. Jika null, menghapus seluruh cache.
 */
export function clearGeospatialCache(layerKey = null) {
  if (layerKey) {
    delete layerGeoJsonCache[layerKey];
  } else {
    Object.keys(layerGeoJsonCache).forEach(k => delete layerGeoJsonCache[k]);
  }
}

/**
 * Mendapatkan salinan cache in-memory saat ini (terutama untuk pengujian atau diagnostik).
 * 
 * @param {string} layerKey
 * @returns {Object|undefined}
 */
export function getGeospatialCache(layerKey) {
  return layerGeoJsonCache[layerKey];
}

/**
 * Mengambil GeoJSON peta curah hujan per Kalurahan (agregasi multi-tahun).
 * Dataset tunggal tanpa parameter tahun; respons yang dibatalkan tidak disimpan.
 *
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Object>}
 */
export async function fetchRainfallKalurahan({ signal } = {}) {
  if (rainfallKalurahanCache) {
    return rainfallKalurahanCache;
  }
  if (inFlightRainfallKalurahan) {
    return inFlightRainfallKalurahan;
  }

  const promise = (async () => {
    try {
      const res = await fetch('/api/analytics/rainfall-kalurahan', { signal });
      if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
      }
      const data = await res.json();
      if (!signal?.aborted) {
        rainfallKalurahanCache = data;
      }
      return data;
    } finally {
      inFlightRainfallKalurahan = null;
    }
  })();

  inFlightRainfallKalurahan = promise;
  return promise;
}

/**
 * Mengambil metadata layer curah hujan per Kalurahan (tahun, cakupan, stasiun).
 */
export async function fetchRainfallKalurahanMeta() {
  if (rainfallKalurahanMetaCache) {
    return rainfallKalurahanMetaCache;
  }
  if (inFlightRainfallKalurahanMeta) {
    return inFlightRainfallKalurahanMeta;
  }

  inFlightRainfallKalurahanMeta = (async () => {
    try {
      const res = await fetch('/api/analytics/rainfall-kalurahan/meta');
      if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
      }
      const data = await res.json();
      rainfallKalurahanMetaCache = data;
      return data;
    } finally {
      inFlightRainfallKalurahanMeta = null;
    }
  })();

  return inFlightRainfallKalurahanMeta;
}

/**
 * Membersihkan cache layer curah hujan per Kalurahan.
 */
export function clearRainfallKalurahanCache() {
  rainfallKalurahanCache = null;
  rainfallKalurahanMetaCache = null;
}

/**
 * Mengirim permintaan pembaruan data manual.
 * Tidak melakukan sinkronisasi di sisi klien; hanya memanggil endpoint backend.
 */
export async function triggerDataUpdate(sources = ['rainfall', 'wfs'], options = {}) {
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json'
  };
  if (options.token) {
    headers['X-Update-Token'] = String(options.token);
  }

  try {
    const res = await fetch('/api/data-sources/update', {
      method: 'POST',
      headers,
      body: JSON.stringify({ sources })
    });
    const payload = await res.json().catch(() => ({}));

    return {
      ok: res.ok,
      status: res.status,
      conflict: res.status === 409,
      payload
    };
  } catch (err) {
    return {
      ok: false,
      status: 0,
      conflict: false,
      payload: {},
      error: err?.message ?? 'NETWORK_ERROR'
    };
  }
}

/**
 * Membaca status siklus pembaruan dari PostgreSQL melalui API internal.
 */
export async function fetchDataUpdateStatus() {
  const res = await fetch('/api/data-sources/status', {
    headers: { Accept: 'application/json' }
  });
  if (! res.ok) {
    throw new Error(`HTTP ${res.status}`);
  }

  return res.json();
}

/**
 * Riwayat berita pembaruan data dari PostgreSQL (terbaru lebih dahulu).
 * Error HTTP dilempar terstruktur dengan properti status.
 */
export async function fetchUpdateNews({ limit = 5, offset = 0 } = {}) {
  const params = new URLSearchParams({
    limit: String(limit),
    offset: String(offset)
  });

  const res = await fetch(`/api/update-news?${params.toString()}`, {
    headers: { Accept: 'application/json' }
  });

  if (! res.ok) {
    const error = new Error(`HTTP ${res.status}`);
    error.status = res.status;
    throw error;
  }

  return res.json();
}
