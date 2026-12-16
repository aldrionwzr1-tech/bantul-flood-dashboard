/**
 * test_2f14_station_local_filters.mjs
 * Regresi Tahap 2F.14: filter lokal modul stasiun terisolasi dari global & permukiman.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { useSettlementLocalFilters } from '../resources/js/composables/useSettlementLocalFilters.js';
import { useStationLocalFilters } from '../resources/js/composables/useStationLocalFilters.js';
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';
import { useDashboardFilters } from '../resources/js/composables/useDashboardFilters.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Station Local Filters (Tahap 2F.14)');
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

const { sources } = useDashboardData();
sources.value = {
  dimWilayah: [
    { kecamatan: 'Bantul', desa: 'Trirenggo' },
    { kecamatan: 'Bantul', desa: 'Bantul' },
    { kecamatan: 'Sedayu', desa: 'Argomulyo' },
    { kecamatan: 'Sedayu', desa: 'Sedayu' }
  ]
};

const { selectedKapanewon, selectedKalurahan } = useDashboardFilters();
selectedKapanewon.value = 'Bantul';
selectedKalurahan.value = 'Trirenggo';

const station = useStationLocalFilters();
const settlement = useSettlementLocalFilters();

it('filter stasiun mengambil nilai awal dari global', () => {
  assert.strictEqual(station.kapanewon.value, 'Bantul');
  assert.strictEqual(station.kalurahan.value, 'Trirenggo');
});

it('filter permukiman tetap mulai dari all', () => {
  assert.strictEqual(settlement.kapanewon.value, 'all');
  assert.strictEqual(settlement.kalurahan.value, 'all');
});

it('perubahan stasiun tidak menulis ke global', () => {
  station.kapanewon.value = 'Sedayu';
  station.kalurahan.value = 'Argomulyo';

  assert.strictEqual(selectedKapanewon.value, 'Bantul');
  assert.strictEqual(selectedKalurahan.value, 'Trirenggo');
});

it('perubahan global tidak memengaruhi filter stasiun setelah init', () => {
  selectedKapanewon.value = 'Jetis';
  selectedKalurahan.value = 'Patalan';

  assert.strictEqual(station.kapanewon.value, 'Sedayu');
  assert.strictEqual(station.kalurahan.value, 'Argomulyo');
});

it('dua instance stasiun tidak berbagi state', () => {
  const second = useStationLocalFilters();
  station.kapanewon.value = 'Pundong';
  station.kalurahan.value = 'Seloharjo';

  assert.strictEqual(second.kapanewon.value, 'Jetis');
  assert.notStrictEqual(station.kapanewon, second.kapanewon);
});

it('cascading stasiun mereset Kalurahan yang tidak valid', () => {
  station.kapanewon.value = 'Sedayu';
  station.kalurahan.value = 'Argomulyo';
  station.kapanewon.value = 'Bantul';

  assert.strictEqual(station.kalurahan.value, 'all');
});

it('reset stasiun mengembalikan kedua nilai', () => {
  station.kapanewon.value = 'Bantul';
  station.kalurahan.value = 'Bantul';
  station.reset();

  assert.strictEqual(station.kapanewon.value, 'all');
  assert.strictEqual(station.kalurahan.value, 'all');
});

it('isolasi antar-modul: stasiun dan permukiman tidak saling memengaruhi', () => {
  station.kapanewon.value = 'Sedayu';
  station.kalurahan.value = 'Sedayu';
  assert.strictEqual(settlement.kapanewon.value, 'all');
  assert.strictEqual(settlement.kalurahan.value, 'all');

  settlement.kapanewon.value = 'Bantul';
  settlement.kalurahan.value = 'Trirenggo';
  assert.strictEqual(station.kapanewon.value, 'Sedayu');
  assert.strictEqual(station.kalurahan.value, 'Sedayu');
});

it('GeospatialView: seluruh bagian stasiun memakai filter stasiun yang sama', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/GeospatialView.vue', import.meta.url),
    'utf8'
  );

  assert.ok(! source.includes('selectedKapanewon'));
  assert.ok(! source.includes('selectedKalurahan'));

  const hero = source.slice(source.indexOf('const heroMetricsStations'), source.indexOf('function destroyStationMiniMap'));
  assert.ok(hero.includes('stationFilterKapanewon'));
  assert.ok(hero.includes('stationFilterKalurahan'));

  const mapFn = source.slice(source.indexOf('async function renderStationMiniMap'), source.indexOf('function renderSettlementComboChart'));
  assert.ok(mapFn.includes('stationFilterKalurahan'));

  assert.ok(source.includes("v-if=\"stationFilterKalurahan !== 'all'\""));
  assert.ok(source.includes('stationFilterKapanewon !== \'all\''));
  assert.ok(source.includes('resetStationLocalFilters'));
  assert.ok(source.includes('stationKapanewonOptions'));
  assert.ok(source.includes('stationKalurahanOptions'));

  // Tabel permukiman tetap memakai filter permukiman.
  assert.ok(source.includes(':class="{ \'is-selected-row\': settlementFilterKapanewon === row.kapanewon }"'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN FILTER LOKAL STASIUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
