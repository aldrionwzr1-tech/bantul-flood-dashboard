/**
 * test_5_3p7_data_source_metadata_ui.mjs
 * Regresi Tahap P7: normalisasi metadata sumber data untuk tampilan UI.
 */

import assert from 'node:assert';
import { normalizeDataSourceMetadata } from '../resources/js/utils/dataSourceMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Data Source Metadata UI (Tahap P7)');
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

const base = {
  source_name: 'Sumber Uji',
  source_type: 'api',
  last_attempt: '2026-12-10 13:42:30',
  last_success: '2026-12-10 13:42:30',
  source_period: '2021–2025',
  stored_period: '2021–2025',
  record_count: 1430,
  coverage_status: 'SUCCESS'
};

it('SUCCESS: label dan tone sukses', () => {
  const [row] = normalizeDataSourceMetadata([{ ...base, status: 'SUCCESS' }]);
  assert.strictEqual(row.syncLabel, 'Sukses');
  assert.strictEqual(row.syncTone, 'ok');
  assert.strictEqual(row.recordCount, '1430');
});

it('PARTIAL: status sinkronisasi parsial', () => {
  const [row] = normalizeDataSourceMetadata([{ ...base, status: 'PARTIAL' }]);
  assert.strictEqual(row.syncLabel, 'Parsial');
  assert.strictEqual(row.syncTone, 'warn');
});

it('FAILED: status sinkronisasi gagal', () => {
  const [row] = normalizeDataSourceMetadata([{ ...base, status: 'FAILED' }]);
  assert.strictEqual(row.syncLabel, 'Gagal');
  assert.strictEqual(row.syncTone, 'danger');
});

it('NO_SYNC_LOG: belum ada riwayat sinkronisasi', () => {
  const [row] = normalizeDataSourceMetadata([{ ...base, status: 'NO_SYNC_LOG', last_attempt: null, last_success: null }]);
  assert.strictEqual(row.syncLabel, 'Belum Ada Riwayat');
  assert.strictEqual(row.syncTone, 'muted');
  assert.strictEqual(row.lastAttempt, 'Belum tersedia');
});

it('Status sync dan status cakupan dipisahkan', () => {
  const [row] = normalizeDataSourceMetadata([{
    ...base,
    status: 'SUCCESS',
    coverage_status: 'PARTIAL'
  }]);
  assert.strictEqual(row.syncLabel, 'Sukses');
  assert.strictEqual(row.coverageLabel, 'Cakupan Parsial');
  assert.notStrictEqual(row.syncLabel, row.coverageLabel);
});

it('Metadata kosong/null tidak menyebabkan error', () => {
  assert.deepStrictEqual(normalizeDataSourceMetadata([]), []);
  assert.deepStrictEqual(normalizeDataSourceMetadata(null), []);
  assert.deepStrictEqual(normalizeDataSourceMetadata([null, 'x']), []);
});

it('Nol record tetap 0; NULL berarti tidak tersedia', () => {
  const [zero, missing] = normalizeDataSourceMetadata([
    { ...base, source_name: 'Nol', status: 'SUCCESS', record_count: 0 },
    { ...base, source_name: 'Kosong', status: 'SUCCESS', record_count: null }
  ]);
  assert.strictEqual(zero.recordCount, '0');
  assert.strictEqual(missing.recordCount, 'Tidak tersedia');
});

it('Timestamp ISO dinormalkan; NULL tetap belum tersedia', () => {
  const [row] = normalizeDataSourceMetadata([{
    ...base,
    status: 'SUCCESS',
    last_attempt: '2026-12-10T13:42:30+07:00',
    last_success: null
  }]);
  assert.strictEqual(row.lastAttempt, '2026-12-10 13:42:30');
  assert.strictEqual(row.lastSuccess, 'Belum tersedia');
});

it('Periode NULL tidak diganti tahun tebakan', () => {
  const [row] = normalizeDataSourceMetadata([{ ...base, status: 'NO_SYNC_LOG', source_period: null, stored_period: null }]);
  assert.strictEqual(row.sourcePeriod, 'Belum tersedia');
  assert.strictEqual(row.storedPeriod, 'Belum tersedia');
});

it('Status tak dikenal ditampilkan apa adanya dengan tone netral', () => {
  const [row] = normalizeDataSourceMetadata([{ ...base, status: 'STATUS_BARU' }]);
  assert.strictEqual(row.syncLabel, 'STATUS_BARU');
  assert.strictEqual(row.syncTone, 'muted');
});

it('Entri tanpa nama sumber tetap aman', () => {
  const [row] = normalizeDataSourceMetadata([{ status: 'SUCCESS' }]);
  assert.strictEqual(row.sourceName, 'Sumber tidak dikenal');
  assert.strictEqual(row.coverageLabel, 'Tidak tersedia');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN METADATA UI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
