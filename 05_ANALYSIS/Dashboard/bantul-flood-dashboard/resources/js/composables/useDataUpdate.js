import { computed, ref } from 'vue';
import {
  clearGeospatialCache,
  fetchDataUpdateStatus,
  triggerDataUpdate
} from '../services/dashboardApi.js';
import {
  describeUpdateCycle,
  formatCountdown,
  formatFullTimestamp,
  formatRelativeTime,
  isTerminalUpdateState,
  normalizeUpdateWindow,
  pollUpdateUntilTerminal,
  resolveTriggerOutcome,
  resolveUpdateState,
  UPDATE_STATE
} from '../utils/updateDataState.js';
import { useDashboardData } from './useDashboardData.js';

// State modul tunggal agar konsisten lintas komponen.
const updateState = ref(UPDATE_STATE.IDLE);
const updateCycle = ref(null);
const updateMessage = ref('');
const updateError = ref('');
const lastUpdatedAt = ref(null);
const polling = ref(false);
const updateWindow = ref(normalizeUpdateWindow(null));
const cooldownRemaining = ref(0);
const cooldownCanUpdate = ref(true);

let countdownTimer = null;

export function resetUpdateState(clearFn = clearInterval) {
  if (countdownTimer !== null) {
    clearFn(countdownTimer);
    countdownTimer = null;
  }
  updateState.value = UPDATE_STATE.IDLE;
  updateCycle.value = null;
  updateMessage.value = '';
  updateError.value = '';
  lastUpdatedAt.value = null;
  polling.value = false;
  updateWindow.value = normalizeUpdateWindow(null);
  cooldownRemaining.value = 0;
  cooldownCanUpdate.value = true;
}

/**
 * Komposisi tombol Update Data.
 * Dependensi dapat diganti pada test agar tidak memanggil jaringan.
 */
export function useDataUpdate(deps = {}) {
  const trigger = deps.triggerDataUpdate ?? triggerDataUpdate;
  const fetchStatus = deps.fetchDataUpdateStatus ?? fetchDataUpdateStatus;
  const clearCache = deps.clearGeospatialCache ?? clearGeospatialCache;
  const reload = deps.reloadDashboard ?? (async () => {
    await useDashboardData().loadDashboard();
  });
  const sleep = deps.sleep ?? ((ms) => new Promise((resolve) => setTimeout(resolve, ms)));
  const setIntervalFn = deps.setIntervalFn ?? ((fn, ms) => setInterval(fn, ms));
  const clearIntervalFn = deps.clearIntervalFn ?? ((timer) => clearInterval(timer));

  const isUpdateRunning = computed(() => polling.value);
  const isCooldownActive = computed(() =>
    cooldownRemaining.value > 0
    || (! cooldownCanUpdate.value && Boolean(updateWindow.value.nextAllowedAt))
  );
  const cooldownLabel = computed(() =>
    isCooldownActive.value ? `Dapat diperbarui dalam ${formatCountdown(cooldownRemaining.value)}` : ''
  );
  const updateMeta = computed(() => describeUpdateCycle(updateState.value, updateCycle.value));
  const lastSuccessAt = computed(() => updateWindow.value.lastSuccessAt);
  const lastUpdatedRelative = computed(() => formatRelativeTime(lastSuccessAt.value));
  const lastUpdatedFull = computed(() => formatFullTimestamp(lastSuccessAt.value));

  function stopCountdown() {
    if (countdownTimer !== null) {
      clearIntervalFn(countdownTimer);
      countdownTimer = null;
    }
  }

  function startCountdown() {
    if (countdownTimer !== null) return;
    countdownTimer = setIntervalFn(() => {
      if (cooldownRemaining.value > 0) {
        cooldownRemaining.value -= 1;
      }
      if (cooldownRemaining.value === 0) {
        stopCountdown();
        // Jangan mengaktifkan tombol secara otoritatif: ambil ulang status backend.
        refreshUpdateWindow().catch(() => {});
      }
    }, 1000);
  }

  /**
   * Terapkan updateWindow dari backend. Backend tetap otoritatif.
   */
  function applyUpdateWindow(rawWindow) {
    const normalized = normalizeUpdateWindow(rawWindow);
    updateWindow.value = normalized;
    cooldownRemaining.value = normalized.remainingSeconds;
    cooldownCanUpdate.value = normalized.canUpdate;

    if (isCooldownActive.value) {
      startCountdown();
    } else {
      stopCountdown();
    }
  }

  async function refreshUpdateWindow() {
    try {
      const status = await fetchStatus();
      applyUpdateWindow(status?.updateWindow ?? null);
      if (status?.cycle) {
        updateCycle.value = status.cycle;
      }
      if (! isCooldownActive.value && updateState.value === UPDATE_STATE.COOLDOWN) {
        updateState.value = UPDATE_STATE.IDLE;
        updateMessage.value = 'Batas 24 jam terpenuhi. Anda dapat memperbarui data.';
      }

      return status;
    } catch (_) {
      return null;
    }
  }

  /**
   * Baca siklus terakhir dari PostgreSQL agar status awal tidak kosong.
   */
  async function loadLatestStatus() {
    try {
      const status = await fetchStatus();
      applyUpdateWindow(status?.updateWindow ?? null);

      const cycle = status?.cycle ?? null;
      if (! cycle) return;

      updateCycle.value = cycle;
      const state = resolveUpdateState(cycle);
      if (state !== UPDATE_STATE.IDLE) {
        updateState.value = state;
      }
      if (isTerminalUpdateState(state)) {
        lastUpdatedAt.value = cycle.completed_at ?? cycle.updated_at ?? null;
      }
    } catch (_) {
      // Metadata opsional: dashboard tetap berjalan bila endpoint tidak tersedia.
    }
  }

  async function startUpdate(sources = ['rainfall', 'wfs']) {
    if (polling.value) {
      return { accepted: false, reason: 'IN_PROGRESS' };
    }
    if (isCooldownActive.value) {
      return { accepted: false, reason: 'COOLDOWN_ACTIVE', remainingSeconds: cooldownRemaining.value };
    }

    updateError.value = '';
    updateMessage.value = 'Mengirim permintaan pembaruan…';

    const result = await trigger(sources);
    const outcome = resolveTriggerOutcome(result);
    updateState.value = outcome.state;
    updateMessage.value = outcome.message;

    if (! outcome.accepted) {
      if (outcome.cooldown) {
        applyUpdateWindow({
          last_success_at: outcome.cooldown.lastSuccessAt,
          next_allowed_at: outcome.cooldown.nextAllowedAt,
          remaining_seconds: outcome.cooldown.remainingSeconds,
          can_update: false
        });
      }
      updateError.value = outcome.message;

      return outcome;
    }

    // 202 hanya berarti permintaan diterima; keberhasilan menunggu status terminal.
    updateCycle.value = result.payload ?? null;
    polling.value = true;

    let pollResult;
    try {
      pollResult = await pollUpdateUntilTerminal({
        fetchStatus,
        sleep,
        maxAttempts: deps.maxPollAttempts ?? 75,
        intervalMs: deps.pollIntervalMs ?? 4000,
        onUpdate: ({ status, state }) => {
          updateState.value = state;
          if (status?.cycle) {
            updateCycle.value = status.cycle;
          }
          if (status?.updateWindow) {
            applyUpdateWindow(status.updateWindow);
          }
        }
      });
    } catch (err) {
      pollResult = { state: UPDATE_STATE.UNKNOWN, status: null, timedOut: false, error: err?.message };
    } finally {
      polling.value = false;
    }

    updateState.value = pollResult.state;
    if (pollResult.timedOut) {
      updateError.value = 'Waktu tunggu pembaruan habis. Periksa status sumber data.';
    }

    if (isTerminalUpdateState(pollResult.state)) {
      if (pollResult.state === UPDATE_STATE.SUCCESS) {
        lastUpdatedAt.value = pollResult.status?.cycle?.completed_at ?? new Date().toISOString();
      }

      // Invalidasi cache frontend lalu muat ulang dashboard + layer geospasial.
      try {
        clearCache();
      } catch (_) {
        // Cache opsional.
      }
      try {
        await reload();
      } catch (_) {
        // Data lama tetap ditampilkan bila pemuatan ulang gagal.
      }
    }

    updateMessage.value = describeUpdateCycle(updateState.value, updateCycle.value).message;

    return { accepted: true, state: updateState.value, timedOut: Boolean(pollResult.timedOut) };
  }

  return {
    updateState,
    updateCycle,
    updateMessage,
    updateError,
    lastUpdatedAt,
    lastSuccessAt,
    updateWindow,
    cooldownRemaining,
    isCooldownActive,
    cooldownLabel,
    polling,
    isUpdateRunning,
    updateMeta,
    lastUpdatedRelative,
    lastUpdatedFull,
    startUpdate,
    loadLatestStatus,
    refreshUpdateWindow
  };
}
