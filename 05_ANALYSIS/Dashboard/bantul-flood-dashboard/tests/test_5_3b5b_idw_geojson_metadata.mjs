/**
 * test_5_3b5b_idw_geojson_metadata.mjs
 * Regresi Tahap 5.3B5B: metadata IDW dan ketersediaan berkas GeoJSON.
 */

import assert from 'node:assert';
import { getIdwLayerAvailability } from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: IDW GeoJSON Metadata (Tahap 5.3B5B)');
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

it('FULL tersedia: metadata dan berkas tahun sama', () => {
  const s = getIdwLayerAvailability({
    layers: { rainfall: { period: '2025', yearStatus: 'FULL', available: true, geojsonPeriod: '2025' } }
  });
  assert.strictEqual(s.year, '2025');
  assert.strictEqual(s.status, 'FULL');
  assert.strictEqual(s.geojsonPeriod, '2025');
  assert.strictEqual(s.available, true);
  assert.strictEqual(s.reason, '');
});

it('PARTIAL tersedia: status parsial tetap dikenali', () => {
  const s = getIdwLayerAvailability({
    layers: { rainfall: { period: '2026', yearStatus: 'PARTIAL', available: true, geojsonPeriod: '2026' } }
  });
  assert.strictEqual(s.year, '2026');
  assert.strictEqual(s.status, 'PARTIAL');
  assert.strictEqual(s.available, true);
});

it('Mismatch: tahun metadata berbeda dari berkas → tidak tersedia + alasan', () => {
  const s = getIdwLayerAvailability({
    layers: { rainfall: { period: '2025', yearStatus: 'FULL', available: false, geojsonPeriod: null } }
  });
  assert.strictEqual(s.year, '2025');
  assert.strictEqual(s.available, false);
  assert.match(s.reason, /2025/);
  assert.match(s.reason, /tidak/i);
});

it('Tanpa data IDW → empty-state', () => {
  const s = getIdwLayerAvailability({ layers: { rainfall: { period: 'Belum tersedia' } } });
  assert.strictEqual(s.year, '');
  assert.strictEqual(s.status, '');
  assert.strictEqual(s.available, false);
  assert.match(s.reason, /belum tersedia/i);
});

it('Kompatibilitas metadata lama tanpa flag available: tahun valid dianggap tersedia', () => {
  const s = getIdwLayerAvailability({
    layers: { rainfall: { period: '2025', yearStatus: 'FULL' } }
  });
  assert.strictEqual(s.available, true);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN GEOJSON METADATA: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
