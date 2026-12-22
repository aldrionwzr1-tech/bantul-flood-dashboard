/**
 * test_2h2_rainfall_idw_removed.mjs
 * Regresi: IDW dihapus dari halaman Curah Hujan, observasi resmi tetap.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Rainfall IDW Removal (2H.2)');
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

const rainfall = fs.readFileSync(new URL('../resources/js/pages/RainfallView.vue', import.meta.url), 'utf8');

it('tidak ada lagi penggunaan IDW di halaman Curah Hujan', () => {
  assert.deepStrictEqual(rainfall.match(/\bidw|IDW/gi) ?? [], []);
  assert.ok(! rainfall.includes('areaRainfallEstimates'));
  assert.ok(! rainfall.includes('findAreaEstimate'));
});

it('panel estimasi IDW dan SourceMeta-nya hilang', () => {
  assert.ok(! rainfall.includes('Estimasi Spasial IDW'));
  assert.ok(! rainfall.includes('Kelayakan interpolasi IDW'));
});

it('seluruh komponen observasi resmi dipertahankan', () => {
  assert.ok(rainfall.includes('id="rainfall-trend-chart"'));
  assert.ok(rainfall.includes('id="rainfall-station-comparison-chart"'));
  assert.ok(rainfall.includes('id="rainfall-monthly-distribution-chart"'));
  assert.ok(rainfall.includes('Tabel Perbandingan Curah Hujan Stasiun Pemantau'));
  assert.ok(rainfall.includes('extractRainfallYears'));
  assert.ok(rainfall.includes('rainfallAnalysisStats'));
});

it('filter tahun dan state observasi tetap berfungsi', () => {
  assert.ok(rainfall.includes('selectedRainfallYear'));
  assert.ok(rainfall.includes('rainfallYearState'));
  assert.ok(rainfall.includes('availableRainfallYears'));
  assert.ok(rainfall.includes('v-for="yr in [\'all\', ...rainfallYearState.options]"'));
});

it('nilai kosong tetap tidak tersedia, bukan nol', () => {
  assert.ok(rainfall.includes("if (raw === null || raw === undefined || raw === '') {"));
  assert.ok(rainfall.includes('return Number.isFinite(num) ? num : null;'));
  assert.ok(rainfall.includes("=== 'tidakada'"));
  assert.ok(rainfall.includes('Data tidak tersedia'));
  assert.ok(! /curah_hujan_mm[^\n]*\|\|\s*0/.test(rainfall));
});

it('panel Portal HTML (bukan IDW) tetap dipertahankan', () => {
  assert.ok(rainfall.includes('portalIsAvailable'));
  assert.ok(rainfall.includes('Data Portal HTML'));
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
console.log(`  HASIL PENGUJIAN IDW CURAH HUJAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
