/**
 * test_5_3b5b_idw_geojson_metadata.mjs
 * Migrasi Tahap 2H.7B: layer hujan IDW tidak lagi diekspos di frontend.
 * Perilaku "data tidak tersedia" tetap eksplisit, bukan tahun tebakan.
 */

import assert from 'node:assert';
import * as periodMetadata from '../resources/js/utils/periodMetadata.js';
import { MAP_LAYER_SOURCES } from '../resources/js/utils/dataSourceCatalog.js';
import { LAYER_SOURCE_NAMES } from '../resources/js/utils/layerSourceMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Metadata Layer Hujan (migrasi 2H.7B)');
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

it('helper ketersediaan layer IDW sudah dihapus', () => {
  assert.strictEqual(periodMetadata.getIdwLayerAvailability, undefined);
});

it('layer hujan IDW tidak ada pada katalog peta', () => {
  assert.strictEqual(MAP_LAYER_SOURCES.rainfall, undefined);
  assert.ok(MAP_LAYER_SOURCES.stations, 'Layer stasiun hujan resmi harus tetap ada.');
});

it('layer hujan IDW tidak ada pada pemetaan status sumber', () => {
  assert.strictEqual(LAYER_SOURCE_NAMES.rainfall, undefined);
  assert.ok(LAYER_SOURCE_NAMES.stations);
});

it('data tidak tersedia kembali ke fallback eksplisit, bukan tahun tebakan', () => {
  assert.strictEqual(periodMetadata.getLatestYear([], ''), '');
  assert.strictEqual(periodMetadata.formatPeriodRange([], 'Belum tersedia'), 'Belum tersedia');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN METADATA LAYER HUJAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
