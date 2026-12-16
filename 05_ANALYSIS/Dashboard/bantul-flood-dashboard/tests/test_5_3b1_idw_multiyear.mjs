/**
 * test_5_3b1_idw_multiyear.mjs
 * Regresi Tahap 5.3B1: pemilihan tahun IDW multi-tahun.
 *
 * Memastikan nilai IDW selalu diambil untuk pasangan wilayah + tahun yang eksplisit,
 * dan tidak pernah jatuh ke baris tahun lain (mis. 2025 ditampilkan saat 2026 dipilih).
 */

import assert from 'node:assert';
import {
  extractIdwYears,
  findAreaEstimate,
  resolveIdwDisplayYear
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: IDW Multi-Tahun (Tahap 5.3B1)');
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

const estimates = [
  { tingkat_wilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2025', curah_hujan_estimasi_mm: 2100 },
  { tingkat_wilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2026', curah_hujan_estimasi_mm: 2300 },
  { tingkat_wilayah: 'KALURAHAN', wilayah: 'Bantul', tahun: '2025', curah_hujan_estimasi_mm: 2000 },
  { tingkat_wilayah: 'KALURAHAN', wilayah: 'Bantul', tahun: '2026', curah_hujan_estimasi_mm: 2200 }
];

it('extractIdwYears: mendaftar seluruh tahun tersedia (riwayat dipertahankan)', () => {
  assert.deepStrictEqual(extractIdwYears({ areaRainfallEstimates: estimates }), ['2025', '2026']);
  assert.deepStrictEqual(extractIdwYears({}), []);
});

it('2025 dipilih → nilai 2025 (bukan 2026)', () => {
  const row = findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2025' });
  assert.strictEqual(row.curah_hujan_estimasi_mm, 2100);
});

it('2026 dipilih → nilai 2026 (bukan 2025)', () => {
  const row = findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2026' });
  assert.strictEqual(row.curah_hujan_estimasi_mm, 2300);
});

it('tahun tidak tersedia → null, tidak jatuh ke tahun lain', () => {
  assert.strictEqual(findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2027' }), null);
});

it('tahun kosong/undefined → null (tidak menebak tahun)', () => {
  assert.strictEqual(findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '' }), null);
  assert.strictEqual(findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul' }), null);
});

it('wilayah/tingkat berbeda → null', () => {
  assert.strictEqual(findAreaEstimate(estimates, { tingkatWilayah: 'KAPANEWON', wilayah: 'Sedayu', tahun: '2026' }), null);
  assert.strictEqual(findAreaEstimate(estimates, { tingkatWilayah: 'KALURAHAN', wilayah: 'Sedayu', tahun: '2026' }), null);
});

it('data estimasi kosong → null (empty-state)', () => {
  assert.strictEqual(findAreaEstimate([], { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2026' }), null);
  assert.strictEqual(findAreaEstimate(null, { tingkatWilayah: 'KAPANEWON', wilayah: 'Bantul', tahun: '2026' }), null);
});

it('resolveIdwDisplayYear: tahun terpilih yang tersedia dihormati', () => {
  const sources = { areaRainfallEstimates: estimates };
  assert.strictEqual(resolveIdwDisplayYear({}, sources, '2025'), '2025');
  assert.strictEqual(resolveIdwDisplayYear({}, sources, '2026'), '2026');
});

it('resolveIdwDisplayYear: tahun terpilih yang tidak tersedia → kosong (bukan tahun lain)', () => {
  const sources = { areaRainfallEstimates: estimates };
  assert.strictEqual(resolveIdwDisplayYear({}, sources, '2027'), '');
});

it('resolveIdwDisplayYear: tanpa filter → metadata layer, lalu tahun terbesar', () => {
  const sources = { areaRainfallEstimates: estimates };
  assert.strictEqual(resolveIdwDisplayYear({ layers: { rainfall: { period: '2026' } } }, sources, 'all'), '2026');
  assert.strictEqual(resolveIdwDisplayYear({}, sources, 'all'), '2026');
});

it('resolveIdwDisplayYear: tanpa data dan metadata → fallback eksplisit', () => {
  assert.strictEqual(resolveIdwDisplayYear({}, {}, 'all', ''), '');
  assert.strictEqual(resolveIdwDisplayYear({}, {}, 'all', '2025'), '2025');
  assert.strictEqual(resolveIdwDisplayYear({}, {}, '2026', '2025'), '');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN IDW MULTI-TAHUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
