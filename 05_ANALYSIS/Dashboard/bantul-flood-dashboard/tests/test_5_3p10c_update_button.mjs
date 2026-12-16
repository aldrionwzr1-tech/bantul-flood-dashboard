/**
 * test_5_3p10c_update_button.mjs
 * Regresi Tahap P10C: state tombol Update Data, polling, dan pemuatan ulang.
 */

import assert from 'node:assert';
import { resetUpdateState, useDataUpdate } from '../resources/js/composables/useDataUpdate.js';
import {
  formatFullTimestamp,
  formatRelativeTime,
  isTerminalUpdateState,
  pollUpdateUntilTerminal,
  resolveTriggerOutcome,
  resolveUpdateState
} from '../resources/js/utils/updateDataState.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Update Data Button (Tahap P10C)');
console.log('══════════════════════════════════════════════════════════════════\n');

const tests = [];
let passed = 0;
let failed = 0;

function it(name, fn) {
  tests.push({ name, fn });
}

// ── State mapping ────────────────────────────────────────────────────────────
it('status siklus dipetakan ke state tombol', () => {
  assert.strictEqual(resolveUpdateState(null), 'IDLE');
  assert.strictEqual(resolveUpdateState({ status: 'PENDING' }), 'PENDING');
  assert.strictEqual(resolveUpdateState({ status: 'RUNNING' }), 'RUNNING');
  assert.strictEqual(resolveUpdateState({ status: 'SUCCESS' }), 'SUCCESS');
  assert.strictEqual(resolveUpdateState({ status: 'PARTIAL' }), 'PARTIAL');
  assert.strictEqual(resolveUpdateState({ status: 'FAILED' }), 'FAILED');
  assert.strictEqual(resolveUpdateState({ status: 'TIDAK_DIKENAL' }), 'IDLE');
});

it('hanya SUCCESS/PARTIAL/FAILED yang terminal', () => {
  assert.strictEqual(isTerminalUpdateState('SUCCESS'), true);
  assert.strictEqual(isTerminalUpdateState('PARTIAL'), true);
  assert.strictEqual(isTerminalUpdateState('FAILED'), true);
  assert.strictEqual(isTerminalUpdateState('RUNNING'), false);
  assert.strictEqual(isTerminalUpdateState('PENDING'), false);
});

it('respons HTTP dipetakan ke pesan yang sesuai', () => {
  assert.strictEqual(resolveTriggerOutcome({ ok: true, status: 202 }).accepted, true);
  assert.strictEqual(resolveTriggerOutcome({ ok: true, status: 202 }).state, 'PENDING');

  const conflict = resolveTriggerOutcome({ ok: false, status: 409, conflict: true });
  assert.strictEqual(conflict.accepted, false);
  assert.strictEqual(conflict.state, 'RUNNING');
  assert.match(conflict.message, /sedang berjalan/i);

  assert.match(resolveTriggerOutcome({ ok: false, status: 401 }).message, /token/i);
  assert.match(resolveTriggerOutcome({ ok: false, status: 429 }).message, /terlalu banyak/i);
  assert.match(resolveTriggerOutcome({ ok: false, status: 503 }).message, /gagal dimulai/i);
});

// ── Polling ─────────────────────────────────────────────────────────────────
it('polling berhenti pada status terminal', async () => {
  const sequence = ['PENDING', 'RUNNING', 'PARTIAL'];
  let index = 0;
  const seen = [];

  const result = await pollUpdateUntilTerminal({
    fetchStatus: async () => ({ cycle: { status: sequence[index++] } }),
    onUpdate: ({ state }) => seen.push(state),
    sleep: async () => {}
  });

  assert.strictEqual(result.state, 'PARTIAL');
  assert.strictEqual(result.attempts, 3);
  assert.deepStrictEqual(seen, ['PENDING', 'RUNNING', 'PARTIAL']);
});

it('polling berhenti dengan UNKNOWN bila batas percobaan habis', async () => {
  const result = await pollUpdateUntilTerminal({
    fetchStatus: async () => ({ cycle: { status: 'RUNNING' } }),
    sleep: async () => {},
    maxAttempts: 3
  });

  assert.strictEqual(result.state, 'UNKNOWN');
  assert.strictEqual(result.timedOut, true);
});

// ── Format waktu ────────────────────────────────────────────────────────────
it('waktu relatif dan waktu lengkap diformat dengan aman', () => {
  const now = new Date('2026-12-10T10:12:00+07:00').getTime();
  assert.strictEqual(formatRelativeTime('2026-12-10T10:00:00+07:00', now), '12 menit lalu');
  assert.strictEqual(formatRelativeTime(null), '');
  assert.strictEqual(formatRelativeTime('bukan-tanggal'), '');

  const full = formatFullTimestamp('2026-12-10T10:00:00+07:00');
  assert.ok(full.length > 0);
  assert.ok(full.includes('2026'));
  assert.strictEqual(formatFullTimestamp(null), '');
});

// ── Composable ──────────────────────────────────────────────────────────────
function makeUpdateDeps({ terminal, trigger, statusCalls = 1 }) {
  const events = [];
  let calls = 0;

  return {
    events,
    deps: {
      triggerDataUpdate: trigger ?? (async () => ({ ok: true, status: 202, payload: { cycle_id: 'c1', status: 'PENDING' } })),
      fetchDataUpdateStatus: async () => {
        calls++;
        if (calls < statusCalls) {
          return { cycle: { cycle_id: 'c1', status: 'RUNNING' } };
        }
        return { cycle: { cycle_id: 'c1', status: terminal, completed_at: '2026-12-10T10:00:00+07:00' } };
      },
      clearGeospatialCache: () => events.push('clear'),
      reloadDashboard: async () => events.push('reload'),
      sleep: async () => {}
    }
  };
}

it('SUCCESS: polling selesai, cache dibersihkan, dashboard dimuat ulang', async () => {
  resetUpdateState();
  const { deps, events } = makeUpdateDeps({ terminal: 'SUCCESS', statusCalls: 2 });
  const api = useDataUpdate(deps);

  const result = await api.startUpdate();

  assert.strictEqual(result.state, 'SUCCESS');
  assert.deepStrictEqual(events, ['clear', 'reload']);
  assert.strictEqual(api.lastUpdatedAt.value, '2026-12-10T10:00:00+07:00');
});

it('PARTIAL: tetap memuat ulang setelah selesai', async () => {
  resetUpdateState();
  const { deps, events } = makeUpdateDeps({ terminal: 'PARTIAL' });
  const api = useDataUpdate(deps);

  const result = await api.startUpdate();

  assert.strictEqual(result.state, 'PARTIAL');
  assert.deepStrictEqual(events, ['clear', 'reload']);
});

it('FAILED: status gagal tetap menyelesaikan polling', async () => {
  resetUpdateState();
  const { deps, events } = makeUpdateDeps({ terminal: 'FAILED' });
  const api = useDataUpdate(deps);

  const result = await api.startUpdate();

  assert.strictEqual(result.state, 'FAILED');
  assert.deepStrictEqual(events, ['clear', 'reload']);
});

it('PENDING: state antara terlihat sebelum terminal', async () => {
  resetUpdateState();
  const seen = [];
  const { deps } = makeUpdateDeps({ terminal: 'SUCCESS' });
  let poll = 0;
  deps.fetchDataUpdateStatus = async () => {
    poll++;
    const status = poll === 1 ? 'PENDING' : (poll === 2 ? 'RUNNING' : 'SUCCESS');
    const cycle = { cycle_id: 'c1', status, completed_at: poll >= 3 ? '2026-12-10T10:00:00+07:00' : null };
    seen.push(status);
    return { cycle };
  };
  const api = useDataUpdate(deps);

  await api.startUpdate();

  assert.deepStrictEqual(seen, ['PENDING', 'RUNNING', 'SUCCESS']);
});

it('timeout polling menghasilkan UNKNOWN tanpa reload', async () => {
  resetUpdateState();
  const events = [];
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({ ok: true, status: 202, payload: { cycle_id: 'c1', status: 'PENDING' } }),
    fetchDataUpdateStatus: async () => ({ cycle: { cycle_id: 'c1', status: 'RUNNING' } }),
    clearGeospatialCache: () => events.push('clear'),
    reloadDashboard: async () => events.push('reload'),
    sleep: async () => {},
    maxPollAttempts: 2
  });

  const result = await api.startUpdate();

  assert.strictEqual(result.state, 'UNKNOWN');
  assert.strictEqual(result.timedOut, true);
  assert.deepStrictEqual(events, [], 'Status belum diketahui tidak boleh dianggap selesai.');
});

it('koneksi terputus saat polling menghasilkan UNKNOWN tanpa reload', async () => {
  resetUpdateState();
  const events = [];
  const api = useDataUpdate({
    triggerDataUpdate: async () => ({ ok: true, status: 202, payload: { cycle_id: 'c1', status: 'PENDING' } }),
    fetchDataUpdateStatus: async () => { throw new Error('offline'); },
    clearGeospatialCache: () => events.push('clear'),
    reloadDashboard: async () => events.push('reload'),
    sleep: async () => {}
  });

  const result = await api.startUpdate();

  assert.strictEqual(result.state, 'UNKNOWN');
  assert.deepStrictEqual(events, []);
});

it('409: konflik ditampilkan tanpa polling dan tanpa memuat ulang', async () => {
  resetUpdateState();
  const { deps, events } = makeUpdateDeps({
    terminal: 'SUCCESS',
    trigger: async () => ({ ok: false, status: 409, conflict: true, payload: {} })
  });
  const api = useDataUpdate(deps);

  const result = await api.startUpdate();

  assert.strictEqual(result.accepted, false);
  assert.strictEqual(api.updateState.value, 'RUNNING');
  assert.match(api.updateMessage.value, /sedang berjalan/i);
  assert.deepStrictEqual(events, []);
});

// Runner async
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
console.log(`  HASIL PENGUJIAN TOMBOL UPDATE: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
