import { computed } from 'vue';
import { useDashboardData } from './useDashboardData.js';
import { useDashboardFilters } from './useDashboardFilters.js';
import { createRegionFilter } from './useRegionFilterFactory.js';

/**
 * Filter wilayah LOKAL modul Stasiun Hujan.
 * State per-instance; nilai awal dari global saat mount.
 */
export function useStationLocalFilters() {
  const { sources } = useDashboardData();
  const { selectedKapanewon, selectedKalurahan } = useDashboardFilters();

  return createRegionFilter({
    dimWilayah: computed(() => sources.value.dimWilayah ?? []),
    initial: 'global',
    global: { kapanewon: selectedKapanewon, kalurahan: selectedKalurahan }
  });
}
