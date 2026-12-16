/**
 * test_2e_scope_regressions.mjs
 * Regresi Tahap 2E untuk dua error scope:
 * 1. settlementKap tidak dideklarasikan di integratedTableList (AnalyticsView).
 * 2. stationMonthlyCoverage diakses tanpa .value di kode script (GeospatialView).
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { findSettlementRow } from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Scope Regressions (Tahap 2E)');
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

function read(relative) {
  return fs.readFileSync(new URL(relative, import.meta.url), 'utf8');
}

function computedBlock(source, marker) {
  const start = source.indexOf(marker);
  if (start < 0) return '';
  const rest = source.slice(start + marker.length);
  const next = rest.search(/\nconst [A-Za-z0-9_]+ = computed\(/);
  return rest.slice(0, next >= 0 ? next : rest.length);
}

const analytics = read('../resources/js/pages/AnalyticsView.vue');
const geospatial = read('../resources/js/pages/GeospatialView.vue');

it('integratedTableList mendeklarasikan settlementKap sebelum dipakai', () => {
  const block = computedBlock(analytics, 'const integratedTableList = computed(');
  assert.ok(block.length > 0, 'Blok integratedTableList tidak ditemukan.');
  assert.ok(block.includes('const settlementKap = sources.value.settlementKapanewonLong ?? [];'), 'Deklarasi settlementKap hilang.');
  assert.ok(
    block.indexOf('const settlementKap =') < block.indexOf('findSettlementRow(settlementKap'),
    'Deklarasi harus berada sebelum pemakaian.'
  );
});

it('regionInsightData tetap memiliki deklarasi settlementKap sendiri', () => {
  const block = computedBlock(analytics, 'const regionInsightData = computed(');
  assert.ok(block.includes('const settlementKap ='));
});

it('findSettlementRow berjalan untuk data lengkap dan kosong', () => {
  const rows = [{ tahun: '2024', wilayah: 'Bantul', luas_permukiman_raw: '10.5' }];
  assert.ok(findSettlementRow(rows, { tahun: '2024', wilayah: 'Bantul' }));
  assert.strictEqual(findSettlementRow([], { tahun: '2024', wilayah: 'Bantul' }), null);
  assert.strictEqual(findSettlementRow(undefined, { tahun: '2024', wilayah: 'Bantul' }), null);
});

it('tidak ada akses stationMonthlyCoverage tanpa .value di script', () => {
  const script = geospatial.slice(geospatial.indexOf('<script setup>'), geospatial.indexOf('</script>'));
  const bareMatches = script.match(/stationMonthlyCoverage\.(?!value)/g) ?? [];
  assert.strictEqual(bareMatches.length, 0, `Ditemukan ${bareMatches.length} akses tanpa .value.`);
  assert.ok(script.includes('stationMonthlyCoverage.value.complete.length'));
  assert.ok(script.includes('stationMonthlyCoverage.value.partial.map'));
});

it('template tetap memakai auto-unwrap (tanpa .value)', () => {
  const template = geospatial.slice(geospatial.indexOf('<template>'));
  const matches = template.match(/stationMonthlyCoverage\.[a-zA-Z]+/g) ?? [];
  assert.ok(matches.length > 0, 'Template masih memakai stationMonthlyCoverage.');
  assert.ok(
    matches.every((match) => ! match.startsWith('stationMonthlyCoverage.value')),
    'Template tidak boleh memakai .value.'
  );
});

it('ringkasan coverage aman untuk lengkap, sebagian, dan kosong', () => {
  const render = (coverage) =>
    `${coverage.complete.length} Tuntas · ${coverage.partial.length} Sebagian`;

  assert.strictEqual(render({ complete: [1, 2], partial: [] }), '2 Tuntas · 0 Sebagian');
  assert.strictEqual(render({ complete: [1], partial: [2, 3] }), '1 Tuntas · 2 Sebagian');
  assert.strictEqual(render({ complete: [], partial: [] }), '0 Tuntas · 0 Sebagian');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN SCOPE: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
