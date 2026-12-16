/**
 * test_2f2_source_metadata.mjs
 * Regresi Tahap 2F.2: format metadata sumber dan cakupan pada diagram/layer.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { MAP_LAYER_SOURCES, formatSourceMeta } from '../resources/js/utils/dataSourceCatalog.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Source Metadata (Tahap 2F.2)');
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
const count = (source, needle) => source.split(needle).length - 1;

it('formatSourceMeta menghasilkan format baku', () => {
  assert.strictEqual(
    formatSourceMeta({ system: 'Satu Data Bantul (API resmi)', dataset: 'Observasi curah hujan stasiun', period: '2021–2025' }),
    'Sumber: Satu Data Bantul (API resmi) · Observasi curah hujan stasiun · 2021–2025'
  );
  assert.strictEqual(
    formatSourceMeta({ system: 'OpenStreetMap', dataset: 'Peta dasar' }),
    'Sumber: OpenStreetMap · Peta dasar'
  );
  assert.strictEqual(formatSourceMeta({}), '');
  assert.strictEqual(formatSourceMeta({ period: '' }), '');
});

it('katalog layer peta memuat empat layer dengan sistem sumber', () => {
  assert.deepStrictEqual(Object.keys(MAP_LAYER_SOURCES).sort(), ['rainfall', 'risk', 'settlement', 'stations']);
  for (const [key, meta] of Object.entries(MAP_LAYER_SOURCES)) {
    assert.ok(meta.system, `Layer ${key} harus memiliki sistem sumber.`);
    assert.ok(meta.dataset, `Layer ${key} harus memiliki dataset.`);
  }
});

it('setiap diagram memiliki SourceMeta pada halaman terkait', () => {
  const expectations = [
    ['../resources/js/pages/RainfallView.vue', 3],
    ['../resources/js/pages/FloodRiskView.vue', 3],
    ['../resources/js/pages/ExecutiveSummaryView.vue', 4],
    ['../resources/js/pages/HomeView.vue', 4],
    ['../resources/js/pages/GeospatialView.vue', 2]
  ];

  for (const [file, expected] of expectations) {
    const source = read(file);
    assert.strictEqual(count(source, '<SourceMeta'), expected, `${file} harus memiliki ${expected} SourceMeta.`);
    assert.ok(source.includes("import SourceMeta from '../components/SourceMeta.vue';"), `${file} harus mengimpor SourceMeta.`);
  }
});

it('metadata tidak memuat URL/endpoint karangan', () => {
  for (const file of [
    '../resources/js/pages/RainfallView.vue',
    '../resources/js/pages/FloodRiskView.vue',
    '../resources/js/pages/ExecutiveSummaryView.vue',
    '../resources/js/pages/HomeView.vue',
    '../resources/js/pages/GeospatialView.vue'
  ]) {
    const source = read(file);
    const blocks = source.match(/<SourceMeta[\s\S]*?\/>/g) ?? [];
    for (const block of blocks) {
      assert.ok(! /https?:\/\//i.test(block), `SourceMeta di ${file} tidak boleh memuat URL: ${block}`);
    }
  }
});

it('metadata tidak memuat label kelengkapan tahun FULL/PARTIAL', () => {
  for (const file of [
    '../resources/js/pages/RainfallView.vue',
    '../resources/js/pages/HomeView.vue',
    '../resources/js/pages/GeospatialView.vue'
  ]) {
    const blocks = read(file).match(/<SourceMeta[\s\S]*?\/>/g) ?? [];
    for (const block of blocks) {
      assert.ok(! /year_status|\(Parsial\)|FULL|PARTIAL/.test(block), `SourceMeta di ${file} memuat label kelengkapan tahun.`);
    }
  }
});

it('peta Beranda menampilkan sumber per layer', () => {
  const source = read('../resources/js/pages/HomeView.vue');
  assert.ok(source.includes('layerSourceShort(layer.key)'));
  assert.ok(source.includes('MAP_LAYER_SOURCES[key]'));
});

it('Analisis Data tidak lagi memiliki peta relasi', () => {
  const source = read('../resources/js/pages/AnalyticsView.vue');
  assert.strictEqual(count(source, '<canvas'), 0);
  assert.strictEqual(count(source, '<SourceMeta'), 0);
  assert.ok(! source.includes('<div id="relation-interactive-map"'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN METADATA SUMBER: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
