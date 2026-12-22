/**
 * test_2h7a_frontend_idw_dependencies_removed.mjs
 * Regresi: frontend tidak lagi mengonsumsi metadata IDW; layer stasiun tetap.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { MAP_LAYER_SOURCES } from '../resources/js/utils/dataSourceCatalog.js';
import { LAYER_SOURCE_NAMES } from '../resources/js/utils/layerSourceMetadata.js';
import { extractAllAvailableYears } from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Frontend IDW Dependency Removal (2H.7A)');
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

it('selector tahun global mengabaikan areaRainfallEstimates', () => {
  const years = extractAllAvailableYears(
    {
      areaRainfallEstimates: [{ tahun: 2099 }],
      rainfallRecords: [{ tahun: 2025, curah_hujan_mm: 100 }]
    },
    {},
    {}
  );

  assert.ok(years.includes('2025'));
  assert.ok(! years.includes('2099'), 'Tahun IDW tidak boleh masuk selector.');
});

it('katalog layer memuat layer resmi termasuk observasi curah hujan Kalurahan', () => {
  assert.deepStrictEqual(Object.keys(MAP_LAYER_SOURCES).sort(), ['hujan_kalurahan', 'risk', 'settlement', 'stations']);
  assert.deepStrictEqual(Object.keys(LAYER_SOURCE_NAMES).sort(), ['hujan_kalurahan', 'risk', 'settlement', 'stations']);
  assert.ok(MAP_LAYER_SOURCES.stations, 'Layer stasiun hujan harus dipertahankan.');
  assert.ok(MAP_LAYER_SOURCES.hujan_kalurahan, 'Layer observasi curah hujan Kalurahan harus terdaftar.');
});

it('composable peta tidak memuat layer hujan IDW', () => {
  const source = read('../resources/js/composables/useMapLayers.js');
  assert.deepStrictEqual(source.match(/\bidw|IDW/gi) ?? [], []);
  assert.ok(! /areaRainfallEstimates|getIdw|resolveIdwDisplayYear/.test(source));
  assert.strictEqual((source.match(/key: '[a-z_]+'/g) ?? []).length, 4);
});

const productionFiles = [
  '../resources/js/utils/periodMetadata.js',
  '../resources/js/composables/useMapLayers.js',
  '../resources/js/utils/dataSourceCatalog.js',
  '../resources/js/utils/layerSourceMetadata.js',
  '../resources/js/components/DashboardApp.vue'
];

it('file produksi tidak mengimpor helper IDW', () => {
  for (const file of productionFiles) {
    const source = read(file);
    if (file.endsWith('periodMetadata.js')) continue; // definisi helper legacy
    assert.ok(! /getIdw|resolveIdwDisplayYear/.test(source), `Masih memakai helper IDW: ${file}`);
  }
});

it('DashboardApp tidak menambah tahun dari estimasi IDW', () => {
  const source = read('../resources/js/components/DashboardApp.vue');
  assert.ok(! source.includes('areaRainfallEstimates'));
});

it('fixture dan arsip IDW tidak dihapus', () => {
  const fixture = read('./fixtures/testing-dataset.json');
  assert.ok(fixture.includes('"fact_curah_hujan_interpolasi"'));

  const archiveFile = new URL('../storage/app/geospatial/rainfall_area_estimates.json', import.meta.url);
  assert.ok(fs.existsSync(archiveFile), 'Arsip estimasi area tidak boleh dihapus.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN DEPENDENSI IDW FRONTEND: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
