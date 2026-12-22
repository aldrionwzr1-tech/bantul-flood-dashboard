/**
 * test_2h10f1_analytics_rainrows.mjs
 * Regresi hotfix: AnalyticsView tidak boleh mereferensikan `rainRows` yang tidak ada.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Analytics rainRows Hotfix');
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

const source = fs.readFileSync(
  new URL('../resources/js/pages/AnalyticsView.vue', import.meta.url),
  'utf8'
);

it('tidak ada referensi rainRows yang tidak terdefinisi', () => {
  assert.deepStrictEqual(source.match(/\brainRows\b/g) ?? [], []);
});

it('tidak ada referensi matchedRainRows yang tidak terdefinisi', () => {
  assert.deepStrictEqual(source.match(/\bmatchedRainRows\b/g) ?? [], []);
});

it('rainObs dideklarasikan sebelum dipakai', () => {
  const decl = source.indexOf('const rainObs = observedRainfallForYear(rainYear);');
  const use = source.indexOf('rainObs.stations');

  assert.ok(decl >= 0, 'Deklarasi rainObs hilang.');
  assert.ok(use > decl, 'rainObs dipakai sebelum deklarasi.');
});

['observedRainfallIndex', 'observedRainfallFor', 'observedRainfallForYear'].forEach((name) => {
  it(`helper observasi ${name} tersedia`, () => {
    const defined = source.includes(`function ${name}(`) || source.includes(`const ${name} = computed(`);
    assert.ok(defined, `${name} tidak didefinisikan.`);
  });
});

it('sumber hujan resmi dan filter tetap ada', () => {
  assert.ok(source.includes('rainfallRecords'));
  assert.ok(source.includes('analysisFilterYear'));
  assert.ok(source.includes('analysisFilterKapanewon'));
  assert.ok(source.includes('analysisFilterKalurahan'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN HOTFIX ANALYTICS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
