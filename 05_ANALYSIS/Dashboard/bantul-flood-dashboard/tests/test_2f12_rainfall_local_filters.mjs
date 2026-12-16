/**
 * test_2f12_rainfall_local_filters.mjs
 * Regresi Tahap 2F.12: filter wilayah lokal halaman Curah Hujan.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { nextTick } from 'vue';
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';
import { useDashboardFilters } from '../resources/js/composables/useDashboardFilters.js';
import { useRainfallLocalFilters } from '../resources/js/composables/useRainfallLocalFilters.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Rainfall Local Filters (Tahap 2F.12)');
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

// Siapkan data dimensi & filter global SEBELUM inisialisasi pertama.
const { sources } = useDashboardData();
sources.value = {
  dimWilayah: [
    { kecamatan: 'Bantul', desa: 'Trirenggo' },
    { kecamatan: 'Bantul', desa: 'Bantul' },
    { kecamatan: 'Sedayu', desa: 'Argomulyo' },
    { kecamatan: 'Sedayu', desa: 'Sedayu' }
  ]
};
const { selectedKapanewon, selectedKalurahan } = useDashboardFilters();
selectedKapanewon.value = 'Bantul';
selectedKalurahan.value = 'Trirenggo';

const local = useRainfallLocalFilters();

it('nilai awal diambil dari filter global saat pertama dibuka', () => {
  assert.strictEqual(local.kapanewon.value, 'Bantul');
  assert.strictEqual(local.kalurahan.value, 'Trirenggo');
});

it('setelah inisialisasi, perubahan global tidak memengaruhi filter lokal', () => {
  selectedKapanewon.value = 'Sedayu';
  selectedKalurahan.value = 'Sedayu';

  assert.strictEqual(local.kapanewon.value, 'Bantul');
  assert.strictEqual(local.kalurahan.value, 'Trirenggo');
});

it('opsi wilayah mengikuti data dimensi dan Kapanewon terpilih', () => {
  assert.deepStrictEqual(local.kapanewonOptions.value, ['Bantul', 'Sedayu']);
  // Kapanewon awal = Bantul → hanya Kalurahan di Bantul.
  assert.deepStrictEqual(local.kalurahanOptions.value, ['Bantul', 'Trirenggo']);
});

await itAsync('cascading: Kalurahan yang tidak valid direset saat Kapanewon berubah', async () => {
  local.kalurahan.value = 'Trirenggo';
  local.kapanewon.value = 'Sedayu';
  await nextTick();

  assert.deepStrictEqual(local.kalurahanOptions.value, ['Argomulyo', 'Sedayu']);
  assert.strictEqual(local.kalurahan.value, 'all');
});

it('reset mengembalikan kedua filter ke all', () => {
  local.kapanewon.value = 'Bantul';
  local.kalurahan.value = 'Bantul';

  local.reset();

  assert.strictEqual(local.kapanewon.value, 'all');
  assert.strictEqual(local.kalurahan.value, 'all');
});

it('RainfallView memakai filter lokal dan mempertahankan filter tahun', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/RainfallView.vue', import.meta.url),
    'utf8'
  );

  assert.ok(! source.includes('selectedKapanewon'));
  assert.ok(! source.includes('selectedKalurahan'));
  assert.ok(! source.includes('activeRegionName'));
  assert.ok(source.includes('rainfallFilterKapanewon'));
  assert.ok(source.includes('rainfallFilterKalurahan'));
  assert.ok(source.includes('rainfallKapanewonOptions'));
  assert.ok(source.includes('rainfallKalurahanOptions'));
  assert.ok(source.includes('resetRainfallLocalFilters'));
  assert.ok(source.includes('selectedRainfallYear'));
  assert.ok(source.includes('aria-label="Filter Kapanewon Curah Hujan"'));
  assert.ok(source.includes('aria-label="Filter Kalurahan Curah Hujan"'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN FILTER LOKAL CURAH HUJAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
