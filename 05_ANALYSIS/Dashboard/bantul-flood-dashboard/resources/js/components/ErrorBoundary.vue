<script setup>
import { onErrorCaptured, ref } from 'vue';
import { AlertTriangle, RotateCcw, Home } from '@lucide/vue';

const emit = defineEmits(['back-to-home', 'retry']);

const error = ref(null);

onErrorCaptured((err, instance, info) => {
  console.error('[Page Content Error Boundary]', err, info);
  error.value = {
    message: err?.message || 'Terjadi kendala saat memuat bagian tampilan ini.',
    info: String(info || '')
  };
  return false;
});

function handleBackToHome() {
  error.value = null;
  emit('back-to-home');
}

function handleRetry() {
  error.value = null;
  emit('retry');
}

function clearError() {
  error.value = null;
}

defineExpose({
  clearError
});
</script>

<template>
  <div
    v-if="error"
    class="component-error-boundary card-container"
    role="alert"
    style="margin-bottom: 24px; padding: 24px; border: 1px solid #EF4444; border-radius: var(--radius-lg, 12px); background: rgba(239, 68, 68, 0.08); display: flex; flex-direction: column; gap: 14px;"
  >
    <div style="display: flex; align-items: center; gap: 10px; color: #EF4444; font-weight: 700; font-size: 16px;">
      <AlertTriangle :size="22" />
      <span>Bagian ini gagal dimuat</span>
    </div>
    <p style="margin: 0; font-size: 13.5px; color: var(--text-secondary); line-height: 1.5;">
      {{ error.message }}
    </p>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
      <button
        class="btn btn-primary"
        style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; padding: 8px 16px; cursor: pointer;"
        @click="handleBackToHome"
      >
        <Home :size="15" />
        <span>Kembali ke Beranda</span>
      </button>
      <button
        class="btn btn-outline"
        style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; padding: 8px 16px; cursor: pointer;"
        @click="handleRetry"
      >
        <RotateCcw :size="15" />
        <span>Coba Muat Ulang Tampilan</span>
      </button>
    </div>
  </div>
  <slot v-else />
</template>
