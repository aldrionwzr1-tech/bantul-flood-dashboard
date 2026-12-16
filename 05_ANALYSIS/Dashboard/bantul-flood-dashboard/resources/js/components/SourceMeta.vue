<script setup>
import { computed } from 'vue';
import { Database } from '@lucide/vue';
import { formatSourceMeta } from '../utils/dataSourceCatalog.js';

const props = defineProps({
  system: { type: String, default: '' },
  dataset: { type: String, default: '' },
  period: { type: String, default: '' }
});

const text = computed(() => formatSourceMeta(props));
</script>

<template>
  <span v-if="text" class="source-meta-tag" :title="text">
    <Database :size="10" />
    <span>{{ text }}</span>
  </span>
</template>

<style scoped>
.source-meta-tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 10.5px;
  line-height: 1.4;
  color: var(--text-muted);
}

.source-meta-tag svg {
  flex-shrink: 0;
}

.source-meta-tag span {
  overflow-wrap: anywhere;
}
</style>
