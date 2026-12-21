/**
 * test_2g22_layer_status.mjs
 * Regresi: status/waktu pembaruan per layer peta Beranda dari metadata masing-masing sumber.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { LAYER_SOURCE_NAMES, summarizeLayerSources } from '../resources/js/utils/layerSourceMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Per-layer Update Status (2G.22)');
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

const dataSources = [
  { source_name: 'Satu Data Bantul - Curah Hujan', status: 'SUCCESS', last_success: '2026-12-12 10:00:00' },
  { source_name: 'WFS Geoportal - Risiko Banjir', status: 'PARTIAL', last_success: '2026-12-12 09:30:00' },
  { source_name: 'WFS Geoportal - Permukiman Rawan (Kalurahan)', status: 'SUCCESS', last_success: '2026-12-12 09:00:00' },
  { source_name: 'WFS Geoportal - Permukiman Rawan (Kapanewon)', status: 'NO_SYNC_LOG' },
  { source_name: 'WFS Geoportal - Stasiun Hujan Spasial', status: 'NO_SYNC_LOG' },
  { source_name: 'Interpolasi IDW (turunan)', status: 'SUCCESS', last_success: '2026-12-12 11:00:00' }
];

it('tiga layer resmi memiliki pemetaan sumber', () => {
  assert.deepStrictEqual(Object.keys(LAYER_SOURCE_NAMES).sort(), ['risk', 'settlement', 'stations']);
});

it('setiap layer memakai status dan waktu sumbernya sendiri', () => {
  const risk = summarizeLayerSources(dataSources, 'risk');
  assert.strictEqual(risk.status, 'PARTIAL');
  assert.strictEqual(risk.lastSync, '2026-12-12 09:30:00');

  // Layer IDW tidak lagi dipetakan/ditampilkan.
  assert.strictEqual(summarizeLayerSources(dataSources, 'rainfall').hasSource, false);

  const stations = summarizeLayerSources(dataSources, 'stations');
  assert.strictEqual(stations.status, 'NO_SYNC_LOG');
  assert.strictEqual(stations.lastSync, null);
  assert.strictEqual(stations.hasSource, true);
});

it('satu sumber sukses tidak membuat layer lain dianggap sukses', () => {
  const stations = summarizeLayerSources(dataSources, 'stations');
  const risk = summarizeLayerSources(dataSources, 'risk');

  assert.strictEqual(risk.status, 'PARTIAL');
  assert.notStrictEqual(stations.status, risk.status);
});

it('layer permukiman menggabungkan dua layer WFS', () => {
  const settlement = summarizeLayerSources(dataSources, 'settlement');

  assert.deepStrictEqual(settlement.statuses.sort(), ['NO_SYNC_LOG', 'SUCCESS']);
  assert.strictEqual(settlement.lastSync, '2026-12-12 09:00:00');
  assert.strictEqual(settlement.sourceNames.length, 2);
});

it('metadata kosong aman', () => {
  const empty = summarizeLayerSources([], 'risk');
  assert.strictEqual(empty.hasSource, false);
  assert.strictEqual(empty.status, '');
  assert.strictEqual(empty.lastSync, null);
});

it('useMapLayers dan chip Beranda memakai metadata per layer', () => {
  const composable = fs.readFileSync(new URL('../resources/js/composables/useMapLayers.js', import.meta.url), 'utf8');
  const home = fs.readFileSync(new URL('../resources/js/pages/HomeView.vue', import.meta.url), 'utf8');

  assert.ok(composable.includes("import { summarizeLayerSources } from '../utils/layerSourceMetadata.js';"));
  assert.ok(composable.includes('summarizeLayerSources(meta.value?.dataSources ?? [], def.key)'));
  assert.ok(composable.includes('syncStatus: sync.status || null'));
  assert.ok(home.includes('layer.syncStatus'));
  assert.ok(home.includes('layer.lastUpdated'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN STATUS LAYER: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
