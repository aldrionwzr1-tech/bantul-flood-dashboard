/**
 * test_5_3p14i5c_cooldown.mjs
 * Regresi Tahap P14I.5C: countdown cooldown 24 jam pada tombol Update Data.
 */

import assert from 'node:assert';
import { resetUpdateState, useDataUpdate } from '../resources/js/composables/useDataUpdate.js';
import { formatCountdown, normalizeUpdateWindow } from '../resources/js/utils/updateDataState.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Update Cooldown 24 Jam (Tahap P14I.5C)');
console.log('══════════════════════════════════════════════════════════════════\n');

const tests = [];
let passed = 0;
let failed = 0;

function it(name, fn) {
  tests.push({ name, fn });
}

function makeScheduler() {
  let callback = null;
  return {
    setIntervalFn: (fn) => {
      callback = fn;
      return 1;
    },
    clearIntervalFn: () => {
      callback = null;
    },
    tick: () => callback && callback(),
    hasTimer: () => callback !== null
  };
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

it('normalisasi updateWindow dan format countdown', () => {
  const w = normalizeUpdateWindow({
    last_success_at: '2026-12-10T10:00:00+07:00',
    next_allowed_at: '2026-12-11T10:00:00+07:00',
    remaining_seconds: 7200,
    can_update: false,
    is_running: true
  });
  assert.strictEqual(w.lastSuccessAt, '2026-12-10T10:00:00+07:00');
  assert.strictEqual(w.remainingSeconds, 7200);
  assert.strictEqual(w.canUpdate, false);
  assert.strictEqual(w.isRunning, true);
  assert.strictEqual(formatCountdown(3661), '01:01:01');
  assert.strictEqual(formatCountdown(0), '00:00:00');
  assert.deepStrictEqual(normalizeUpdateWindow(null), {
    lastSuccessAt: null, nextAllowedAt: null, remainingSeconds: 0, canUpdate: true, isRunning: false
  });
});

it('status cooldown dari endpoint ditampilkan', async () => {
  const scheduler = makeScheduler();
  resetUpdateState(scheduler.clearIntervalFn);
  const api = useDataUpdate({
    fetchDataUpdateStatus: async () => ({
      updateWindow: {
        last_success_at: '2026-12-10T10:00:00+07:00',
        next_allowed_at: '2026-12-11T10:00:00+07:00',
        remaining_seconds: 7200,
        can_update: false,
        is_running: false
      },
      cycle: null
    }),
    setIntervalFn: scheduler.setIntervalFn,
    clearIntervalFn: scheduler.clearIntervalFn
  });

  await api.loadLatestStatus();

  assert.strictEqual(api.cooldownRemaining.value, 7200);
  assert.strictEqual(api.isCooldownActive.value, true);
  assert.strictEqual(api.cooldownLabel.value, 'Dapat diperbarui dalam 02:00:00');
  assert.strictEqual(api.lastSuccessAt.value, '2026-12-10T10:00:00+07:00');
  assert.strictEqual(scheduler.hasTimer(), true);
});

it('countdown berkurang tiap detik', async () => {
  const scheduler = makeScheduler();
  resetUpdateState(scheduler.clearIntervalFn);
  const api = useDataUpdate({
    fetchDataUpdateStatus: async () => ({
      updateWindow: { remaining_seconds: 10, can_update: false, next_allowed_at: '2026-12-11T10:00:00+07:00' },
      cycle: null
    }),
    setIntervalFn: scheduler.setIntervalFn,
    clearIntervalFn: scheduler.clearIntervalFn
  });

  await api.loadLatestStatus();
  scheduler.tick();
  scheduler.tick();
  scheduler.tick();

  assert.strictEqual(api.cooldownRemaining.value, 7);
});

it('countdown nol memicu pemeriksaan ulang backend sebelum mengaktifkan', async () => {
  const scheduler = makeScheduler();
  resetUpdateState(scheduler.clearIntervalFn);
  let calls = 0;
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({
      ok: false,
      status: 429,
      payload: { reason: 'COOLDOWN_ACTIVE', remaining_seconds: 2, next_allowed_at: '2026-12-11T10:00:00+07:00' }
    }),
    fetchDataUpdateStatus: async () => {
      calls++;
      return {
        updateWindow: { remaining_seconds: 0, can_update: true, next_allowed_at: null },
        cycle: null
      };
    },
    setIntervalFn: scheduler.setIntervalFn,
    clearIntervalFn: scheduler.clearIntervalFn
  });

  await api.startUpdate();
  assert.strictEqual(api.cooldownRemaining.value, 2);

  scheduler.tick();
  scheduler.tick();
  await flush();

  assert.strictEqual(calls, 1, 'Backend harus diperiksa ulang saat countdown nol.');
  assert.strictEqual(api.isCooldownActive.value, false);
  assert.strictEqual(api.updateState.value, 'IDLE');
});

it('429 COOLDOWN_24H menampilkan sisa waktu', async () => {
  const scheduler = makeScheduler();
  resetUpdateState(scheduler.clearIntervalFn);
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({
      ok: false,
      status: 429,
      payload: {
        reason: 'COOLDOWN_24H',
        remaining_seconds: 3600,
        last_success_at: '2026-12-10T10:00:00+07:00',
        next_allowed_at: '2026-12-11T10:00:00+07:00'
      }
    }),
    setIntervalFn: scheduler.setIntervalFn,
    clearIntervalFn: scheduler.clearIntervalFn
  });

  const result = await api.startUpdate();

  assert.strictEqual(result.accepted, false);
  assert.strictEqual(api.cooldownRemaining.value, 3600);
  assert.strictEqual(api.isCooldownActive.value, true);
  assert.match(api.updateMessage.value, /01:00:00/);
  assert.strictEqual(api.polling.value, false);
});

it('429 throttle biasa tidak dianggap cooldown', async () => {
  const scheduler = makeScheduler();
  resetUpdateState(scheduler.clearIntervalFn);
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({ ok: false, status: 429, payload: {} }),
    setIntervalFn: scheduler.setIntervalFn,
    clearIntervalFn: scheduler.clearIntervalFn
  });

  await api.startUpdate();

  assert.strictEqual(api.cooldownRemaining.value, 0);
  assert.strictEqual(api.isCooldownActive.value, false);
  assert.match(api.updateMessage.value, /terlalu banyak/i);
});

it('409 tetap menampilkan update sedang berjalan', async () => {
  resetUpdateState();
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({ ok: false, status: 409, conflict: true, payload: {} })
  });

  const result = await api.startUpdate();

  assert.strictEqual(result.accepted, false);
  assert.strictEqual(api.updateState.value, 'RUNNING');
  assert.match(api.updateMessage.value, /sedang berjalan/i);
  assert.strictEqual(api.isCooldownActive.value, false);
});

it('202 tidak dianggap keberhasilan penuh', async () => {
  resetUpdateState();
  const events = [];
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({ ok: true, status: 202, payload: { cycle_id: 'c1', status: 'PENDING' } }),
    fetchDataUpdateStatus: async () => ({ cycle: { cycle_id: 'c1', status: 'PENDING' }, updateWindow: null }),
    sleep: async () => {},
    maxPollAttempts: 1,
    clearGeospatialCache: () => events.push('clear'),
    reloadDashboard: async () => events.push('reload')
  });

  const result = await api.startUpdate();

  assert.strictEqual(result.accepted, true);
  assert.notStrictEqual(result.state, 'SUCCESS');
  assert.deepStrictEqual(events, [], 'Status belum terminal tidak boleh memicu reload.');
});

it('tidak menampilkan waktu sukses bila belum ada siklus sukses penuh', async () => {
  resetUpdateState();
  const api = useDataUpdate({
    fetchDataUpdateStatus: async () => ({
      updateWindow: { last_success_at: null, remaining_seconds: 0, can_update: true },
      // Siklus terminal apa pun tidak boleh dipakai sebagai "sukses penuh".
      cycle: { cycle_id: 'c1', status: 'SUCCESS', completed_at: '2026-12-11T09:00:00+07:00' }
    })
  });

  await api.loadLatestStatus();

  assert.strictEqual(api.lastSuccessAt.value, null);
  assert.strictEqual(api.lastUpdatedRelative.value, '');
  assert.strictEqual(api.lastUpdatedFull.value, '');
});

for (const test of tests) {
  try {
    await test.fn();
    console.log(`  ✅ PASS  ${test.name}`);
    passed++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${test.name}:`, err.message);
    failed++;
  }
}

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN COOLDOWN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
