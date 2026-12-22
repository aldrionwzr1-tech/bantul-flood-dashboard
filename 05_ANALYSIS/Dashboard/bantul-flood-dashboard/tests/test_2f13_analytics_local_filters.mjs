/**
 * test_2f13_analytics_local_filters.mjs
 * Regresi Tahap 2F.13: filter lokal Analisis Data + isolasi instance/global.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { nextTick } from 'vue';
import { useAnalyticsLocalFilters } from '../resources/js/composables/useAnalyticsLocalFilters.js';
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';
import { useDashboardFilters } from '../resources/js/composables/useDashboardFilters.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Analytics Local Filters (Tahap 2F.13)');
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

const { sources } = useDashboardData();
sources.value = {
  dimWilayah: [
    { kecamatan: 'Bantul', desa: 'Trirenggo' },
    { kecamatan: 'Bantul', desa: 'Bantul' },
    { kecamatan: 'Sedayu', desa: 'Argomulyo' },
    { kecamatan: 'Sedayu', desa: 'Sedayu' }
  ]
};

const { selectedYear, selectedKapanewon, selectedKalurahan } = useDashboardFilters();
selectedYear.value = '2024';
selectedKapanewon.value = 'Bantul';
selectedKalurahan.value = 'Trirenggo';

const first = useAnalyticsLocalFilters();

it('nilai awal diambil dari filter global', () => {
  assert.strictEqual(first.tahun.value, '2024');
  assert.strictEqual(first.kapanewon.value, 'Bantul');
  assert.strictEqual(first.kalurahan.value, 'Trirenggo');
});

it('perubahan lokal tidak menulis ke state global', () => {
  first.tahun.value = '2023';
  first.kapanewon.value = 'Sedayu';

  assert.strictEqual(selectedYear.value, '2024');
  assert.strictEqual(selectedKapanewon.value, 'Bantul');
  assert.strictEqual(selectedKalurahan.value, 'Trirenggo');
});

it('perubahan global tidak memengaruhi filter lokal setelah inisialisasi', () => {
  selectedYear.value = '2020';
  selectedKapanewon.value = 'Jetis';

  assert.strictEqual(first.tahun.value, '2023');
  assert.strictEqual(first.kapanewon.value, 'Sedayu');
});

it('dua instance komponen tidak berbagi state', () => {
  const second = useAnalyticsLocalFilters();

  assert.notStrictEqual(first.tahun, second.tahun);
  assert.notStrictEqual(first.kapanewon, second.kapanewon);

  first.tahun.value = '2021';
  first.kapanewon.value = 'Pundong';

  assert.strictEqual(second.kapanewon.value, 'Jetis');
  assert.notStrictEqual(second.tahun.value, '2021');
});

await itAsync('cascading: Kalurahan tidak valid direset saat Kapanewon berubah', async () => {
  first.kalurahan.value = 'Argomulyo';
  first.kapanewon.value = 'Bantul';
  await nextTick();

  assert.deepStrictEqual(first.kalurahanOptions.value, ['Bantul', 'Trirenggo']);
  assert.strictEqual(first.kalurahan.value, 'all');
});

it('opsi Kapanewon berasal dari dimensi wilayah', () => {
  assert.deepStrictEqual(first.kapanewonOptions.value, ['Bantul', 'Sedayu']);
});

it('reset mengembalikan ketiga filter lokal', () => {
  first.tahun.value = '2022';
  first.kapanewon.value = 'Bantul';
  first.kalurahan.value = 'Bantul';

  first.reset();

  assert.strictEqual(first.tahun.value, 'all');
  assert.strictEqual(first.kapanewon.value, 'all');
  assert.strictEqual(first.kalurahan.value, 'all');
});

it('AnalyticsView memakai filter lokal dan mempertahankan pendingSettlementYear', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/AnalyticsView.vue', import.meta.url),
    'utf8'
  );

  assert.ok(! source.includes('selectedYear'));
  assert.ok(! source.includes('selectedKapanewon'));
  assert.ok(! source.includes('selectedKalurahan'));
  assert.ok(source.includes('analysisFilterYear'));
  assert.ok(source.includes('analysisFilterKapanewon'));
  assert.ok(source.includes('analysisFilterKalurahan'));
  assert.ok(source.includes('resetAnalyticsLocalFilters'));
  assert.ok(source.includes('resolvePendingSettlementYear('));
  assert.ok(source.includes('String(r.tahun) === String(pendingSettlementYear)'));
  // Tahun curah hujan observasi dan permukiman tetap terpisah.
  assert.ok(source.includes('rainYearForRegion'));
  assert.ok(source.includes('targetSetYear'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN FILTER LOKAL ANALISIS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
