/**
 * test_frontend_utils.mjs
 * Unit test integritas untuk modul utils:
 * - resources/js/utils/formatters.js
 * - resources/js/utils/riskCalculators.js
 */

import assert from 'node:assert';
import {
  normKey,
  formatNumber,
  formatDate,
  formatPercentage,
  MONTH_NAMES
} from '../resources/js/utils/formatters.js';

import {
  AVAILABLE_RISK_CATEGORIES,
  getRiskCategory,
  getRiskScore,
  getRiskBadgeClass,
  getRiskColor,
  getRiskStrokeColor
} from '../resources/js/utils/riskCalculators.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Frontend Utils Integrity (Tahap 0)');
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

// ─────────────────────────────────────────────────────────────────────────────
// 1. Tests for formatters.js
// ─────────────────────────────────────────────────────────────────────────────
it('normKey: mengubah huruf kapital menjadi kecil dan membuang semua spasi', () => {
  assert.strictEqual(normKey('  Bantul Kota  '), 'bantulkota');
  assert.strictEqual(normKey('Kecamatan Bangun Tapan'), 'kecamatanbanguntapan');
  assert.strictEqual(normKey(null), '');
  assert.strictEqual(normKey(undefined), '');
  assert.strictEqual(normKey(123), '123');
});

it('formatNumber: memformat angka ke standar lokal Indonesia', () => {
  assert.strictEqual(formatNumber(1234567.89, 2), '1.234.567,89');
  assert.strictEqual(formatNumber(1000, 0), '1.000');
  assert.strictEqual(formatNumber(0, 1), '0,0');
  assert.strictEqual(formatNumber(null), '-');
  assert.strictEqual(formatNumber(undefined), '-');
  assert.strictEqual(formatNumber('abc'), '-');
});

it('formatDate: memformat ISO date string ke bahasa Indonesia', () => {
  const formatted = formatDate('2026-09-30T10:00:00Z');
  assert(formatted.includes('September') && formatted.includes('2026'));
  assert.strictEqual(formatDate(null), 'Waktu pembaruan belum diketahui');
  assert.strictEqual(formatDate('invalid-date'), 'Waktu pembaruan belum diketahui');
});

it('formatPercentage: menghitung persentase secara aman dengan koma desimal', () => {
  assert.strictEqual(formatPercentage(50, 200, 1), '25,0');
  assert.strictEqual(formatPercentage(1, 3, 2), '33,33');
  assert.strictEqual(formatPercentage(0, 0, 1), '0,0');
  assert.strictEqual(formatPercentage(10, null, 1), '0,0');
});

it('MONTH_NAMES: memuat 12 nama bulan bahasa Indonesia', () => {
  assert.strictEqual(MONTH_NAMES.length, 12);
  assert.strictEqual(MONTH_NAMES[0], 'Januari');
  assert.strictEqual(MONTH_NAMES[11], 'Desember');
});

// ─────────────────────────────────────────────────────────────────────────────
// 2. Tests for riskCalculators.js
// ─────────────────────────────────────────────────────────────────────────────
it('AVAILABLE_RISK_CATEGORIES: memuat 3 kategori risiko resmi (Tinggi, Sedang, Rendah)', () => {
  assert.strictEqual(AVAILABLE_RISK_CATEGORIES.length, 3);
  assert.deepStrictEqual(AVAILABLE_RISK_CATEGORIES.map(c => c.id), ['Tinggi', 'Sedang', 'Rendah']);
});

it('getRiskCategory: klasifikasi TRISK & Skor sesuai aturan baku', () => {
  // Tinggi jika skor >= 3 atau trisk >= 5
  assert.strictEqual(getRiskCategory({ skor_trisk: 3, trisk: 2 }), 'Tinggi');
  assert.strictEqual(getRiskCategory({ skor_trisk: 1, trisk: 5 }), 'Tinggi');
  assert.strictEqual(getRiskCategory({ skor_trisk: 4, trisk: 6 }), 'Tinggi');

  // Sedang jika skor === 2 atau trisk === 4
  assert.strictEqual(getRiskCategory({ skor_trisk: 2, trisk: 3 }), 'Sedang');
  assert.strictEqual(getRiskCategory({ skor_trisk: 1, trisk: 4 }), 'Sedang');

  // Rendah untuk selain kondisi di atas
  assert.strictEqual(getRiskCategory({ skor_trisk: 1, trisk: 2 }), 'Rendah');
  assert.strictEqual(getRiskCategory({ skor_trisk: 1, trisk: 3 }), 'Rendah');
  assert.strictEqual(getRiskCategory(null), 'Rendah');
});

it('getRiskScore: mengembalikan skor 1, 2, atau 3', () => {
  assert.strictEqual(getRiskScore({ skor_trisk: 3 }), 3);
  assert.strictEqual(getRiskScore({ skor_trisk: 2 }), 2);
  assert.strictEqual(getRiskScore({ skor_trisk: 1 }), 1);
  assert.strictEqual(getRiskScore({ trisk: 6 }), 3);
  assert.strictEqual(getRiskScore({ trisk: 4 }), 2);
  assert.strictEqual(getRiskScore({ trisk: 2 }), 1);
  assert.strictEqual(getRiskScore(null), 1);
});

it('getRiskBadgeClass: mengembalikan class CSS badge yang tepat', () => {
  assert.strictEqual(getRiskBadgeClass(3), 'badge-risk-high');
  assert.strictEqual(getRiskBadgeClass('Tinggi'), 'badge-risk-high');
  assert.strictEqual(getRiskBadgeClass(2), 'badge-risk-medium');
  assert.strictEqual(getRiskBadgeClass('Sedang'), 'badge-risk-medium');
  assert.strictEqual(getRiskBadgeClass(1), 'badge-risk-verylow');
  assert.strictEqual(getRiskBadgeClass('Rendah'), 'badge-risk-verylow');
});

it('getRiskColor & getRiskStrokeColor: mengembalikan kode heksadesimal baku', () => {
  assert.strictEqual(getRiskColor('Tinggi'), '#E53935');
  assert.strictEqual(getRiskColor('Sedang'), '#FB8C00');
  assert.strictEqual(getRiskColor('Rendah'), '#FDD835');

  assert.strictEqual(getRiskStrokeColor('Tinggi'), '#7F1D1D');
  assert.strictEqual(getRiskStrokeColor('Sedang'), '#C2410C');
  assert.strictEqual(getRiskStrokeColor('Rendah'), '#B45309');
});

console.log(`\n══════════════════════════════════════════════════════════════════`);
console.log(`  HASIL PENGUJIAN UTILS: ${passed} PASS, ${failed} FAIL`);
console.log(`══════════════════════════════════════════════════════════════════\n`);

if (failed > 0) {
  process.exit(1);
}
