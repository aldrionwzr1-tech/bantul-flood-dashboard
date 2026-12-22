<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PageHero from '../components/PageHero.vue';
import { formatNumber, normKey } from '../utils/formatters.js';
import { createBarLabelsPlugin, createDonutLabelsPlugin } from '../utils/chartDataLabels.js';
import SourceMeta from '../components/SourceMeta.vue';
import { buildRiskAnalysisStats } from '../utils/riskAnalysisStats.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useChartManager } from '../composables/useChartManager.js';
import { useTheme } from '../composables/useTheme.js';
import {
  Activity,
  AlertTriangle,
  Building2,
  HelpCircle,
  Info,
  Layers,
  MapPin,
  ShieldAlert
} from '@lucide/vue';

const props = defineProps({
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  }
});

const RISK_CHART_IDS = [
  'risk-class-distribution-chart',
  'risk-kapanewon-ranking-chart',
  'risk-kapanewon-records-chart'
];

const { sources } = useDashboardData();
const {
  kapanewonList
} = useDashboardFilters();
const { replaceChart, destroyChart } = useChartManager();
const { isDarkMode } = useTheme();

// Local Filter & Sort State for Risk Module
const searchRiskText = ref('');
const sortRiskBy = ref('records'); // 'records' | 'score' | 'high_records' | 'name'
const filterRiskClass = ref('all'); // 'all' | 'high' | 'medium' | 'low'
const filterRiskKapanewon = ref('all'); // 'all' | kapanewonName
const filterRiskKalurahan = ref('all'); // 'all' | kalurahanName

const localRegionName = computed(() => {
  if (filterRiskKalurahan.value !== 'all') return `Kalurahan ${filterRiskKalurahan.value}`;
  if (filterRiskKapanewon.value !== 'all') return `Kapanewon ${filterRiskKapanewon.value}`;

  return 'Kabupaten Bantul';
});

// Filter wilayah LOKAL halaman Risiko Banjir (tidak menyentuh filter global).
const localRiskRecords = computed(() => {
  let records = sources.value.riskRecords ?? [];
  if (filterRiskKapanewon.value !== 'all') {
    records = records.filter(r => normKey(r.kecamatan) === normKey(filterRiskKapanewon.value));
  }
  if (filterRiskKalurahan.value !== 'all') {
    records = records.filter(r => normKey(r.desa) === normKey(filterRiskKalurahan.value));
  }

  return records;
});

const riskAnalysisStats = computed(() => buildRiskAnalysisStats(localRiskRecords.value));

const riskKalurahanFilterOptions = computed(() => {
  const rows = riskKalurahanList.value ?? [];
  const filtered = filterRiskKapanewon.value === 'all'
    ? rows
    : rows.filter(r => normKey(r.kapanewon) === normKey(filterRiskKapanewon.value));

  return [...new Set(filtered.map(r => r.kalurahan))].sort((a, b) => a.localeCompare(b, 'id-ID'));
});

watch(filterRiskKapanewon, () => {
  if (filterRiskKalurahan.value !== 'all' && ! riskKalurahanFilterOptions.value.includes(filterRiskKalurahan.value)) {
    filterRiskKalurahan.value = 'all';
  }
});

function resetRiskLocalFilters() {
  filterRiskKapanewon.value = 'all';
  filterRiskKalurahan.value = 'all';
}

const heroMetricsRisk = computed(() => {
  const stats = riskAnalysisStats.value;
  if (!stats || !stats.hasData) {
    return [
      {
        label: 'Jumlah Record Sumber',
        value: 'Data tidak tersedia',
        note: `Tidak ada data risiko di ${localRegionName.value}`
      },
      {
        label: 'Wilayah Unik',
        value: '-',
        note: 'Data tidak tersedia'
      },
      {
        label: 'Rata-rata Tertinggi',
        value: '-',
        note: '-'
      },
      {
        label: 'Record Terbanyak',
        value: '-',
        note: '-'
      }
    ];
  }

  return [
    {
      label: 'Jumlah Record Sumber',
      value: `${stats.totalRecords} Record`,
      note: filterRiskKalurahan.value !== 'all' ? `Kalurahan ${filterRiskKalurahan.value}` : filterRiskKapanewon.value !== 'all' ? `Kapanewon ${filterRiskKapanewon.value}` : '249 Poligon Mikro (Grain Spasial)'
    },
    {
      label: 'Wilayah Unik',
      value: `${stats.uniqueKalurahanCount} Kal / ${stats.uniqueKapanewonCount} Kap`,
      note: 'Wilayah Terfilter'
    },
    {
      label: 'Rata-rata Tertinggi',
      value: `${stats.topMeanKapanewon.name} (${stats.topMeanKapanewon.meanScore})`,
      note: 'Rata-rata Skor Kapanewon'
    },
    {
      label: 'Record Terbanyak',
      value: `${stats.topRecordKapanewon.name} (${stats.topRecordKapanewon.count} Record)`,
      note: 'Bukan Indikator Kerawanan'
    }
  ];
});

// Master Risk Kalurahan List (Semua 75 Kalurahan berdasarkan data aktual sources.riskRecords)
const riskKalurahanList = computed(() => {
  const records = sources.value.riskRecords ?? [];
  const map = new Map();

  records.forEach(r => {
    const desa = (r.desa ?? '').trim();
    const kec = (r.kecamatan ?? '').trim();
    if (!desa) return;
    const key = `${desa.toLowerCase()}|${kec.toLowerCase()}`;
    if (!map.has(key)) {
      map.set(key, {
        kalurahan: desa,
        kapanewon: kec,
        records: [],
        triskValues: new Set()
      });
    }
    const item = map.get(key);
    item.records.push(r);
    if (r.trisk) item.triskValues.add(String(r.trisk));
  });

  const list = [];
  map.forEach(item => {
    const recordCount = item.records.length;
    const scores = item.records.map(r => Number(r.skor_trisk) || 1);
    const maxSkor = Math.max(...scores);
    const sumSkor = scores.reduce((s, v) => s + v, 0);
    const avgSkor = Number((sumSkor / (scores.length || 1)).toFixed(2));
    const highRecordCount = item.records.filter(r => Number(r.skor_trisk) === 3 || Number(r.trisk) >= 5).length;
    const triskString = Array.from(item.triskValues).sort().join(', ');

    let riskClass = 'Sedang';
    let badgeClass = 'badge-risk-medium';
    if (maxSkor === 3 || highRecordCount > 0) {
      riskClass = 'Tinggi';
      badgeClass = 'badge-risk-high';
    } else if (maxSkor === 1) {
      riskClass = 'Rendah';
      badgeClass = 'badge-risk-low';
    }

    list.push({
      kalurahan: item.kalurahan,
      kapanewon: item.kapanewon,
      recordCount,
      highRecordCount,
      maxSkor,
      avgSkor,
      riskClass,
      badgeClass,
      triskString
    });
  });

  return list;
});

// Filtered Risk Table for Analisis Risiko view (Mendukung filter kelas, Kapanewon, dan pencarian)
const filteredRiskTableList = computed(() => {
  const query = searchRiskText.value.trim().toLowerCase();
  const classFilter = filterRiskClass.value;
  const kapFilter = filterRiskKapanewon.value;

  let result = riskKalurahanList.value;

  if (classFilter === 'high') {
    result = result.filter(r => r.riskClass === 'Tinggi');
  } else if (classFilter === 'medium') {
    result = result.filter(r => r.riskClass === 'Sedang');
  } else if (classFilter === 'low') {
    result = result.filter(r => r.riskClass === 'Rendah');
  }

  if (filterRiskKalurahan.value !== 'all') {
    result = result.filter(r => normKey(r.kalurahan) === normKey(filterRiskKalurahan.value));
  } else if (kapFilter && kapFilter !== 'all') {
    result = result.filter(r => r.kapanewon.toLowerCase() === kapFilter.toLowerCase());
  }

  if (query) {
    result = result.filter(r =>
      r.kalurahan.toLowerCase().includes(query) ||
      r.kapanewon.toLowerCase().includes(query) ||
      r.riskClass.toLowerCase().includes(query) ||
      r.triskString.toLowerCase().includes(query)
    );
  }

  if (sortRiskBy.value === 'score') {
    result = [...result].sort((a, b) => b.avgSkor - a.avgSkor || b.maxSkor - a.maxSkor || b.recordCount - a.recordCount);
  } else if (sortRiskBy.value === 'high_records') {
    result = [...result].sort((a, b) => b.highRecordCount - a.highRecordCount || b.recordCount - a.recordCount);
  } else if (sortRiskBy.value === 'name') {
    result = [...result].sort((a, b) => a.kalurahan.localeCompare(b.kalurahan, 'id-ID'));
  } else {
    result = [...result].sort((a, b) => b.recordCount - a.recordCount || b.avgSkor - a.avgSkor);
  }

  return result;
});

function destroyRiskCharts() {
  RISK_CHART_IDS.forEach(id => destroyChart(id));
}

function renderRiskDetailCharts() {
  const stats = riskAnalysisStats.value;
  if (!stats || !stats.totalRecords) {
    destroyRiskCharts();
    return;
  }

  // 1. Chart Distribusi Kelas Risiko (Donut)
  replaceChart('risk-class-distribution-chart', {
    type: 'doughnut',
    data: {
      labels: ['Tinggi (TRISK 5–6)', 'Sedang (TRISK 4)', 'Rendah (TRISK 2–3)'],
      datasets: [{
        data: [
          stats.distribution.tinggi.count,
          stats.distribution.sedang.count,
          stats.distribution.rendah.count
        ],
        backgroundColor: ['#E53935', '#FB8C00', '#FDD835'],
        borderColor: isDarkMode.value ? '#1E293B' : '#FFFFFF',
        borderWidth: 2
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 20, bottom: 20, left: 68, right: 68 }
      },
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            boxWidth: 10,
            usePointStyle: true,
            color: isDarkMode.value ? '#CBD5E1' : '#475569',
            font: { size: 11, weight: '600' },
            padding: 12
          }
        },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              const val = ctx.raw || 0;
              const pct = stats.totalRecords ? ((val / stats.totalRecords) * 100).toFixed(1) : 0;
              return ` ${ctx.label}: ${val} Record (${pct}%)`;
            }
          }
        }
      },
      cutout: '62%'
    },
    plugins: [
      createDonutLabelsPlugin({
        id: 'floodRiskDonutLabels',
        getIsDark: () => isDarkMode.value,
        centerLabel: 'Poligon'
      })
    ]
  });

  // 2. Chart Peringkat Rata-rata Skor TRISK 17 Kapanewon
  const kapMeanData = [...stats.kapRankByMean];
  const kapMeanLabels = kapMeanData.map(k => k.name);
  const kapMeanValues = kapMeanData.map(k => k.meanScore);
  const kapMeanColors = kapMeanValues.map(v => v >= 2.5 ? '#E53935' : v >= 2.0 ? '#FB8C00' : '#3B82F6');

  replaceChart('risk-kapanewon-ranking-chart', {
    type: 'bar',
    data: {
      labels: kapMeanLabels,
      datasets: [{
        label: 'Rata-rata Skor TRISK',
        data: kapMeanValues,
        backgroundColor: kapMeanColors,
        borderRadius: 4
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { right: 38 }
      },
      scales: {
        x: {
          min: 0,
          max: 3,
          grid: { color: isDarkMode.value ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.06)' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#CBD5E1' : '#334155', font: { size: 10 } }
        }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => ` Rata-rata TRISK: ${ctx.raw} (Skala 1–3)`
          }
        }
      }
    },
    plugins: [
      createBarLabelsPlugin({
        id: 'floodRiskMeanBarLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 2)
      })
    ]
  });

  // 3. Chart Jumlah Record Sumber per Kapanewon
  const kapRecData = [...stats.kapRankByRecords];
  const kapRecLabels = kapRecData.map(k => k.name);
  const kapRecValues = kapRecData.map(k => k.count);

  replaceChart('risk-kapanewon-records-chart', {
    type: 'bar',
    data: {
      labels: kapRecLabels,
      datasets: [{
        label: 'Jumlah Record Sumber',
        data: kapRecValues,
        backgroundColor: '#6366F1',
        borderRadius: 4
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { right: 36 }
      },
      scales: {
        x: {
          beginAtZero: true,
          grid: { color: isDarkMode.value ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.06)' },
          ticks: { color: isDarkMode.value ? '#94A3B8' : '#64748B' }
        },
        y: {
          grid: { display: false },
          ticks: { color: isDarkMode.value ? '#CBD5E1' : '#334155', font: { size: 10 } }
        }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => ` ${ctx.raw} Record Sumber (Poligon Zonasi Mikro Dokumen Teknis)`
          }
        }
      }
    },
    plugins: [
      createBarLabelsPlugin({
        id: 'floodRiskRecordBarLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 0)
      })
    ]
  });
}

onMounted(() => {
  nextTick(() => {
    renderRiskDetailCharts();
  });
});

watch(
  [riskAnalysisStats, isDarkMode],
  () => {
    nextTick(() => {
      renderRiskDetailCharts();
    });
  },
  { deep: false }
);

onBeforeUnmount(() => {
  destroyRiskCharts();
});
</script>

<template>
  <PageHero
    eyebrow="MODUL TINGKAT KERAWANAN BENCANA"
    title="Analisis Tingkat Risiko Banjir Wilayah"
    description="Sebaran 249 record sumber poligon zonasi risiko bencana tervalidasi di 75 Kalurahan dan 17 Kapanewon Kabupaten Bantul."
    :metrics="heroMetricsRisk"
    :wallpaper-url="wallpaperUrl"
  />

  <!-- Empty Data Alert jika wilayah tidak memiliki data risiko -->
  <div v-if="!riskAnalysisStats.hasData" class="empty-data-alert card-container">
    <div style="display: flex; align-items: center; gap: 8px; color: #D97706; font-weight: 700; font-size: 16px;">
      <AlertTriangle :size="22" />
      <span>Data tidak tersedia untuk wilayah/periode yang dipilih.</span>
    </div>
    <p class="empty-data-sub">
      Tidak ditemukan catatan risiko banjir untuk {{ localRegionName }}.
    </p>
  </div>

  <template v-else>
    <!-- ===================================================================
         BAGIAN 1: DISTINGSI FUNDAMENTAL: RECORD SUMBER VS WILAYAH UNIK
         (Menjawab Pertanyaan 5, 6, dan 7)
         =================================================================== -->
    <section class="risk-distinction-banner" aria-label="Distingsi Record Sumber vs Wilayah">
      <div class="distinction-header">
        <div class="distinction-title-wrap">
          <span class="panel-title">
            <Info :size="16" />
            <span>Distingsi Data: Jumlah Record Sumber vs Jumlah Wilayah Unik</span>
          </span>
          <span class="grain-badge">Unit Data: Zona Area Peta (Poligon Mikro)</span>
        </div>
        <p class="distinction-lead">
          <strong>PENTING:</strong> Jangan menyamakan <strong>249 zona peta</strong> sebagai 249 wilayah.
          Dataset risiko banjir bersumber dari <strong>249 record poligon zonasi mikro</strong> dokumen teknis daerah yang terdistribusi ke dalam <strong>75 Kalurahan unik</strong> dan <strong>17 Kapanewon unik</strong> di seluruh Kabupaten Bantul.
        </p>
      </div>
      <div class="distinction-kpi-grid">
        <!-- KPI 1: Jumlah Record Sumber (Q5) -->
        <div class="distinction-kpi-card highlight-card">
          <div class="distinction-kpi-top">
            <span class="distinction-kpi-label">Jumlah Zona Peta (Record Sumber)</span>
            <span
              class="info-tooltip-trigger"
              title="Jumlah record sumber pada dataset risiko banjir. Jangan menjadikan jumlah record sebagai indikator tingkat kerawanan."
            >
              <HelpCircle :size="15" />
            </span>
          </div>
          <div class="distinction-kpi-val">{{ riskAnalysisStats.totalRecords }} Zona Peta</div>
          <div class="distinction-kpi-note">
            <strong>Penjelasan:</strong> Jumlah record sumber pada dataset risiko banjir (grain poligon dokumen teknis). Jangan menjadikan jumlah record sebagai indikator tingkat kerawanan.
          </div>
        </div>

        <!-- KPI 2: Kalurahan Unik (Q6) -->
        <div class="distinction-kpi-card">
          <div class="distinction-kpi-top">
            <span class="distinction-kpi-label">Jumlah Kalurahan Unik</span>
            <span class="kpi-icon-pill"><Building2 :size="14" /></span>
          </div>
          <div class="distinction-kpi-val">{{ riskAnalysisStats.uniqueKalurahanCount }} Kalurahan</div>
          <div class="distinction-kpi-note">
            100% dari 75 Kalurahan administratif di Kabupaten Bantul terwakili dalam dataset risiko.
          </div>
        </div>

        <!-- KPI 3: Kapanewon Unik (Q7) -->
        <div class="distinction-kpi-card">
          <div class="distinction-kpi-top">
            <span class="distinction-kpi-label">Jumlah Kapanewon Unik</span>
            <span class="kpi-icon-pill"><MapPin :size="14" /></span>
          </div>
          <div class="distinction-kpi-val">{{ riskAnalysisStats.uniqueKapanewonCount }} Kapanewon</div>
          <div class="distinction-kpi-note">
            100% dari 17 Kapanewon administratif di Kabupaten Bantul tercakup secara lengkap.
          </div>
        </div>
      </div>
    </section>

    <!-- ===================================================================
         BAGIAN 2: 4 TEMUAN UTAMA BERBASIS DATA AKTUAL
         (Menjawab Pertanyaan 1, 2, 3, dan 4)
         =================================================================== -->
    <section class="insights-section" aria-label="Temuan Utama Risiko Banjir">
      <h2 class="section-lead-title"><Info :size="15" /><span>Jawaban Analitik Risiko Berbasis Data Aktual</span></h2>
      <p style="font-size: 12px; color: var(--text-muted); margin: 4px 0 12px; line-height: 1.5;">
        Ringkasan hasil analisis jumlah record zona risiko dan agregasi skor TRISK berdasarkan data yang tersedia.
      </p>
      <div class="insights-grid">
        <!-- Temuan 1: Kapanewon Record Terbanyak (Q1) -->
        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><MapPin :size="15" /></span>
            <span class="insight-card-title">1. Kapanewon Record Terbanyak</span>
          </div>
          <div class="insight-metric-highlight">
            {{ riskAnalysisStats.topRecordKapanewon.name }} · {{ riskAnalysisStats.topRecordKapanewon.count }} Record
          </div>
          <p class="insight-desc-sentence">
            Kapanewon {{ riskAnalysisStats.topRecordKapanewon.name }} memiliki record sumber poligon terbanyak ({{ riskAnalysisStats.topRecordKapanewon.count }} record), disusul {{ riskAnalysisStats.kapRankByRecords[1]?.name }} ({{ riskAnalysisStats.kapRankByRecords[1]?.count }} record) dan {{ riskAnalysisStats.kapRankByRecords[2]?.name }} ({{ riskAnalysisStats.kapRankByRecords[2]?.count }} record).
            <strong>Catatan:</strong> Jumlah record mencerminkan perincian zonasi teknis, bukan indikator kerawanan banjir.
          </p>
          <span class="insight-source-tag">Sumber: 249 Record Poligon Zonasi Mikro</span>
        </article>

        <!-- Temuan 2: Kapanewon Rata-rata TRISK Tertinggi (Q2) -->
        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><Activity :size="15" /></span>
            <span class="insight-card-title">2. Kapanewon TRISK Tertinggi</span>
          </div>
          <div class="insight-metric-highlight">
            {{ riskAnalysisStats.topMeanKapanewon.name }} · Skor {{ riskAnalysisStats.topMeanKapanewon.meanScore }}
          </div>
          <p class="insight-desc-sentence">
            Kapanewon {{ riskAnalysisStats.topMeanKapanewon.name }} mencatat rata-rata skor TRISK tertinggi ({{ riskAnalysisStats.topMeanKapanewon.meanScore }}), diikuti {{ riskAnalysisStats.kapRankByMean[1]?.name }} ({{ riskAnalysisStats.kapRankByMean[1]?.meanScore }}), {{ riskAnalysisStats.kapRankByMean[2]?.name }} ({{ riskAnalysisStats.kapRankByMean[2]?.meanScore }}), dan {{ riskAnalysisStats.kapRankByMean[3]?.name }} ({{ riskAnalysisStats.kapRankByMean[3]?.meanScore }}) pada skala 1 (Rendah) hingga 3 (Tinggi).
          </p>
          <span class="insight-source-tag">Sumber: Agregasi EDA 17 Kapanewon</span>
        </article>

        <!-- Temuan 3: Kalurahan TRISK Tinggi (Q3) -->
        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><ShieldAlert :size="15" /></span>
            <span class="insight-card-title">3. Kalurahan TRISK Tinggi</span>
          </div>
          <div class="insight-metric-highlight">
            {{ riskAnalysisStats.uniqueHighRiskKalurahanCount }} Kalurahan · {{ riskAnalysisStats.distribution.tinggi.count }} Record
          </div>
          <p class="insight-desc-sentence">
            Terdapat {{ riskAnalysisStats.uniqueHighRiskKalurahanCount }} Kalurahan unik yang memiliki zona poligon berstatus Risiko Tinggi (TRISK 5–6 / Skor 3), seperti Sriharjo ({{ riskAnalysisStats.highRiskKalurahanList[0]?.highRecordCount }} record tinggi), Selopamioro ({{ riskAnalysisStats.highRiskKalurahanList[1]?.highRecordCount }}), Trimulyo ({{ riskAnalysisStats.highRiskKalurahanList[2]?.highRecordCount }}), dan Banguntapan ({{ riskAnalysisStats.highRiskKalurahanList[3]?.highRecordCount }}).
          </p>
          <span class="insight-source-tag">Sumber: 53 Kalurahan Unik Terpetakan</span>
        </article>

        <!-- Temuan 4: Distribusi Kelas Risiko (Q4) -->
        <article class="insight-card">
          <div class="insight-card-top">
            <span class="insight-icon-pill"><Layers :size="15" /></span>
            <span class="insight-card-title">4. Distribusi Kelas Risiko</span>
          </div>
          <div class="insight-metric-highlight">
            Tinggi {{ riskAnalysisStats.distribution.tinggi.pct }}% · Rendah {{ riskAnalysisStats.distribution.rendah.pct }}% · Sedang {{ riskAnalysisStats.distribution.sedang.pct }}%
          </div>
          <p class="insight-desc-sentence">
            Dari total 249 record: {{ riskAnalysisStats.distribution.tinggi.count }} record Tinggi (TRISK 5: {{ riskAnalysisStats.distribution.triskDetails['5'] }}, TRISK 6: {{ riskAnalysisStats.distribution.triskDetails['6'] }}), {{ riskAnalysisStats.distribution.rendah.count }} record Rendah (TRISK 2: {{ riskAnalysisStats.distribution.triskDetails['2'] }}, TRISK 3: {{ riskAnalysisStats.distribution.triskDetails['3'] }}), dan {{ riskAnalysisStats.distribution.sedang.count }} record Sedang (TRISK 4: {{ riskAnalysisStats.distribution.triskDetails['4'] }}).
          </p>
          <span class="insight-source-tag">Sumber: Distribusi 5 Tingkat TRISK</span>
        </article>
      </div>
    </section>

    <!-- ===================================================================
         BAGIAN 3: GRID VISUALISASI GRAFIK INTERAKTIF
         (Grafik Distribusi Kelas Risiko & Peringkat Kapanewon)
         =================================================================== -->
    <div class="risk-charts-grid">
      <!-- Grafik 1: Distribusi Kelas Risiko (Q4) -->
      <article class="chart-card">
        <div class="chart-card-header">
          <h3 class="chart-card-title">
            <ShieldAlert :size="16" />
            <span>Distribusi Kelas Risiko Banjir (249 Record)</span>
          </h3>
          <p class="chart-card-subtitle">
            Proporsi 249 record sumber berdasarkan kategori risiko validasi teknis
          </p>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="risk-class-distribution-chart" aria-label="Grafik Distribusi Kelas Risiko"></canvas>
        </div>
        <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:trisk_banjir" period="Data statis" style="margin-top: 8px;" />
        <div class="trisk-breakdown-chips">
          <span class="trisk-chip" title="Kelas Risiko Tinggi (TRISK 5 & 6)">
            <span class="risk-color-dot dot-high"></span>
            Tinggi: <strong class="trisk-chip-count">{{ riskAnalysisStats.distribution.tinggi.count }}</strong> ({{ riskAnalysisStats.distribution.tinggi.pct }}%)
          </span>
          <span class="trisk-chip" title="Kelas Risiko Sedang (TRISK 4)">
            <span class="risk-color-dot dot-medium"></span>
            Sedang: <strong class="trisk-chip-count">{{ riskAnalysisStats.distribution.sedang.count }}</strong> ({{ riskAnalysisStats.distribution.sedang.pct }}%)
          </span>
          <span class="trisk-chip" title="Kelas Risiko Rendah (TRISK 2 & 3)">
            <span class="risk-color-dot dot-low"></span>
            Rendah: <strong class="trisk-chip-count">{{ riskAnalysisStats.distribution.rendah.count }}</strong> ({{ riskAnalysisStats.distribution.rendah.pct }}%)
          </span>
        </div>
      </article>

      <!-- Grafik 2: Peringkat Rata-rata Skor TRISK 17 Kapanewon (Q2) -->
      <article class="chart-card">
        <div class="chart-card-header">
          <h3 class="chart-card-title">
            <Activity :size="16" />
            <span>Peringkat 17 Kapanewon: Rata-rata Skor TRISK</span>
          </h3>
          <p class="chart-card-subtitle">
            Rata-rata skor risiko deskriptif (Skala 1 = Rendah, 2 = Sedang, 3 = Tinggi)
          </p>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="risk-kapanewon-ranking-chart" aria-label="Grafik Peringkat Rata-rata TRISK"></canvas>
        </div>
        <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:trisk_banjir" period="Data statis" style="margin-top: 8px;" />
      </article>

      <!-- Grafik 3: Jumlah Record Sumber per Kapanewon (Q1) -->
      <article class="chart-card">
        <div class="chart-card-header">
          <h3 class="chart-card-title">
            <MapPin :size="16" />
            <span>Sebaran Jumlah Record Sumber per Kapanewon</span>
          </h3>
          <p class="chart-card-subtitle">
            <strong>Peringatan:</strong> Jumlah record mencerminkan grain/poligon zonasi dokumen teknis daerah, bukan indikator tingkat kerawanan wilayah.
          </p>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="risk-kapanewon-records-chart" aria-label="Grafik Record per Kapanewon"></canvas>
        </div>
        <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:trisk_banjir" period="Data statis" style="margin-top: 8px;" />
      </article>
    </div>

    <!-- ===================================================================
         BAGIAN 3B: TRANSPARANSI DATASET, KLASIFIKASI & KETERBATASAN TRISK
         =================================================================== -->
    <section class="card-container risk-transparency-section" aria-label="Metodologi dan Keterbatasan Data Risiko Banjir">
      <div class="panel-header-row" style="margin-bottom: 12px;">
        <span class="panel-title">
          <Info :size="16" />
          <span>Metodologi Dataset &amp; Keterbatasan Klasifikasi Risiko (TRISK)</span>
        </span>
        <span class="grain-badge">Statis · Tanpa Dimensi Tahun · Non-Real-Time</span>
      </div>

      <div class="risk-transparency-grid">
        <div class="risk-meta-box">
          <h3 class="risk-sub-heading">Status Dataset</h3>
        <p style="font-size: 11px; color: var(--text-muted); margin: 2px 0 8px; line-height: 1.5;">Ringkasan asal, layer, dan status data risiko yang sedang ditampilkan.</p>
          <ul class="risk-meta-list">
            <li><strong>Sumber:</strong> Geoportal Pemkab Bantul / BPBD</li>
            <li><strong>Layer WFS:</strong> <code>geonode:trisk_banjir</code></li>
            <li><strong>Jumlah &amp; Cakupan:</strong> 249 poligon · 75 Kalurahan</li>
            <li><strong>Periode:</strong> Statis, tanpa dimensi tahun</li>
            <li><strong>Klasifikasi:</strong> Tinggi, Sedang, Rendah</li>
          </ul>
        </div>

        <div class="risk-meta-box">
          <h3 class="risk-sub-heading">Distribusi Klasifikasi Aktual (249 Poligon)</h3>
        <p style="font-size: 11px; color: var(--text-muted); margin: 2px 0 8px; line-height: 1.5;">Jumlah poligon per kelas risiko berdasarkan atribut TRISK yang tersedia.</p>
          <table class="risk-mini-table">
            <thead>
              <tr>
                <th>Kelas Risiko</th>
                <th style="text-align: right;">Jumlah Poligon</th>
                <th style="text-align: right;">Persentase</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td><span class="risk-color-dot dot-high"></span> Tinggi</td>
                <td style="text-align: right;"><strong>{{ riskAnalysisStats.distribution.tinggi.count }}</strong></td>
                <td style="text-align: right;">{{ riskAnalysisStats.distribution.tinggi.pct }}%</td>
              </tr>
              <tr>
                <td><span class="risk-color-dot dot-medium"></span> Sedang</td>
                <td style="text-align: right;"><strong>{{ riskAnalysisStats.distribution.sedang.count }}</strong></td>
                <td style="text-align: right;">{{ riskAnalysisStats.distribution.sedang.pct }}%</td>
              </tr>
              <tr>
                <td><span class="risk-color-dot dot-low"></span> Rendah</td>
                <td style="text-align: right;"><strong>{{ riskAnalysisStats.distribution.rendah.count }}</strong></td>
                <td style="text-align: right;">{{ riskAnalysisStats.distribution.rendah.pct }}%</td>
              </tr>
              <tr class="risk-mini-total">
                <td><strong>Total</strong></td>
                <td style="text-align: right;"><strong>{{ riskAnalysisStats.totalRecords }}</strong></td>
                <td style="text-align: right;"><strong>100%</strong></td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="risk-meta-box risk-meta-box-wide">
          <h3 class="risk-sub-heading">Catatan Keterbatasan Skor &amp; Penggunaan</h3>
        <p style="font-size: 11px; color: var(--text-muted); margin: 2px 0 8px; line-height: 1.5;">Hal yang perlu dipertimbangkan sebelum memakai skor risiko untuk keputusan.</p>
          <ul class="risk-meta-list">
            <li>Data merupakan zonasi risiko banjir dari dataset geospasial yang tersedia pada Geoportal Bantul.</li>
            <li>Formula dan bobot penyusun skor TRISK dari sumber hulu belum terdokumentasi pada API yang diperiksa; oleh karena itu, dashboard menyajikan klasifikasi berdasarkan atribut dan aturan pengelompokan yang tersedia.</li>
            <li>Data ini tidak menunjukkan kejadian banjir aktual pada waktu tertentu, bersifat statis tanpa dimensi tahun, dan <strong>bukan sistem peringatan dini banjir real-time</strong>.</li>
          </ul>
        </div>
      </div>
    </section>

    <!-- ===================================================================
         BAGIAN 4: TABEL INTERAKTIF 75 KALURAHAN & STATUS TRISK
         (Menjawab Pertanyaan 3 secara mendalam dan fleksibel)
         =================================================================== -->
    <div class="card-container">
      <div class="panel-header-row" style="flex-wrap: wrap; gap: 12px;">
        <div>
          <span class="panel-title">
            <ShieldAlert :size="15" />
            <span>Daftar 75 Kalurahan & Status Risiko Bencana</span>
          </span>
          <p style="font-size: 11.5px; color: var(--text-muted); margin: 2px 0 0; line-height: 1.5;">
            Daftar seluruh kalurahan beserta kelas risiko banjir TRISK dari dataset WFS Geoportal Bantul.
          </p>
          <span style="display: block; font-size: 12px; color: var(--text-muted); margin-top: 2px;">
            Menampilkan {{ filteredRiskTableList.length }} dari {{ riskKalurahanList.length }} Kalurahan unik di Kabupaten Bantul
          </span>
        </div>

        <!-- Filter Controls -->
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
          <label for="risk-search-input" class="sr-only">Cari Kalurahan atau Kapanewon</label>
          <input
            id="risk-search-input"
            v-model="searchRiskText"
            type="text"
            placeholder="Cari Kalurahan / Kapanewon..."
            class="custom-select"
            style="padding: 5px 12px; width: 200px;"
          />

          <label for="risk-kapanewon-filter" class="sr-only">Filter Wilayah Kapanewon Risiko Banjir</label>
          <select id="risk-kapanewon-filter" v-model="filterRiskKapanewon" class="custom-select" style="padding: 5px 22px 5px 10px;">
            <option value="all">Semua Kapanewon (17)</option>
            <option v-for="k in kapanewonList" :key="k" :value="k">{{ k }}</option>
          </select>

          <label for="risk-kalurahan-filter" class="sr-only">Filter Wilayah Kalurahan Risiko Banjir</label>
          <select id="risk-kalurahan-filter" v-model="filterRiskKalurahan" class="custom-select" style="padding: 5px 22px 5px 10px;">
            <option value="all">Semua Kalurahan{{ filterRiskKapanewon !== 'all' ? ` (${riskKalurahanFilterOptions.length})` : '' }}</option>
            <option v-for="k in riskKalurahanFilterOptions" :key="k" :value="k">{{ k }}</option>
          </select>

          <button type="button" class="filter-pill-btn" @click="resetRiskLocalFilters">
            Reset Filter
          </button>

          <label for="risk-sort-by" class="sr-only">Urutkan Tabel Risiko Banjir</label>
          <select id="risk-sort-by" v-model="sortRiskBy" class="custom-select" style="padding: 5px 22px 5px 10px;">
            <option value="records">Urutkan: Record Terbanyak</option>
            <option value="high_records">Urutkan: Record Tinggi Terbanyak</option>
            <option value="score">Urutkan: Skor Tertinggi</option>
            <option value="name">Urutkan: Nama (A–Z)</option>
          </select>
        </div>
      </div>

      <!-- Filter Pills Row (Q3 Quick Filter) -->
      <div class="filter-pills-row">
        <button
          type="button"
          class="filter-pill-btn"
          :class="{ 'is-active': filterRiskClass === 'all' }"
          @click="filterRiskClass = 'all'"
        >
          Semua Kalurahan ({{ riskKalurahanList.length }})
        </button>
        <button
          type="button"
          class="filter-pill-btn"
          :class="{ 'is-active': filterRiskClass === 'high' }"
          @click="filterRiskClass = 'high'"
          title="Filter hanya Kalurahan yang memiliki zona risiko Tinggi"
        >
          🔴 Hanya TRISK Tinggi ({{ riskAnalysisStats.uniqueHighRiskKalurahanCount }})
        </button>
        <button
          type="button"
          class="filter-pill-btn"
          :class="{ 'is-active': filterRiskClass === 'medium' }"
          @click="filterRiskClass = 'medium'"
        >
          🟠 TRISK Sedang (7)
        </button>
        <button
          type="button"
          class="filter-pill-btn"
          :class="{ 'is-active': filterRiskClass === 'low' }"
          @click="filterRiskClass = 'low'"
        >
          🟡 TRISK Rendah (15)
        </button>
      </div>

      <!-- Tabel Data -->
      <div class="top10-table-wrap" style="max-height: 480px">
        <table class="top10-table">
          <thead>
            <tr>
              <th>Kalurahan</th>
              <th>Kapanewon</th>
              <th>Status TRISK Tertinggi</th>
              <th style="text-align: right">Rata-rata Skor</th>
              <th style="text-align: right" title="Jumlah record sumber pada dataset risiko banjir. Jangan menjadikan jumlah record sebagai indikator tingkat kerawanan.">
                Jumlah Record Sumber ⓘ
              </th>
              <th style="text-align: right">Record Tinggi</th>
              <th>Nilai TRISK Terdata</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filteredRiskTableList.length === 0">
              <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 24px; font-size: 13px;">
                Data tidak tersedia untuk wilayah/periode yang dipilih.
              </td>
            </tr>
            <tr v-for="item in filteredRiskTableList" :key="item.kalurahan">
              <td><strong>{{ item.kalurahan }}</strong></td>
              <td>{{ item.kapanewon }}</td>
              <td><span class="badge-risk" :class="item.badgeClass">{{ item.riskClass }}</span></td>
              <td style="text-align: right; font-weight: 600">{{ item.avgSkor }}</td>
              <td style="text-align: right; font-weight: 700" :title="'Jumlah record sumber pada dataset risiko banjir untuk Kalurahan ' + item.kalurahan">
                {{ item.recordCount }}
              </td>
              <td style="text-align: right; font-weight: 600; color: item.highRecordCount > 0 ? '#E53935' : 'inherit'">
                {{ item.highRecordCount }}
              </td>
              <td>
                <span style="font-size: 11px; color: var(--text-muted); font-family: monospace;">{{ item.triskString }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ===================================================================
         BAGIAN 5: CATATAN METODOLOGI & BATASAN GEOSPASIAL
         =================================================================== -->
    <article class="methodology-notice-card">
      <Info :size="18" class="methodology-icon" />
      <div class="methodology-body">
        <span class="methodology-title">Catatan Metodologi & Integritas Dataset Risiko</span>
        <p class="methodology-text">
          Dataset risiko banjir bersumber dari WFS Geoportal Kabupaten Bantul (<code>geonode:trisk_banjir</code>) dengan total <strong>249 record poligon zonasi mikro</strong>.
          Seluruh 249 record dipelihara tanpa deduplikasi buatan agar grain spasial tidak hilang.
          Data ini terintegrasi penuh ke <strong>75 Kalurahan unik</strong> dan <strong>17 Kapanewon unik</strong> Kabupaten Bantul dengan normalisasi nama wilayah terverifikasi.
        </p>
      </div>
    </article>
  </template>
</template>

<style scoped>
.risk-transparency-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

@media (max-width: 768px) {
  .risk-transparency-grid {
    grid-template-columns: 1fr;
  }
}

.risk-meta-box {
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: var(--radius-md);
  padding: 12px 14px;
}

.risk-meta-box-wide {
  grid-column: 1 / -1;
}

.risk-sub-heading {
  margin: 0 0 8px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--text-main);
}

.risk-meta-list {
  margin: 0;
  padding-left: 16px;
  font-size: 12px;
  line-height: 1.55;
  color: var(--text-muted);
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.risk-meta-list strong,
.risk-meta-list code {
  color: var(--text-main);
}

.risk-mini-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12px;
  color: var(--text-main);
}

.risk-mini-table th,
.risk-mini-table td {
  padding: 5px 6px;
  border-bottom: 1px solid var(--border-subtle);
}

.risk-mini-table th {
  text-align: left;
  font-size: 11px;
  color: var(--text-muted);
  font-weight: 600;
}

.risk-mini-total td {
  border-bottom: none;
  padding-top: 7px;
}
</style>
