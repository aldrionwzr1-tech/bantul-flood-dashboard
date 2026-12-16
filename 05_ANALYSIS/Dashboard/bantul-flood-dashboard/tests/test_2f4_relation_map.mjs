/**
 * test_2f4_relation_map.mjs
 * Regresi: peta relasi dihapus dari Analisis Data; peta Beranda tetap tersedia.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Relation Map Removal');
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

const read = (relative) => fs.readFileSync(new URL(relative, import.meta.url), 'utf8');
const analytics = read('../resources/js/pages/AnalyticsView.vue');
const home = read('../resources/js/pages/HomeView.vue');

it('container peta relasi tidak ada di template Analisis Data', () => {
  assert.ok(! analytics.includes('<div id="relation-interactive-map"'));
});

it('lifecycle peta relasi tidak lagi dipanggil', () => {
  assert.ok(! analytics.includes('onMounted(() => {'));
  assert.ok(! analytics.includes('onBeforeUnmount(() => {'));
});

it('peta Beranda tetap tersedia', () => {
  assert.ok(home.includes('<div id="district-map"></div>'));
  assert.ok(home.includes('L.map('));
});

it('dependensi peta relasi sudah dibersihkan', () => {
  for (const identifier of [
    'relationGeoJsonLayer',
    'renderRelationMap',
    'destroyRelationMap',
    'updateRelationMapSelection',
    'resetRelationMapView',
    'zoomInRelationMap',
    'zoomOutRelationMap'
  ]) {
    assert.ok(! analytics.includes(identifier), `Masih ada: ${identifier}`);
  }
  assert.ok(! analytics.includes("from 'leaflet'"));
  for (const selector of ['.relation-map-wrapper', '.relation-map-canvas', '.relation-map-controls', '.relation-map-legend', '.map-ctrl-btn', '.legend-color-dot']) {
    assert.ok(! analytics.includes(selector), `CSS masih ada: ${selector}`);
  }
});

it('klik baris tabel memilih wilayah melalui filter analisis', () => {
  const start = analytics.indexOf('function selectRelationMapRegion');
  const block = analytics.slice(start, start + 400);

  assert.ok(block.includes('analysisFilterKalurahan.value = kalurahanName'));
  assert.ok(block.includes('analysisFilterKapanewon.value = kapanewonName'));
  assert.ok(! block.includes('updateRelationMapSelection'));
  assert.ok(analytics.includes('selectRelationMapRegion(item.kalurahan, item.kapanewon)'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN PETA RELASI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
