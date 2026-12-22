/**
 * test_2h5_data_sources_news_idw_removed.mjs
 * Regresi: IDW tidak tampil pada Sumber Data maupun berita.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { normalizeDataSourceMetadata } from '../resources/js/utils/dataSourceMetadata.js';
import { DATA_SOURCE_GROUPS, describeNewsSources } from '../resources/js/utils/dataNews.js';
import { getNewsSourceBadges, summarizeNewsDetails } from '../resources/js/utils/updateNews.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Data Sources & News IDW Removal (2H.5)');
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

const read = (relative) => fs.readFileSync(new URL(relative, import.meta.url), 'utf8');

it('halaman Sumber Data tidak menampilkan IDW', () => {
  const source = read('../resources/js/pages/DataSourcesView.vue');
  const template = source.slice(source.indexOf('<template>'));
  assert.deepStrictEqual(template.match(/\bidw|IDW/gi) ?? [], []);
  assert.ok(! source.includes('getIdwYear'));
  assert.ok(! source.includes('omitIdwSource'));
});

it('empat sumber resmi tetap ada pada berita', () => {
  assert.deepStrictEqual(DATA_SOURCE_GROUPS.map((g) => g.key), ['rainfall', 'risk', 'settlement', 'stations']);
});

it('metadata sumber resmi tetap lengkap tanpa filter IDW', () => {
  const fixture = [
    { source_name: 'Satu Data Bantul - Curah Hujan', source_type: 'api', status: 'SUCCESS' },
    { source_name: 'WFS Geoportal - Risiko Banjir', source_type: 'wfs', status: 'SUCCESS' },
    { source_name: 'WFS Geoportal - Permukiman Rawan (Kalurahan)', source_type: 'wfs', status: 'SUCCESS' },
    { source_name: 'WFS Geoportal - Stasiun Hujan Spasial', source_type: 'wfs', status: 'SUCCESS' }
  ];

  const rows = normalizeDataSourceMetadata(fixture);
  assert.strictEqual(rows.length, 4);
  assert.ok(rows.some((s) => s.sourceName.includes('Satu Data Bantul')));
  assert.ok(rows.some((s) => s.sourceName.includes('Risiko Banjir')));
  assert.ok(rows.some((s) => s.sourceName.includes('Permukiman Rawan')));
  assert.ok(rows.some((s) => s.sourceName.includes('Stasiun Hujan')));
});

it('berita IDW tidak diklaim sebagai sumber aktual', () => {
  assert.deepStrictEqual(describeNewsSources({ idw_changed: true }), []);
  assert.deepStrictEqual(getNewsSourceBadges({ idw_changed: true }), []);
  assert.deepStrictEqual(
    summarizeNewsDetails({ details: { idw: { changed: true, baris_baru: 2, baris_berubah: 3, baris_hilang: 0 } } }),
    []
  );
});

it('sumber hujan dan WFS tetap memiliki badge', () => {
  assert.deepStrictEqual(
    getNewsSourceBadges({ rainfall_changed: true, wfs_changed: true, idw_changed: true }),
    ['Curah Hujan', 'WFS']
  );
});

it('metadata IDW backend tidak diekspos kembali', () => {
  const service = fs.readFileSync(
    new URL('../app/Services/DataSourceMetadataService.php', import.meta.url),
    'utf8'
  );
  assert.ok(! service.includes('Interpolasi IDW'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN IDW SUMBER & BERITA: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
