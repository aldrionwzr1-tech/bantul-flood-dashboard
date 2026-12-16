/**
 * Normalisasi metadata sumber data dari /api/dashboard (meta.dataSources)
 * untuk kebutuhan tampilan. Status sinkronisasi dan status cakupan SELALU
 * dipisahkan agar tidak saling disamarkan.
 */

export const SYNC_STATUS_META = {
  SUCCESS: { label: 'Sukses', tone: 'ok' },
  PARTIAL: { label: 'Parsial', tone: 'warn' },
  FAILED: { label: 'Gagal', tone: 'danger' },
  OUT_OF_SYNC: { label: 'Sumber Lebih Baru', tone: 'warn' },
  NO_SYNC_LOG: { label: 'Belum Ada Riwayat', tone: 'muted' },
  DISABLED: { label: 'Nonaktif', tone: 'muted' }
};

export const SOURCE_TYPE_LABELS = {
  API: 'API Resmi',
  WFS: 'WFS Geoportal',
  DERIVED: 'Turunan',
  PORTAL_HTML: 'Portal HTML (bukan API resmi)'
};

export const COVERAGE_STATUS_META = {
  SUCCESS: { label: 'Cakupan Penuh', tone: 'ok' },
  PARTIAL: { label: 'Cakupan Parsial', tone: 'warn' },
  NO_DATA: { label: 'Tidak tersedia', tone: 'muted' },
  NOT_EVALUATED: { label: 'Belum dapat dinilai', tone: 'muted' },
  NOT_AVAILABLE: { label: 'Tidak tersedia', tone: 'muted' },
  STATIC_AVAILABLE: { label: 'Tersedia (Statis)', tone: 'ok' },
  AVAILABLE: { label: 'Tersedia (Portal)', tone: 'warn' },
  DISABLED: { label: 'Nonaktif', tone: 'muted' },
  TABLE_UNAVAILABLE: { label: 'Tabel Belum Tersedia', tone: 'muted' }
};

export function formatMetaTimestamp(value) {
  if (value === null || value === undefined || value === '') return 'Belum tersedia';
  const text = String(value).trim();
  if (text === '') return 'Belum tersedia';
  return text.replace('T', ' ').replace(/(\+|Z).*$/, '');
}

export function formatMetaPeriod(value) {
  if (value === null || value === undefined || value === '') return 'Belum tersedia';
  return String(value);
}

export function formatMetaCount(value) {
  // Nol adalah nilai sah; NULL/kosong berarti tidak tersedia.
  if (value === null || value === undefined || value === '') return 'Tidak tersedia';
  const num = Number(value);
  return Number.isFinite(num) ? String(num) : 'Tidak tersedia';
}

/**
 * Sembunyikan sumber Portal HTML nonaktif dari tabel status.
 * Hanya untuk tampilan; metadata backend tetap utuh.
 */
export function omitInactivePortalSource(sources = []) {
  return (sources ?? []).filter((source) => {
    const type = String(source?.source_type ?? '').toLowerCase();
    const name = String(source?.source_name ?? '').toLowerCase();

    return type !== 'portal_html' && ! name.includes('portal html');
  });
}

export function normalizeDataSourceMetadata(sources = []) {
  if (! Array.isArray(sources)) return [];

  return sources
    .filter((s) => s && typeof s === 'object')
    .map((s) => {
      const syncStatus = String(s.status ?? 'NO_SYNC_LOG').toUpperCase();
      const syncMeta = SYNC_STATUS_META[syncStatus] ?? { label: syncStatus, tone: 'muted' };
      const sourceType = String(s.source_type ?? '').toUpperCase();

      const coverageRaw = String(s.coverage_status ?? '').toUpperCase();
      const coverageMeta = coverageRaw
        ? (COVERAGE_STATUS_META[coverageRaw] ?? { label: coverageRaw, tone: 'muted' })
        : null;

      return {
        sourceName: String(s.source_name ?? 'Sumber tidak dikenal'),
        sourceType,
        sourceTypeLabel: SOURCE_TYPE_LABELS[sourceType] ?? (sourceType || 'Tidak diketahui'),
        syncStatus,
        syncLabel: syncMeta.label,
        syncTone: syncMeta.tone,
        coverageStatus: coverageRaw || null,
        coverageLabel: coverageMeta ? coverageMeta.label : 'Tidak tersedia',
        coverageTone: coverageMeta ? coverageMeta.tone : 'muted',
        lastAttempt: formatMetaTimestamp(s.last_attempt),
        lastSuccess: formatMetaTimestamp(s.last_success),
        sourcePeriod: formatMetaPeriod(s.source_period),
        storedPeriod: formatMetaPeriod(s.stored_period),
        recordCount: formatMetaCount(s.record_count),
        notes: String(s.notes ?? '')
      };
    });
}
