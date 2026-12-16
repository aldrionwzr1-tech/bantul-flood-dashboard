/**
 * test_2g17_portal_source_row.mjs
 * Regresi: baris Portal HTML tidak tampil di tabel Status & Kesegaran Sumber Data.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { normalizeDataSourceMetadata, omitInactivePortalSource } from '../resources/js/utils/dataSourceMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Portal HTML Row Removal (2G.17)');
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

const fixture = [
  { source_name: 'Satu Data Bantul - Curah Hujan', source_type: 'api', status: 'SUCCESS' },
  { source_name: 'WFS Geoportal - Risiko Banjir', source_type: 'wfs', status: 'NO_SYNC_LOG' },
  { source_name: 'WFS Geoportal - Permukiman Rawan (Kalurahan)', source_type: 'wfs', status: 'SUCCESS' },
  { source_name: 'WFS Geoportal - Permukiman Rawan (Kapanewon)', source_type: 'wfs', status: 'NO_SYNC_LOG' },
  { source_name: 'WFS Geoportal - Stasiun Hujan Spasial', source_type: 'wfs', status: 'NO_SYNC_LOG' },
  { source_name: 'Interpolasi IDW (turunan)', source_type: 'derived', status: 'SUCCESS' },
  { source_name: 'Satu Data Bantul - Portal HTML', source_type: 'portal_html', status: 'DISABLED' }
];

it('baris Portal HTML tidak ditampilkan pada tabel', () => {
  const rows = normalizeDataSourceMetadata(omitInactivePortalSource(fixture));

  assert.ok(! rows.some((row) => row.sourceName.toLowerCase().includes('portal html')));
});

it('seluruh sumber aktif tetap muncul', () => {
  const rows = normalizeDataSourceMetadata(omitInactivePortalSource(fixture));
  const names = rows.map((row) => row.sourceName);

  assert.strictEqual(rows.length, 6);
  for (const expected of [
    'Satu Data Bantul - Curah Hujan',
    'WFS Geoportal - Risiko Banjir',
    'WFS Geoportal - Permukiman Rawan (Kalurahan)',
    'WFS Geoportal - Permukiman Rawan (Kapanewon)',
    'WFS Geoportal - Stasiun Hujan Spasial',
    'Interpolasi IDW (turunan)'
  ]) {
    assert.ok(names.includes(expected), `Sumber hilang: ${expected}`);
  }
});

it('normalizer metadata backend tetap memuat Portal HTML', () => {
  const rows = normalizeDataSourceMetadata(fixture);

  assert.ok(rows.some((row) => row.sourceName.includes('Portal HTML')));
});

it('filter berbasis nama bekerja bila source_type tidak tersedia', () => {
  assert.deepStrictEqual(
    omitInactivePortalSource([{ source_name: 'Satu Data Bantul - Portal HTML' }]),
    []
  );
});

it('input kosong aman', () => {
  assert.deepStrictEqual(omitInactivePortalSource([]), []);
  assert.deepStrictEqual(omitInactivePortalSource(null), []);
});

it('hanya tampilan yang difilter; integrasi & konfigurasi Portal dipertahankan', () => {
  const view = fs.readFileSync(new URL('../resources/js/pages/DataSourcesView.vue', import.meta.url), 'utf8');
  assert.ok(view.includes('omitInactivePortalSource(meta.value?.dataSources'));

  const rainfall = fs.readFileSync(new URL('../resources/js/pages/RainfallView.vue', import.meta.url), 'utf8');
  assert.ok(rainfall.includes('portalRainfall'));

  const config = fs.readFileSync(new URL('../config/bantul.php', import.meta.url), 'utf8');
  assert.ok(config.includes('portal_rainfall_enabled'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN BARIS PORTAL: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
