<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Bell, RefreshCw } from '@lucide/vue';
import { fetchUpdateNews } from '../services/dashboardApi.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import {
  formatWibTimestamp,
  getNewsSourceBadges,
  hasMoreNews,
  mapNewsStatus,
  mergeNewsItems,
  summarizeNewsDetails
} from '../utils/updateNews.js';
import {
  describeNewsSources,
  formatLatestPeriodLabel,
  formatSyncTime,
  groupDataSourceStatus,
  isMultiSourceNews,
  latestSyncTime,
  newsDataPeriod,
  sourceStatusLabel,
  sourceStatusTone,
  summarizeLatestDataPeriods,
  summarizeSourceHealth
} from '../utils/dataNews.js';

const PAGE_SIZE = 5;

const items = ref([]);
const total = ref(0);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref('');

const { dataRevision, meta } = useDashboardData();

const mainNews = computed(() => items.value[0] ?? null);
const olderNews = computed(() => items.value.slice(1));
const canLoadMore = computed(() => hasMoreNews(items.value, total.value));
const sourceStatuses = computed(() => groupDataSourceStatus(meta.value?.dataSources ?? []));
const latestPeriods = computed(() => summarizeLatestDataPeriods(sourceStatuses.value));
const sourceHealth = computed(() => summarizeSourceHealth(sourceStatuses.value));
const lastSync = computed(() => latestSyncTime(sourceStatuses.value));

function statusStyle(tone) {
  if (tone === 'ok') return 'background: rgba(16,185,129,.12); color: #047857; border: 1px solid rgba(16,185,129,.35);';
  if (tone === 'warn') return 'background: rgba(245,158,11,.14); color: #B45309; border: 1px solid rgba(245,158,11,.35);';
  if (tone === 'danger') return 'background: rgba(239,68,68,.12); color: #B91C1C; border: 1px solid rgba(239,68,68,.35);';

  return 'background: rgba(100,116,139,.12); color: #475569; border: 1px solid rgba(100,116,139,.35);';
}

async function load({ append = false } = {}) {
  if (append && ! canLoadMore.value) return;

  if (append) {
    loadingMore.value = true;
  } else {
    loading.value = true;
  }
  error.value = '';

  try {
    const response = await fetchUpdateNews({
      limit: PAGE_SIZE,
      offset: append ? items.value.length : 0
    });
    const incoming = Array.isArray(response?.data) ? response.data : [];
    items.value = append ? mergeNewsItems(items.value, incoming) : mergeNewsItems([], incoming);
    total.value = Number(response?.total ?? items.value.length);
  } catch (err) {
    // Endpoint dapat 500 bila tabel PostgreSQL belum dimigrasikan; jangan merusak halaman.
    error.value = err?.status === 500
      ? 'Berita pembaruan belum tersedia: sumber berita belum dikonfigurasi.'
      : 'Gagal memuat berita pembaruan. Silakan coba lagi.';
  } finally {
    loading.value = false;
    loadingMore.value = false;
  }
}

let lastRevision = null;

onMounted(() => {
  lastRevision = dataRevision.value;
  load();
});

watch(dataRevision, (value) => {
  if (lastRevision !== null && value !== lastRevision) {
    lastRevision = value;
    load();
  }
});
</script>

<template>
  <section class="latest-news-section" aria-labelledby="exec-news-heading">
    <div class="exec-section-head-row">
      <div>
        <h2 id="exec-news-heading" class="exec-h2">
          <Bell :size="18" class="exec-icon-blue" />
          <span>Pembaruan Data Terbaru</span>
        </h2>
        <p class="exec-section-sub">
          Ringkasan pembaruan dan sinkronisasi dari seluruh sumber data dashboard. Waktu sinkronisasi dan periode data ditampilkan secara terpisah.
        </p>
      </div>
    </div>

    <div class="news-overview-strip" aria-label="Ringkasan aktualitas data">
      <div class="news-overview-item">
        <span class="news-overview-label">Sinkronisasi terakhir</span>
        <strong>{{ formatSyncTime(lastSync) }}</strong>
      </div>
      <div class="news-overview-item">
        <span class="news-overview-label">Periode data terbaru</span>
        <strong>{{ formatLatestPeriodLabel(latestPeriods) }}</strong>
      </div>
      <div class="news-overview-item">
        <span class="news-overview-label">Status sumber</span>
        <span class="news-overview-chips">
          <span class="news-health-chip is-ok">{{ sourceHealth.success }} sukses</span>
          <span class="news-health-chip is-warn">{{ sourceHealth.partial }} parsial</span>
          <span class="news-health-chip is-danger">{{ sourceHealth.failed }} gagal</span>
          <span class="news-health-chip">{{ sourceHealth.noLog }} belum ada riwayat</span>
        </span>
      </div>
    </div>

    <div v-if="loading" class="news-state-card">
      Memuat berita terkini…
    </div>

    <div v-else-if="error" class="news-state-card news-state-card--error" role="alert">
      <p>{{ error }}</p>
      <button type="button" class="news-retry-btn" @click="load()">
        <RefreshCw :size="12" />
        <span>Coba lagi</span>
      </button>
    </div>

    <div v-else-if="!mainNews" class="news-state-card">
      Belum ada berita perubahan terverifikasi. Ringkasan kondisi data terbaru ditampilkan di bawah.
    </div>

    <template v-else>
      <article class="news-main-card">
        <div class="news-main-top">
          <span class="news-status-pill" :style="statusStyle(mapNewsStatus(mainNews).tone)">
            {{ mapNewsStatus(mainNews).label }}
          </span>
          <span class="news-time">{{ formatWibTimestamp(mainNews.completed_at, 'Waktu tidak tersedia') }}</span>
          <span v-if="isMultiSourceNews(mainNews)" class="news-scope-pill">Pembaruan terpadu</span>
          <span v-else class="news-scope-pill">Satu sumber</span>
        </div>

        <h3 class="news-main-title">{{ mainNews.title }}</h3>
        <p v-if="mainNews.summary" class="news-main-summary">{{ mainNews.summary }}</p>

        <div class="news-badges">
          <span v-for="badge in getNewsSourceBadges(mainNews)" :key="badge" class="news-source-badge">{{ badge }}</span>
        </div>

        <ul v-if="summarizeNewsDetails(mainNews).length > 0" class="news-detail-list">
          <li v-for="detail in summarizeNewsDetails(mainNews)" :key="detail">{{ detail }}</li>
        </ul>

        <div class="news-time-grid">
          <span><strong>Sinkronisasi:</strong> {{ formatSyncTime(mainNews.completed_at) }}</span>
          <span><strong>Periode data:</strong> {{ newsDataPeriod(mainNews) || 'mengikuti sumber masing-masing' }}</span>
        </div>
      </article>

      <div v-if="olderNews.length > 0" class="news-secondary-grid">
        <article v-for="item in olderNews" :key="item.id" class="news-secondary-card">
          <div class="news-main-top">
            <span class="news-status-pill" :style="statusStyle(mapNewsStatus(item).tone)">{{ mapNewsStatus(item).label }}</span>
            <span class="news-time">{{ formatWibTimestamp(item.completed_at, '-') }}</span>
          </div>
          <h4>{{ item.title }}</h4>
          <p>{{ item.summary }}</p>
          <div class="news-badges">
            <span v-for="badge in getNewsSourceBadges(item)" :key="badge" class="news-source-badge">{{ badge }}</span>
          </div>
        </article>
      </div>

      <button v-if="canLoadMore" type="button" class="news-retry-btn" :disabled="loadingMore" @click="load({ append: true })">
        <RefreshCw :size="12" />
        <span>{{ loadingMore ? 'Memuat…' : 'Muat lebih banyak' }}</span>
      </button>
    </template>

    <h3 class="news-subheading">Periode &amp; Status per Sumber</h3>

    <div class="source-status-grid" aria-label="Status sumber data">
      <article v-for="src in sourceStatuses" :key="src.key" class="source-status-card">
        <header class="source-status-header">
          <strong>{{ src.label }}</strong>
          <span class="news-status-pill" :style="statusStyle(sourceStatusTone(src.status))">
            {{ sourceStatusLabel(src.status) }}
          </span>
        </header>
        <p><span>Sinkronisasi</span><span>{{ formatSyncTime(src.lastSync) }}</span></p>
        <p><span>Periode data</span><span>{{ src.dataPeriod || 'Tidak tersedia' }}</span></p>
        <p><span>Record</span><span>{{ src.recordCount }}</span></p>
        <p v-if="src.coverage.length"><span>Cakupan</span><span>{{ src.coverage.join(', ') }}</span></p>
      </article>
    </div>
  </section>
</template>

<style scoped>
.latest-news-section {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 8px;
}

.news-state-card {
  padding: 16px 20px;
  border: 1px solid var(--border-subtle);
  border-radius: 12px;
  background: var(--bg-card);
  font-size: 12.5px;
  color: var(--text-muted);
}

.news-overview-strip {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
}

.news-overview-item {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 10px 12px;
  border: 1px solid var(--border-subtle);
  border-radius: 12px;
  background: var(--bg-card);
  min-width: 0;
}

.news-overview-label {
  font-size: 10px;
  font-weight: 800;
  letter-spacing: .05em;
  text-transform: uppercase;
  color: var(--text-muted);
}

.news-overview-item strong {
  font-size: 12px;
  color: var(--text-main);
  overflow-wrap: break-word;
}

.news-overview-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.news-health-chip {
  font-size: 10px;
  font-weight: 700;
  padding: 2px 7px;
  border-radius: 9999px;
  background: rgba(100, 116, 139, .12);
  color: #475569;
  border: 1px solid rgba(100, 116, 139, .3);
}

.news-health-chip.is-ok { background: rgba(16, 185, 129, .12); color: #047857; border-color: rgba(16, 185, 129, .35); }
.news-health-chip.is-warn { background: rgba(245, 158, 11, .14); color: #B45309; border-color: rgba(245, 158, 11, .35); }
.news-health-chip.is-danger { background: rgba(239, 68, 68, .12); color: #B91C1C; border-color: rgba(239, 68, 68, .35); }

.news-subheading {
  margin: 6px 0 0;
  font-size: 12px;
  font-weight: 800;
  color: var(--text-main);
}

.news-state-card--error p {
  margin: 0;
  color: #B45309;
}

.news-retry-btn {
  margin-top: 10px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border-radius: 9999px;
  border: 1px solid rgba(37, 99, 235, .35);
  background: rgba(37, 99, 235, .10);
  color: #1D4ED8;
  font-size: 11.5px;
  font-weight: 700;
  cursor: pointer;
}

.news-main-card {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 18px 20px;
  border: 1px solid var(--border-subtle);
  border-left: 4px solid #2563EB;
  border-radius: 14px;
  background: var(--bg-card);
  box-shadow: 0 6px 18px rgba(15, 23, 42, .05);
  min-width: 0;
}

.news-main-top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.news-status-pill {
  display: inline-flex;
  align-items: center;
  padding: 3px 9px;
  border-radius: 9999px;
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: .03em;
}

.news-time {
  font-size: 11px;
  color: var(--text-muted);
}

.news-scope-pill {
  font-size: 10px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 9999px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  color: var(--text-muted);
}

.news-main-title {
  margin: 0;
  font-size: 15px;
  font-weight: 800;
  color: var(--text-main);
  line-height: 1.4;
}

.news-main-summary {
  margin: 0;
  font-size: 12.5px;
  line-height: 1.6;
  color: var(--text-secondary);
}

.news-badges {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.news-source-badge {
  font-size: 10.5px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 9999px;
  background: rgba(37, 99, 235, .10);
  color: #1D4ED8;
  border: 1px solid rgba(37, 99, 235, .30);
}

.news-detail-list {
  margin: 0;
  padding-left: 18px;
  font-size: 11.5px;
  line-height: 1.6;
  color: var(--text-muted);
}

.news-time-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 4px 16px;
  font-size: 11px;
  color: var(--text-muted);
  border-top: 1px dashed var(--border-subtle);
  padding-top: 8px;
}

.news-secondary-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.news-secondary-card {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 12px 14px;
  border: 1px solid var(--border-subtle);
  border-radius: 12px;
  background: var(--bg-card);
  min-width: 0;
}

.news-secondary-card h4 {
  margin: 0;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--text-main);
}

.news-secondary-card p {
  margin: 0;
  font-size: 11.5px;
  line-height: 1.55;
  color: var(--text-secondary);
}

.source-status-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
  gap: 10px;
}

.source-status-card {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 12px 14px;
  border: 1px solid var(--border-subtle);
  border-radius: 12px;
  background: var(--bg-card-subtle);
  min-width: 0;
}

.source-status-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 2px;
  min-width: 0;
}

.source-status-header strong {
  font-size: 12px;
  min-width: 0;
  overflow-wrap: break-word;
}

.source-status-card p {
  margin: 0;
  display: flex;
  justify-content: space-between;
  gap: 10px;
  font-size: 10.5px;
  color: var(--text-muted);
  min-width: 0;
}

.source-status-card p span:first-child {
  flex: 1 1 auto;
  min-width: 0;
}

.source-status-card p span:last-child {
  flex: 0 1 auto;
  min-width: 0;
  text-align: right;
  overflow-wrap: break-word;
}

@media (max-width: 800px) {
  .news-overview-strip,
  .news-secondary-grid,
  .news-time-grid {
    grid-template-columns: 1fr;
  }
}
</style>
