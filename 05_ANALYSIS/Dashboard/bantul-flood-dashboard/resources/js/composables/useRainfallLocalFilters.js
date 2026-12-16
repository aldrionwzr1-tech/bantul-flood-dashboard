import { computed } from 'vue';
import { useDashboardData } from './useDashboardData.js';
import { useDashboardFilters } from './useDashboardFilters.js';
import { createRegionFilter } from './useRegionFilterFactory.js';

/**
 * Filter wilayah LOKAL halaman Curah Hujan.
 * State per-instance; nilai awal dari global saat mount, tanpa persistensi module-level.
 */
export function useRainfallLocalFilters() {
  const { sources } = useDashboardData();
  const { selectedKapanewon, selectedKalurahan } = useDashboardFilters();

  return createRegionFilter({
    dimWilayah: computed(() => sources.value.dimWilayah ?? []),
    initial: 'global',
    global: { kapanewon: selectedKapanewon, kalurahan: selectedKalurahan }
  });
}
