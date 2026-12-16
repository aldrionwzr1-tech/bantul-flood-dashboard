/**
 * test_5_3p14e_portal_rainfall.mjs
 * Regresi Tahap P14E: helper selector & tampilan data Portal HTML.
 */

import assert from 'node:assert';
import {
  extractAllAvailableYears,
  extractPortalRainfallYears,
  extractRainfallYears,
  summarizePortalMonths
} from '../resources/js/utils/periodMetadata.js';
import { normalizeDataSourceMetadata } from '../resources/js/utils/dataSourceMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Portal Rainfall Frontend (Tahap P14E)');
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

it('portal nonaktif/kosong tidak menghasilkan tahun fiktif', () => {
  assert.deepStrictEqual(extractPortalRainfallYears({}), []);
  assert.deepStrictEqual(extractPortalRainfallYears({ portalRainfall: { available: false, years: [2026] } }), []);
  assert.deepStrictEqual(extractPortalRainfallYears({ portalRainfall: { available: true, years: [] } }), []);
});

it('tahun portal digabung ke selector tanpa mengubah tahun resmi', () => {
  const sources = {
    portalRainfall: { available: true, years: [2026] },
    rainfallRecords: [{ tahun: 2025, curah_hujan_mm: 100 }]
  };

  assert.deepStrictEqual(extractRainfallYears(sources, {}), ['2025']);

  const all = extractAllAvailableYears(sources, {}, {});
  assert.ok(all.includes('2026'));
  assert.ok(all.includes('2025'));
});

it('ringkasan bulan membedakan missing dan nol valid', () => {
  const summary = summarizePortalMonths({
    A: { months: { 1: { nilai: 10, is_missing: false }, 11: { nilai: null, is_missing: true } } },
    B: { months: { 1: { nilai: 0, is_missing: false }, 11: { nilai: null, is_missing: true } } }
  });

  const januari = summary.find((r) => r.bulan === 1);
  assert.strictEqual(januari.tersedia, 2);
  assert.strictEqual(januari.missing, 0);
  assert.strictEqual(januari.rata_rata, 5);

  const november = summary.find((r) => r.bulan === 11);
  assert.strictEqual(november.tersedia, 0);
  assert.strictEqual(november.missing, 2);
  assert.strictEqual(november.rata_rata, null);
});

it('metadata menampilkan asal portal dan status parsial', () => {
  const [row] = normalizeDataSourceMetadata([{
    source_name: 'Satu Data Bantul - Portal HTML',
    source_type: 'portal_html',
    status: 'PARTIAL',
    coverage_status: 'AVAILABLE',
    record_count: 3,
    stored_period: '2026'
  }]);

  assert.strictEqual(row.sourceType, 'PORTAL_HTML');
  assert.strictEqual(row.sourceTypeLabel, 'Portal HTML (bukan API resmi)');
  assert.strictEqual(row.syncLabel, 'Parsial');
  assert.strictEqual(row.coverageLabel, 'Tersedia (Portal)');
  assert.strictEqual(row.recordCount, '3');
});

it('status disabled ditampilkan netral', () => {
  const [row] = normalizeDataSourceMetadata([{ source_name: 'Portal', source_type: 'portal_html', status: 'DISABLED' }]);
  assert.strictEqual(row.syncLabel, 'Nonaktif');
});

it('record 0 dan null tetap dibedakan', () => {
  const [zero, missing] = normalizeDataSourceMetadata([
    { source_name: 'Z', status: 'SUCCESS', record_count: 0 },
    { source_name: 'M', status: 'SUCCESS', record_count: null }
  ]);
  assert.strictEqual(zero.recordCount, '0');
  assert.strictEqual(missing.recordCount, 'Tidak tersedia');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN PORTAL FRONTEND: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
