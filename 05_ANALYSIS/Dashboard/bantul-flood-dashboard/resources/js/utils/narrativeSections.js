/**
 * Memecah narasi menjadi item tampilan TANPA mengubah isi teks.
 * - mode 'lines': satu item per baris, nomor awal ("1. ") dipindah ke badge.
 * - mode 'sentences': pecah pada akhir kalimat diikuti huruf kapital/angka.
 */
export function splitNarrativeItems(text = '', { mode = 'auto' } = {}) {
  const raw = String(text ?? '').trim();
  if (raw === '') return [];

  if (mode === 'lines' || (mode === 'auto' && raw.includes('\n'))) {
    return raw
      .split(/\r?\n/)
      .map((line) => line.trim())
      .filter(Boolean)
      .map((line) => line.replace(/^\d+\.\s*/, ''));
  }

  return raw
    .split(/(?<=\.)\s+(?=[A-Z0-9])/)
    .map((part) => part.trim())
    .filter(Boolean);
}
