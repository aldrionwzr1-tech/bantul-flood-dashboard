/**
 * test_5_3b5c_year_classification.mjs
 * Regresi Tahap 5.3B5C: konsistensi klasifikasi FULL/PARTIAL di frontend.
 */

import assert from 'node:assert';
import {
  getAnnualYearStatusMap,
  getPeakAnnualRainfall
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Year Classification (Tahap 5.3B5C)');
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

it('status map membaca FULL/PARTIAL dari kontrak API', () => {
  const map = getAnnualYearStatusMap({
    annual: [
      { tahun: '2025', year_status: 'PARTIAL' },
      { tahun: '2024', year_status: 'FULL' },
      { tahun: '2026', year_status: 'partial' }
    ]
  });
  assert.strictEqual(map.get('2025'), 'PARTIAL');
  assert.strictEqual(map.get('2024'), 'FULL');
  assert.strictEqual(map.get('2026'), 'PARTIAL');
});

it('tahun parsial dengan nilai lebih tinggi tidak menjadi puncak', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2024', rata_rata_mm: '2000', year_status: 'FULL' },
      { tahun: '2026', rata_rata_mm: '9000', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2024');
  assert.strictEqual(peak.is_partial, false);
});

it('tahun penuh tetap dapat menjadi puncak', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2024', rata_rata_mm: '2500', year_status: 'FULL' },
      { tahun: '2025', rata_rata_mm: '2100', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2024');
});

it('semua tahun parsial → puncak diberi label parsial', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2025', rata_rata_mm: '2100', year_status: 'PARTIAL' },
      { tahun: '2026', rata_rata_mm: '1900', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2025');
  assert.strictEqual(peak.is_partial, true);
});

it('data lama tanpa status tidak dianggap FULL', () => {
  const peak = getPeakAnnualRainfall({
    annual: [{ tahun: '2022', rata_rata_mm: '3098.28' }]
  });
  assert.strictEqual(peak.tahun, '2022');
  assert.strictEqual(peak.is_partial, true);
});

it('tahun tanpa status tidak dianggap FULL', () => {
  const map = getAnnualYearStatusMap({
    annual: [{ tahun: '2020', rata_rata_mm: '1200' }]
  });
  assert.strictEqual(map.get('2020'), 'UNKNOWN');
});

it('NULL tidak dihitung sebagai nol', () => {
  const peak = getPeakAnnualRainfall({
    annual: [
      { tahun: '2024', rata_rata_mm: null, year_status: 'FULL' },
      { tahun: '2025', rata_rata_mm: '2100', year_status: 'PARTIAL' }
    ]
  });
  assert.strictEqual(peak.tahun, '2025');
  assert.strictEqual(peak.is_partial, true);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN KLASIFIKASI TAHUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
