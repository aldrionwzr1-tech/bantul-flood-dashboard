/**
 * test_5_3b4_metadata_hardcode.mjs
 * Regresi Tahap 5.3B4: metadata aktual menggantikan angka/narasi hardcode.
 */

import assert from 'node:assert';
import {
  getIdwStationCount,
  summarizeSettlementYear
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Metadata & Hardcode Removal (Tahap 5.3B4)');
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

it('getIdwStationCount: metadata layer diprioritaskan di atas baris estimasi', () => {
  const geospatial = { layers: { rainfall: { stationCount: 8 } } };
  const sources = { areaRainfallEstimates: [{ jumlah_lokasi_stasiun: 5 }] };
  assert.strictEqual(getIdwStationCount(geospatial, sources), 8);
});

it('getIdwStationCount: fallback estimasi area bila metadata tidak ada', () => {
  assert.strictEqual(getIdwStationCount({}, { areaRainfallEstimates: [{ jumlah_lokasi_stasiun: 5 }] }), 5);
});

it('getIdwStationCount: tanpa data → null (bukan angka tebakan)', () => {
  assert.strictEqual(getIdwStationCount({}, {}, null), null);
});

it('summarizeSettlementYear: 13 dari 17 Kapanewon valid (4 kosong tidak dihitung)', () => {
  const longKap = [];
  for (let i = 0; i < 13; i++) {
    longKap.push({ tahun: '2024', wilayah: `Kap${i}`, luas_permukiman_raw: '10.5' });
  }
  for (let i = 0; i < 4; i++) {
    longKap.push({ tahun: '2024', wilayah: `Kosong${i}`, luas_permukiman_raw: '' });
  }

  const s = summarizeSettlementYear(longKap, '2024', 17);
  assert.strictEqual(s.validCount, 13);
  assert.strictEqual(s.totalCount, 17);
  assert.strictEqual(s.sumHa, 136.5);
  assert.strictEqual(s.hasData, true);
  assert.strictEqual(s.validNames.length, 13);
});

it('summarizeSettlementYear: nilai kosong tidak dihitung sebagai nol', () => {
  const s = summarizeSettlementYear(
    [{ tahun: '2026', wilayah: 'Bantul', luas_permukiman_raw: '' }],
    '2026',
    17
  );
  assert.strictEqual(s.validCount, 0);
  assert.strictEqual(s.sumHa, 0);
  assert.strictEqual(s.hasData, false);
});

it('summarizeSettlementYear: tahun tanpa baris → empty-state', () => {
  const s = summarizeSettlementYear(
    [{ tahun: '2024', wilayah: 'Bantul', luas_permukiman_raw: '1' }],
    '2026',
    17
  );
  assert.strictEqual(s.hasData, false);
  assert.strictEqual(s.validCount, 0);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN METADATA: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
