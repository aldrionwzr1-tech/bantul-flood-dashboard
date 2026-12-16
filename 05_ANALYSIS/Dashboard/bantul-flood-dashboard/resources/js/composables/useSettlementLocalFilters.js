import { computed } from 'vue';
import { useDashboardData } from './useDashboardData.js';
import { createRegionFilter } from './useRegionFilterFactory.js';

/**
 * Filter wilayah LOKAL modul Permukiman Rawan.
 * State per-instance; selalu mulai dari `all` (tidak mewarisi filter global).
 */
export function useSettlementLocalFilters() {
  const { sources } = useDashboardData();

  return createRegionFilter({
    dimWilayah: computed(() => sources.value.dimWilayah ?? []),
    initial: 'all'
  });
}
