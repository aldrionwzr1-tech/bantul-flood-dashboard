/**
 * test_2h1_home_idw_removed.mjs
 * Regresi: IDW dihapus dari Beranda, layer stasiun resmi dipertahankan.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Home IDW Removal (2H.1)');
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

const home = fs.readFileSync(new URL('../resources/js/pages/HomeView.vue', import.meta.url), 'utf8');

it('tidak ada lagi penggunaan IDW di Beranda', () => {
  const matches = home.match(/\bidw|IDW/gi) ?? [];
  assert.strictEqual(matches.length, 0, `Masih ada: ${matches.join(', ')}`);
  assert.ok(! home.includes('rainfallLayerGroup'));
  assert.ok(! home.includes('areaRainfallEstimates'));
  assert.ok(! home.includes('homeIdwEstimate'));
  assert.ok(! home.includes('getIdwYear'));
  assert.ok(! home.includes('getIdwStationCount'));
});

it('layer peta curah hujan IDW beserta chip/metadata tidak ditampilkan', () => {
  assert.ok(home.includes('const homeLayerMetadataList = computed'));
  assert.ok(home.includes("l.key !== 'rainfall'"));
  assert.ok(home.includes('v-for="layer in homeLayerMetadataList"'));
  assert.ok(! home.includes('v-for="layer in layerMetadataList"'));
  assert.ok(! /4 Layer/.test(home));
});

it('layer 9 titik stasiun resmi WFS tetap dimuat', () => {
  assert.ok(home.includes('<div id="district-map"></div>'));
  assert.ok(home.includes("loadLayerData('stations')"));
  assert.ok(home.includes('stationLayerGroup'));
});

it('grafik tren dan statistik observasi resmi dipertahankan', () => {
  assert.ok(home.includes('id="rainfall-trend-chart"'));
  assert.ok(home.includes('extractRainfallYears'));
  assert.ok(home.includes('filterRainfallRecordsForCards'));
  assert.ok(home.includes('getValidRainfallNum'));
});

it('nilai kosong ditampilkan tidak tersedia, bukan nol', () => {
  assert.ok(home.includes("if (raw === null || raw === undefined || raw === '') return null;"));
  assert.ok(home.includes("if (String(record.status_data || '').trim().toLowerCase() === 'tidakada') return null;"));
  assert.ok(home.includes('Data Tidak Tersedia'));
  assert.ok(! /curah_hujan_mm[^\n]*\|\|\s*0/.test(home));
});

it('mesin dan jalur import IDW tetap tidak ada di kode produksi', () => {
  assert.ok(
    ! fs.existsSync(new URL('../app/Services/RainfallInterpolationService.php', import.meta.url)),
    'RainfallInterpolationService tidak boleh kembali.'
  );
  assert.ok(
    ! fs.existsSync(new URL('../app/Console/Commands/ImportIdwHistoryCommand.php', import.meta.url)),
    'ImportIdwHistoryCommand tidak boleh kembali.'
  );
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN IDW BERANDA: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
