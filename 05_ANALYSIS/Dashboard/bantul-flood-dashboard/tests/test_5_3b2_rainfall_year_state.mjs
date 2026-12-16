/**
 * test_5_3b2_rainfall_year_state.mjs
 * Regresi Tahap 5.3B2: konsistensi filter tahun curah hujan dan empty-state.
 *
 * Tahun yang tidak memiliki data curah hujan HARUS tetap terpilih (tidak
 * diam-diam jatuh ke 'all' atau tahun lain), sehingga halaman dapat
 * menampilkan empty-state yang informatif.
 */

import assert from 'node:assert';
import {
  resolveRainfallYearState,
  syncRainfallYearFromGlobal,
  findAreaEstimate,
  resolveIdwDisplayYear
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Rainfall Year State & Empty-State (Tahap 5.3B2)');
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

const YEARS_2021_2025 = ['2021', '2022', '2023', '2024', '2025'];

it('1. Tahun 2025 tersedia dan tetap tampil normal', () => {
  const state = resolveRainfallYearState('2025', YEARS_2021_2025);
  assert.strictEqual(state.selected, '2025');
  assert.strictEqual(state.isUnavailable, false);
  assert.deepStrictEqual(state.options, YEARS_2021_2025);
});

it('2. Tahun 2026 dipilih tetapi belum ada data → tetap 2026 + empty-state', () => {
  const state = resolveRainfallYearState('2026', YEARS_2021_2025);
  assert.strictEqual(state.selected, '2026', 'Tahun terpilih tidak boleh diubah menjadi all');
  assert.strictEqual(state.isUnavailable, true);
  assert(state.options.includes('2026'), 'Chip tahun terpilih harus tetap muncul');
  assert.deepStrictEqual(state.available, YEARS_2021_2025);
});

it('3. Tahun 2026 memiliki data parsial → hanya 2026 yang dianggap tersedia', () => {
  const state = resolveRainfallYearState('2026', [...YEARS_2021_2025, '2026']);
  assert.strictEqual(state.selected, '2026');
  assert.strictEqual(state.isUnavailable, false);
  assert.strictEqual(state.options.filter((y) => y === '2026').length, 1, 'Tidak boleh duplikat');
});

it('4. Pilihan all menampilkan seluruh tahun yang tersedia', () => {
  const state = resolveRainfallYearState('all', YEARS_2021_2025);
  assert.strictEqual(state.selected, 'all');
  assert.strictEqual(state.isUnavailable, false);
  assert.deepStrictEqual(state.options, YEARS_2021_2025);
});

it('5. Perubahan filter global tidak memicu fallback diam-diam', () => {
  assert.strictEqual(syncRainfallYearFromGlobal('2026'), '2026');
  assert.strictEqual(syncRainfallYearFromGlobal(2026), '2026');
  assert.strictEqual(syncRainfallYearFromGlobal('all'), 'all');
  assert.strictEqual(syncRainfallYearFromGlobal(null), 'all');
  assert.strictEqual(syncRainfallYearFromGlobal(undefined), 'all');

  // Tahun global yang tidak ada di data hujan tetap diteruskan ke state lokal.
  const state = resolveRainfallYearState(syncRainfallYearFromGlobal('2026'), YEARS_2021_2025);
  assert.strictEqual(state.selected, '2026');
  assert.strictEqual(state.isUnavailable, true);
});

it('6. Tidak ada regresi pada panel IDW hasil 5.3B1', () => {
  const estimates = [
    { tingkat_wilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2025', curah_hujan_estimasi_mm: 2100 },
    { tingkat_wilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2026', curah_hujan_estimasi_mm: 2300 }
  ];
  const sources = { areaRainfallEstimates: estimates };

  assert.strictEqual(resolveIdwDisplayYear({}, sources, '2025'), '2025');
  assert.strictEqual(resolveIdwDisplayYear({}, sources, '2026'), '2026');
  assert.strictEqual(resolveIdwDisplayYear({}, sources, '2027'), '');
  assert.strictEqual(findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2026' }).curah_hujan_estimasi_mm, 2300);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN YEAR STATE: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
