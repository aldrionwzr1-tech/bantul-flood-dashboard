/**
 * Utilitas murni untuk feed berita pembaruan data.
 * Tidak bergantung DOM/Vue agar dapat diuji terpisah.
 */

export const NEWS_SOURCE_BADGES = [
  { key: 'rainfall_changed', label: 'Curah Hujan' },
  { key: 'wfs_changed', label: 'WFS' },
  { key: 'idw_changed', label: 'IDW' }
];

/**
 * Format waktu eksplisit Asia/Jakarta (WIB), apa pun zona waktu browser.
 */
export function formatWibTimestamp(value, fallback = '') {
  if (value === null || value === undefined || value === '') return fallback;

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return fallback;

  const text = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'medium',
    timeStyle: 'short'
  }).format(date);

  return `${text} WIB`;
}

export function getNewsSourceBadges(item = {}) {
  return NEWS_SOURCE_BADGES.filter((badge) => Boolean(item?.[badge.key])).map((badge) => badge.label);
}

export function mapNewsStatus(item = {}) {
  const status = String(item?.status ?? '').toUpperCase();
  if (status === 'PARTIAL' || item?.is_partial) {
    return { label: 'Sebagian sumber', tone: 'warn' };
  }
  if (status === 'SUCCESS') {
    return { label: 'Berhasil', tone: 'ok' };
  }

  return { label: 'Tidak diketahui', tone: 'muted' };
}

/**
 * Ringkasan rincian perubahan yang aman ditampilkan (tanpa label FULL/PARTIAL tahun).
 */
export function summarizeNewsDetails(item = {}) {
  const details = item?.details ?? {};
  const parts = [];

  const rainfall = Number(details?.rainfall?.count ?? 0);
  if (Number.isFinite(rainfall) && rainfall > 0) {
    parts.push(`${rainfall} periode curah hujan berubah`);
  }

  const wfs = Number(details?.wfs?.total ?? 0);
  if (Number.isFinite(wfs) && wfs > 0) {
    parts.push(`${wfs} fitur WFS berubah`);
  }

  if (details?.idw?.changed) {
    const idw = details.idw;
    const changed = Number(idw.baris_baru ?? 0) + Number(idw.baris_berubah ?? 0) + Number(idw.baris_hilang ?? 0);
    parts.push(`${Number.isFinite(changed) ? changed : 0} baris IDW berubah`);
  }

  return parts;
}

/**
 * Gabungkan berita lama + baru, dedupe berdasarkan id, urut terbaru lebih dahulu.
 */
export function mergeNewsItems(existing = [], incoming = []) {
  const map = new Map();
  for (const item of [...(existing ?? []), ...(incoming ?? [])]) {
    if (item && item.id !== undefined && item.id !== null) {
      map.set(String(item.id), item);
    }
  }

  const timestamp = (item) => {
    const ts = new Date(item?.completed_at ?? 0).getTime();
    return Number.isFinite(ts) ? ts : 0;
  };

  return Array.from(map.values()).sort((a, b) =>
    timestamp(b) - timestamp(a) || Number(b.id) - Number(a.id)
  );
}

export function hasMoreNews(items = [], total = 0) {
  return items.length < Number(total || 0);
}

/**
 * Section berita hanya ditampilkan bila ada isi, sedang memuat, atau error yang dapat dicoba ulang.
 * Daftar kosong yang sukses tidak menampilkan apa pun.
 */
export function shouldShowNewsSection({ items = [], loading = false, error = '' } = {}) {
  return (items?.length ?? 0) > 0 || Boolean(loading) || Boolean(error);
}
