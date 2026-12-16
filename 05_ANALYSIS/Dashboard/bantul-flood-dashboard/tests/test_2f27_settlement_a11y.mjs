/**
 * test_2f27_settlement_a11y.mjs
 * Regresi aksesibilitas peringatan settlement.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { resolveNoDataLiveRole } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Warning Accessibility');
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

it('peringatan availability memakai role status', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  const globalWarning = source.slice(source.indexOf("settlementTargetAvailability === 'UNAVAILABLE_GLOBAL'"), source.indexOf("settlementTargetAvailability === 'UNAVAILABLE_SCOPE'"));
  assert.ok(globalWarning.includes('role="status"'));

  const scopeWarning = source.slice(source.indexOf("settlementTargetAvailability === 'UNAVAILABLE_SCOPE'"), source.indexOf('Reset Tahun', source.indexOf("settlementTargetAvailability === 'UNAVAILABLE_SCOPE'")));
  assert.ok(scopeWarning.includes('role="status"'));
});

it('NO_DATA memakai live role kondisional', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes(':role="settlementNoDataLiveRole"'));
  assert.ok(source.includes(':aria-live="settlementNoDataLiveRole ? \'assertive\' : \'off\'"'));
});

it('tidak ada pengumuman ganda saat peringatan availability tampil', () => {
  assert.strictEqual(resolveNoDataLiveRole('UNAVAILABLE_GLOBAL'), null);
  assert.strictEqual(resolveNoDataLiveRole('UNAVAILABLE_SCOPE'), null);
});

it('NO_DATA tetap diumumkan saat tidak ada peringatan availability', () => {
  assert.strictEqual(resolveNoDataLiveRole('AVAILABLE'), 'alert');
  assert.strictEqual(resolveNoDataLiveRole('DEFAULT'), 'alert');
});

it('tampilan visual alert tidak berubah', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('class="empty-data-alert card-container" style="margin-bottom: 16px;"'));
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN AKSESIBILITAS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
