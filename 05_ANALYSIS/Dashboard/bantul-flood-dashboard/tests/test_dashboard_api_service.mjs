/**
 * test_dashboard_api_service.mjs
 * Unit test untuk memvalidasi service resources/js/services/dashboardApi.js:
 * 1. Verifikasi ekspor fungsi dan konstanta
 * 2. In-memory caching GeoJSON
 * 3. In-flight promise deduplication
 * 4. Retry and backoff mechanism
 * 5. Single-shot sync cycle check
 */

import assert from 'node:assert';
import {
  fetchDashboardData,
  checkSyncCycleStatus,
  fetchGeospatialLayer,
  clearGeospatialCache,
  getGeospatialCache,
  MAX_LOAD_ATTEMPTS,
  DEFAULT_BACKOFF_BASE_MS
} from '../resources/js/services/dashboardApi.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: dashboardApi.js Service Integrity');
console.log('══════════════════════════════════════════════════════════════════\n');

let passed = 0;
let failed = 0;

function it(name, fn) {
  try {
    fn();
    console.log(`  ✅ PASS  ${name}`);
    passed++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${name}:`, err.message);
    failed++;
  }
}

async function itAsync(name, fn) {
  try {
    await fn();
    console.log(`  ✅ PASS  ${name}`);
    passed++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${name}:`, err.message);
    failed++;
  }
}

// 1. Verifikasi ekspor
it('Konstanta MAX_LOAD_ATTEMPTS bernilai 3', () => {
  assert.strictEqual(MAX_LOAD_ATTEMPTS, 3);
});

it('Konstanta DEFAULT_BACKOFF_BASE_MS bernilai 500', () => {
  assert.strictEqual(DEFAULT_BACKOFF_BASE_MS, 500);
});

it('Semua fungsi service terdefinisi sebagai fungsi', () => {
  assert.strictEqual(typeof fetchDashboardData, 'function');
  assert.strictEqual(typeof checkSyncCycleStatus, 'function');
  assert.strictEqual(typeof fetchGeospatialLayer, 'function');
  assert.strictEqual(typeof clearGeospatialCache, 'function');
  assert.strictEqual(typeof getGeospatialCache, 'function');
});

// Setup mock global fetch
const originalFetch = global.fetch;

// 2. Test In-Memory Caching GeoJSON
await itAsync('fetchGeospatialLayer menggunakan in-memory cache pada panggilan kedua', async () => {
  clearGeospatialCache();
  let fetchCount = 0;

  global.fetch = async (url) => {
    fetchCount++;
    return {
      ok: true,
      status: 200,
      json: async () => ({ type: 'FeatureCollection', features: [{ id: 1 }] })
    };
  };

  const res1 = await fetchGeospatialLayer('rainfall');
  assert.strictEqual(fetchCount, 1, 'Panggilan pertama harus melakukan fetch');
  assert.strictEqual(res1.features.length, 1);

  const res2 = await fetchGeospatialLayer('rainfall');
  assert.strictEqual(fetchCount, 1, 'Panggilan kedua harus menggunakan cache, bukan fetch baru');
  assert.strictEqual(res2, res1, 'Hasil harus mengembalikan objek cache yang sama');

  clearGeospatialCache('rainfall');
  assert.strictEqual(getGeospatialCache('rainfall'), undefined, 'Cache harus terhapus setelah clearGeospatialCache');
});

// 3. Test In-Flight Promise Deduplication
await itAsync('fetchGeospatialLayer menduplikasi request in-flight jika dipanggil bersamaan', async () => {
  clearGeospatialCache();
  let fetchCount = 0;

  global.fetch = async (url) => {
    fetchCount++;
    await new Promise(r => setTimeout(r, 50));
    return {
      ok: true,
      status: 200,
      json: async () => ({ type: 'FeatureCollection', features: [{ id: 'risk-1' }] })
    };
  };

  const [p1, p2] = await Promise.all([
    fetchGeospatialLayer('risk'),
    fetchGeospatialLayer('risk')
  ]);

  assert.strictEqual(fetchCount, 1, 'Dua panggilan bersamaan hanya memicu 1 kali fetch HTTP');
  assert.strictEqual(p1, p2, 'Kedua promise menghasilkan data yang sama persis');
});

// 4. Test Retry dan Backoff Logic
await itAsync('fetchDashboardData melakukan retry dengan backoff saat attempt pertama gagal', async () => {
  let attemptCount = 0;
  const attemptsTracked = [];

  global.fetch = async (url) => {
    attemptCount++;
    if (attemptCount === 1) {
      return { ok: false, status: 500 };
    }
    return {
      ok: true,
      status: 200,
      json: async () => ({ meta: { test: true }, sources: {}, analytics: {} })
    };
  };

  const result = await fetchDashboardData({
    maxAttempts: 3,
    backoffBaseMs: 10, // kecilkan backoff untuk unit test cepat
    onAttempt: (att) => attemptsTracked.push(att)
  });

  assert.strictEqual(attemptCount, 2, 'Harus sukses pada percobaan ke-2');
  assert.deepStrictEqual(attemptsTracked, [1, 2], 'Callback onAttempt harus merekam attempt 1 dan 2');
  assert.strictEqual(result.meta.test, true);
});

// 5. Test Maximum Attempts Exceeded
await itAsync('fetchDashboardData melempar error saat seluruh attempt gagal', async () => {
  let attemptCount = 0;

  global.fetch = async (url) => {
    attemptCount++;
    return { ok: false, status: 503 };
  };

  let caughtError = null;
  try {
    await fetchDashboardData({ maxAttempts: 2, backoffBaseMs: 10 });
  } catch (err) {
    caughtError = err;
  }

  assert(caughtError !== null, 'Harus melempar error');
  assert.strictEqual(attemptCount, 2, 'Harus mencoba sebanyak maxAttempts');
  assert.match(caughtError.message, /HTTP 503/);
});

// 6. Test checkSyncCycleStatus
await itAsync('checkSyncCycleStatus mengembalikan meta.sync_cycle dengan aman', async () => {
  global.fetch = async () => ({
    ok: true,
    status: 200,
    json: async () => ({ meta: { sync_cycle: { status: 'COMPLETED' } } })
  });

  const syncStatus = await checkSyncCycleStatus();
  assert.deepStrictEqual(syncStatus, { status: 'COMPLETED' });

  // Error case fallback to null
  global.fetch = async () => { throw new Error('Network error'); };
  const fallbackStatus = await checkSyncCycleStatus();
  assert.strictEqual(fallbackStatus, null);
});

// Restore original fetch
global.fetch = originalFetch;

console.log(`\n${'═'.repeat(66)}`);
console.log(`  HASIL PENGUJIAN dashboardApi.js: ${passed} PASS, ${failed} FAIL`);
console.log(`${'═'.repeat(66)}\n`);

if (failed > 0) {
  process.exit(1);
}
