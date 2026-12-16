/**
 * test_5_3b3_partial_year_stats.mjs
 * Regresi Tahap 5.3B3: tahun parsial tidak boleh menjadi puncak tahunan
 * setara tahun penuh pada helper frontend.
 */

import assert from 'node:assert';
import {
  extractPartialYearsFromRecords,
  getAnnualYearStatusMap,
  getPeakAnnualRainfall
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Partial Year Statistics (Tahap 5.3B3)');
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

it('tahun parsial tidak menjadi puncak saat ada tahun penuh', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2025', rata_rata_mm: '2000', year_status: 'FULL' },
      { tahun: '2026', rata_rata_mm: '5000', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2025');
  assert.strictEqual(peak.is_partial, false);
});

it('tahun penuh tetap dapat menjadi puncak', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2025', rata_rata_mm: '2000', year_status: 'FULL' },
      { tahun: '2026', rata_rata_mm: '1500', year_status: 'FULL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2025');
  assert.strictEqual(peak.is_partial, false);
});

it('jika seluruh tahun parsial, puncak diberi label parsial', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2026', rata_rata_mm: '5000', year_status: 'PARTIAL' },
      { tahun: '2027', rata_rata_mm: '3000', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2026');
  assert.strictEqual(peak.is_partial, true);
});

it('tanpa metadata status tidak dianggap FULL (konservatif)', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2022', rata_rata_mm: '3098.28' },
      { tahun: '2025', rata_rata_mm: '2195.10' }
    ]
  });
  // Tidak ada tahun FULL → fallback ke nilai tertinggi, tetapi diberi label parsial.
  assert.strictEqual(peak.tahun, '2022');
  assert.strictEqual(peak.is_partial, true);
});

it('nilai null tidak dihitung sebagai nol', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2025', rata_rata_mm: null, year_status: 'FULL' },
      { tahun: '2026', rata_rata_mm: '3000', year_status: 'PARTIAL' }
    ]
  });
  // 2025 tidak valid → tidak ada tahun penuh valid → 2026 parsial dipakai dengan label.
  assert.strictEqual(peak.tahun, '2026');
  assert.strictEqual(peak.is_partial, true);
});

it('data kosong → null (empty-state)', () => {
  assert.strictEqual(getPeakAnnualRainfall({ annual: [] }), null);
  assert.strictEqual(getPeakAnnualRainfall(null), null);
});

it('tabel kelengkapan mendeteksi record TAHUNAN dari tahun parsial', () => {
  const analytics = {
    annual: [
      { tahun: '2025', year_status: 'FULL' },
      { tahun: '2026', year_status: 'PARTIAL' }
    ]
  };
  const records = [
    { tahun: '2025', jenis_periode: 'TAHUNAN' },
    { tahun: '2026', jenis_periode: 'TAHUNAN' }
  ];
  assert.deepStrictEqual(extractPartialYearsFromRecords(records, analytics), ['2026']);
  assert.strictEqual(getAnnualYearStatusMap(analytics).get('2026'), 'PARTIAL');
});

it('tabel kelengkapan tidak menandai tahun penuh', () => {
  const analytics = { annual: [{ tahun: '2025', year_status: 'FULL' }] };
  assert.deepStrictEqual(extractPartialYearsFromRecords([{ tahun: '2025' }], analytics), []);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN STATISTIK PARSIAL: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
