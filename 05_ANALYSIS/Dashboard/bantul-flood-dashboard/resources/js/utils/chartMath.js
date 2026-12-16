/**
 * Utilitas matematika chart yang dapat diuji terpisah.
 */

/**
 * Total nilai satu tumpukan (stack) pada indeks tertentu.
 *
 * @param {Array} datasets dataset Chart.js
 * @param {number} index indeks batang
 * @returns {number}
 */
export function computeStackTotals(datasets = [], index = 0) {
  return (datasets ?? []).reduce((sum, dataset) => {
    const value = Number(dataset?.data?.[index]);
    return sum + (Number.isFinite(value) ? value : 0);
  }, 0);
}

/**
 * Persentase perubahan like-for-like: hanya wilayah yang ada pada KEDUA tahun.
 * Rumus: ((jumlah tahun berjalan - jumlah tahun sebelumnya) / jumlah tahun sebelumnya) x 100.
 *
 * @param {Map<string, number>|null} previous
 * @param {Map<string, number>|null} current
 * @returns {number|null}
 */
export function computeLikeForLikePct(previous, current) {
  if (! previous || ! current) return null;

  const common = [...current.keys()].filter((key) => previous.has(key));
  if (common.length === 0) return null;

  const prevSum = common.reduce((acc, key) => acc + (Number(previous.get(key)) || 0), 0);
  const curSum = common.reduce((acc, key) => acc + (Number(current.get(key)) || 0), 0);
  if (prevSum <= 0) return null;

  return Number((((curSum - prevSum) / prevSum) * 100).toFixed(1));
}

/**
 * Batasi posisi X label agar tidak terpotong tepi area chart.
 */
export function clampLabelX(x, textWidth = 0, chartArea = {}) {
  const half = Math.max(0, Number(textWidth) || 0) / 2;
  const left = Number(chartArea.left ?? 0) + half + 2;
  const right = Number(chartArea.right ?? 0) - half - 2;
  const max = Math.max(left, right);
  const value = Number(x);

  if (! Number.isFinite(value)) return left;

  return Math.min(Math.max(value, left), max);
}

/**
 * Mode label stacked chart:
 * - tanpa filter wilayah: hanya total di atas batang;
 * - dengan filter Kapanewon/Kalurahan: label segmen + total.
 *
 * @returns {'total-only'|'full'}
 */
export function resolveStackedLabelMode({ kapanewon = 'all', kalurahan = 'all' } = {}) {
  const normalize = (value) => {
    const text = String(value ?? '').trim();

    return text === '' ? 'all' : text;
  };
  const hasRegionFilter = normalize(kapanewon) !== 'all' || normalize(kalurahan) !== 'all';

  return hasRegionFilter ? 'full' : 'total-only';
}
