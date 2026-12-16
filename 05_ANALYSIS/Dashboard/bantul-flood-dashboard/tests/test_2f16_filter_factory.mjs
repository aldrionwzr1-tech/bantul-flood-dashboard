/**
 * test_2f16_filter_factory.mjs
 * Regresi Tahap 2F.16: factory filter wilayah bersama, state per-instance.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { useAnalyticsLocalFilters } from '../resources/js/composables/useAnalyticsLocalFilters.js';
import { useRainfallLocalFilters } from '../resources/js/composables/useRainfallLocalFilters.js';
import { useSettlementLocalFilters } from '../resources/js/composables/useSettlementLocalFilters.js';
import { useStationLocalFilters } from '../resources/js/composables/useStationLocalFilters.js';
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';
import { useDashboardFilters } from '../resources/js/composables/useDashboardFilters.js';
import { syncRainfallYearFromGlobal } from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Region Filter Factory (Tahap 2F.16)');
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

const DIM_A = [
  { kecamatan: 'Bantul', desa: 'Trirenggo' },
  { kecamatan: 'Bantul', desa: 'Bantul' },
  { kecamatan: 'Sedayu', desa: 'Argomulyo' },
  { kecamatan: 'Sedayu', desa: 'Sedayu' }
];
const DIM_SEDAYU_ONLY = [{ kecamatan: 'Sedayu', desa: 'Argomulyo' }];

const { sources } = useDashboardData();
sources.value = { dimWilayah: DIM_A };

const { selectedKapanewon, selectedKalurahan } = useDashboardFilters();
selectedKapanewon.value = 'Bantul';
selectedKalurahan.value = 'Trirenggo';

it('matriks inisialisasi: Station/Analytics/Rainfall dari global, Settlement dari all', () => {
  const station = useStationLocalFilters();
  const analytics = useAnalyticsLocalFilters();
  const rainfall = useRainfallLocalFilters();
  const settlement = useSettlementLocalFilters();

  for (const filter of [station, analytics, rainfall]) {
    assert.strictEqual(filter.kapanewon.value, 'Bantul');
    assert.strictEqual(filter.kalurahan.value, 'Trirenggo');
  }
  assert.strictEqual(settlement.kapanewon.value, 'all');
  assert.strictEqual(settlement.kalurahan.value, 'all');
});

it('isolasi empat arah antar-modul', () => {
  const station = useStationLocalFilters();
  const analytics = useAnalyticsLocalFilters();
  const rainfall = useRainfallLocalFilters();
  const settlement = useSettlementLocalFilters();

  station.kapanewon.value = 'Sedayu';
  analytics.kapanewon.value = 'Bantul';
  rainfall.kapanewon.value = 'Sedayu';
  settlement.kapanewon.value = 'Bantul';

  assert.strictEqual(station.kapanewon.value, 'Sedayu');
  assert.strictEqual(analytics.kapanewon.value, 'Bantul');
  assert.strictEqual(rainfall.kapanewon.value, 'Sedayu');
  assert.strictEqual(settlement.kapanewon.value, 'Bantul');
});

it('Rainfall tidak lagi memakai state module-level: instance baru init dari global saat mount', () => {
  const first = useRainfallLocalFilters();
  first.kapanewon.value = 'Bantul';
  first.kalurahan.value = 'Bantul';

  selectedKapanewon.value = 'Sedayu';
  selectedKalurahan.value = 'Argomulyo';

  const second = useRainfallLocalFilters();

  assert.strictEqual(second.kapanewon.value, 'Sedayu');
  assert.strictEqual(second.kalurahan.value, 'Argomulyo');
  assert.strictEqual(first.kapanewon.value, 'Bantul', 'Instance lama tidak boleh ikut berubah.');
  assert.notStrictEqual(first.kapanewon, second.kapanewon);
});

it('mutasi dimWilayah mereset Kalurahan yang tidak valid', () => {
  selectedKapanewon.value = 'Bantul';
  selectedKalurahan.value = 'Trirenggo';
  const station = useStationLocalFilters();
  assert.strictEqual(station.kalurahan.value, 'Trirenggo');

  sources.value = { dimWilayah: DIM_SEDAYU_ONLY };

  assert.strictEqual(station.kalurahan.value, 'all');

  sources.value = { dimWilayah: DIM_A };
});

it('reset tidak menulis state global', () => {
  const station = useStationLocalFilters();
  station.reset();
  station.kapanewon.value = 'Bantul';

  assert.strictEqual(selectedKapanewon.value, 'Bantul');
  assert.strictEqual(selectedKalurahan.value, 'Trirenggo');

  station.reset();
  assert.strictEqual(selectedKapanewon.value, 'Bantul');
  assert.strictEqual(selectedKalurahan.value, 'Trirenggo');
});

it('dimWilayah kosong tidak menyebabkan error', () => {
  sources.value = { dimWilayah: [] };
  const settlement = useSettlementLocalFilters();

  assert.deepStrictEqual(settlement.kapanewonOptions.value, []);
  assert.deepStrictEqual(settlement.kalurahanOptions.value, []);
  assert.strictEqual(settlement.kapanewon.value, 'all');

  sources.value = { dimWilayah: DIM_A };
});

it('sinkronisasi tahun Curah Hujan tetap dipertahankan (didokumentasikan)', () => {
  assert.strictEqual(syncRainfallYearFromGlobal('2026'), '2026');
  assert.strictEqual(syncRainfallYearFromGlobal('all'), 'all');
  assert.strictEqual(syncRainfallYearFromGlobal(null), 'all');

  const source = fs.readFileSync(
    new URL('../resources/js/pages/RainfallView.vue', import.meta.url),
    'utf8'
  );
  assert.ok(source.includes('watch(selectedYear'));
  assert.ok(source.includes('syncRainfallYearFromGlobal'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN FACTORY FILTER: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
