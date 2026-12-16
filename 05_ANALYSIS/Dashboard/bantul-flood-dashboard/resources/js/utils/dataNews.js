/**
 * Helper berita terkini lintas sumber data.
 * Semua nilai berasal dari metadata API; tidak ada data dummy.
 */

import { formatWibTimestamp } from './updateNews.js';

export const DATA_SOURCE_GROUPS = [
  { key: 'rainfall', label: 'Satu Data Bantul API', matches: (name) => name.includes('Satu Data Bantul - Curah Hujan') },
  { key: 'risk', label: 'Risiko Banjir (WFS)', matches: (name) => name.includes('Risiko Banjir') },
  { key: 'settlement', label: 'Permukiman Rawan (WFS)', matches: (name) => name.includes('Permukiman Rawan') },
  { key: 'stations', label: 'Stasiun Hujan (WFS)', matches: (name) => name.includes('Stasiun Hujan') },
  { key: 'idw', label: 'Interpolasi IDW', matches: (name) => name.includes('Interpolasi IDW') }
];

const BAD_STATUSES = ['NO_SYNC_LOG', 'NO_DATA', 'DISABLED'];

export function combineSourceStatus(statuses = []) {
  const list = (statuses ?? []).map((s) => String(s ?? 'NO_SYNC_LOG').toUpperCase());
  if (list.includes('FAILED')) return 'FAILED';
  if (list.includes('PARTIAL')) return 'PARTIAL';
  const missing = list.find((s) => BAD_STATUSES.includes(s));
  if (missing) return missing;
  if (list.includes('SUCCESS')) return 'SUCCESS';
  if (list.includes('STATIC_AVAILABLE')) return 'STATIC_AVAILABLE';

  return 'NO_SYNC_LOG';
}

/**
 * @param {Array} dataSources meta.dataSources
 * @returns {Array<{key: string, label: string, status: string, statuses: string[], lastSync: ?string, dataPeriod: string, recordCount: number, coverage: string[]}>}
 */
export function groupDataSourceStatus(dataSources = []) {
  const rows = dataSources ?? [];

  return DATA_SOURCE_GROUPS.map((group) => {
    const entries = rows.filter((s) => group.matches(String(s?.source_name ?? '')));
    const statuses = [...new Set(entries.map((s) => String(s?.status ?? 'NO_SYNC_LOG').toUpperCase()))];
    const syncTimes = entries
      .flatMap((s) => [s?.last_success, s?.last_attempt])
      .filter(Boolean)
      .map(String)
      .sort();
    const periods = [...new Set(entries.map((s) => s?.stored_period).filter(Boolean).map(String))];
    const coverage = [...new Set(entries.map((s) => s?.coverage_status).filter(Boolean).map(String))];

    return {
      key: group.key,
      label: group.label,
      status: combineSourceStatus(statuses),
      statuses,
      lastSync: syncTimes.length > 0 ? syncTimes[syncTimes.length - 1] : null,
      dataPeriod: periods.length > 0 ? periods.join(' / ') : '',
      recordCount: entries.reduce((acc, s) => acc + (Number(s?.record_count) || 0), 0),
      coverage
    };
  });
}

export function sourceStatusLabel(status) {
  const value = String(status ?? '').toUpperCase();
  if (value === 'SUCCESS') return 'SUCCESS';
  if (value === 'PARTIAL') return 'PARTIAL';
  if (value === 'FAILED') return 'FAILED';
  if (value === 'NO_SYNC_LOG') return 'Belum ada riwayat';

  return value || 'Tidak diketahui';
}

export function sourceStatusTone(status) {
  const value = String(status ?? '').toUpperCase();
  if (value === 'SUCCESS' || value === 'STATIC_AVAILABLE') return 'ok';
  if (value === 'PARTIAL') return 'warn';
  if (value === 'FAILED') return 'danger';

  return 'muted';
}

/**
 * Sumber yang benar-benar berubah pada satu berita.
 */
export function describeNewsSources(item = {}) {
  const list = [];
  if (item.rainfall_changed) list.push('Satu Data Bantul API');
  if (item.wfs_changed) list.push('GeoServer WFS');
  if (item.idw_changed) list.push('Interpolasi IDW');

  return list;
}

export function isVerifiedChangeNews(item = {}) {
  return describeNewsSources(item).length > 0;
}

export function isMultiSourceNews(item = {}) {
  return describeNewsSources(item).length > 1;
}

/**
 * Periode data yang tercatat pada berita (bukan waktu sinkronisasi).
 */
export function newsDataPeriod(item = {}) {
  const years = item?.details?.rainfall?.years ?? [];
  if (Array.isArray(years) && years.length > 0) return years.map(String).join(', ');

  return '';
}

export function formatSyncTime(value) {
  return formatWibTimestamp(value, 'Belum tersedia');
}

/**
 * Tahun terbaru dari string periode (mis. "2021–2025" → 2025).
 */
export function latestYearFromPeriod(period = '') {
  const matches = String(period ?? '').match(/\d{4}/g) ?? [];
  if (matches.length === 0) return null;

  return Math.max(...matches.map(Number));
}

/**
 * Periode data terbaru lintas sumber (bukan waktu sinkronisasi).
 */
export function summarizeLatestDataPeriods(sourceStatuses = []) {
  const rows = (sourceStatuses ?? []).map((source) => ({
    key: source.key,
    label: source.label,
    dataPeriod: source.dataPeriod,
    latestYear: latestYearFromPeriod(source.dataPeriod)
  }));
  const withYear = rows.filter((row) => row.latestYear !== null);
  const latestYear = withYear.length > 0 ? Math.max(...withYear.map((row) => row.latestYear)) : null;

  return {
    latestYear,
    sourcesAtLatest: withYear.filter((row) => row.latestYear === latestYear).map((row) => row.label),
    rows
  };
}

export function formatLatestPeriodLabel(summary = {}) {
  if (! summary.latestYear) return 'Periode data belum tersedia';
  const names = summary.sourcesAtLatest?.length > 0 ? ` (${summary.sourcesAtLatest.join(', ')})` : '';

  return `${summary.latestYear}${names}`;
}

/**
 * Hitungan status sumber untuk ringkasan.
 */
export function summarizeSourceHealth(sourceStatuses = []) {
  const counts = { success: 0, partial: 0, failed: 0, noLog: 0 };

  for (const source of sourceStatuses ?? []) {
    const status = String(source?.status ?? '').toUpperCase();
    if (status === 'FAILED') counts.failed++;
    else if (status === 'PARTIAL') counts.partial++;
    else if (status === 'SUCCESS' || status === 'STATIC_AVAILABLE') counts.success++;
    else counts.noLog++;
  }

  return counts;
}

export function latestSyncTime(sourceStatuses = []) {
  const times = (sourceStatuses ?? [])
    .map((source) => source?.lastSync)
    .filter(Boolean)
    .map(String)
    .sort();

  return times.length > 0 ? times[times.length - 1] : null;
}
