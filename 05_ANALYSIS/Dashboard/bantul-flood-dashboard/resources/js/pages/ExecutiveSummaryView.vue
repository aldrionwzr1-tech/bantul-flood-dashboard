<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, watch } from 'vue';
import L from 'leaflet';
import PageHero from '../components/PageHero.vue';
import UpdateNewsFeed from '../components/UpdateNewsFeed.vue';
import { formatNumber, normKey } from '../utils/formatters.js';
import { createDonutLabelsPlugin } from '../utils/chartDataLabels.js';
import { extractRainfallYears, extractSettlementYears, formatPeriodRange, getIndicatorCount, getLatestYear, summarizeSettlementYear } from '../utils/periodMetadata.js';
import SourceMeta from '../components/SourceMeta.vue';
import { createLineLabelsPlugin } from '../utils/chartDataLabels.js';
import { getRiskCategory, getRiskColor } from '../utils/riskCalculators.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useChartManager } from '../composables/useChartManager.js';
import { useTheme } from '../composables/useTheme.js';
import {
  AlertTriangle,
  ArrowRight,
  Building2,
  CheckCircle2,
  CloudRain,
  Compass,
  FileCheck2,
  Layers,
  ShieldAlert
} from '@lucide/vue';

const props = defineProps({
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  },
  kpiData: {
    type: Object,
    required: true
  },
  riskAnalysisStats: {
    type: Object,
    required: true
  },
  settlementAnalysisStats: {
    type: Object,
    required: true
  }
});

defineEmits(['navigate']);

const { sources, analytics, geospatial, meta, loadLayerData } = useDashboardData();
const { replaceChart, destroyChart } = useChartManager();
const { isDarkMode } = useTheme();

// 1. Komposisi Risiko Banjir (dari sources.riskRecords aktual)
const riskSummary = computed(() => {
  const records = sources.value.riskRecords ?? [];
  const total = records.length;
  let tinggi = 0;
  let sedang = 0;
  let rendah = 0;

  records.forEach((r) => {
    const skor = Number(r.skor_trisk);
    const trisk = Number(r.trisk);
    if (skor >= 3 || trisk >= 5) tinggi += 1;
    else if (skor === 2 || trisk === 4) sedang += 1;
    else rendah += 1;
  });

  const pct = (n) => (total > 0 ? Math.round((n / total) * 100) : 0);
  return {
    total,
    tinggi,
    sedang,
    rendah,
    pctTinggi: pct(tinggi),
    pctSedang: pct(sedang),
    pctRendah: pct(rendah)
  };
});

// 2. Seri Curah Hujan Tahunan (dari analytics.annual aktual)
const annualRainfallSeries = computed(() => {
  const rows = [...(analytics.value.annual ?? [])]
    .map((r) => {
      const raw = r?.rata_rata_mm ?? r?.mean_mm ?? r?.avg_mm;
      // NULL bukan nol: baris tanpa nilai tidak boleh menjadi titik 0 pada grafik.
      if (raw === null || raw === undefined || raw === '') return null;
      return {
        tahun: String(r.tahun),
        val: Number(raw),
        status: String(r?.year_status ?? r?.yearStatus ?? 'UNKNOWN').toUpperCase()
      };
    })
    .filter((r) => r !== null && Number.isFinite(r.val))
    .sort((a, b) => Number(a.tahun) - Number(b.tahun));

  // Tahun parsial/tidak diketahui tidak boleh menjadi puncak selama masih ada tahun penuh.
  const fullRows = rows.filter((r) => r.status === 'FULL');
  const peakPool = fullRows.length > 0 ? fullRows : rows;
  let peak = null;
  peakPool.forEach((r) => {
    if (peak === null || r.val > peak.val) {
      peak = r;
    }
  });

  const peakYear = peak?.tahun ?? '-';
  const peakVal = peak?.val ?? null;
  const peakIsPartial = fullRows.length === 0 && rows.length > 0;
  const hasPartialYears = rows.some((r) => r.status !== 'FULL');

  return {
    rows,
    peakYear,
    peakVal,
    peakIsPartial,
    hasPartialYears,
    formattedPeak: peakVal !== null
      ? `${formatNumber(peakVal, 2)} mm/tahun${peakIsPartial ? ' (Parsial)' : ''}`
      : 'Data belum tersedia'
  };
});

const latestAnnualRainfall = computed(() => {
  const rows = annualRainfallSeries.value.rows;
  return rows.length > 0 ? rows[rows.length - 1] : null;
});
const rainfallYears = computed(() => extractRainfallYears(sources.value, analytics.value));const rainfallPeriodRange = computed(() => formatPeriodRange(rainfallYears.value, 'Belum tersedia'));
const latestRainfallYear = computed(() => getLatestYear(rainfallYears.value, ''));
const settlementYears = computed(() => extractSettlementYears(sources.value, analytics.value, geospatial.value));
const settlementPeriodRange = computed(() => formatPeriodRange(settlementYears.value, 'Belum tersedia'));
const settlementTrendPeriodRange = computed(() =>
  formatPeriodRange((analytics.value.settlement ?? []).map((r) => String(r.tahun)), 'Belum tersedia')
);
const latestSettlementYear = computed(() => getLatestYear(settlementYears.value, ''));
const indicatorCount = computed(() => getIndicatorCount(meta.value, sources.value, 22));
const coverageSummary = computed(() => {
  const totalKalurahan = (geospatial.value.kalurahan?.features ?? []).length
    || (sources.value.dimWilayah ?? []).length
    || props.kpiData.totalKal
    || 75;
  const kapanewonNames = Array.from(new Set(
    (sources.value.dimWilayah ?? [])
      .map((d) => String(d?.kecamatan ?? '').trim())
      .filter(Boolean)
  ));
  const totalKapanewon = kapanewonNames.length || props.kpiData.totalKap || 17;
  const mappedStations = (geospatial.value.stations?.features ?? []).length
    || (analytics.value.stations ?? []).length
    || props.kpiData.totalStations
    || 0;

  const latestYear = latestSettlementYear.value;
  const summary = summarizeSettlementYear(
    sources.value.settlementKapanewonLong ?? [],
    latestYear,
    totalKapanewon
  );
  const validSet = new Set(summary.validNames.map(normKey));
  const pendingList = kapanewonNames.filter((name) => !validSet.has(normKey(name)));

  return {
    totalKalurahan,
    totalKapanewon,
    mappedStations,
    latestYear,
    latestCovered: summary.validCount,
    latestSumHa: summary.sumHa,
    latestPct: totalKapanewon > 0 ? Math.round((summary.validCount / totalKapanewon) * 100) : 0,
    latestStatus: summary.validCount >= totalKapanewon ? 'Tervalidasi Penuh' : 'Data Berjalan',
    pendingList
  };
});

function renderRainfallChart() {
  const canvas = document.getElementById('exec-chart-rainfall');
  if (!canvas) return;
  const rows = annualRainfallSeries.value.rows;
  if (!rows.length) return;

  const dark = isDarkMode.value;
  const textColor = dark ? '#CBD5E1' : '#334155';
  const gridColor = dark ? 'rgba(148, 163, 184, 0.16)' : 'rgba(15, 23, 42, 0.08)';
  const peakYear = annualRainfallSeries.value.peakYear;

  replaceChart('exec-chart-rainfall', {
    type: 'line',
    data: {
      labels: rows.map((r) => (r.status === 'FULL' ? r.tahun : `${r.tahun}*`)),
      datasets: [
        {
          label: 'Rata-rata Tahunan (mm/tahun)',
          data: rows.map((r) => Number(r.val.toFixed(2))),
          backgroundColor: 'rgba(37, 99, 235, 0.12)',
          borderColor: '#2563EB',
          borderWidth: 2,
          fill: true,
          tension: 0.35,
          pointRadius: 5,
          pointHoverRadius: 7,
          pointBackgroundColor: rows.map((r) => (r.tahun === peakYear ? '#1D4ED8' : '#2563EB')),
          spanGaps: false
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => `${formatNumber(ctx.parsed.y, 2)} mm/tahun`
          }
        }
      },
      scales: {
        x: { ticks: { color: textColor }, grid: { display: false } },
        y: {
          ticks: { color: textColor },
          grid: { color: gridColor },
          beginAtZero: true
        }
      }
    },
    plugins: [
      createLineLabelsPlugin({
        id: 'execRainfallLineLabels',
        getIsDark: () => isDarkMode.value,
        formatter: (val) => formatNumber(val, 2)
      })
    ]
  });
}

function renderRiskChart() {
  const canvas = document.getElementById('exec-chart-risk');
  if (!canvas) return;

  const summary = riskSummary.value;
  if (summary.total === 0) {
    destroyChart('exec-chart-risk');
    return;
  }

  const dark = isDarkMode.value;
  replaceChart('exec-chart-risk', {
    type: 'pie',
    data: {
      labels: ['Tinggi', 'Sedang', 'Rendah'],
      datasets: [{
        data: [summary.tinggi, summary.sedang, summary.rendah],
        backgroundColor: ['#E53935', '#FB8C00', '#FDD835'],
        borderColor: dark ? '#111D2E' : '#FFFFFF',
        borderWidth: 2
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: { top: 8, bottom: 8, left: 46, right: 46 }
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              const pct = summary.total > 0 ? Math.round((Number(ctx.parsed) / summary.total) * 100) : 0;
              return `${ctx.label}: ${ctx.parsed} zona (${pct}%)`;
            }
          }
        }
      }
    },
    plugins: [
      createDonutLabelsPlugin({
        id: 'execRiskLabels',
        getIsDark: () => isDarkMode.value,
        showCenterTotal: false
      })
    ]
  });
}

watch(
  () => analytics.value.annual,
  () => nextTick(() => renderRainfallChart())
);

watch(
  () => sources.value.riskRecords,
  () => nextTick(() => renderRiskChart())
);

watch(isDarkMode, () => {
  nextTick(() => {
    renderRainfallChart();
    renderRiskChart();
  });
});

let execRiskMap = null;
let execRiskLayer = null;

function disposeRiskMiniMap() {
  if (execRiskLayer) {
    execRiskLayer.remove();
    execRiskLayer = null;
  }
  if (execRiskMap) {
    execRiskMap.remove();
    execRiskMap = null;
  }
}

async function renderRiskMiniMap() {
  await nextTick();
  const element = document.getElementById('exec-risk-map');
  if (! element) return;

  if (! execRiskMap) {
    execRiskMap = L.map(element, {
      zoomControl: false,
      attributionControl: false,
      dragging: false,
      scrollWheelZoom: false,
      doubleClickZoom: false,
      boxZoom: false,
      keyboard: false
    }).setView([-7.91, 110.36], 10);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18
    }).addTo(execRiskMap);
  }

  try {
    const data = await loadLayerData('risk');
    if (! execRiskMap || ! data?.features?.length) return;

    if (execRiskLayer) {
      execRiskLayer.remove();
    }
    execRiskLayer = L.geoJSON(data, {
      style: (feature) => {
        const category = getRiskCategory({
          trisk: Number(feature?.properties?.trisk),
          skor_trisk: Number(feature?.properties?.skor_trisk)
        });

        return {
          color: '#FFFFFF',
          weight: 0.6,
          fillColor: getRiskColor(category),
          fillOpacity: 0.8
        };
      },
      onEachFeature: (feature, layer) => {
        const props = feature?.properties ?? {};
        const name = props.desa || props.wilayah || 'Zona risiko';
        layer.bindTooltip(`${name} · TRISK ${props.trisk ?? '-'}`, { sticky: true });
      }
    }).addTo(execRiskMap);

    const bounds = execRiskLayer.getBounds();
    if (bounds.isValid()) {
      execRiskMap.fitBounds(bounds, { padding: [8, 8] });
    }
  } catch (_) {
    // Peta ringkas opsional: bagian lain tetap tampil.
  }
}

onMounted(() => {
  nextTick(() => {
    renderRainfallChart();
    renderRiskChart();
    renderRiskMiniMap();
  });
});

onBeforeUnmount(() => {
  destroyChart('exec-chart-rainfall');
  destroyChart('exec-chart-risk');
  disposeRiskMiniMap();
});
</script>

<template>
  <div class="module-section-stack executive-summary-page">
    <!-- 1. HERO UTAMA -->
    <PageHero
      eyebrow="RINGKASAN EKSEKUTIF BANTUL FLOOD INTELLIGENCE"
      title="Gambaran Risiko Banjir Kabupaten Bantul"
      description="Ringkasan deskriptif risiko banjir, curah hujan historis, dan permukiman rawan di Kabupaten Bantul. Membantu memahami kondisi umum sebelum membuka modul terperinci; tidak menyimpulkan hubungan sebab-akibat antar-aspek."
      :metrics="[]"
      :wallpaper-url="wallpaperUrl"
    />
    <div class="exec-hero-actions">
      <button type="button" class="exec-cta exec-cta--primary" @click="$emit('navigate', 'overview')">
        <span>Jelajahi Dashboard</span>
        <ArrowRight :size="14" />
      </button>
      <button type="button" class="exec-cta" @click="$emit('navigate', 'risk')">
        <span>Peta Risiko</span>
        <ArrowRight :size="14" />
      </button>
    </div>

    <!-- 2. STATISTIK UTAMA -->
    <section aria-labelledby="exec-stats-heading">
      <div class="exec-section-head-row">
        <div>
          <h2 id="exec-stats-heading" class="exec-h2">Statistik Utama</h2>
          <p class="exec-section-sub">Angka kunci dari dataset yang tersedia saat ini.</p>
        </div>
      </div>
      <div class="exec-stats-grid">
        <article class="exec-stat-card">
          <span class="exec-stat-num">{{ riskSummary.total }}</span>
          <span class="exec-stat-label">Zona Risiko Banjir</span>
          <span class="exec-stat-note">Poligon zonasi statis</span>
        </article>
        <article class="exec-stat-card">
          <span class="exec-stat-num">{{ coverageSummary.totalKalurahan }}</span>
          <span class="exec-stat-label">Kalurahan</span>
          <span class="exec-stat-note">Unit administratif tingkat desa pada master wilayah</span>
        </article>
        <article class="exec-stat-card">
          <span class="exec-stat-num">{{ coverageSummary.totalKapanewon }}</span>
          <span class="exec-stat-label">Kapanewon</span>
          <span class="exec-stat-note">Unit administratif tingkat kecamatan pada master wilayah</span>
        </article>
        <article class="exec-stat-card">
          <span class="exec-stat-num">{{ coverageSummary.mappedStations }}</span>
          <span class="exec-stat-label">Stasiun Spasial</span>
          <span class="exec-stat-note">Titik WFS terpetakan</span>
        </article>
      </div>
    </section>

    <!-- 3. TIGA FOKUS ANALISIS -->
    <section aria-labelledby="exec-focus-heading">
      <div class="exec-section-head-row">
        <div>
          <h2 id="exec-focus-heading" class="exec-h2">Tiga Fokus Analisis</h2>
          <p class="exec-section-sub">Ringkasan indikator utama beserta tautan ke modul detail.</p>
        </div>
      </div>

      <div class="exec-focus-grid">
        <article class="exec-focus-card exec-focus-card--risk">
          <header class="exec-focus-header">
            <span class="exec-number-badge">01</span>
            <h3 class="exec-h3">Risiko Banjir</h3>
          </header>
          <div class="exec-focus-main">
            <strong>{{ riskSummary.total }}</strong>
            <span>Zona</span>
          </div>
          <p class="exec-focus-summary">
            Tinggi {{ riskSummary.tinggi }} ({{ riskSummary.pctTinggi }}%) · Sedang {{ riskSummary.sedang }} ({{ riskSummary.pctSedang }}%) · Rendah {{ riskSummary.rendah }} ({{ riskSummary.pctRendah }}%)
          </p>
          <div class="exec-progress-bar" role="img" :aria-label="`Komposisi risiko: Tinggi ${riskSummary.pctTinggi}%, Sedang ${riskSummary.pctSedang}%, Rendah ${riskSummary.pctRendah}%`">
            <div class="exec-bar-seg seg-high" :style="{ width: riskSummary.pctTinggi + '%' }"></div>
            <div class="exec-bar-seg seg-medium" :style="{ width: riskSummary.pctSedang + '%' }"></div>
            <div class="exec-bar-seg seg-low" :style="{ width: riskSummary.pctRendah + '%' }"></div>
          </div>
          <button type="button" class="module-link-btn" @click="$emit('navigate', 'risk')">
            <span>Detail Risiko</span>
            <ArrowRight :size="13" />
          </button>
        </article>

        <article class="exec-focus-card exec-focus-card--rain">
          <header class="exec-focus-header">
            <span class="exec-number-badge">02</span>
            <h3 class="exec-h3">Curah Hujan</h3>
          </header>
          <div class="exec-focus-main">
            <strong>{{ annualRainfallSeries.peakYear }}</strong>
            <span>Tahun puncak</span>
          </div>
          <p class="exec-focus-summary">
            {{ annualRainfallSeries.formattedPeak }} · periode {{ rainfallPeriodRange }} · data terbaru {{ latestRainfallYear || 'belum tersedia' }}
          </p>
          <SourceMeta system="Satu Data Bantul (API resmi)" dataset="Rata-rata curah hujan tahunan" :period="rainfallPeriodRange" />
          <button type="button" class="module-link-btn" @click="$emit('navigate', 'rainfall')">
            <span>Detail Curah Hujan</span>
            <ArrowRight :size="13" />
          </button>
        </article>

        <article class="exec-focus-card exec-focus-card--settlement">
          <header class="exec-focus-header">
            <span class="exec-number-badge">03</span>
            <h3 class="exec-h3">Permukiman Rawan</h3>
          </header>
          <div class="exec-focus-main">
            <strong>{{ coverageSummary.latestCovered }}/{{ coverageSummary.totalKapanewon }}</strong>
            <span>Kapanewon</span>
          </div>
          <p class="exec-focus-summary">
            Tahun {{ coverageSummary.latestYear || 'terbaru' }} · {{ coverageSummary.latestSumHa }} ha · {{ coverageSummary.latestStatus }}
          </p>
          <div class="exec-progress-bar" role="img" :aria-label="`Kelengkapan data permukiman ${coverageSummary.latestYear}: ${coverageSummary.latestCovered} dari ${coverageSummary.totalKapanewon} Kapanewon`">
            <div class="exec-bar-seg seg-blue" :style="{ width: coverageSummary.latestPct + '%' }"></div>
          </div>
          <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="Data permukiman per Kalurahan/Kapanewon" :period="settlementPeriodRange" />
          <button type="button" class="module-link-btn" @click="$emit('navigate', 'geospatial')">
            <span>Detail Permukiman</span>
            <ArrowRight :size="13" />
          </button>
        </article>
      </div>

      <div class="exec-focus-extra">
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'analytics')">
          <span>Buka Analisis Data Spasial</span>
          <ArrowRight :size="13" />
        </button>
      </div>
    </section>

    <!-- 4. SOROTAN KONDISI KABUPATEN -->
    <section aria-labelledby="exec-highlight-heading">
      <div class="exec-section-head-row">
        <div>
          <h2 id="exec-highlight-heading" class="exec-h2">Sorotan Kondisi Kabupaten Bantul</h2>
          <p class="exec-section-sub">Peta ringkas risiko dan tren curah hujan tahunan dari data aktual.</p>
        </div>
      </div>

      <div class="exec-highlight-two-col">
        <article class="card-container exec-highlight-card" aria-labelledby="hl-risk-map-title">
          <div class="exec-card-header">
            <h3 id="hl-risk-map-title" class="exec-h3">Sebaran Risiko Banjir</h3>
            <button type="button" class="module-link-btn" @click="$emit('navigate', 'risk')">
              <span>Detail</span>
              <ArrowRight :size="13" />
            </button>
          </div>
          <p class="exec-card-desc">Peta ringkas 249 zona risiko statis; warna menunjukkan kelas risiko TRISK.</p>
          <div id="exec-risk-map" class="exec-mini-map" role="img" aria-label="Peta ringkas sebaran risiko banjir Kabupaten Bantul"></div>
          <SourceMeta system="Geoportal Bantul (GeoServer WFS)" dataset="geonode:trisk_banjir" period="Data statis" style="margin-top: 8px;" />
        </article>

        <article class="card-container exec-highlight-card" aria-labelledby="hl-rain-chart-title">
          <div class="exec-card-header">
            <h3 id="hl-rain-chart-title" class="exec-h3">Tren Curah Hujan Tahunan ({{ rainfallPeriodRange }})</h3>
            <button type="button" class="module-link-btn" @click="$emit('navigate', 'rainfall')">
              <span>Detail</span>
              <ArrowRight :size="13" />
            </button>
          </div>
          <p class="exec-card-desc">Perbandingan rata-rata observasi curah hujan tahunan stasiun pada periode yang ditampilkan.</p>
          <div class="exec-chart-box">
            <canvas id="exec-chart-rainfall" :aria-label="`Grafik rata-rata curah hujan tahunan periode ${rainfallPeriodRange}`"></canvas>
          </div>
          <SourceMeta system="Satu Data Bantul (API resmi)" dataset="Rata-rata observasi stasiun curah hujan" :period="rainfallPeriodRange" style="margin-top: 8px;" />
        </article>
      </div>
    </section>

    <UpdateNewsFeed />

    <!-- 5. TEMUAN UTAMA -->
    <section aria-labelledby="exec-findings-heading">
      <div class="exec-section-head-row">
        <div>
          <h2 id="exec-findings-heading" class="exec-h2">Temuan Utama</h2>
          <p class="exec-section-sub">Empat temuan dari analisis risiko, curah hujan, permukiman, dan keterpaduan spasial.</p>
        </div>
      </div>

      <div class="exec-findings-grid">
        <article class="exec-finding-card">
          <span class="exec-number-badge">01</span>
          <h3 class="exec-h3">Risiko Banjir pada Zona Mikro</h3>
          <p class="exec-finding-fact">{{ riskSummary.tinggi }} dari {{ riskSummary.total }} zona ({{ riskSummary.pctTinggi }}%) berkategori risiko tinggi.</p>
          <p class="exec-finding-text">Sebaran ini menunjukkan wilayah yang perlu perhatian lebih dalam perencanaan mitigasi bencana. Jumlah zona adalah jumlah poligon, bukan jumlah wilayah administratif.</p>
          <span class="exec-finding-source">Sumber: WFS geonode:trisk_banjir · snapshot statis BPBD</span>
        </article>

        <article class="exec-finding-card">
          <span class="exec-number-badge">02</span>
          <h3 class="exec-h3">Pola Curah Hujan Tahunan</h3>
          <p class="exec-finding-fact">Tahun {{ annualRainfallSeries.peakYear }} mencatat rata-rata akumulasi tertinggi: {{ annualRainfallSeries.formattedPeak }}.</p>
          <p class="exec-finding-text">Periode pengamatan {{ rainfallPeriodRange }} memiliki jumlah indikator valid yang berbeda antar-tahun, sehingga perbandingan antarperiode perlu dibaca hati-hati. Nilai curah hujan merupakan rata-rata observasi stasiun, bukan interpolasi area atau pengukuran langsung di setiap Kalurahan.</p>
          <span class="exec-finding-source">Sumber: Satu Data Bantul · analitik tahunan PostgreSQL</span>
        </article>

        <article class="exec-finding-card">
          <span class="exec-number-badge">03</span>
          <h3 class="exec-h3">Permukiman Rawan di Zona Banjir</h3>
          <p class="exec-finding-fact">{{ coverageSummary.latestCovered }} dari {{ coverageSummary.totalKapanewon }} Kapanewon terdata pada {{ coverageSummary.latestYear || 'periode terbaru' }} ({{ coverageSummary.latestSumHa }} ha).</p>
          <p class="exec-finding-text">Arsip historis bermanfaat untuk memahami persebaran dan perubahan luas permukiman rawan di seluruh {{ coverageSummary.totalKalurahan }} Kalurahan. Data tahun terbaru masih berstatus {{ coverageSummary.latestStatus.toLowerCase() }}.</p>
          <span class="exec-finding-source">Sumber: WFS Geoportal Bantul · {{ settlementPeriodRange }}</span>
        </article>

        <article class="exec-finding-card">
          <span class="exec-number-badge">04</span>
          <h3 class="exec-h3">Keterpaduan Spasial Stasiun</h3>
          <p class="exec-finding-fact">{{ coverageSummary.mappedStations }} titik stasiun spasial WFS dari {{ indicatorCount }} indikator API tabular.</p>
          <p class="exec-finding-text">Penggabungan layer informasi membantu memahami keterkaitan curah hujan, wilayah administrasi, zona risiko, dan permukiman rawan secara lebih utuh. Sembilan titik spasial WFS tidak sama dengan {{ indicatorCount }} indikator API tabular.</p>
          <span class="exec-finding-source">Sumber: WFS Geoportal Bantul · Satu Data Bantul</span>
        </article>
      </div>
    </section>

  </div>
</template>

<style scoped>
.executive-summary-page {
  gap: 22px;
}

.exec-section-head-row {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 14px;
}

.exec-h2 {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 17px;
  font-weight: 700;
  color: var(--text-main);
}

.exec-h3 {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: 14.5px;
  font-weight: 700;
  color: var(--text-main);
}

.exec-section-sub {
  margin: 4px 0 0;
  font-size: 12.5px;
  color: var(--text-muted);
}

.exec-icon-blue { color: var(--blue-600); flex-shrink: 0; }
.exec-icon-high { color: #DC2626; flex-shrink: 0; }
.exec-icon-amber { color: #B45309; flex-shrink: 0; }
.exec-icon-green { color: #047857; flex-shrink: 0; }

[data-theme="dark"] .exec-icon-blue { color: #93C5FD; }
[data-theme="dark"] .exec-icon-high { color: #FCA5A5; }
[data-theme="dark"] .exec-icon-amber { color: #FCD34D; }
[data-theme="dark"] .exec-icon-green { color: #34D399; }

.exec-highlight-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}

.exec-highlight-card {
  gap: 12px;
}

.exec-card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
}

.exec-big-metric {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.exec-big-num {
  font-size: 22px;
  font-weight: 800;
  color: var(--text-main);
  font-variant-numeric: tabular-nums;
}

.exec-big-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--text-muted);
}

.exec-progress-bar {
  display: flex;
  height: 12px;
  border-radius: 999px;
  overflow: hidden;
  background: var(--bg-card-subtle);
  gap: 2px;
}

.exec-bar-seg {
  height: 100%;
}

.seg-high { background: #E53935; }
.seg-medium { background: #FB8C00; }
.seg-low { background: #FDD835; }
.seg-blue { background: #2563EB; }

[data-theme="dark"] .seg-blue { background: #60A5FA; }

.exec-risk-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.exec-risk-pill-item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12.5px;
  color: var(--text-main);
}

.exec-chart-box {
  position: relative;
  width: 100%;
  height: 170px;
}

.exec-coverage-box {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 10px 12px;
  border-radius: var(--radius-md);
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
}

.exec-coverage-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 12px;
  color: var(--text-muted);
}

.exec-coverage-row strong {
  color: var(--text-main);
}

.exec-card-desc {
  margin: 0;
  font-size: 12.5px;
  line-height: 1.55;
  color: var(--text-muted);
}

.exec-card-desc strong {
  color: var(--text-main);
}

.exec-mini-list {
  margin: 0;
  padding-left: 18px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  font-size: 12.5px;
  line-height: 1.55;
  color: var(--text-muted);
}

.exec-mini-list strong {
  color: var(--text-main);
}

.exec-conclusion-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}

.exec-text-card {
  gap: 8px;
}

.exec-body-text {
  margin: 0;
  font-size: 13px;
  line-height: 1.6;
  color: var(--text-main);
}

.exec-note-muted {
  margin: 0;
  padding: 8px 10px;
  border-radius: var(--radius-md);
  background: var(--bg-card-subtle);
  font-size: 12px;
  line-height: 1.5;
  color: var(--text-muted);
}

.exec-bullet-list,
.exec-numbered-list {
  margin: 0;
  padding-left: 18px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 12.5px;
  line-height: 1.55;
  color: var(--text-muted);
}

.exec-final-conclusion {
  background: linear-gradient(135deg, rgba(37, 99, 235, 0.08), rgba(15, 23, 42, 0.02));
  border-left: 4px solid var(--blue-600);
}

[data-theme="dark"] .exec-final-conclusion {
  background: linear-gradient(135deg, rgba(37, 99, 235, 0.16), rgba(15, 23, 42, 0.4));
  border-left-color: #60A5FA;
}

.exec-final-text {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.65;
  color: var(--text-main);
}

@media (max-width: 1024px) {
  .exec-highlight-grid,
  .exec-conclusion-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
/* ===== Redesain Ringkasan Eksekutif 2G.7 ===== */
.exec-hero-actions { display: flex; gap: 10px; flex-wrap: wrap; margin: -6px 0 18px; }
.exec-cta { display: inline-flex; align-items: center; gap: 8px; padding: 9px 16px; border-radius: 9999px; border: 1px solid rgba(37, 99, 235, .35); background: rgba(37, 99, 235, .08); color: #1D4ED8; font-size: 12.5px; font-weight: 700; cursor: pointer; transition: all .15s ease; }
.exec-cta:hover { background: rgba(37, 99, 235, .16); transform: translateY(-1px); }
.exec-cta--primary { background: #2563EB; border-color: #2563EB; color: #FFFFFF; }
.exec-cta--primary:hover { background: #1D4ED8; }

.exec-stats-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
.exec-stat-card { display: flex; flex-direction: column; gap: 2px; padding: 16px 18px; border-radius: 14px; border: 1px solid var(--border-subtle); background: linear-gradient(180deg, rgba(37, 99, 235, .08), var(--bg-card)); box-shadow: 0 6px 16px rgba(15, 23, 42, .05); min-width: 0; }
.exec-stat-num { font-size: 28px; font-weight: 800; line-height: 1.1; color: var(--blue-600, #2563EB); font-variant-numeric: tabular-nums; }
.exec-stat-label { font-size: 12.5px; font-weight: 700; color: var(--text-main); }
.exec-stat-note { font-size: 11px; color: var(--text-muted); }

.exec-number-badge { display: inline-flex; align-items: center; justify-content: center; min-width: 28px; height: 24px; padding: 0 7px; border-radius: 8px; background: rgba(37, 99, 235, .12); color: #1D4ED8; font-size: 11px; font-weight: 800; letter-spacing: .04em; }
.exec-focus-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; align-items: stretch; }
.exec-focus-card { display: flex; flex-direction: column; gap: 10px; padding: 16px 18px; border-radius: 14px; border: 1px solid var(--border-subtle); background: var(--bg-card); box-shadow: 0 6px 18px rgba(15, 23, 42, .05); width: 100%; min-width: 0; }
.exec-focus-card > .module-link-btn { margin-top: auto; }
.exec-focus-card--risk { border-top: 4px solid #E53935; }
.exec-focus-card--rain { border-top: 4px solid #2563EB; }
.exec-focus-card--settlement { border-top: 4px solid #8B5CF6; }
.exec-focus-header { display: flex; align-items: center; gap: 10px; }
.exec-focus-header .exec-h3 { margin: 0; }
.exec-focus-main { display: flex; align-items: baseline; gap: 8px; }
.exec-focus-main strong { font-size: 26px; font-weight: 800; color: var(--text-main); font-variant-numeric: tabular-nums; }
.exec-focus-main span { font-size: 11.5px; color: var(--text-muted); font-weight: 600; }
.exec-focus-summary { margin: 0; font-size: 11.5px; line-height: 1.55; color: var(--text-secondary); }
.exec-focus-extra { display: flex; justify-content: flex-end; margin-top: 10px; }

.exec-highlight-two-col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.exec-mini-map { height: 270px; border-radius: 10px; overflow: hidden; margin-top: 8px; background: var(--bg-card-subtle); z-index: 1; }

.exec-findings-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.exec-finding-card { display: flex; flex-direction: column; gap: 8px; padding: 16px 18px; border-radius: 14px; border: 1px solid var(--border-subtle); background: var(--bg-card); box-shadow: 0 6px 18px rgba(15, 23, 42, .05); min-width: 0; }
.exec-finding-card .exec-h3 { margin: 0; }
.exec-finding-fact { margin: 0; font-size: 13px; font-weight: 800; color: var(--blue-600, #2563EB); line-height: 1.5; }
.exec-finding-text { margin: 0; font-size: 12px; line-height: 1.65; color: var(--text-secondary); }
.exec-finding-source { font-size: 10.5px; color: var(--text-muted); }

.exec-reco-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.exec-reco-card { display: flex; flex-direction: column; gap: 6px; padding: 14px 16px; border-radius: 12px; border: 1px solid rgba(16, 185, 129, .25); background: rgba(16, 185, 129, .06); min-width: 0; }
.exec-reco-card .exec-h3 { margin: 0; font-size: 12.5px; }
.exec-reco-card p { margin: 0; font-size: 11.5px; line-height: 1.6; color: var(--text-secondary); }
.exec-note-muted { font-size: 11px; color: var(--text-muted); line-height: 1.5; }

@media (max-width: 1200px) {
  .exec-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .exec-focus-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .exec-reco-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 800px) {
  .exec-stats-grid,
  .exec-focus-grid,
  .exec-highlight-two-col,
  .exec-findings-grid,
  .exec-reco-grid {
    grid-template-columns: 1fr;
  }

  .exec-mini-map { height: 230px; }
}
</style>
