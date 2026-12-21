/**
 * test_5_3b1_idw_multiyear.mjs
 * Migrasi Tahap 2H.9B: pengujian multi-tahun untuk data observasi resmi.
 * (Helper IDW frontend sudah dihapus.)
 */

import assert from 'node:assert';
import {
  extractRainfallYears,
  extractSettlementYears,
  formatPeriodRange,
  getLatestYear,
  getPeakAnnualRainfall,
  resolveRainfallYearState
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Multi-Tahun Observasi Resmi (migrasi 2H.9B)');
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

const sources = {
  rainfallRecords: [
    { tahun: 2021, curah_hujan_mm: 10 },
    { tahun: 2022, curah_hujan_mm: null, status_data: 'tidakada' },
    { tahun: 2025, curah_hujan_mm: 25 },
    { tahun: 2026, curah_hujan_mm: 0 }
  ]
};

it('tahun resmi hanya dari nilai yang tersedia (nol valid tetap dihitung)', () => {
  assert.deepStrictEqual(extractRainfallYears(sources, {}), ['2021', '2025', '2026']);
});

it('tahun terbaru mengikuti data resmi', () => {
  assert.strictEqual(getLatestYear(['2021', '2025', '2026']), '2026');
  assert.strictEqual(getLatestYear([], ''), '');
});

it('tahun tanpa data tetap dipilih dan menghasilkan empty-state', () => {
  const state = resolveRainfallYearState('2027', ['2021', '2025']);
  assert.strictEqual(state.selected, '2027');
  assert.strictEqual(state.isUnavailable, true);
  assert.ok(state.options.includes('2027'));
});

it('tanpa pilihan memakai seluruh tahun resmi terurut', () => {
  const state = resolveRainfallYearState('all', ['2025', '2021', '2026']);
  assert.strictEqual(state.selected, 'all');
  assert.deepStrictEqual(state.available, ['2021', '2025', '2026']);
});

it('puncak tahunan memprioritaskan tahun penuh', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2025', rata_rata_mm: '2000', year_status: 'FULL' },
      { tahun: '2026', rata_rata_mm: '9000', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2025');
});

it('permukiman dan format periode tetap aman untuk data kosong', () => {
  assert.deepStrictEqual(extractSettlementYears({}, {}, {}), []);
  assert.strictEqual(formatPeriodRange([], 'Belum tersedia'), 'Belum tersedia');
  assert.strictEqual(formatPeriodRange(['2024', '2020']), '2020–2024');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN MULTI-TAHUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
