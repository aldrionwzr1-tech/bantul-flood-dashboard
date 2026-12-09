<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, watch } from 'vue';
import PageHero from '../components/PageHero.vue';
import { formatNumber } from '../utils/formatters.js';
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

const { sources, analytics, geospatial } = useDashboardData();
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

// 2. Seri Curah Hujan Tahunan 2021–2025 (dari analytics.annual aktual)
const annualRainfallSeries = computed(() => {
  const rows = [...(analytics.value.annual ?? [])]
    .map((r) => ({
      tahun: String(r.tahun),
      val: Number(r?.rata_rata_mm ?? r?.mean_mm ?? r?.avg_mm)
    }))
    .filter((r) => Number.isFinite(r.val))
    .sort((a, b) => Number(a.tahun) - Number(b.tahun));

  let peakYear = '2022';
  let peakVal = null;
  rows.forEach((r) => {
    if (peakVal === null || r.val > peakVal) {
      peakVal = r.val;
      peakYear = r.tahun;
    }
  });

  return {
    rows,
    peakYear,
    peakVal,
    formattedPeak: peakVal !== null ? `${formatNumber(peakVal, 2)} mm/tahun` : 'Data belum tersedia'
  };
});

// 3. Cakupan Wilayah & Permukiman 2024 (dari geospatial & sources aktual)
const coverageSummary = computed(() => {
  const totalKalurahan = (geospatial.value.kalurahan?.features ?? []).length
    || (sources.value.dimWilayah ?? []).length
    || props.kpiData.totalKal
    || 75;
  const totalKapanewon = props.kpiData.totalKap || 17;
  const mappedStations = (geospatial.value.stations?.features ?? []).length
    || (analytics.value.stations ?? []).length
    || props.kpiData.totalStations
    || 9;

  const validKap2024 = new Set();
  (sources.value.settlementKapanewonLong ?? [])
    .filter((r) => String(r.tahun) === '2024')
    .forEach((r) => {
      const raw = r?.luas_permukiman_raw;
      const key = r?.key_wilayah || r?.wilayah || r?.namobj || r?.kapanewon;
      if (key && raw !== null && raw !== undefined && raw !== '' && Number.isFinite(Number(raw))) {
        validKap2024.add(String(key));
      }
    });

  const covered2024 = validKap2024.size > 0 ? validKap2024.size : 13;
  const pct2024 = Math.round((covered2024 / totalKapanewon) * 100);

  return {
    totalKalurahan,
    totalKapanewon,
    mappedStations,
    covered2024,
    pct2024,
    pendingList: ['Dlingo', 'Piyungan', 'Pleret', 'Sedayu']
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
    type: 'bar',
    data: {
      labels: rows.map((r) => r.tahun),
      datasets: [
        {
          label: 'Rata-rata Tahunan (mm/tahun)',
          data: rows.map((r) => Number(r.val.toFixed(2))),
          backgroundColor: rows.map((r) => (r.tahun === peakYear ? '#1D4ED8' : 'rgba(59, 130, 246, 0.45)')),
          borderColor: rows.map((r) => (r.tahun === peakYear ? '#1E40AF' : '#3B82F6')),
          borderWidth: 1.5,
          borderRadius: 6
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
    }
  });
}

watch(
  () => analytics.value.annual,
  () => nextTick(() => renderRainfallChart())
);

watch(isDarkMode, () => {
  nextTick(() => renderRainfallChart());
});

onMounted(() => {
  nextTick(() => renderRainfallChart());
});

onBeforeUnmount(() => {
  destroyChart('exec-chart-rainfall');
});
</script>

<template>
  <div class="module-section-stack executive-summary-page">
    <!-- 1. Hero Ringkas -->
    <PageHero
      eyebrow="RINGKASAN EKSEKUTIF BANTUL FLOOD INTELLIGENCE"
      title="Gambaran Risiko Banjir Kabupaten Bantul"
      description="Ringkasan hasil analisis risiko banjir, curah hujan historis, permukiman rawan, dan informasi spasial Kabupaten Bantul dalam bahasa yang mudah dipahami."
      :metrics="[]"
      :wallpaper-url="wallpaperUrl"
    />

    <!-- 3. Bagian Highlight Hasil Analisis -->
    <section aria-labelledby="exec-highlights-heading">
      <div class="exec-section-head-row">
        <div>
          <h2 id="exec-highlights-heading" class="exec-h2">
            <Layers :size="18" class="exec-icon-blue" />
            <span>Highlight Hasil Analisis Kabupaten Bantul</span>
          </h2>
          <p class="exec-section-sub">
            Ringkasan indikator utama dari empat modul analisis dashboard berbasis data aktual.
          </p>
        </div>
        <button type="button" class="module-link-btn" @click="$emit('navigate', 'overview')">
          <span>Buka Beranda &amp; Peta</span>
          <ArrowRight :size="14" />
        </button>
      </div>

      <div class="exec-highlight-grid">
        <!-- A. Risiko Banjir -->
        <article class="card-container exec-highlight-card" aria-labelledby="hl-risk-title">
          <div class="exec-card-header">
            <h3 id="hl-risk-title" class="exec-h3">
              <ShieldAlert :size="16" class="exec-icon-high" />
              <span>Risiko Banjir</span>
            </h3>
            <button type="button" class="module-link-btn" @click="$emit('navigate', 'risk')">
              <span>Detail Risiko</span>
              <ArrowRight :size="13" />
            </button>
          </div>

          <div class="exec-big-metric">
            <strong class="exec-big-num">{{ riskSummary.total }} Zona</strong>
            <span class="exec-big-label">Total Poligon Zonasi Risiko</span>
          </div>

          <div
            class="exec-progress-bar"
            role="img"
            :aria-label="`Komposisi risiko: Tinggi ${riskSummary.pctTinggi}%, Sedang ${riskSummary.pctSedang}%, Rendah ${riskSummary.pctRendah}%`"
          >
            <div class="exec-bar-seg seg-high" :style="{ width: riskSummary.pctTinggi + '%' }"></div>
            <div class="exec-bar-seg seg-medium" :style="{ width: riskSummary.pctSedang + '%' }"></div>
            <div class="exec-bar-seg seg-low" :style="{ width: riskSummary.pctRendah + '%' }"></div>
          </div>

          <div class="exec-risk-pills">
            <span class="exec-risk-pill-item">
              <span class="badge-risk badge-risk-high">Tinggi</span>
              <strong>{{ riskSummary.tinggi }} zona ({{ riskSummary.pctTinggi }}%)</strong>
            </span>
            <span class="exec-risk-pill-item">
              <span class="badge-risk badge-risk-medium">Sedang</span>
              <strong>{{ riskSummary.sedang }} zona ({{ riskSummary.pctSedang }}%)</strong>
            </span>
            <span class="exec-risk-pill-item">
              <span class="badge-risk badge-risk-low">Rendah</span>
              <strong>{{ riskSummary.rendah }} zona ({{ riskSummary.pctRendah }}%)</strong>
            </span>
          </div>

          <p class="exec-card-desc">
            Sebaran kategori risiko banjir bersifat deskriptif berdasarkan data poligon statis WFS <code>geonode:trisk_banjir</code>.
          </p>
        </article>

        <!-- B. Curah Hujan -->
        <article class="card-container exec-highlight-card" aria-labelledby="hl-rain-title">
          <div class="exec-card-header">
            <h3 id="hl-rain-title" class="exec-h3">
              <CloudRain :size="16" class="exec-icon-blue" />
              <span>Curah Hujan (2021–2025)</span>
            </h3>
            <button type="button" class="module-link-btn" @click="$emit('navigate', 'rainfall')">
              <span>Detail Curah Hujan</span>
              <ArrowRight :size="13" />
            </button>
          </div>

          <div class="exec-big-metric">
            <strong class="exec-big-num">{{ annualRainfallSeries.formattedPeak }}</strong>
            <span class="exec-big-label">Rata-rata Akumulasi Tertinggi (Tahun {{ annualRainfallSeries.peakYear }})</span>
          </div>

          <div class="exec-chart-box">
            <canvas id="exec-chart-rainfall" aria-label="Grafik rata-rata curah hujan tahunan 2021 hingga 2025"></canvas>
          </div>

          <p class="exec-card-desc">
            Data bersumber dari <strong>22 indikator API</strong> (periode 2021–2025), sedangkan estimasi spasial <strong>IDW 2025</strong> menggunakan <strong>8 stasiun valid</strong>.
          </p>
        </article>

        <!-- C. Permukiman Rawan -->
        <article class="card-container exec-highlight-card" aria-labelledby="hl-settlement-title">
          <div class="exec-card-header">
            <h3 id="hl-settlement-title" class="exec-h3">
              <Building2 :size="16" class="exec-icon-amber" />
              <span>Permukiman Rawan</span>
            </h3>
            <button type="button" class="module-link-btn" @click="$emit('navigate', 'geospatial')">
              <span>Detail Permukiman</span>
              <ArrowRight :size="13" />
            </button>
          </div>

          <div class="exec-big-metric">
            <strong class="exec-big-num">{{ coverageSummary.totalKalurahan }} Kalurahan</strong>
            <span class="exec-big-label">Cakupan Arsip Historis Lengkap (2020–2023)</span>
          </div>

          <div class="exec-coverage-box">
            <div class="exec-coverage-row">
              <span>Kelengkapan Data Berjalan 2024</span>
              <strong>{{ coverageSummary.covered2024 }} dari {{ coverageSummary.totalKapanewon }} Kapanewon ({{ coverageSummary.pct2024 }}%)</strong>
            </div>
            <div
              class="exec-progress-bar"
              role="img"
              :aria-label="`Kelengkapan data permukiman 2024: ${coverageSummary.covered2024} dari ${coverageSummary.totalKapanewon} Kapanewon`"
            >
              <div class="exec-bar-seg seg-blue" :style="{ width: coverageSummary.pct2024 + '%' }"></div>
            </div>
          </div>

          <p class="exec-card-desc">
            Empat Kapanewon masih menunggu penyelesaian survei 2024: <strong>{{ coverageSummary.pendingList.join(', ') }}</strong>.
          </p>
        </article>

        <!-- D. Analisis Spasial -->
        <article class="card-container exec-highlight-card" aria-labelledby="hl-spatial-title">
          <div class="exec-card-header">
            <h3 id="hl-spatial-title" class="exec-h3">
              <Compass :size="16" class="exec-icon-blue" />
              <span>Analisis Spasial</span>
            </h3>
            <button type="button" class="module-link-btn" @click="$emit('navigate', 'analytics')">
              <span>Detail Analisis Data</span>
              <ArrowRight :size="13" />
            </button>
          </div>

          <div class="exec-big-metric">
            <strong class="exec-big-num">{{ coverageSummary.totalKalurahan }} Kalurahan · {{ coverageSummary.totalKapanewon }} Kapanewon</strong>
            <span class="exec-big-label">{{ coverageSummary.mappedStations }} Titik Stasiun Spasial WFS Terpetakan</span>
          </div>

          <ul class="exec-mini-list">
            <li>Mengintegrasikan informasi <strong>titik stasiun</strong>, <strong>batas wilayah administrasi</strong>, <strong>estimasi curah hujan IDW</strong>, <strong>zona risiko</strong>, dan <strong>permukiman rawan</strong>.</li>
            <li><strong>9 titik spasial WFS</strong> pada peta <strong>tidak sama</strong> dengan <strong>22 indikator API</strong> pada data curah hujan tabular.</li>
          </ul>
        </article>
      </div>
    </section>

    <!-- 4. Bagian Kesimpulan Hasil Analisis -->
    <section aria-labelledby="exec-conclusions-heading">
      <div class="exec-section-head-row">
        <div>
          <h2 id="exec-conclusions-heading" class="exec-h2">
            <FileCheck2 :size="18" class="exec-icon-blue" />
            <span>Kesimpulan Hasil Analisis Kabupaten Bantul</span>
          </h2>
          <p class="exec-section-sub">
            Penjelasan hasil analisis seluruh modul dalam bahasa yang mudah dipahami masyarakat umum.
          </p>
        </div>
      </div>

      <div class="exec-conclusion-grid">
        <article class="card-container exec-text-card">
          <h3 class="exec-h3">1. Kesimpulan Analisis Risiko Banjir</h3>
          <p class="exec-body-text">
            Sebanyak <strong>{{ riskSummary.tinggi }} dari {{ riskSummary.total }} zona</strong> termasuk kategori risiko tinggi ({{ riskSummary.pctTinggi }}%). Sebaran ini menunjukkan wilayah yang perlu mendapatkan perhatian lebih dalam perencanaan mitigasi bencana.
          </p>
          <p class="exec-note-muted">
            Klasifikasi bersifat deskriptif berdasarkan data spasial yang tersedia, bukan prediksi kejadian banjir.
          </p>
        </article>

        <article class="card-container exec-text-card">
          <h3 class="exec-h3">2. Kesimpulan Analisis Curah Hujan</h3>
          <p class="exec-body-text">
            Tahun <strong>{{ annualRainfallSeries.peakYear }}</strong> merupakan tahun dengan rata-rata akumulasi curah hujan tahunan tertinggi (<strong>{{ annualRainfallSeries.formattedPeak }}</strong>) dalam periode pengamatan 2021–2025. Data antarperiode perlu dibaca dengan mempertimbangkan perbedaan jumlah indikator valid.
          </p>
          <p class="exec-note-muted">
            Estimasi IDW merupakan hasil interpolasi spasial, bukan pengukuran langsung di setiap Kalurahan.
          </p>
        </article>

        <article class="card-container exec-text-card">
          <h3 class="exec-h3">3. Kesimpulan Analisis Permukiman Rawan</h3>
          <p class="exec-body-text">
            Arsip historis 2020–2023 bermanfaat untuk memahami persebaran dan perubahan luas permukiman rawan banjir di seluruh {{ coverageSummary.totalKalurahan }} Kalurahan Kabupaten Bantul.
          </p>
          <p class="exec-note-muted">
            Data tahun 2024 belum lengkap karena baru mencakup {{ coverageSummary.covered2024 }} dari {{ coverageSummary.totalKapanewon }} Kapanewon.
          </p>
        </article>

        <article class="card-container exec-text-card">
          <h3 class="exec-h3">4. Kesimpulan Analisis Spasial</h3>
          <p class="exec-body-text">
            Penggabungan berbagai layer informasi membantu memahami keterkaitan antara curah hujan, wilayah administrasi, zona risiko, dan permukiman rawan secara lebih utuh.
          </p>
          <p class="exec-note-muted">
            Data terpadu ini dapat digunakan sebagai bahan pendukung perencanaan dan penentuan prioritas mitigasi wilayah.
          </p>
        </article>
      </div>
    </section>

    <!-- 5 & 6. Bagian Keterbatasan Data dan Rekomendasi -->
    <div class="two-col-grid exec-closing-grid">
      <article class="card-container" aria-labelledby="exec-limits-heading">
        <div class="exec-card-header">
          <h2 id="exec-limits-heading" class="exec-h2">
            <AlertTriangle :size="17" class="exec-icon-amber" />
            <span>Keterbatasan Data</span>
          </h2>
          <button type="button" class="module-link-btn" @click="$emit('navigate', 'quality')">
            <span>Sumber Data</span>
            <ArrowRight :size="13" />
          </button>
        </div>

        <ul class="exec-bullet-list">
          <li>Data risiko banjir merupakan data statis {{ riskSummary.total }} poligon, tanpa dimensi tahun.</li>
          <li>Rumus dan bobot upstream TRISK belum terdokumentasi secara lengkap.</li>
          <li>Data curah hujan tahun 2026 belum tersedia.</li>
          <li>Estimasi spasial IDW 2025 menggunakan 8 stasiun valid.</li>
          <li>Data permukiman rawan tahun 2024 masih parsial ({{ coverageSummary.covered2024 }} dari {{ coverageSummary.totalKapanewon }} Kapanewon).</li>
          <li>Belum tersedia DEM, data genangan banjir historis aktual, jaringan sungai terintegrasi, dan telemetri debit sungai.</li>
          <li>Dashboard bukan sistem peringatan dini banjir real-time.</li>
        </ul>
      </article>

      <article class="card-container" aria-labelledby="exec-rec-heading">
        <div class="exec-card-header">
          <h2 id="exec-rec-heading" class="exec-h2">
            <CheckCircle2 :size="17" class="exec-icon-green" />
            <span>Rekomendasi</span>
          </h2>
        </div>

        <ol class="exec-numbered-list">
          <li>Melengkapi data survei permukiman rawan pada empat Kapanewon yang belum lengkap ({{ coverageSummary.pendingList.join(', ') }}).</li>
          <li>Memperbaiki dokumentasi metodologi dan bobot klasifikasi TRISK dari sumber data.</li>
          <li>Melengkapi data curah hujan serta validasi stasiun pengamatan.</li>
          <li>Mengintegrasikan data elevasi (DEM), jaringan sungai, dan kejadian genangan historis apabila tersedia.</li>
          <li>Mengembangkan integrasi data operasional dan telemetri apabila sumber resmi tersedia.</li>
        </ol>
      </article>
    </div>

    <!-- 7. Penutup / Kesimpulan Akhir -->
    <section class="card-container exec-final-conclusion" aria-labelledby="exec-final-heading">
      <h2 id="exec-final-heading" class="exec-h2">
        <FileCheck2 :size="17" class="exec-icon-blue" />
        <span>Penutup</span>
      </h2>
      <p class="exec-final-text">
        Bantul Flood Intelligence berfungsi sebagai media informasi publik, sarana analisis historis dan spasial, serta bahan pendukung perencanaan mitigasi banjir di Kabupaten Bantul. Pemanfaatan informasi ini perlu selalu memperhatikan batas cakupan data yang tersedia dan tidak menggantikan sistem pemantauan maupun peringatan dini banjir secara real-time.
      </p>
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
</style>
