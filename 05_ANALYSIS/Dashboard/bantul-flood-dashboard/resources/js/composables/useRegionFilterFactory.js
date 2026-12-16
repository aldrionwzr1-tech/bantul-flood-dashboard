import { computed, ref, watch } from 'vue';
import { normKey } from '../utils/formatters.js';

/**
 * Factory internal filter wilayah.
 *
 * Selalu membuat state baru per pemanggilan (instance-scoped). Tidak ada state
 * module-level, sehingga tidak ada kebocoran antar-instance atau antar-modul.
 *
 * @param {Object} options
 * @param {import('vue').Ref<Array>} options.dimWilayah ref daftar dimensi wilayah
 * @param {'global'|'all'} [options.initial='all'] sumber nilai awal
 * @param {{kapanewon?: import('vue').Ref, kalurahan?: import('vue').Ref}} [options.global] filter global (untuk initial='global')
 * @param {'sync'|'pre'|'post'} [options.flush='sync'] mode flush watcher
 */
export function createRegionFilter({
  dimWilayah,
  initial = 'all',
  global = {},
  flush = 'sync'
} = {}) {
  const fromGlobal = (source) => {
    const value = source?.value;
    return value === undefined || value === null || String(value).trim() === '' ? 'all' : String(value);
  };

  const kapanewon = ref(initial === 'global' ? fromGlobal(global.kapanewon) : 'all');
  const kalurahan = ref(initial === 'global' ? fromGlobal(global.kalurahan) : 'all');

  const kapanewonOptions = computed(() => {
    const rows = dimWilayah?.value ?? [];

    return [...new Set(
      rows.map(r => String(r?.kecamatan ?? '').trim()).filter(Boolean)
    )].sort((a, b) => a.localeCompare(b, 'id-ID'));
  });

  const kalurahanOptions = computed(() => {
    const rows = dimWilayah?.value ?? [];
    const filtered = kapanewon.value === 'all'
      ? rows
      : rows.filter(r => normKey(r.kecamatan) === normKey(kapanewon.value));

    return [...new Set(
      filtered
        .map(r => String(r?.desa || r?.wilayah_kalurahan || r?.kalurahan || '').trim())
        .filter(Boolean)
    )].sort((a, b) => a.localeCompare(b, 'id-ID'));
  });

  function validateKalurahan() {
    if (kalurahan.value !== 'all' && ! kalurahanOptions.value.includes(kalurahan.value)) {
      kalurahan.value = 'all';
    }
  }

  watch(kapanewon, validateKalurahan, { flush });
  // DimWilayah dapat berubah (mis. setelah pembaruan data) tanpa perubahan Kapanewon.
  watch(kalurahanOptions, validateKalurahan, { flush });

  function reset() {
    kapanewon.value = 'all';
    kalurahan.value = 'all';
  }

  return {
    kapanewon,
    kalurahan,
    kapanewonOptions,
    kalurahanOptions,
    reset
  };
}
