/**
 * Logika murni untuk tombol Update Data:
 * pemetaan status siklus, hasil pemicu HTTP, polling, dan format waktu.
 * Tidak bergantung pada DOM/Vue agar dapat diuji terpisah.
 */

export const UPDATE_STATE = {
  IDLE: 'IDLE',
  PENDING: 'PENDING',
  RUNNING: 'RUNNING',
  SUCCESS: 'SUCCESS',
  PARTIAL: 'PARTIAL',
  FAILED: 'FAILED',
  UNKNOWN: 'UNKNOWN',
  COOLDOWN: 'COOLDOWN'
};

export const TERMINAL_UPDATE_STATES = ['SUCCESS', 'PARTIAL', 'FAILED'];

export function resolveUpdateState(cycle) {
  if (! cycle || typeof cycle !== 'object') return UPDATE_STATE.IDLE;

  const status = String(cycle.status ?? '').toUpperCase();
  if (status === 'PENDING' || status === 'RUNNING') return status;
  if (status === 'SUCCESS' || status === 'PARTIAL' || status === 'FAILED') return status;

  return UPDATE_STATE.IDLE;
}

export function isTerminalUpdateState(state) {
  return TERMINAL_UPDATE_STATES.includes(String(state ?? '').toUpperCase());
}

export function resolveTriggerOutcome(result = {}) {
  const status = Number(result.status ?? 0);

  if (result.ok) {
    return {
      accepted: true,
      state: UPDATE_STATE.PENDING,
      message: 'Permintaan pembaruan dikirim. Menunggu proses dimulai…'
    };
  }
  if (result.conflict || status === 409) {
    return {
      accepted: false,
      state: UPDATE_STATE.RUNNING,
      message: 'Pembaruan lain sedang berjalan. Tunggu hingga selesai lalu coba lagi.'
    };
  }
  if (status === 429) {
    const reason = String(result?.payload?.reason ?? '').toUpperCase();
    if (reason === 'COOLDOWN_ACTIVE' || reason === 'COOLDOWN_24H') {
      const remaining = Math.max(0, Math.floor(Number(result?.payload?.remaining_seconds ?? 0)));
      return {
        accepted: false,
        state: UPDATE_STATE.COOLDOWN,
        cooldown: {
          lastSuccessAt: result?.payload?.last_success_at ?? null,
          nextAllowedAt: result?.payload?.next_allowed_at ?? null,
          remainingSeconds: remaining
        },
        message: `Pembaruan berikutnya diizinkan dalam ${formatCountdown(remaining)}.`
      };
    }

    return { accepted: false, state: UPDATE_STATE.FAILED, message: 'Terlalu banyak permintaan. Coba lagi beberapa saat.' };
  }
  if (status === 401) {
    return { accepted: false, state: UPDATE_STATE.FAILED, message: 'Akses ditolak: token pembaruan tidak valid.' };
  }
  if (status === 422) {
    return { accepted: false, state: UPDATE_STATE.FAILED, message: 'Permintaan tidak valid: periksa pilihan sumber data.' };
  }
  if (status === 503) {
    return { accepted: false, state: UPDATE_STATE.FAILED, message: 'Pembaruan gagal dimulai. Coba lagi nanti.' };
  }

  return { accepted: false, state: UPDATE_STATE.FAILED, message: 'Gagal menghubungi layanan pembaruan data.' };
}

/**
 * Normalisasi updateWindow dari backend.
 */
export function normalizeUpdateWindow(window = null) {
  const empty = {
    lastSuccessAt: null,
    nextAllowedAt: null,
    remainingSeconds: 0,
    canUpdate: true,
    isRunning: false
  };
  if (! window || typeof window !== 'object') return empty;

  const remaining = Number(window.remaining_seconds ?? 0);
  const remainingSeconds = Number.isFinite(remaining) ? Math.max(0, Math.floor(remaining)) : 0;

  return {
    lastSuccessAt: window.last_success_at ?? null,
    nextAllowedAt: window.next_allowed_at ?? null,
    remainingSeconds,
    canUpdate: window.can_update !== undefined ? Boolean(window.can_update) : remainingSeconds <= 0,
    isRunning: Boolean(window.is_running)
  };
}

export function formatCountdown(totalSeconds) {
  const seconds = Math.max(0, Math.floor(Number(totalSeconds) || 0));
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;

  return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
}

export function describeUpdateCycle(state, cycle = null) {
  switch (String(state ?? '').toUpperCase()) {
    case UPDATE_STATE.PENDING:
      return { label: 'Menunggu', message: 'Permintaan diterima, menunggu proses dimulai…', tone: 'warn' };
    case UPDATE_STATE.RUNNING:
      return { label: 'Memperbarui', message: 'Sinkronisasi sedang berjalan. Data lama tetap ditampilkan.', tone: 'warn' };
    case UPDATE_STATE.SUCCESS:
      return { label: 'Berhasil', message: 'Seluruh sumber berhasil diperbarui.', tone: 'ok' };
    case UPDATE_STATE.PARTIAL:
      return { label: 'Parsial', message: 'Sebagian sumber gagal diperbarui. Data lama dipertahankan.', tone: 'warn' };
    case UPDATE_STATE.FAILED:
      return {
        label: 'Gagal',
        message: cycle?.error_message
          ? `Pembaruan gagal: ${cycle.error_message}`
          : 'Pembaruan gagal. Data lama tetap ditampilkan.',
        tone: 'danger'
      };
    case UPDATE_STATE.UNKNOWN:
      return {
        label: 'Tidak Diketahui',
        message: 'Status pembaruan tidak diketahui (waktu tunggu habis/koneksi terputus). Proses mungkin masih berjalan; periksa kembali beberapa saat lagi.',
        tone: 'warn'
      };
    case UPDATE_STATE.COOLDOWN:
      return {
        label: 'Tunggu',
        message: 'Batas pembaruan 24 jam belum terpenuhi.',
        tone: 'warn'
      };
    default:
      return { label: 'Update Data', message: '', tone: 'muted' };
  }
}

export function formatRelativeTime(value, now = Date.now()) {
  if (value === null || value === undefined || value === '') return '';

  const ts = new Date(value).getTime();
  if (! Number.isFinite(ts)) return '';

  const diffSeconds = Math.max(0, Math.floor((now - ts) / 1000));
  if (diffSeconds < 60) return 'baru saja';

  const minutes = Math.floor(diffSeconds / 60);
  if (minutes < 60) return `${minutes} menit lalu`;

  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} jam lalu`;

  return `${Math.floor(hours / 24)} hari lalu`;
}

export function formatFullTimestamp(value) {
  if (value === null || value === undefined || value === '') return '';

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';

  return new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short'
  }).format(date);
}

/**
 * Polling status hingga terminal. `sleep` dapat diganti pada test.
 */
export async function pollUpdateUntilTerminal({
  fetchStatus,
  onUpdate,
  maxAttempts = 75,
  intervalMs = 4000,
  sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
}) {
  for (let attempt = 1; attempt <= maxAttempts; attempt++) {
    const status = await fetchStatus();
    const state = resolveUpdateState(status?.cycle);
    if (typeof onUpdate === 'function') {
      onUpdate({ status, state, attempt });
    }
    if (isTerminalUpdateState(state)) {
      return { status, state, attempts: attempt, timedOut: false };
    }
    await sleep(intervalMs);
  }

  return { status: null, state: UPDATE_STATE.UNKNOWN, attempts: maxAttempts, timedOut: true };
}
