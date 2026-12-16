<script setup>
import { computed, ref, watch } from 'vue';
import PageHero from '../components/PageHero.vue';
import { formatNumber, normKey } from '../utils/formatters.js';
import { extractRainfallYears, extractSettlementYears, findSettlementRow, formatPeriodRange, getIdwStationCount, getIdwYear, getLatestYear, hasValidSettlementValue, resolvePendingSettlementYear, resolveSettlementTargetYear } from '../utils/periodMetadata.js';
import { useDashboardData } from '../composables/useDashboardData.js';
import { useDashboardFilters } from '../composables/useDashboardFilters.js';
import { useAnalyticsLocalFilters } from '../composables/useAnalyticsLocalFilters.js';
import { splitNarrativeItems } from '../utils/narrativeSections.js';
import { useTheme } from '../composables/useTheme.js';
import {
  AlertCircle,
  AlertTriangle,
  Building2,
  Check,
  CheckCircle2,
  ChevronDown,
  Clock,
  CloudRain,
  Compass,
  Database,
  FileText,
  Filter,
  Info,
  Layers,
  RotateCcw,
  ShieldAlert,
  SlidersHorizontal
} from '@lucide/vue';

const props = defineProps({
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  },
  yearList: {
    type: Array,
    default: () => []
  }
});

const { sources, analytics, geospatial, loadLayerData } = useDashboardData();

const rainfallYears = computed(() => extractRainfallYears(sources.value, analytics.value));
const rainfallPeriodRange = computed(() => formatPeriodRange(rainfallYears.value, 'Belum tersedia'));
const settlementYears = computed(() => extractSettlementYears(sources.value, analytics.value, geospatial.value));
const latestSettlementYear = computed(() => getLatestYear(settlementYears.value, ''));
const idwYear = computed(() => getIdwYear(geospatial.value, sources.value, ''));
const idwStationCount = computed(() => getIdwStationCount(geospatial.value, sources.value, null));
const idwStationLabel = computed(() => idwStationCount.value ?? 'tidak tersedia');
const { kapanewonList } = useDashboardFilters();
const {
  tahun: analysisFilterYear,
  kapanewon: analysisFilterKapanewon,
  kalurahan: analysisFilterKalurahan,
  kapanewonOptions: analysisKapanewonOptions,
  kalurahanOptions: analysisKalurahanOptions,
  reset: resetAnalyticsLocalFilters
} = useAnalyticsLocalFilters();
const { isDarkMode } = useTheme();

const heroMetricsRelation = computed(() => [
  { label: 'Relasi Wilayah', value: '75 / 75 Kalurahan', note: 'Zonasi Spasial Terhubung' },
  { label: 'Indikator Terpadu', value: '6 Parameter', note: 'TRISK, Hujan, Permukiman' },
  { label: 'Status Integrasi', value: 'Lulus Validasi', note: 'Multi-Sektor Aktif' }
]);

// Insight Utama Wilayah State
const showMicroZonesModal = ref(false);

const expandedFokusCard = ref({
  risk: false,
  rain: false,
  settlement: false
});

function toggleFokusCard(cardKey) {
  if (expandedFokusCard.value[cardKey] !== undefined) {
    expandedFokusCard.value[cardKey] = !expandedFokusCard.value[cardKey];
  }
}

function onRelationYearChange() {
  // Year reactivity is managed via analysisFilterYear pada useAnalyticsLocalFilters.
}

function resetGlobalFilter() {
  resetAnalyticsLocalFilters();
  expandedFokusCard.value = { risk: false, rain: false, settlement: false };
}

const regionInsightData = computed(() => {
  const riskIndicators = sources.value.riskIndicators ?? [];
  const riskRecords = sources.value.riskRecords ?? [];
  const rainEstimates = sources.value.areaRainfallEstimates ?? [];
  const settlementKal = sources.value.settlementKalurahanLong ?? [];
  const settlementKap = sources.value.settlementKapanewonLong ?? [];
  const dimWilayah = sources.value.dimWilayah ?? [];

  // Default: seluruh Kabupaten Bantul (tanpa memilih satu wilayah otomatis).
  if (analysisFilterKalurahan.value === 'all' && analysisFilterKapanewon.value === 'all') {
    const totalKap = new Set(dimWilayah.map(d => normKey(d.kecamatan)).filter(Boolean)).size || 17;
    const totalKal = new Set(dimWilayah.map(d => normKey(d.desa)).filter(Boolean)).size || 75;

    const totalZona = riskRecords.length;
    const kelas = { tinggi: 0, sedang: 0, rendah: 0 };
    riskRecords.forEach((r) => {
      const skor = Number(r.skor_trisk) || (Number(r.trisk) >= 5 ? 3 : Number(r.trisk) >= 4 ? 2 : 1);
      if (skor >= 3) kelas.tinggi++;
      else if (skor === 2) kelas.sedang++;
      else kelas.rendah++;
    });
    const pct = (n) => (totalZona > 0 ? Math.round((n / totalZona) * 100) : 0);

    const rainYear = analysisFilterYear.value !== 'all'
      ? String(analysisFilterYear.value)
      : String(idwYear.value || '');
    const rainRows = rainEstimates.filter(r =>
      String(r.tahun) === rainYear
      && String(r.tingkat_wilayah || '').toUpperCase() === 'KAPANEWON'
    );
    const rainValues = rainRows.map(r => Number(r.curah_hujan_estimasi_mm)).filter(Number.isFinite);
    const rainMean = rainValues.length > 0 ? rainValues.reduce((a, b) => a + b, 0) / rainValues.length : null;
    const rainAvailable = rainMean !== null;

    const settYear = resolveSettlementTargetYear(analysisFilterYear.value, latestSettlementYear.value);
    const settYearAvailable = settYear !== '' && settlementYears.value.includes(String(settYear));
    const settRows = settlementKap.filter(r =>
      String(r.tahun) === settYear && hasValidSettlementValue(r)
    );
    const settSum = settRows.reduce((a, r) => a + Number(r.luas_permukiman_raw || 0), 0);

    const rainfallDisplay = rainAvailable ? `${formatNumber(rainMean, 1)} mm` : 'Data belum tersedia';
    const rainfallSubText = rainYear
      ? `${rainRows.length} Kapanewon · Tahun ${rainYear}`
      : 'Tahun data curah hujan belum tersedia';
    const settlementDisplay = settYearAvailable && settRows.length > 0
      ? `${formatNumber(settSum, 2)} ha`
      : 'Data belum tersedia';
    const settlementSubText = settYear
      ? `${settRows.length}/${totalKap} Kapanewon · Tahun ${settYear}`
      : 'Tahun data permukiman belum tersedia';

    const faktaData = [
      `Kabupaten Bantul terdiri atas ${totalKap} Kapanewon dan ${totalKal} Kalurahan pada dimensi wilayah.`,
      `Dataset risiko statis memuat ${totalZona} zona poligon (${kelas.tinggi} tinggi/${pct(kelas.tinggi)}%, ${kelas.sedang} sedang/${pct(kelas.sedang)}%, ${kelas.rendah} rendah/${pct(kelas.rendah)}%).`,
      rainAvailable
        ? `Estimasi curah hujan IDW tahun ${rainYear}: rata-rata ${rainfallDisplay} dari ${rainRows.length} Kapanewon.`
        : `Estimasi curah hujan tahun ${rainYear || 'terpilih'} tidak tersedia.`,
      (settYearAvailable && settRows.length > 0)
        ? `Luas permukiman rawan tahun ${settYear}: ${settlementDisplay} dari ${settRows.length} Kapanewon terdata (${totalKap - settRows.length} belum tersedia).`
        : `Luas permukiman rawan tahun ${settYear || 'terpilih'} tidak tersedia pada sumber.`
    ].join(' ');

    const interpretasi = 'Angka di atas adalah agregasi deskriptif seluruh wilayah kabupaten. Jumlah zona risiko adalah jumlah poligon, bukan jumlah wilayah administratif. Estimasi curah hujan adalah hasil interpolasi IDW, dan luas permukiman berasal dari layer WFS; ketiganya tidak saling menyatakan hubungan sebab-akibat.';

    const rekomendasi = [
      kelas.tinggi > 0 ? 'Prioritaskan telaah zona risiko tinggi bersama BPBD.' : 'Lanjutkan validasi atribut risiko.',
      !rainAvailable ? 'Lengkapi data curah hujan untuk tahun terpilih atau pilih tahun yang tersedia.' : 'Gunakan estimasi hujan sebagai konteks, bukan pengukuran langsung.',
      (!settYearAvailable || settRows.length < totalKap) ? 'Lengkapi survei permukiman pada Kapanewon yang belum tersedia.' : 'Perbarui data permukiman secara berkala.'
    ].join(' ');

    const batasanData = [
      '1. Indikator TRISK bersumber dari snapshot statis BPBD tanpa dimensi tahun.',
      `2. Curah hujan merupakan estimasi IDW Power-2 dari ${idwStationLabel.value} stasiun valid, bukan observasi langsung di setiap wilayah.`,
      `3. Data permukiman ${settYear || 'terbaru'} mencakup ${settRows.length} dari ${totalKap} Kapanewon.`,
      '4. Ringkasan tidak menyimpulkan hubungan sebab-akibat antar-indikator.'
    ].join('\n');

    const fokusPerhatian = {
      indikatorRisiko: {
        title: 'Fokus Indikator Risiko Banjir',
        namaIndikator: 'TRISK (Total Risiko Banjir)',
        nilaiAktual: `${totalZona} zona`,
        skor: `Tinggi ${kelas.tinggi} · Sedang ${kelas.sedang} · Rendah ${kelas.rendah}`,
        makna: 'Agregasi deskriptif seluruh zona risiko; bukan prediksi kejadian banjir.',
        alasan: 'Seluruh zona risiko Kabupaten Bantul diagregasi.',
        tahun: 'Tidak berdimensi tahun (snapshot statis BPBD)',
        sumber: 'Layer WFS geonode:trisk_banjir – BPBD Kabupaten Bantul',
        satuan: 'Jumlah zona & kelas risiko',
        statusData: totalZona > 0 ? 'Tersedia' : 'Tidak tersedia',
        rekomendasi: kelas.tinggi > 0 ? 'Telaah zona risiko tinggi bersama BPBD.' : 'Lanjutkan validasi atribut risiko.',
        detail: [],
        hasData: totalZona > 0
      },
      curahHujan: {
        title: 'Fokus Curah Hujan Wilayah',
        namaIndikator: 'Curah Hujan Tahunan (Estimasi IDW)',
        nilaiAktual: rainfallDisplay,
        skor: '—',
        makna: rainAvailable
          ? `Rata-rata estimasi IDW Power-2 dari ${idwStationLabel.value} stasiun valid, bukan observasi langsung.`
          : 'Data estimasi curah hujan tidak tersedia untuk tahun ini.',
        alasan: rainAvailable
          ? `${rainRows.length} Kapanewon memiliki estimasi pada ${rainYear}.`
          : `Tidak ada estimasi pada ${rainYear || 'tahun terpilih'}.`,
        tahun: rainYear || 'Belum tersedia',
        sumber: 'Analisis IDW Power-2 – Satu Data Bantul',
        satuan: 'mm/tahun',
        statusData: rainAvailable ? 'Tersedia' : 'Tidak tersedia',
        metode: 'IDW Power-2 titik representatif poligon Kapanewon',
        rekomendasi: rainAvailable ? 'Gunakan sebagai konteks pemantauan.' : 'Pilih tahun yang tersedia atau lengkapi data hujan.',
        hasData: rainAvailable
      },
      permukimanRawan: {
        title: 'Fokus Kawasan Permukiman Rawan',
        namaIndikator: 'Luas Permukiman di Zona Rawan Banjir',
        nilaiAktual: settlementDisplay,
        skor: '—',
        makna: settRows.length > 0
          ? 'Total luas terdata dari layer WFS Geoportal; bukan analisis sebab-akibat.'
          : 'Data luas permukiman rawan tidak tersedia pada tahun/wilayah ini.',
        alasan: settYear
          ? `${settRows.length} dari ${totalKap} Kapanewon memiliki nilai pada ${settYear}.`
          : 'Tahun data belum tersedia.',
        tahun: settYear || 'Belum tersedia',
        sumber: 'Layer WFS Geoportal Kabupaten Bantul',
        satuan: 'Hektar (ha)',
        statusData: settRows.length > 0 ? 'Tersedia' : 'Tidak tersedia',
        statusRelasi: 'Agregasi Kabupaten',
        deskRelasi: 'Total Kapanewon; grain Kalurahan tersedia pada tabel integrasi.',
        rekomendasi: settRows.length < totalKap ? 'Lengkapi survei Kapanewon yang belum tersedia.' : 'Perbarui data secara berkala.',
        hasData: settRows.length > 0
      }
    };

    return {
      isKalurahan: false,
      targetKalurahan: '',
      targetKapanewon: '',
      isDefaultFallback: false,
      isCountyScope: true,
      regionName: 'Kabupaten Bantul',
      regionParent: `${totalKap} Kapanewon · ${totalKal} Kalurahan`,
      recordCount: totalZona,
      matchingIndicators: riskIndicators,
      hasRiskData: totalZona > 0,
      triskVal: 'Agregasi',
      skorTriskVal: 'Beragam',
      kategoriRisiko: 'Seluruh wilayah',
      badgeClass: 'badge-risk-neutral',
      taVal: 'Agregasi',
      skorTaVal: '-',
      iptVal: 'Agregasi',
      skorIptVal: '-',
      ikerVal: 'Agregasi',
      skorIkerVal: '-',
      tkapVal: 'Agregasi',
      skorTkapVal: '-',
      ikapVal: 'Agregasi',
      skorBanVal: '-',
      totalLuasHa: riskRecords.reduce((a, r) => a + (Number(r.luas) || 0), 0),
      rainfallDisplay,
      rainfallSubText,
      settlementDisplay,
      settlementSubText,
      relationStatus: 'Agregasi Kabupaten',
      relationBadgeClass: 'badge-risk-neutral',
      relationDescription: 'Ringkasan seluruh wilayah; pilih Kapanewon/Kalurahan untuk analisis terperinci.',
      narasiAnalisis: `[Fakta Data Wilayah]\n${faktaData}\n\n[Interpretasi Penilaian Baku]\n${interpretasi}\n\n[Rekomendasi Tindakan]\n${rekomendasi}\n\n[Batasan Data]\n${batasanData}`,
      faktaData,
      interpretasi,
      rekomendasi,
      batasanData,
      fokusPerhatian
    };
  }

  let isKalurahan = true;
  let targetKalurahan = '';
  let targetKapanewon = '';
  let isDefaultFallback = false;

  if (analysisFilterKalurahan.value !== 'all') {
    isKalurahan = true;
    targetKalurahan = analysisFilterKalurahan.value;
    const dim = dimWilayah.find(d => normKey(d.desa) === normKey(targetKalurahan));
    targetKapanewon = dim?.kecamatan?.trim() || (analysisFilterKapanewon.value !== 'all' ? analysisFilterKapanewon.value : '');
  } else if (analysisFilterKapanewon.value !== 'all') {
    isKalurahan = false;
    targetKapanewon = analysisFilterKapanewon.value;
  } else {
    // Defensif: cakupan kabupaten sudah ditangani lebih awal.
    isKalurahan = false;
    targetKapanewon = '';
  }

  const regionName = isKalurahan && targetKalurahan
    ? `Kalurahan ${targetKalurahan}`
    : (targetKapanewon ? `Kapanewon ${targetKapanewon}` : 'Kabupaten Bantul');
  const regionParent = isKalurahan && targetKapanewon ? `Kapanewon ${targetKapanewon}` : 'Kabupaten Bantul';

  const normTarget = isKalurahan ? normKey(targetKalurahan) : normKey(targetKapanewon);
  const matchingIndicators = riskIndicators.filter(r => {
    return isKalurahan
      ? normKey(r.desa) === normTarget
      : normKey(r.kecamatan) === normTarget;
  });

  const matchingRecords = riskRecords.filter(r => {
    return isKalurahan
      ? normKey(r.desa) === normTarget
      : normKey(r.kecamatan) === normTarget;
  });

  const hasRiskData = matchingIndicators.length > 0;

  let triskVal = 'Data tidak tersedia';
  let skorTriskVal = 'Data tidak tersedia';
  let kategoriRisiko = 'Data tidak tersedia';
  let badgeClass = 'badge-risk-verylow';

  let taVal = 'Data tidak tersedia';
  let skorTaVal = 'Data tidak tersedia';
  let iptVal = 'Data tidak tersedia';
  let skorIptVal = 'Data tidak tersedia';
  let ikerVal = 'Data tidak tersedia';
  let skorIkerVal = 'Data tidak tersedia';
  let tkapVal = 'Data tidak tersedia';
  let skorTkapVal = 'Data tidak tersedia';
  let ikapVal = 'Data tidak tersedia';
  let skorBanVal = 'Data tidak tersedia';
  let totalLuasHa = 'Data tidak tersedia';

  let rawTriskNum = 0;
  let rawSkorTriskNum = 0;
  let rawTaNum = 0;
  let rawSkorTaNum = 0;
  let rawIptNum = 0;
  let rawSkorIptNum = 0;
  let rawIkerNum = 0;
  let rawSkorIkerNum = 0;
  let rawTkapNum = 0;
  let rawSkorTkapNum = 0;

  if (hasRiskData) {
    const triskArr = matchingIndicators.map(r => Number(r.trisk)).filter(n => !Number.isNaN(n));
    const skorTriskArr = matchingIndicators.map(r => Number(r.skor_trisk)).filter(n => !Number.isNaN(n));
    const taArr = matchingIndicators.map(r => Number(r.ta_ban)).filter(n => !Number.isNaN(n));
    const skorTaArr = matchingIndicators.map(r => Number(r.skorta_ban)).filter(n => !Number.isNaN(n));
    const iptArr = matchingIndicators.map(r => Number(r.ipt)).filter(n => !Number.isNaN(n));
    const skorIptArr = matchingIndicators.map(r => Number(r.skor_ipt)).filter(n => !Number.isNaN(n));
    const ikerArr = matchingIndicators.map(r => Number(r.iker_ban)).filter(n => !Number.isNaN(n));
    const skorIkerArr = matchingIndicators.map(r => Number(r.skoriker)).filter(n => !Number.isNaN(n));
    const tkapArr = matchingIndicators.map(r => Number(r.tkap)).filter(n => !Number.isNaN(n));
    const skorTkapArr = matchingIndicators.map(r => Number(r.skor_tkap)).filter(n => !Number.isNaN(n));
    const ikapArr = matchingIndicators.map(r => Number(r.ikap)).filter(n => !Number.isNaN(n));
    const skorBanArr = matchingIndicators.map(r => Number(r.skor_ban)).filter(n => !Number.isNaN(n));
    const luasArr = matchingIndicators.map(r => Number(r.luas)).filter(n => !Number.isNaN(n));

    rawTriskNum = triskArr.length > 0 ? Math.max(...triskArr) : 0;
    rawSkorTriskNum = skorTriskArr.length > 0 ? Math.max(...skorTriskArr) : 0;

    const uniqueTrisk = Array.from(new Set(triskArr)).sort((a, b) => a - b);
    triskVal = uniqueTrisk.length === 1 ? String(uniqueTrisk[0]) : `${rawTriskNum} (rentang ${uniqueTrisk.join('–')})`;

    const uniqueSkorTrisk = Array.from(new Set(skorTriskArr)).sort((a, b) => a - b);
    skorTriskVal = uniqueSkorTrisk.length === 1 ? String(uniqueSkorTrisk[0]) : `${rawSkorTriskNum} (rentang ${uniqueSkorTrisk.join('–')})`;

    if (rawSkorTriskNum >= 3 || rawTriskNum >= 5) {
      kategoriRisiko = 'Tinggi';
      badgeClass = 'badge-risk-high';
    } else if (rawSkorTriskNum === 2 || rawTriskNum === 4) {
      kategoriRisiko = 'Sedang';
      badgeClass = 'badge-risk-medium';
    } else {
      kategoriRisiko = 'Rendah';
      badgeClass = 'badge-risk-low';
    }

    const uniqueTa = Array.from(new Set(taArr)).sort((a, b) => a - b);
    rawTaNum = uniqueTa.length > 0 ? Math.max(...uniqueTa) : 0;
    taVal = uniqueTa.length === 1 ? String(uniqueTa[0]) : uniqueTa.join('–');

    const uniqueSkorTa = Array.from(new Set(skorTaArr)).sort((a, b) => a - b);
    rawSkorTaNum = uniqueSkorTa.length > 0 ? Math.max(...uniqueSkorTa) : 0;
    skorTaVal = uniqueSkorTa.length === 1 ? String(uniqueSkorTa[0]) : uniqueSkorTa.join('–');

    const uniqueIpt = Array.from(new Set(iptArr)).sort((a, b) => a - b);
    rawIptNum = uniqueIpt.length > 0 ? Math.max(...uniqueIpt) : 0;
    iptVal = uniqueIpt.length === 1 ? formatNumber(uniqueIpt[0], 1) : `${formatNumber(uniqueIpt[0], 1)}–${formatNumber(uniqueIpt[uniqueIpt.length - 1], 1)}`;

    const uniqueSkorIpt = Array.from(new Set(skorIptArr)).sort((a, b) => a - b);
    rawSkorIptNum = uniqueSkorIpt.length > 0 ? Math.max(...uniqueSkorIpt) : 0;
    skorIptVal = uniqueSkorIpt.length === 1 ? String(uniqueSkorIpt[0]) : uniqueSkorIpt.join('–');

    const uniqueIker = Array.from(new Set(ikerArr)).sort((a, b) => a - b);
    rawIkerNum = uniqueIker.length > 0 ? Math.max(...uniqueIker) : 0;
    ikerVal = uniqueIker.length === 1 ? String(uniqueIker[0]) : uniqueIker.join('–');

    const uniqueSkorIker = Array.from(new Set(skorIkerArr)).sort((a, b) => a - b);
    rawSkorIkerNum = uniqueSkorIker.length > 0 ? Math.max(...uniqueSkorIker) : 0;
    skorIkerVal = uniqueSkorIker.length === 1 ? String(uniqueSkorIker[0]) : uniqueSkorIker.join('–');

    const uniqueTkap = Array.from(new Set(tkapArr)).sort((a, b) => a - b);
    rawTkapNum = uniqueTkap.length > 0 ? Math.max(...uniqueTkap) : 0;
    tkapVal = uniqueTkap.length === 1 ? String(uniqueTkap[0]) : uniqueTkap.join('–');

    const uniqueSkorTkap = Array.from(new Set(skorTkapArr)).sort((a, b) => a - b);
    rawSkorTkapNum = uniqueSkorTkap.length > 0 ? Math.max(...uniqueSkorTkap) : 0;
    skorTkapVal = uniqueSkorTkap.length === 1 ? String(uniqueSkorTkap[0]) : uniqueSkorTkap.join('–');

    const uniqueIkap = Array.from(new Set(ikapArr));
    ikapVal = uniqueIkap.length > 0 ? String(uniqueIkap[0]) : 'Data tidak tersedia';

    const uniqueSkorBan = Array.from(new Set(skorBanArr));
    skorBanVal = uniqueSkorBan.length === 1 ? String(uniqueSkorBan[0]) : uniqueSkorBan.join('–');

    const sumLuas = luasArr.reduce((acc, v) => acc + v, 0);
    totalLuasHa = sumLuas > 0 ? `${formatNumber(sumLuas / 10000, 2)} ha` : 'Data tidak tersedia';
  }

  // Rainfall
  let rainfallMm = 'Data tidak tersedia';
  let rainfallDisplay = 'Data tidak tersedia';
  let rainfallSubText = '';

  const targetLevel = isKalurahan ? 'KALURAHAN' : 'KAPANEWON';
  const targetRainRegion = isKalurahan ? targetKalurahan : targetKapanewon;
  const targetRainNorm = normKey(targetRainRegion);

  const matchedRainRows = rainEstimates.filter(r => {
    return (r.tingkat_wilayah || '').toUpperCase() === targetLevel && normKey(r.wilayah) === targetRainNorm;
  });

  if (matchedRainRows.length > 0) {
    let rainRow = null;
    if (analysisFilterYear.value !== 'all') {
      rainRow = matchedRainRows.find(r => String(r.tahun) === analysisFilterYear.value) || null;
    } else {
      rainRow = matchedRainRows.find(r => String(r.tahun) === idwYear.value) || null;
    }

    if (rainRow && rainRow.curah_hujan_estimasi_mm !== undefined && rainRow.curah_hujan_estimasi_mm !== null && rainRow.curah_hujan_estimasi_mm !== '') {
      const rawNum = Number(rainRow.curah_hujan_estimasi_mm);
      rainfallMm = formatNumber(rawNum, 1);
      rainfallDisplay = `${rainfallMm} mm`;
      rainfallSubText = `Tahun ${rainRow.tahun} · Estimasi IDW Spasial`;
    } else {
      rainfallMm = 'Data tidak tersedia';
      rainfallDisplay = 'Data tidak tersedia';
      rainfallSubText = analysisFilterYear.value !== 'all'
        ? `Tahun ${analysisFilterYear.value} · Data belum tersedia pada sumber`
        : 'Data estimasi curah hujan belum tersedia';
    }
  } else {
    rainfallMm = 'Data tidak tersedia';
    rainfallDisplay = 'Data tidak tersedia';
    rainfallSubText = analysisFilterYear.value !== 'all'
      ? `Tahun ${analysisFilterYear.value} · Data belum tersedia pada sumber`
      : 'Data estimasi curah hujan tidak tersedia';
  }

  // Settlement
  let settlementHa = 'Data tidak tersedia';
  let settlementDisplay = 'Data tidak tersedia';
  let settlementSubText = '';

  const isYearSelected = analysisFilterYear.value !== 'all';
  const targetSetYear = resolveSettlementTargetYear(analysisFilterYear.value, latestSettlementYear.value);
  const targetSetYearLabel = targetSetYear || 'Belum tersedia';

  if (isKalurahan) {
    if (isYearSelected && !settlementYears.value.includes(String(targetSetYear))) {
      settlementHa = 'Data belum tersedia';
      settlementDisplay = 'Data belum tersedia';
      settlementSubText = `Tahun ${targetSetYearLabel} · Data belum tersedia pada sumber`;
    } else {
      const matchRow = findSettlementRow(settlementKal, { tahun: targetSetYear, wilayah: targetKalurahan });
      if (hasValidSettlementValue(matchRow)) {
        const rawNum = Number(matchRow.luas_permukiman_raw);
        settlementHa = formatNumber(rawNum, 2);
        settlementDisplay = `${settlementHa} ha`;
        const parentRow = findSettlementRow(settlementKap, { tahun: targetSetYear, wilayah: targetKapanewon });
        settlementSubText = (rawNum === 0 && !hasValidSettlementValue(parentRow))
          ? `Tahun ${matchRow.tahun} · Nilai 0; Kapanewon belum disurvei`
          : `Tahun ${matchRow.tahun} · Data Resmi Permukiman`;
      } else {
        settlementHa = 'Data belum tersedia';
        settlementDisplay = 'Data belum tersedia';
        settlementSubText = targetSetYear
          ? `Tahun ${targetSetYearLabel} · Data belum tersedia pada sumber`
          : 'Tahun data permukiman belum tersedia pada sumber';
      }
    }
  } else {
    if (isYearSelected && !settlementYears.value.includes(String(targetSetYear))) {
      settlementHa = 'Data belum tersedia';
      settlementDisplay = 'Data belum tersedia';
      settlementSubText = `Tahun ${targetSetYearLabel} · Data belum tersedia pada sumber`;
    } else {
      const matchRow = findSettlementRow(settlementKap, { tahun: targetSetYear, wilayah: targetKapanewon });
      if (hasValidSettlementValue(matchRow)) {
        const rawNum = Number(matchRow.luas_permukiman_raw);
        settlementHa = formatNumber(rawNum, 2);
        settlementDisplay = `${settlementHa} ha`;
        settlementSubText = `Tahun ${matchRow.tahun} · Rekapitulasi Kapanewon`;
      } else {
        settlementHa = 'Data belum tersedia';
        settlementDisplay = 'Data belum tersedia';
        settlementSubText = targetSetYear
          ? `Tahun ${targetSetYearLabel} · Data belum tersedia pada sumber`
          : 'Tahun data permukiman belum tersedia pada sumber';
      }
    }
  }

  // Relation Status
  let relationStatus = 'Data Belum Tersedia';
  let relationBadgeClass = 'badge-risk-neutral';
  let relationDescription = '';

  if (isKalurahan) {
    if (matchingRecords.length > 0) {
      const hasUnmatched = matchingRecords.some(r => r.status_match_kalurahan === 'UNMATCHED');
      if (hasUnmatched) {
        relationStatus = 'Relasi Belum Tervalidasi';
        relationBadgeClass = 'badge-risk-medium';
        relationDescription = 'Data risiko tercatat namun memiliki variasi toponimi nama wilayah pada master wilayah.';
      } else {
        relationStatus = 'Pasangan Wilayah Cocok';
        relationBadgeClass = 'badge-risk-low';
        relationDescription = 'Terhubung valid (MATCHED) antara layer risiko spasial dan master wilayah.';
      }
    } else {
      relationStatus = 'Data Belum Tersedia';
      relationBadgeClass = 'badge-risk-neutral';
      relationDescription = 'Wilayah belum memiliki keterhubungan record risiko banjir pada layer WFS BPBD.';
    }
  } else {
    if (matchingRecords.length > 0) {
      const unmatchedInKap = matchingRecords.filter(r => r.status_match_kalurahan === 'UNMATCHED').length;
      if (unmatchedInKap === 0) {
        relationStatus = 'Pasangan Wilayah Cocok';
        relationBadgeClass = 'badge-risk-low';
        relationDescription = `Seluruh record risiko (${matchingRecords.length} record) terhubung valid ke master wilayah.`;
      } else {
        relationStatus = 'Relasi Sebagian Belum Tervalidasi';
        relationBadgeClass = 'badge-risk-medium';
        relationDescription = `${matchingRecords.length - unmatchedInKap} record valid, ${unmatchedInKap} record memiliki variasi penulisan toponimi.`;
      }
    } else {
      relationStatus = 'Data Belum Tersedia';
      relationBadgeClass = 'badge-risk-neutral';
      relationDescription = 'Tidak ada record risiko terdata untuk Kapanewon ini.';
    }
  }

  const getArtiTataAir = (skorKelas) => {
    if (skorKelas >= 3) return 'tingkat bahaya tata air Tinggi (ancaman limpasan air permukaan dan potensi genangan tinggi)';
    if (skorKelas === 2) return 'tingkat bahaya tata air Sedang (potensi genangan lokal pada alur drainase)';
    if (skorKelas === 1) return 'tingkat bahaya tata air Rendah (akumulasi limpasan dan alur drainase relatif aman)';
    return 'Interpretasi belum terverifikasi';
  };

  const getArtiIpt = (skorKelas) => {
    if (skorKelas >= 3) return 'keterpaparan tutupan lahan Tinggi (indeks penggunaan tanah 2.2–2.4)';
    if (skorKelas === 2) return 'keterpaparan tutupan lahan Sedang (indeks penggunaan tanah 1.6–1.9)';
    if (skorKelas === 1) return 'keterpaparan tutupan lahan Rendah (indeks penggunaan tanah 1.0–1.3)';
    return 'Interpretasi belum terverifikasi';
  };

  const getArtiKerentanan = (skorKelas) => {
    if (skorKelas >= 3) return 'kerentanan fisik dan lingkungan kawasan Tinggi (komposit kerentanan 5–6)';
    if (skorKelas === 2) return 'kerentanan fisik dan lingkungan kawasan Sedang (komposit kerentanan 4)';
    if (skorKelas === 1) return 'kerentanan fisik dan lingkungan kawasan Rendah (komposit kerentanan 2–3)';
    return 'Interpretasi belum terverifikasi';
  };

  const getArtiKapasitas = (skorKelas) => {
    if (skorKelas >= 3) return 'kapasitas penanggulangan Tinggi (tingkat kapasitas 5, kesiapan memadai)';
    if (skorKelas === 2) return 'kapasitas penanggulangan Sedang (tingkat kapasitas 4, kesiapan moderat)';
    if (skorKelas === 1) return 'kapasitas penanggulangan Rendah (tingkat kapasitas 3, kesiapan terbatas)';
    return 'Interpretasi belum terverifikasi';
  };

  const fokusItems = [];
  if (rawSkorTaNum >= 4 || rawTaNum >= 2) {
    fokusItems.push('pengelolaan tata air dan pengendalian debit limpasan genangan');
  }
  if (rawSkorIptNum >= 2 || rawIptNum >= 2.0) {
    fokusItems.push('perlindungan keterpaparan kawasan permukiman dan tata guna lahan');
  }
  if (rawSkorIkerNum >= 2 || rawIkerNum >= 4) {
    fokusItems.push('mitigasi kerentanan fisik dan sosial lingkungan');
  }
  if (rawSkorTkapNum <= 2 || rawTkapNum <= 4) {
    fokusItems.push('peningkatan kapasitas adaptasi dan ketahanan wilayah');
  }
  if (settlementDisplay === 'Data tidak tersedia' || settlementDisplay === 'Data belum tersedia') {
    fokusItems.push('verifikasi kelengkapan integrasi data permukiman rawan');
  }
  if (relationStatus === 'Relasi Belum Tervalidasi' || relationStatus === 'UNMATCHED') {
    fokusItems.push('sinkronisasi dan standardisasi toponimi data spasial wilayah');
  }
  if (fokusItems.length === 0) {
    fokusItems.push('pemeliharaan ketahanan tata kelola lingkungan dan pemantauan hidrologi');
  }

  const fokusBerdasarkanData = fokusItems.slice(0, 2).join(' serta ');

  let faktaData = '';
  if (hasRiskData) {
    const zonasiNote = matchingIndicators.length > 1
      ? `mencakup ${matchingIndicators.length} zonasi risiko mikro dengan skor TRISK ${triskVal} (skenario tertinggi: ${rawTriskNum}, kategori ${kategoriRisiko})`
      : `memiliki skor TRISK ${triskVal} dengan kategori ${kategoriRisiko}`;

    const rainDetail = (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia')
      ? `curah hujan tahunan sebesar ${rainfallDisplay} (${rainfallSubText}, status: estimasi spasial IDW Power-2 berbasis ${idwStationLabel.value} stasiun valid tahun ${idwYear.value || 'terbaru'})`
      : `data pencatatan curah hujan tidak tersedia${analysisFilterYear.value !== 'all' ? ` untuk tahun ${analysisFilterYear.value}` : ''}`;

    const settleDetail = (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia')
      ? `luas kawasan permukiman di zona rawan banjir sebesar ${settlementDisplay} (${settlementSubText}, sumber: layer WFS Geoportal Kabupaten Bantul)`
      : `data luas permukiman rawan tidak tersedia${analysisFilterYear.value !== 'all' ? ` untuk tahun ${analysisFilterYear.value}` : ''}`;

    faktaData = `Wilayah ${regionName} (${regionParent}) ${zonasiNote}. ` +
      `Rincian indikator pembentuk risiko mencatat: ` +
      `Faktor Tata Air Banjir dengan nilai aktual komposit (skorta_ban) ${skorTaVal} dan skor kelas (ta_ban) ${taVal}; ` +
      `Indeks Penggunaan Tanah dengan nilai aktual (ipt) ${iptVal} dan skor kelas (skor_ipt) ${skorIptVal}; ` +
      `Indeks Kerentanan Banjir dengan nilai aktual komposit (iker_ban) ${ikerVal} dan skor kelas (skoriker) ${skorIkerVal}; ` +
      `serta Tingkat Kapasitas dengan nilai aktual (tkap) ${tkapVal} dan skor kelas (skor_tkap) ${skorTkapVal}. ` +
      `Sebagai konteks pemantauan kawasan, tercatat ${rainDetail}, serta ${settleDetail}. Status relasi data wilayah: ${relationStatus}.`;
  } else {
    faktaData = `Data indikator risiko banjir tidak tersedia untuk wilayah ${regionName} (${regionParent}). ` +
      (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia' ? `Curah hujan wilayah tercatat ${rainfallDisplay} (${rainfallSubText}). ` : '') +
      (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia' ? `Luas kawasan permukiman rawan tercatat ${settlementDisplay} (${settlementSubText}). ` : '') +
      `Status relasi data wilayah: ${relationStatus}.`;
  }

  let interpretasi = '';
  if (hasRiskData) {
    const artiTa = getArtiTataAir(rawTaNum);
    const artiIpt = getArtiIpt(rawSkorIptNum);
    const artiIker = getArtiKerentanan(rawSkorIkerNum);
    const artiTkap = getArtiKapasitas(rawSkorTkapNum);

    interpretasi = `Skor risiko banjir (TRISK) ditampilkan berdasarkan atribut penilaian yang tersedia pada data Geoportal BPBD. Rincian formula dan bobot perhitungan dari sumber asal belum terdokumentasi secara lengkap pada sumber yang diperiksa:\n` +
      `1. Tata Air (${taVal}): menunjukkan ${artiTa} berdasarkan atribut aliran/bahaya air pada dataset.\n` +
      `2. IPT — Indeks Penggunaan Tanah (${skorIptVal}): menunjukkan ${artiIpt} (rincian bobot tutupan lahan dari sumber asal belum terdokumentasi).\n` +
      `3. IKER — Indeks Kerentanan (${skorIkerVal}): menunjukkan ${artiIker} terhadap dampak banjir.\n` +
      `4. TKAP — Tingkat Kapasitas (${skorTkapVal}): menunjukkan ${artiTkap} sebagai konteks kesiapan daerah.\n` +
      `5. Hubungan Antar-Indikator: Data curah hujan dan luas permukiman rawan disajikan sebagai konteks pemantauan wilayah, bukan hubungan sebab-akibat langsung terhadap skor risiko statis.`;
  } else {
    interpretasi = `Interpretasi tingkat risiko banjir belum dapat diverifikasi untuk wilayah ini karena tidak ditemukan record poligon zona risiko pada layer WFS geonode:trisk_banjir.`;
  }

  let rekomendasi = '';
  if (hasRiskData) {
    rekomendasi = `Wilayah ${regionName} perlu mendapatkan perhatian prioritas pada aspek ${fokusBerdasarkanData}. ` +
      `Rekomendasi teknis diarahkan pada pemantauan saluran drainase dan alur limpasan air permukaan, penataan ruang kawasan permukiman rawan, serta sosialisasi kesiapsiagaan jalur mitigasi warga.`;
  } else {
    rekomendasi = `Disarankan melakukan koordinasi sinkronisasi toponimi administratif dan verifikasi pemetaan wilayah bersama BPBD Kabupaten Bantul untuk melengkapi atribut risiko kalurahan ini.`;
  }

  const pendingSettlementYear = resolvePendingSettlementYear(
    targetSetYear,
    settlementYears.value,
    latestSettlementYear.value
  );

  const pendingSettlementKap = (() => {
    if (! pendingSettlementYear) return [];

    const allKap = Array.from(new Set(
      (sources.value.dimWilayah ?? [])
        .map(d => String(d?.kecamatan ?? '').trim())
        .filter(Boolean)
    ));
    const valid = new Set(
      (settlementKap ?? [])
        .filter(r => String(r.tahun) === String(pendingSettlementYear)
          && r.luas_permukiman_raw !== undefined
          && r.luas_permukiman_raw !== null
          && r.luas_permukiman_raw !== '')
        .map(r => normKey(r.wilayah || r.namobj || r.kapanewon))
    );

    return allKap.filter(k => ! valid.has(normKey(k)));
  })();

  const settlementTrendRange = formatPeriodRange(
    (analytics.value.settlement ?? []).map(r => String(r.tahun)),
    'Belum tersedia'
  );

  const batasanData = `1. Indikator TRISK bersumber dari snapshot pemetaan spasial statis BPBD Kabupaten Bantul tanpa dimensi deret waktu (statis).\n` +
    `2. Nilai curah hujan merupakan estimasi interpolasi spasial Inverse Distance Weighting (IDW Power-2) berbasis ${idwStationLabel.value} stasiun valid tahun ${idwYear.value || 'terbaru'}, bukan observasi sensor langsung di lokasi kalurahan.\n` +
    `3. Data luas kawasan permukiman rawan mengacu pada layer WFS Geoportal Kabupaten Bantul (tahun penuh ${settlementTrendRange}; data terbaru ${latestSettlementYear.value || 'belum tersedia'}${pendingSettlementYear && pendingSettlementKap.length > 0 ? `; ${pendingSettlementYear}: ${pendingSettlementKap.length} Kapanewon belum tersedia: ${pendingSettlementKap.join(', ')}` : ''}).`;

  const narasiAnalisis = `[Fakta Data Wilayah]\n${faktaData}\n\n[Interpretasi Penilaian Baku]\n${interpretasi}\n\n[Rekomendasi Tindakan]\n${rekomendasi}\n\n[Batasan Data]\n${batasanData}`;

  const matchedRainRowsAll = rainEstimates.filter(r => {
    const lvl = (r.tingkat_wilayah || '').toUpperCase();
    const targetLvl = isKalurahan ? 'KALURAHAN' : 'KAPANEWON';
    const region = isKalurahan ? targetKalurahan : targetKapanewon;
    return lvl === targetLvl && normKey(r.wilayah) === normKey(region);
  });
  let activeRainRow = null;
  if (analysisFilterYear.value !== 'all') {
    activeRainRow = matchedRainRowsAll.find(r => String(r.tahun) === analysisFilterYear.value) || null;
  } else {
    activeRainRow = matchedRainRowsAll.find(r => String(r.tahun) === idwYear.value) || null;
  }
  const rainfallTahun = (activeRainRow && rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia')
    ? String(activeRainRow.tahun)
    : (analysisFilterYear.value !== 'all' ? analysisFilterYear.value : '—');
  const rainfallSatuan = 'mm (milimeter)';
  const rainfallSumber = `Estimasi Spasial IDW – ${idwStationLabel.value} Stasiun Valid ${idwYear.value || 'terbaru'}`;
  const rainfallMetode = `Interpolasi IDW Power-2 dari ${idwStationLabel.value} stasiun spasial valid tahun ${idwYear.value || 'terbaru'}. Bukan observasi langsung di lokasi.`;
  const rainfallStatusData = (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia') ? 'Tersedia' : 'Tidak tersedia';

  let settlementTahun = targetSetYear || 'Belum tersedia';
  let settlementSumber = 'Layer WFS Geoportal Kabupaten Bantul';
  let settlementSatuan = 'Hektar (ha)';
  let settlementRelDesc = relationDescription;
  let settlementMetaRow = null;

  if (isKalurahan) {
    settlementMetaRow = findSettlementRow(
      (sources.value.settlementKalurahanLong ?? []),
      { tahun: targetSetYear, wilayah: targetKalurahan }
    );
  } else {
    settlementMetaRow = findSettlementRow(
      (sources.value.settlementKapanewonLong ?? []),
      { tahun: targetSetYear, wilayah: targetKapanewon }
    );
    settlementSumber = 'Rekapitulasi Kawasan Rawan – Layer WFS Geoportal';
  }

  if (settlementMetaRow && hasValidSettlementValue(settlementMetaRow)) {
    settlementTahun = String(settlementMetaRow.tahun);
  }

  const settlementStatusData = (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia')
    ? 'Tersedia'
    : (settlementMetaRow ? 'Survei Berjalan' : 'Tidak tersedia');

  const artiTaFull = (() => {
    if (!hasRiskData) return 'Interpretasi belum terverifikasi';
    if (rawTaNum >= 3) return 'Bahaya tata air Tinggi: limpasan permukaan dan potensi genangan tinggi (ta_ban ≥ 3)';
    if (rawTaNum === 2) return 'Bahaya tata air Sedang: potensi genangan lokal pada alur drainase (ta_ban = 2)';
    if (rawTaNum === 1) return 'Bahaya tata air Rendah: alur drainase relatif aman (ta_ban = 1)';
    return 'Interpretasi belum terverifikasi';
  })();
  const artiIptFull = (() => {
    if (!hasRiskData) return 'Interpretasi belum terverifikasi';
    if (rawSkorIptNum >= 3) return 'Keterpaparan tutupan lahan Tinggi: IPT 2.2–2.4 (skor_ipt ≥ 3)';
    if (rawSkorIptNum === 2) return 'Keterpaparan tutupan lahan Sedang: IPT 1.6–1.9 (skor_ipt = 2)';
    if (rawSkorIptNum === 1) return 'Keterpaparan tutupan lahan Rendah: IPT 1.0–1.3 (skor_ipt = 1)';
    return 'Interpretasi belum terverifikasi';
  })();
  const artiIkerFull = (() => {
    if (!hasRiskData) return 'Interpretasi belum terverifikasi';
    if (rawSkorIkerNum >= 3) return 'Kerentanan fisik-lingkungan Tinggi: komposit kerentanan 5–6 (skoriker ≥ 3)';
    if (rawSkorIkerNum === 2) return 'Kerentanan fisik-lingkungan Sedang: komposit kerentanan 4 (skoriker = 2)';
    if (rawSkorIkerNum === 1) return 'Kerentanan fisik-lingkungan Rendah: komposit kerentanan 2–3 (skoriker = 1)';
    return 'Interpretasi belum terverifikasi';
  })();
  const artiTkapFull = (() => {
    if (!hasRiskData) return 'Interpretasi belum terverifikasi';
    if (rawSkorTkapNum >= 3) return 'Kapasitas penanggulangan Tinggi: tingkat kapasitas 5 (skor_tkap ≥ 3)';
    if (rawSkorTkapNum === 2) return 'Kapasitas penanggulangan Sedang: tingkat kapasitas 4 (skor_tkap = 2)';
    if (rawSkorTkapNum === 1) return 'Kapasitas penanggulangan Rendah: tingkat kapasitas 3 (skor_tkap = 1)';
    return 'Interpretasi belum terverifikasi';
  })();

  const alasanRisiko = hasRiskData
    ? `TRISK ${triskVal} (kategori ${kategoriRisiko}) menunjukkan wilayah ini memerlukan perhatian berdasarkan penilaian komposit tata air dan kerentanan lingkungan.`
    : 'Data indikator risiko banjir tidak ditemukan pada layer geonode:trisk_banjir untuk wilayah ini.';

  const alasanCurahHujan = (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia')
    ? `Estimasi curah hujan ${rainfallDisplay} (Tahun ${rainfallTahun}) merupakan hasil interpolasi IDW dan dicatat sebagai konteks pemantauan hidrometeorologi wilayah.`
    : 'Data estimasi curah hujan tidak tersedia untuk wilayah atau periode yang dipilih.';

  const alasanPermukiman = (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia')
    ? `Luas permukiman ${settlementDisplay} (Tahun ${settlementTahun}) terdata dalam dataset kawasan rawan dan dicatat sebagai indikator paparan kawasan warga.`
    : 'Data luas kawasan permukiman rawan tidak tersedia pada dataset tabular untuk wilayah ini.';

  const rekomendasiRisiko = hasRiskData
    ? (kategoriRisiko === 'Tinggi'
        ? 'Prioritaskan inventarisasi infrastruktur drainase dan koordinasi dengan BPBD untuk pembaruan peta risiko.'
        : kategoriRisiko === 'Sedang'
          ? 'Lakukan pemantauan berkala pada alur drainase dan perbaharui data tata air secara periodik.'
          : 'Pertahankan pemantauan hidrologi rutin dan pastikan kelengkapan data spasial.'
      )
    : 'Verifikasi pemetaan wilayah bersama BPBD untuk melengkapi atribut risiko kalurahan ini.';

  const rekomendasiCurahHujan = (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia')
    ? 'Gunakan nilai estimasi ini sebagai konteks pemantauan; lengkapi dengan data observasi langsung stasiun terdekat bila tersedia.'
    : 'Tambahkan data observasi curah hujan dari stasiun terdekat atau perluas cakupan interpolasi IDW.';

  const rekomendasiPermukiman = (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia')
    ? 'Perbarui data permukiman secara periodik melalui survei lapangan atau sinkronisasi data WFS Geoportal terbaru.'
    : 'Lakukan integrasi data permukiman rawan dari Geoportal atau survei lapangan dinas teknis untuk melengkapi dataset wilayah ini.';

  const fokusPerhatian = {
    indikatorRisiko: {
      title: 'Fokus Indikator Risiko Banjir',
      namaIndikator: 'TRISK (Total Risiko Banjir)',
      nilaiAktual: hasRiskData ? `TRISK ${triskVal}` : '—',
      skor: hasRiskData ? `Kelas ${skorTriskVal}` : '—',
      makna: hasRiskData
        ? `TRISK adalah indeks komposit risiko banjir berbasis penjumlahan faktor tata air dan kerentanan lingkungan (TRISK = ta_ban + iker_ban). Kategori ${kategoriRisiko} mengacu pada ambang batas skor yang ditetapkan BPBD.`
        : 'Interpretasi belum terverifikasi: data TRISK tidak ditemukan untuk wilayah ini.',
      alasan: alasanRisiko,
      tahun: 'Tidak berdimensi tahun (snapshot statis BPBD)',
      sumber: 'Layer WFS geonode:trisk_banjir – BPBD Kabupaten Bantul',
      satuan: 'Skor TRISK (3–6) dan Skor Kelas (1–3)',
      statusData: hasRiskData ? 'Tersedia' : 'Tidak tersedia',
      rekomendasi: rekomendasiRisiko,
      detail: hasRiskData ? [
        { label: 'Tata Air (ta_ban)', nilai: skorTaVal, skor: taVal, makna: artiTaFull },
        { label: 'Penggunaan Tanah (ipt)', nilai: iptVal, skor: skorIptVal, makna: artiIptFull },
        { label: 'Kerentanan (iker_ban)', nilai: ikerVal, skor: skorIkerVal, makna: artiIkerFull },
        { label: 'Kapasitas (tkap)', nilai: tkapVal, skor: skorTkapVal, makna: artiTkapFull }
      ] : [],
      hasData: hasRiskData
    },
    curahHujan: {
      title: 'Fokus Curah Hujan Wilayah',
      namaIndikator: 'Curah Hujan Tahunan (Estimasi IDW)',
      nilaiAktual: rainfallDisplay,
      skor: '—',
      makna: (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia')
        ? `Nilai ini merupakan estimasi spasial hasil interpolasi IDW Power-2 dari ${idwStationLabel.value} stasiun valid tahun ${idwYear.value || 'terbaru'}, bukan observasi langsung di lokasi kalurahan.`
        : 'Data estimasi curah hujan tidak tersedia untuk wilayah ini. Belum ada record IDW yang cocok pada dataset untuk periode yang dipilih.',
      alasan: alasanCurahHujan,
      tahun: rainfallTahun,
      sumber: rainfallSumber,
      satuan: rainfallSatuan,
      statusData: rainfallStatusData,
      metode: rainfallMetode,
      rekomendasi: rekomendasiCurahHujan,
      hasData: (rainfallDisplay !== 'Data tidak tersedia' && rainfallDisplay !== 'Data belum tersedia')
    },
    permukimanRawan: {
      title: 'Fokus Kawasan Permukiman Rawan',
      namaIndikator: 'Luas Permukiman di Zona Rawan Banjir',
      nilaiAktual: settlementDisplay,
      skor: '—',
      makna: (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia')
        ? 'Angka ini mencerminkan luas kawasan permukiman yang berada dalam poligon zona rawan banjir berdasarkan layer WFS Geoportal. Statusnya adalah data tabular spasial, bukan hasil analisis sebab-akibat.'
        : 'Data luas permukiman rawan tidak tersedia pada dataset tabular untuk wilayah ini pada periode yang dipilih.',
      alasan: alasanPermukiman,
      tahun: settlementTahun,
      sumber: settlementSumber,
      satuan: settlementSatuan,
      statusData: settlementStatusData,
      statusRelasi: relationStatus,
      deskRelasi: settlementRelDesc,
      rekomendasi: rekomendasiPermukiman,
      hasData: (settlementDisplay !== 'Data tidak tersedia' && settlementDisplay !== 'Data belum tersedia')
    }
  };

  return {
    isKalurahan,
    targetKalurahan,
    targetKapanewon,
    isDefaultFallback,
    regionName,
    regionParent,
    recordCount: matchingIndicators.length,
    matchingIndicators,
    hasRiskData,
    triskVal,
    skorTriskVal,
    kategoriRisiko,
    badgeClass,
    taVal,
    skorTaVal,
    iptVal,
    skorIptVal,
    ikerVal,
    skorIkerVal,
    tkapVal,
    skorTkapVal,
    ikapVal,
    skorBanVal,
    totalLuasHa,
    rainfallDisplay,
    rainfallSubText,
    settlementDisplay,
    settlementSubText,
    relationStatus,
    relationBadgeClass,
    relationDescription,
    narasiAnalisis,
    faktaData,
    interpretasi,
    rekomendasi,
    batasanData,
    fokusPerhatian
  };
});

const isNumericTrisk = computed(() => /^\d+([.,]\d+)?$/.test(String(regionInsightData.value.triskVal ?? '')));
const hasNumericScore = computed(() => /^\d+$/.test(String(regionInsightData.value.skorTriskVal ?? '')));

const narrativeFacts = computed(() => splitNarrativeItems(regionInsightData.value.faktaData));
const narrativeInterpretation = computed(() => splitNarrativeItems(regionInsightData.value.interpretasi));
const narrativeLimitations = computed(() => splitNarrativeItems(regionInsightData.value.batasanData, { mode: 'lines' }));

const narrativeIndicators = computed(() => {
  const fokus = regionInsightData.value.fokusPerhatian ?? {};

  return [
    { key: 'risk', name: fokus.indikatorRisiko?.namaIndikator, valueLabel: 'Skor TRISK', value: fokus.indikatorRisiko?.nilaiAktual, scoreLabel: 'Kategori Risiko', score: fokus.indikatorRisiko?.skor },
    { key: 'rain', name: fokus.curahHujan?.namaIndikator, valueLabel: 'Curah Hujan', value: fokus.curahHujan?.nilaiAktual, scoreLabel: 'Skor', score: fokus.curahHujan?.skor },
    { key: 'settlement', name: fokus.permukimanRawan?.namaIndikator, valueLabel: 'Luas Terdata', value: fokus.permukimanRawan?.nilaiAktual, scoreLabel: 'Skor', score: fokus.permukimanRawan?.skor }
  ].filter((item) => item.name);
});

const narrativeTechnicalRecommendations = computed(() => {
  const fokus = regionInsightData.value.fokusPerhatian ?? {};

  return [
    { key: 'risk', title: fokus.indikatorRisiko?.title, text: fokus.indikatorRisiko?.rekomendasi },
    { key: 'rain', title: fokus.curahHujan?.title, text: fokus.curahHujan?.rekomendasi },
    { key: 'settlement', title: fokus.permukimanRawan?.title, text: fokus.permukimanRawan?.rekomendasi }
  ].filter((item) => item.text);
});

function getKalurahanRiskMeta(name) {
  const norm = normKey(name);
  const matching = (sources.value.riskIndicators ?? []).filter(r => normKey(r.desa) === norm);

  if (!matching.length) {
    return {
      color: '#94A3B8',
      kat: 'Data Belum Tersedia',
      rawTrisk: 0,
      rawSkorTrisk: 0,
      badgeClass: 'badge-risk-neutral',
      triskText: '—',
      skorText: '—',
      hasRisk: false
    };
  }

  const triskArr = matching.map(r => Number(r.trisk)).filter(n => !Number.isNaN(n));
  const skorArr = matching.map(r => Number(r.skor_trisk)).filter(n => !Number.isNaN(n));
  const rawTrisk = triskArr.length > 0 ? Math.max(...triskArr) : 0;
  const rawSkorTrisk = skorArr.length > 0 ? Math.max(...skorArr) : 0;

  let kat = 'Rendah';
  let color = '#10B981';
  let badgeClass = 'badge-risk-low';

  if (rawSkorTrisk >= 3 || rawTrisk >= 5) {
    kat = 'Tinggi';
    color = '#E53935';
    badgeClass = 'badge-risk-high';
  } else if (rawSkorTrisk === 2 || rawTrisk === 4) {
    kat = 'Sedang';
    color = '#FB8C00';
    badgeClass = 'badge-risk-medium';
  }

  const uniqueSkor = Array.from(new Set(skorArr)).sort((a, b) => a - b);
  const skorText = uniqueSkor.length === 1 ? String(uniqueSkor[0]) : `${rawSkorTrisk} (${uniqueSkor.join('–')})`;
  const uniqueTrisk = Array.from(new Set(triskArr)).sort((a, b) => a - b);
  const triskText = uniqueTrisk.length === 1 ? String(uniqueTrisk[0]) : `${rawTrisk} (${uniqueTrisk.join('–')})`;

  return { color, kat, rawTrisk, rawSkorTrisk, badgeClass, triskText, skorText, hasRisk: true };
}

const integratedTableList = computed(() => {
  const dim = sources.value.dimWilayah ?? [];
  const rainEstimates = sources.value.areaRainfallEstimates ?? [];
  const settlementKal = sources.value.settlementKalurahanLong ?? [];
  const settlementKap = sources.value.settlementKapanewonLong ?? [];
  const riskRecords = sources.value.riskRecords ?? [];
  const validGeoNames = new Set((geospatial.value.kalurahan?.features ?? []).map(f => normKey(f.properties?.wilayah || f.properties?.namobj)));

  const isYearSelected = analysisFilterYear.value !== 'all';
  const targetYear = resolveSettlementTargetYear(analysisFilterYear.value, latestSettlementYear.value);

  let list = dim.map(row => {
    const kalName = (row?.desa || row?.wilayah_kalurahan || '').trim();
    const kapName = (row?.kecamatan || row?.kapanewon || '').trim();
    const meta = getKalurahanRiskMeta(kalName);

    const kalRainRows = rainEstimates.filter(r =>
      (r.tingkat_wilayah || '').toUpperCase() === 'KALURAHAN' &&
      normKey(r.wilayah) === normKey(kalName)
    );
    let rainRow = null;
    if (isYearSelected) {
      rainRow = kalRainRows.find(r => String(r.tahun) === targetYear) || null;
    } else {
      rainRow = kalRainRows.find(r => String(r.tahun) === idwYear.value) || null;
    }

    const hasRain = !!(rainRow && rainRow.curah_hujan_estimasi_mm !== undefined && rainRow.curah_hujan_estimasi_mm !== null && rainRow.curah_hujan_estimasi_mm !== '');
    const rainfallVal = hasRain
      ? `${formatNumber(Number(rainRow.curah_hujan_estimasi_mm), 1)} mm`
      : 'Data belum tersedia';
    const rainfallTahun = hasRain ? String(rainRow.tahun) : targetYear;
    const rainfallType = hasRain ? 'Estimasi IDW' : 'Belum Tersedia';

    const kalRows = settlementKal.filter(r => normKey(r.wilayah || r.namobj || r.desa) === normKey(kalName));

    const matchRow = findSettlementRow(kalRows, { tahun: targetYear, wilayah: kalName });

    const hasSettle = hasValidSettlementValue(matchRow);
    const parentRow = findSettlementRow(settlementKap, { tahun: targetYear, wilayah: kapName });
    const isZeroUnderMissingParent = hasSettle
      && Number(matchRow.luas_permukiman_raw) === 0
      && !hasValidSettlementValue(parentRow);
    const settlementVal = hasSettle
      ? `${formatNumber(matchRow.luas_permukiman_raw, 2)} ha`
      : 'Data belum tersedia';
    const settlementTahun = hasSettle ? String(matchRow.tahun) : targetYear;
    const settlementStatus = !hasSettle
      ? 'Belum Tersedia'
      : (isZeroUnderMissingParent ? 'Nol (Kapanewon belum disurvei)' : 'Lengkap');

    const matchRecs = riskRecords.filter(r => normKey(r.desa) === normKey(kalName));
    let relasiStatus = 'Data Belum Tersedia';
    let relasiBadgeClass = 'badge-risk-neutral';
    let relasiIcon = AlertCircle;

    if (matchRecs.length > 0) {
      const hasUnmatched = matchRecs.some(r => r.status_match_kalurahan === 'UNMATCHED');
      if (hasUnmatched) {
        relasiStatus = 'Relasi Belum Tervalidasi';
        relasiBadgeClass = 'badge-risk-medium';
        relasiIcon = AlertTriangle;
      } else {
        relasiStatus = 'Pasangan Wilayah Cocok';
        relasiBadgeClass = 'badge-risk-low';
        relasiIcon = CheckCircle2;
      }
    } else {
      relasiStatus = 'Data Belum Tersedia';
      relasiBadgeClass = 'badge-risk-neutral';
      relasiIcon = AlertCircle;
    }

    const hasGeo = validGeoNames.has(normKey(kalName));

    return {
      kalurahan: kalName,
      kapanewon: kapName,
      hasRisk: meta.hasRisk,
      triskText: meta.triskText,
      skorText: meta.skorText,
      kat: meta.kat,
      badgeClass: meta.badgeClass,
      hasRain,
      rainfallVal,
      rainfallTahun,
      rainfallType,
      hasSettle,
      settlementVal,
      settlementTahun,
      settlementStatus,
      relasiStatus,
      relasiBadgeClass,
      relasiIcon,
      hasGeo
    };
  });

  if (analysisFilterKalurahan.value !== 'all') {
    const targetNorm = normKey(analysisFilterKalurahan.value);
    list = list.filter(r => normKey(r.kalurahan) === targetNorm);
  } else if (analysisFilterKapanewon.value !== 'all') {
    const targetKapNorm = normKey(analysisFilterKapanewon.value);
    list = list.filter(r => normKey(r.kapanewon) === targetKapNorm);
  }

  return list;
});

function getRelationFeatureStyle(feature, isSelected = false) {
  const p = feature?.properties ?? {};
  const name = p.wilayah || p.namobj || '';
  const isTarget = isSelected || (normKey(name) === normKey(regionInsightData.value.targetKalurahan));
  const { color } = getKalurahanRiskMeta(name);

  if (isTarget) {
    return {
      color: '#2563EB',
      weight: 3.5,
      opacity: 1,
      fillColor: color,
      fillOpacity: isDarkMode.value ? 0.85 : 0.75
    };
  }

  return {
    color: isDarkMode.value ? '#334155' : '#CBD5E1',
    weight: 1.2,
    opacity: 0.9,
    fillColor: color,
    fillOpacity: isDarkMode.value ? 0.6 : 0.5
  };
}

function selectRelationMapRegion(kalurahanName, kapanewonName) {
  if (!kalurahanName) return;

  analysisFilterKalurahan.value = kalurahanName;
  if (kapanewonName) {
    analysisFilterKapanewon.value = kapanewonName;
  }
}

function onSelectIntegratedRow(item) {
  selectRelationMapRegion(item.kalurahan, item.kapanewon);
}

</script>

<template>
  <!-- 1. FILTER WILAYAH ANALISIS -->
  <article class="card-container quality-filter-card">
    <div class="quality-filter-row">
      <div class="quality-filter-title">
        <Filter :size="15" class="filter-icon" />
        <span class="filter-main-label">Filter Wilayah Analisis</span>
        <span class="filter-sub-note">Pilih Kapanewon &amp; Kalurahan untuk sinkronisasi indikator, narasi analisis, dan insight wilayah</span>
      </div>

      <div class="quality-filter-controls">
        <div class="custom-select-wrap">
          <select
            v-model="analysisFilterYear"
            class="custom-select"
            aria-label="Filter Tahun Analisis"
            @change="onRelationYearChange"
          >
            <option value="all">Semua Tahun (Terbaru {{ latestSettlementYear || 'Belum tersedia' }})</option>
            <option v-for="y in yearList" :key="y.value" :value="y.value">
              {{ y.label }}
            </option>
          </select>
          <ChevronDown :size="13" class="custom-select-chevron" />
        </div>

        <div class="custom-select-wrap">
          <select
            v-model="analysisFilterKapanewon"
            class="custom-select"
            aria-label="Filter Kapanewon"
          >
            <option value="all">Semua Kapanewon (17)</option>
            <option v-for="kap in kapanewonList" :key="kap" :value="kap">
              {{ kap }}
            </option>
          </select>
          <ChevronDown :size="13" class="custom-select-chevron" />
        </div>

        <div class="custom-select-wrap">
          <select
            v-model="analysisFilterKalurahan"
            class="custom-select"
            aria-label="Filter Kalurahan"
          >
            <option value="all">
              {{ analysisFilterKapanewon !== 'all' ? `Semua Kalurahan di ${analysisFilterKapanewon}` : 'Pilih Kalurahan Spesifik...' }}
            </option>
            <option v-for="kal in analysisKalurahanOptions" :key="kal" :value="kal">
              {{ kal }}
            </option>
          </select>
          <ChevronDown :size="13" class="custom-select-chevron" />
        </div>

        <button
          type="button"
          class="btn-reset-filter"
          title="Kembalikan filter wilayah dan tahun ke default"
          @click="resetGlobalFilter"
        >
          <RotateCcw :size="12" />
          <span>Reset Filter</span>
        </button>
      </div>
    </div>
  </article>

  <!-- 2. HERO DAN KPI INTEGRASI -->
  <PageHero
    eyebrow="RELASI &amp; INTEGRASI DATA MULTI-SEKTOR"
    title="Integrasi Indikator Risiko, Curah Hujan &amp; Permukiman"
    description="Korelasi spasial analitik risiko banjir (TRISK), observasi curah hujan, dan keterpaparan permukiman warga pada tingkat Kalurahan dan Kapanewon Kabupaten Bantul."
    :metrics="heroMetricsRelation"
    :wallpaper-url="wallpaperUrl"
  />

  <!-- 3. INSIGHT UTAMA WILAYAH -->
  <article class="card-container insight-wilayah-card">
    <!-- Header Kartu: Judul & Subjudul -->
    <div class="insight-wilayah-header">
      <div class="insight-title-group">
        <span class="panel-title">
          <Compass :size="15" />
          <span>Insight Utama Wilayah (Relasi &amp; Integrasi Data)</span>
        </span>
        <p class="insight-subtitle">
          Analisis otomatis alur relasi indikator risiko banjir, curah hujan wilayah, dan keterpaparan permukiman warga.
        </p>
      </div>
    </div>

    <!-- Alur Naratif Terintegrasi (Breadcrumb Stepper) -->
    <div class="integration-flow-bar" aria-label="Alur Analisis Integrasi Data">
      <div class="flow-step-item">
        <span class="flow-step-num">01</span>
        <span class="flow-step-label">Data Terintegrasi</span>
      </div>
      <span class="flow-step-arrow">→</span>
      <div class="flow-step-item">
        <span class="flow-step-num">02</span>
        <span class="flow-step-label">Faktor Risiko</span>
      </div>
      <span class="flow-step-arrow">→</span>
      <div class="flow-step-item">
        <span class="flow-step-num">03</span>
        <span class="flow-step-label">Skor TRISK</span>
      </div>
      <span class="flow-step-arrow">→</span>
      <div class="flow-step-item">
        <span class="flow-step-num">04</span>
        <span class="flow-step-label">Curah Hujan</span>
      </div>
      <span class="flow-step-arrow">→</span>
      <div class="flow-step-item">
        <span class="flow-step-num">05</span>
        <span class="flow-step-label">Permukiman Rawan</span>
      </div>
      <span class="flow-step-arrow">→</span>
      <div class="flow-step-item highlight">
        <span class="flow-step-num">06</span>
        <span class="flow-step-label">Fokus Perhatian</span>
      </div>
    </div>

    <!-- Region Identifier Bar -->
    <div class="region-identifier-bar">
      <div class="region-name-wrap">
        <span class="region-type-badge">{{ regionInsightData.isKalurahan ? 'KALURAHAN' : 'KAPANEWON' }}</span>
        <h2 class="region-title">{{ regionInsightData.regionName }}</h2>
        <span class="region-parent-text">· {{ regionInsightData.regionParent }}</span>
        <span v-if="regionInsightData.isDefaultFallback" class="region-sample-pill">
          Wilayah Fokus
        </span>
      </div>

      <div class="region-status-wrap">
        <span class="status-label">Kelengkapan Relasi Data:</span>
        <span class="badge-risk" :class="regionInsightData.relationBadgeClass">
          {{ regionInsightData.relationStatus }}
        </span>
      </div>
    </div>

    <!-- 3 Ringkasan Metrik Wilayah -->
    <div class="insight-kpi-grid three-col">
      <!-- KPI 1: Skor TRISK & Kategori -->
      <div class="insight-kpi-box">
        <div class="kpi-box-row">
          <span class="kpi-box-label">Skor TRISK</span>
          <span class="kpi-box-num"><template v-if="isNumericTrisk">TRISK </template>{{ regionInsightData.triskVal }}</span>
        </div>
        <div class="kpi-box-row">
          <span class="kpi-box-label">Kategori Risiko</span>
          <span class="badge-risk" :class="regionInsightData.badgeClass">{{ regionInsightData.kategoriRisiko }}</span>
          <span v-if="hasNumericScore" class="kpi-box-class">Kelas {{ regionInsightData.skorTriskVal }}</span>
        </div>
        <span class="kpi-box-sub">Skor Indeks: {{ regionInsightData.skorTriskVal }} · {{ regionInsightData.recordCount }} Record Zonasi</span>
      </div>

      <!-- KPI 2: Curah Hujan Wilayah -->
      <div class="insight-kpi-box">
        <div class="kpi-box-row">
          <span class="kpi-box-label">Curah Hujan Wilayah</span>
          <span class="kpi-box-num">{{ regionInsightData.rainfallDisplay }}</span>
        </div>
        <span class="kpi-box-sub">{{ regionInsightData.rainfallSubText || 'Sumber: Estimasi Spasial BMKG/DPUPKP' }}</span>
      </div>

      <!-- KPI 3: Permukiman Rawan Banjir -->
      <div class="insight-kpi-box">
        <div class="kpi-box-row">
          <span class="kpi-box-label">Permukiman Rawan Banjir</span>
          <span class="kpi-box-num">{{ regionInsightData.settlementDisplay }}</span>
        </div>
        <span class="kpi-box-sub">{{ regionInsightData.settlementSubText || 'Sumber: Dataset Kawasan Rawan' }}</span>
      </div>
    </div>

    <!-- Narasi Analisis Otomatis (4 Dimensi Terstruktur) -->
    <div class="insight-narrative-card">
      <div class="narrative-header">
        <div class="narrative-badge-wrap">
          <span class="narrative-badge"><FileText :size="13" /><span>Narasi Analisis Terstruktur</span></span>
          <span class="narrative-tag">Formula Baku Peraturan &amp; Data Aktual</span>
        </div>
      </div>
      <div class="narrative-sections-grid">
        <!-- 01 Fakta Data Wilayah -->
        <section class="narrative-card narrative-card--facts" aria-labelledby="narr-facts">
          <header class="narrative-card-header">
            <span class="narrative-card-index">01</span>
            <h3 id="narr-facts" class="narrative-card-title">Fakta Data Wilayah</h3>
          </header>
          <div class="narrative-card-body">
            <div v-for="(fact, idx) in narrativeFacts" :key="`fact-${idx}`" class="narrative-subcard">
              {{ fact }}
            </div>
            <div class="narrative-context-box">
              <span class="narrative-context-label">Konteks wilayah</span>
              <strong>{{ regionInsightData.regionName }}</strong>
              <span>{{ regionInsightData.regionParent }}</span>
            </div>
            <div class="narrative-indicator-list">
              <div v-for="ind in narrativeIndicators" :key="`ind-${ind.key}`" class="narrative-indicator-row">
                <span class="narrative-indicator-name">{{ ind.name }}</span>
                <span class="narrative-indicator-pair">
                  <span class="narrative-indicator-label">{{ ind.valueLabel }}</span>
                  <span class="narrative-indicator-value">{{ ind.value }}</span>
                </span>
                <span class="narrative-indicator-pair">
                  <span class="narrative-indicator-label">{{ ind.scoreLabel }}</span>
                  <span class="narrative-indicator-score">{{ ind.score }}</span>
                </span>
              </div>
            </div>
          </div>
        </section>

        <!-- 02 Interpretasi Penilaian Baku -->
        <section class="narrative-card narrative-card--interp" aria-labelledby="narr-interp">
          <header class="narrative-card-header">
            <span class="narrative-card-index">02</span>
            <h3 id="narr-interp" class="narrative-card-title">Interpretasi Penilaian Baku</h3>
          </header>
          <div class="narrative-card-body">
            <div v-for="(item, idx) in narrativeInterpretation" :key="`interp-${idx}`" class="narrative-numbered-box">
              <span class="narrative-number">{{ String(idx + 1).padStart(2, '0') }}</span>
              <p class="narrative-box-text">{{ item }}</p>
            </div>
          </div>
        </section>

        <!-- 03 Rekomendasi Tindakan -->
        <section class="narrative-card narrative-card--rec" aria-labelledby="narr-rec">
          <header class="narrative-card-header">
            <span class="narrative-card-index">03</span>
            <h3 id="narr-rec" class="narrative-card-title">Rekomendasi Tindakan</h3>
          </header>
          <div class="narrative-card-body">
            <div class="narrative-general-box">
              <span class="narrative-context-label">Rekomendasi umum</span>
              <p class="narrative-box-text">{{ regionInsightData.rekomendasi }}</p>
            </div>
            <div v-if="narrativeTechnicalRecommendations.length > 0" class="narrative-technical-box">
              <span class="narrative-context-label">Rekomendasi Teknis</span>
              <div v-for="item in narrativeTechnicalRecommendations" :key="`rec-${item.key}`" class="narrative-action-row">
                <strong>{{ item.title }}</strong>
                <span>{{ item.text }}</span>
              </div>
            </div>
          </div>
        </section>

        <!-- 04 Batasan Data -->
        <section class="narrative-card narrative-card--limits" aria-labelledby="narr-limits">
          <header class="narrative-card-header">
            <span class="narrative-card-index">04</span>
            <h3 id="narr-limits" class="narrative-card-title">Batasan Data</h3>
          </header>
          <div class="narrative-card-body">
            <div v-for="(item, idx) in narrativeLimitations" :key="`limit-${idx}`" class="narrative-numbered-box">
              <span class="narrative-number">{{ String(idx + 1).padStart(2, '0') }}</span>
              <p class="narrative-box-text">{{ item }}</p>
            </div>
          </div>
        </section>
      </div>
    </div>

    <!-- Fokus Perhatian Wilayah Berdasarkan Data Aktual -->
    <div class="fokus-perhatian-section">
      <div class="fokus-section-header">
        <span class="subpanel-title"><ShieldAlert :size="15" /><span>Fokus Perhatian Wilayah Berdasarkan Data Aktual</span></span>
        <span class="fokus-subtitle">Ringkasan indikator risiko, curah hujan, dan permukiman rawan per wilayah. Gunakan tombol ▼ Detail untuk penjelasan lengkap.</span>
      </div>

      <div class="fokus-cards-grid">

        <!-- ═══ KARTU 1: INDIKATOR RISIKO BANJIR ═══ -->
        <div class="fokus-card fokus-card-risk" :class="{ 'fokus-card-empty': !regionInsightData.fokusPerhatian.indikatorRisiko.hasData }">
          <div class="fokus-card-top">
            <span class="fokus-icon-pill risk"><AlertTriangle :size="15" /></span>
            <strong class="fokus-card-heading">{{ regionInsightData.fokusPerhatian.indikatorRisiko.title }}</strong>
          </div>

          <div class="fokus-value-row">
            <span class="fokus-nilai-label">Indikator:</span>
            <span class="fokus-nilai-text">{{ regionInsightData.fokusPerhatian.indikatorRisiko.namaIndikator }}</span>
          </div>
          <div class="fokus-value-row" v-if="regionInsightData.fokusPerhatian.indikatorRisiko.hasData">
            <span class="fokus-nilai-label">Nilai Aktual:</span>
            <span class="fokus-nilai-num">
              {{ regionInsightData.fokusPerhatian.indikatorRisiko.nilaiAktual }}
              <span class="badge-risk ml-4" :class="regionInsightData.badgeClass">{{ regionInsightData.kategoriRisiko }}</span>
            </span>
          </div>
          <div class="fokus-value-row" v-if="regionInsightData.fokusPerhatian.indikatorRisiko.hasData">
            <span class="fokus-nilai-label">Skor Indeks:</span>
            <span class="fokus-nilai-text">{{ regionInsightData.fokusPerhatian.indikatorRisiko.skor }}</span>
          </div>

          <div v-if="!regionInsightData.fokusPerhatian.indikatorRisiko.hasData" class="fokus-empty-state">
            <AlertCircle :size="14" />
            <span>Data tidak tersedia untuk wilayah ini</span>
          </div>

          <div class="fokus-makna-wrap">
            <span class="fokus-makna-label">Makna:</span>
            <span class="fokus-makna-text" :class="{ 'unverified': !regionInsightData.fokusPerhatian.indikatorRisiko.hasData }">{{ regionInsightData.fokusPerhatian.indikatorRisiko.makna }}</span>
          </div>

          <div class="fokus-alasan-wrap">
            <span class="fokus-alasan-label">Alasan Perhatian:</span>
            <span class="fokus-alasan-text">{{ regionInsightData.fokusPerhatian.indikatorRisiko.alasan }}</span>
          </div>

          <div class="fokus-data-pills">
            <span><Clock :size="10" /> Tahun: <strong>{{ regionInsightData.fokusPerhatian.indikatorRisiko.tahun }}</strong></span>
            <span><Database :size="10" /> Sumber: <strong>BPBD / geonode</strong></span>
            <span>Satuan: <strong>Skor TRISK</strong></span>
            <span class="fokus-status-pill" :class="regionInsightData.fokusPerhatian.indikatorRisiko.hasData ? 'pill-ok' : 'pill-empty'">
              {{ regionInsightData.fokusPerhatian.indikatorRisiko.statusData }}
            </span>
          </div>

          <button
            v-if="regionInsightData.fokusPerhatian.indikatorRisiko.hasData"
            type="button"
            class="fokus-accordion-btn"
            @click="toggleFokusCard('risk')"
            :aria-expanded="expandedFokusCard.risk"
          >
            <ChevronDown :size="13" :class="{ 'rotate-180': expandedFokusCard.risk }" class="accordion-chevron" />
            <span>{{ expandedFokusCard.risk ? 'Sembunyikan' : 'Detail Indikator' }}</span>
          </button>

          <div v-show="expandedFokusCard.risk" class="fokus-accordion-body">
            <div v-for="item in regionInsightData.fokusPerhatian.indikatorRisiko.detail" :key="item.label" class="fokus-detail-row">
              <div class="fokus-detail-header">
                <span class="fokus-detail-name">{{ item.label }}</span>
                <span class="fokus-detail-vals">Nilai: <strong>{{ item.nilai }}</strong> · Skor: <strong>{{ item.skor }}</strong></span>
              </div>
              <p class="fokus-detail-makna">{{ item.makna }}</p>
            </div>
            <div class="fokus-rekomendasi-wrap">
              <span class="fokus-rek-label"><Check :size="11" /> Rekomendasi:</span>
              <span class="fokus-rek-text">{{ regionInsightData.fokusPerhatian.indikatorRisiko.rekomendasi }}</span>
            </div>
          </div>

          <div v-if="!expandedFokusCard.risk" class="fokus-rek-inline">
            <Check :size="10" />
            <span>{{ regionInsightData.fokusPerhatian.indikatorRisiko.rekomendasi }}</span>
          </div>
        </div>

        <!-- ═══ KARTU 2: CURAH HUJAN ═══ -->
        <div class="fokus-card fokus-card-rain" :class="{ 'fokus-card-empty': !regionInsightData.fokusPerhatian.curahHujan.hasData }">
          <div class="fokus-card-top">
            <span class="fokus-icon-pill rain"><CloudRain :size="15" /></span>
            <strong class="fokus-card-heading">{{ regionInsightData.fokusPerhatian.curahHujan.title }}</strong>
            <span class="fokus-method-tag">Estimasi IDW</span>
          </div>

          <div class="fokus-value-row">
            <span class="fokus-nilai-label">Indikator:</span>
            <span class="fokus-nilai-text">{{ regionInsightData.fokusPerhatian.curahHujan.namaIndikator }}</span>
          </div>
          <div class="fokus-value-row">
            <span class="fokus-nilai-label">Nilai Aktual:</span>
            <span class="fokus-nilai-num" :class="{ 'no-data': !regionInsightData.fokusPerhatian.curahHujan.hasData }">
              {{ regionInsightData.rainfallDisplay }}
            </span>
          </div>
          <div class="fokus-value-row" v-if="regionInsightData.fokusPerhatian.curahHujan.hasData">
            <span class="fokus-nilai-label">Skor:</span>
            <span class="fokus-nilai-text">Tidak digunakan dalam TRISK</span>
          </div>

          <div v-if="!regionInsightData.fokusPerhatian.curahHujan.hasData" class="fokus-empty-state">
            <AlertCircle :size="14" />
            <span>Tidak ada record IDW cocok untuk wilayah/periode ini</span>
          </div>

          <div class="fokus-makna-wrap">
            <span class="fokus-makna-label">Makna:</span>
            <span class="fokus-makna-text" :class="{ 'unverified': !regionInsightData.fokusPerhatian.curahHujan.hasData }">{{ regionInsightData.fokusPerhatian.curahHujan.makna }}</span>
          </div>

          <div class="fokus-alasan-wrap">
            <span class="fokus-alasan-label">Alasan Perhatian:</span>
            <span class="fokus-alasan-text">{{ regionInsightData.fokusPerhatian.curahHujan.alasan }}</span>
          </div>

          <div class="fokus-data-pills">
            <span><Clock :size="10" /> Tahun: <strong>{{ regionInsightData.fokusPerhatian.curahHujan.tahun }}</strong></span>
            <span><Database :size="10" /> Sumber: <strong>BMKG/DPUPKP – IDW</strong></span>
            <span>Satuan: <strong>mm/tahun</strong></span>
            <span class="fokus-status-pill" :class="regionInsightData.fokusPerhatian.curahHujan.hasData ? 'pill-ok' : 'pill-empty'">
              {{ regionInsightData.fokusPerhatian.curahHujan.statusData }}
            </span>
          </div>

          <button
            type="button"
            class="fokus-accordion-btn"
            @click="toggleFokusCard('rain')"
            :aria-expanded="expandedFokusCard.rain"
          >
            <ChevronDown :size="13" :class="{ 'rotate-180': expandedFokusCard.rain }" class="accordion-chevron" />
            <span>{{ expandedFokusCard.rain ? 'Sembunyikan' : 'Keterangan Metode' }}</span>
          </button>

          <div v-show="expandedFokusCard.rain" class="fokus-accordion-body">
            <div class="fokus-detail-row">
              <div class="fokus-detail-header">
                <span class="fokus-detail-name">Metode Estimasi</span>
              </div>
              <p class="fokus-detail-makna">{{ regionInsightData.fokusPerhatian.curahHujan.metode }}</p>
            </div>
            <div class="fokus-detail-row">
              <div class="fokus-detail-header">
                <span class="fokus-detail-name">Perbedaan Observasi vs Estimasi IDW</span>
              </div>
              <p class="fokus-detail-makna">Observasi langsung: nilai yang tercatat di pos stasiun fisik (titik koordinat spesifik). Estimasi IDW: nilai yang dihitung secara spasial dari stasiun valid tahun {{ idwYear || 'terbaru' }} menggunakan pembobotan jarak invers. Nilai pada kartu ini adalah estimasi IDW, bukan observasi langsung di lokasi.</p>
            </div>
            <div class="fokus-rekomendasi-wrap">
              <span class="fokus-rek-label"><Check :size="11" /> Rekomendasi:</span>
              <span class="fokus-rek-text">{{ regionInsightData.fokusPerhatian.curahHujan.rekomendasi }}</span>
            </div>
          </div>

          <div v-if="!expandedFokusCard.rain" class="fokus-rek-inline">
            <Check :size="10" />
            <span>{{ regionInsightData.fokusPerhatian.curahHujan.rekomendasi }}</span>
          </div>
        </div>

        <!-- ═══ KARTU 3: KAWASAN PERMUKIMAN RAWAN ═══ -->
        <div class="fokus-card fokus-card-settlement" :class="{ 'fokus-card-empty': !regionInsightData.fokusPerhatian.permukimanRawan.hasData }">
          <div class="fokus-card-top">
            <span class="fokus-icon-pill settlement"><Building2 :size="15" /></span>
            <strong class="fokus-card-heading">{{ regionInsightData.fokusPerhatian.permukimanRawan.title }}</strong>
          </div>

          <div class="fokus-value-row">
            <span class="fokus-nilai-label">Indikator:</span>
            <span class="fokus-nilai-text">{{ regionInsightData.fokusPerhatian.permukimanRawan.namaIndikator }}</span>
          </div>
          <div class="fokus-value-row">
            <span class="fokus-nilai-label">Nilai Aktual:</span>
            <span class="fokus-nilai-num" :class="{ 'no-data': !regionInsightData.fokusPerhatian.permukimanRawan.hasData }">
              {{ regionInsightData.settlementDisplay }}
            </span>
          </div>
          <div class="fokus-value-row" v-if="regionInsightData.fokusPerhatian.permukimanRawan.hasData">
            <span class="fokus-nilai-label">Skor:</span>
            <span class="fokus-nilai-text">Tidak digunakan dalam TRISK</span>
          </div>

          <div v-if="!regionInsightData.fokusPerhatian.permukimanRawan.hasData" class="fokus-empty-state">
            <AlertCircle :size="14" />
            <span>Data permukiman rawan tidak ditemukan untuk wilayah ini</span>
          </div>

          <div class="fokus-makna-wrap">
            <span class="fokus-makna-label">Makna:</span>
            <span class="fokus-makna-text" :class="{ 'unverified': !regionInsightData.fokusPerhatian.permukimanRawan.hasData }">{{ regionInsightData.fokusPerhatian.permukimanRawan.makna }}</span>
          </div>

          <div class="fokus-alasan-wrap">
            <span class="fokus-alasan-label">Alasan Perhatian:</span>
            <span class="fokus-alasan-text">{{ regionInsightData.fokusPerhatian.permukimanRawan.alasan }}</span>
          </div>

          <div class="fokus-data-pills">
            <span><Clock :size="10" /> Tahun: <strong>{{ regionInsightData.fokusPerhatian.permukimanRawan.tahun }}</strong></span>
            <span><Database :size="10" /> Sumber: <strong>WFS Geoportal</strong></span>
            <span>Satuan: <strong>Hektar (ha)</strong></span>
            <span class="fokus-status-pill" :class="regionInsightData.fokusPerhatian.permukimanRawan.hasData ? 'pill-ok' : 'pill-empty'">
              {{ regionInsightData.fokusPerhatian.permukimanRawan.statusData }}
            </span>
          </div>

          <button
            type="button"
            class="fokus-accordion-btn"
            @click="toggleFokusCard('settlement')"
            :aria-expanded="expandedFokusCard.settlement"
          >
            <ChevronDown :size="13" :class="{ 'rotate-180': expandedFokusCard.settlement }" class="accordion-chevron" />
            <span>{{ expandedFokusCard.settlement ? 'Sembunyikan' : 'Status Relasi Data' }}</span>
          </button>

          <div v-show="expandedFokusCard.settlement" class="fokus-accordion-body">
            <div class="fokus-detail-row">
              <div class="fokus-detail-header">
                <span class="fokus-detail-name">Status Relasi</span>
                <span class="badge-risk ml-4" :class="regionInsightData.relationBadgeClass">{{ regionInsightData.fokusPerhatian.permukimanRawan.statusRelasi }}</span>
              </div>
              <p class="fokus-detail-makna">{{ regionInsightData.fokusPerhatian.permukimanRawan.deskRelasi }}</p>
            </div>
            <div class="fokus-detail-row">
              <div class="fokus-detail-header">
                <span class="fokus-detail-name">Sumber Lengkap</span>
              </div>
              <p class="fokus-detail-makna">{{ regionInsightData.fokusPerhatian.permukimanRawan.sumber }} · Satuan: {{ regionInsightData.fokusPerhatian.permukimanRawan.satuan }}</p>
            </div>
            <div class="fokus-rekomendasi-wrap">
              <span class="fokus-rek-label"><Check :size="11" /> Rekomendasi:</span>
              <span class="fokus-rek-text">{{ regionInsightData.fokusPerhatian.permukimanRawan.rekomendasi }}</span>
            </div>
          </div>

          <div v-if="!expandedFokusCard.settlement" class="fokus-rek-inline">
            <Check :size="10" />
            <span>{{ regionInsightData.fokusPerhatian.permukimanRawan.rekomendasi }}</span>
          </div>
        </div>

      </div>
    </div>
  </article>

  <!-- 4. PANEL WILAYAH TERPILIH DAN DETAIL FAKTOR -->
  <article class="card-container detail-factor-card">
    <div class="detail-factor-header">
      <div class="detail-header-left">
        <span class="panel-title">
          <SlidersHorizontal :size="15" />
          <span>Wilayah Terpilih &amp; Detail Faktor Risiko Aktual</span>
        </span>
        <p class="relation-subtitle">
          Rincian indikator teknis dari dataset <code>geonode:trisk_banjir</code> untuk wilayah <strong>{{ regionInsightData.regionName }}</strong>.
        </p>
      </div>

      <div class="detail-header-right">
        <span class="badge-risk" :class="regionInsightData.badgeClass">
          {{ regionInsightData.kategoriRisiko }} (Skor {{ regionInsightData.skorTriskVal }})
        </span>
        <button
          v-if="regionInsightData.matchingIndicators.length > 1"
          type="button"
          class="btn-toggle-microzones"
          @click="showMicroZonesModal = !showMicroZonesModal"
        >
          <Layers :size="13" />
          <span>{{ showMicroZonesModal ? 'Tutup Rincian Zonasi' : `Rincian ${regionInsightData.matchingIndicators.length} Zonasi Mikro` }}</span>
        </button>
      </div>
    </div>

    <!-- Grid 6 Kartu Faktor Risiko Ringkas -->
    <div class="indicators-pill-grid">
      <div class="indicator-chip">
        <span class="chip-label">Ancaman Tata Air (ta_ban)</span>
        <strong class="chip-val">{{ regionInsightData.taVal }}</strong>
        <span class="chip-note">Skor: {{ regionInsightData.skorTaVal }} · Bahaya {{ regionInsightData.skorBanVal }}</span>
      </div>
      <div class="indicator-chip">
        <span class="chip-label">Penggunaan Tanah (ipt)</span>
        <strong class="chip-val">{{ regionInsightData.iptVal }}</strong>
        <span class="chip-note">Skor Indikator: {{ regionInsightData.skorIptVal }}</span>
      </div>
      <div class="indicator-chip">
        <span class="chip-label">Kerentanan Banjir (iker_ban)</span>
        <strong class="chip-val">{{ regionInsightData.ikerVal }}</strong>
        <span class="chip-note">Skor Indikator: {{ regionInsightData.skorIkerVal }}</span>
      </div>
      <div class="indicator-chip">
        <span class="chip-label">Tingkat Kapasitas (tkap)</span>
        <strong class="chip-val">{{ regionInsightData.tkapVal }}</strong>
        <span class="chip-note">Skor: {{ regionInsightData.skorTkapVal }} · IKAP {{ regionInsightData.ikapVal }}</span>
      </div>
      <div class="indicator-chip">
        <span class="chip-label">Curah Hujan Wilayah</span>
        <strong class="chip-val">{{ regionInsightData.rainfallDisplay }}</strong>
        <span class="chip-note">{{ regionInsightData.rainfallSubText || 'Estimasi Spasial' }}</span>
      </div>
      <div class="indicator-chip">
        <span class="chip-label">Permukiman Rawan Banjir</span>
        <strong class="chip-val">{{ regionInsightData.settlementDisplay }}</strong>
        <span class="chip-note">{{ regionInsightData.settlementSubText || 'Dataset Kawasan' }}</span>
      </div>
    </div>

    <!-- Tabel Zonasi Mikro jika Kalurahan memiliki beberapa record -->
    <div v-if="showMicroZonesModal && regionInsightData.matchingIndicators.length > 1" class="microzones-table-wrap">
      <table class="top10-table microzones-table">
        <thead>
          <tr>
            <th>ID Zonasi</th>
            <th>TRISK</th>
            <th>Skor TRISK</th>
            <th>ta_ban</th>
            <th>skorta_ban</th>
            <th>ipt</th>
            <th>iker_ban</th>
            <th>tkap</th>
            <th>Luas (ha)</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="rec in regionInsightData.matchingIndicators" :key="rec.risk_record_id">
            <td><code>{{ rec.risk_record_id }}</code></td>
            <td><strong>{{ rec.trisk }}</strong></td>
            <td>{{ rec.skor_trisk }}</td>
            <td>{{ rec.ta_ban }}</td>
            <td>{{ rec.skorta_ban }}</td>
            <td>{{ rec.ipt }}</td>
            <td>{{ rec.iker_ban }}</td>
            <td>{{ rec.tkap }}</td>
            <td>{{ rec.luas ? formatNumber(rec.luas / 10000, 2) : '-' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>

  <!-- 6. TABEL HASIL INTEGRASI MULTI-SEKTOR WILAYAH -->
  <article class="card-container">
    <div class="table-header-row" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
      <div>
        <span class="panel-title"><FileText :size="15" /><span>Tabel Hasil Integrasi Multi-Sektor Wilayah</span></span>
        <p class="relation-subtitle" style="margin: 4px 0 0 0;">
          Data hasil penggabungan indikator risiko (TRISK), curah hujan, dan permukiman rawan per Kalurahan. Klik baris untuk memfokuskan telaah indikator dan narasi insight wilayah.
        </p>
      </div>
      <span class="badge-status-pill">{{ integratedTableList.length }} Kalurahan Terfilter</span>
    </div>
    <div class="table-scroll-container">
      <table class="top10-table integrated-sector-table">
        <thead>
          <tr>
            <th style="width: 44px; text-align: center;">No</th>
            <th style="min-width: 170px;">Kalurahan &amp; Kapanewon</th>
            <th style="min-width: 190px;">Risiko Banjir (TRISK)</th>
            <th style="min-width: 170px;">Curah Hujan Tahunan</th>
            <th style="min-width: 200px;">Permukiman Rawan Banjir</th>
            <th style="min-width: 180px;">Status Relasi Data</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="integratedTableList.length === 0">
            <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 18px 12px; font-size: 12px;">
              Data tidak ditemukan untuk kriteria filter wilayah yang dipilih.
            </td>
          </tr>
          <tr
            v-for="(item, idx) in integratedTableList"
            :key="item.kalurahan"
            tabindex="0"
            role="button"
            style="cursor: pointer;"
            :class="{ 'is-selected-row': normKey(item.kalurahan) === normKey(regionInsightData.targetKalurahan) }"
            :aria-pressed="normKey(item.kalurahan) === normKey(regionInsightData.targetKalurahan) ? 'true' : 'false'"
            :aria-label="`Pilih Kalurahan ${item.kalurahan}, Kapanewon ${item.kapanewon} untuk detail analitik`"
            title="Klik atau tekan Enter/Spasi untuk menelaah detail analitik dan insight wilayah ini"
            @click="onSelectIntegratedRow(item)"
            @keydown.enter.prevent="onSelectIntegratedRow(item)"
            @keydown.space.prevent="onSelectIntegratedRow(item)"
          >
            <td class="top10-rank-num" style="text-align: center;">{{ idx + 1 }}</td>
            <td>
              <span class="top10-name-cell">{{ item.kalurahan }}</span>
              <span class="top10-kap-sub">Kapanewon {{ item.kapanewon }}</span>
            </td>
            <td>
              <div class="risk-metric-cell">
                <span class="badge-risk" :class="item.badgeClass">
                  <span class="status-indicator-dot" aria-hidden="true"></span>
                  {{ item.kat }}
                </span>
                <div v-if="item.hasRisk" class="risk-metric-score">
                  <span class="metric-score-main">Skor TRISK: <strong>{{ item.triskText }}</strong></span>
                  <span class="risk-class-tag">(Kelas {{ item.skorText }})</span>
                </div>
                <div v-else class="risk-metric-score text-muted">
                  Data belum tersedia
                </div>
              </div>
            </td>
            <td>
              <div class="metric-cell-group">
                <div v-if="item.hasRain" class="metric-val-main">
                  <span class="tabular-number">{{ item.rainfallVal }}</span>
                </div>
                <div v-else class="metric-val-main text-muted">
                  Data belum tersedia
                </div>
                <div class="metric-meta-sub">
                  <span>Tahun {{ item.rainfallTahun }}</span>
                  <span class="meta-dot">·</span>
                  <span class="metric-type-pill">{{ item.rainfallType }}</span>
                </div>
              </div>
            </td>
            <td>
              <div class="metric-cell-group">
                <div v-if="item.hasSettle" class="metric-val-main">
                  <span class="tabular-number">{{ item.settlementVal }}</span>
                </div>
                <div v-else class="metric-val-main text-muted">
                  Data belum tersedia
                </div>
                <div class="metric-meta-sub">
                  <span>Tahun {{ item.settlementTahun }}</span>
                  <span class="meta-dot">·</span>
                  <span class="status-completeness-tag" :class="item.hasSettle ? 'status-ok' : (item.settlementStatus === 'Survei Berjalan' ? 'status-survey' : 'status-empty')">
                    {{ item.settlementStatus }}
                  </span>
                </div>
              </div>
            </td>
            <td>
              <span class="badge-relation-status" :class="item.relasiBadgeClass">
                <component :is="item.relasiIcon" :size="12" class="relation-icon" aria-hidden="true" />
                <span>{{ item.relasiStatus }}</span>
              </span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </article>

  <!-- 6. METODOLOGI DAN BATASAN INTEGRASI -->
  <article class="card-container">
    <span class="panel-title"><Info :size="15" /><span>Metodologi dan Batasan Integrasi Multi-Sektor</span></span>
    <div class="methodology-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; margin-top: 14px;">
      <div class="methodology-card" style="padding: 16px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-hover);">
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
          <CheckCircle2 :size="16" style="color: var(--blue-600);" />
          <strong style="font-size: 13px;">Metodologi Integrasi Spasial &amp; Tabular</strong>
        </div>
        <ul style="font-size: 12px; color: var(--text-muted); line-height: 1.6; padding-left: 18px; margin: 0;">
          <li><strong>Standardisasi Wilayah:</strong> Pemetaan toponimi nama Kalurahan &amp; Kapanewon mengacu pada master data <code>dim_wilayah</code> (75 Kalurahan resmi Kabupaten Bantul).</li>
          <li><strong>Integrasi Multi-Layer:</strong> Penggabungan dataset spasial WFS risiko (249 zonasi mikro), interpolasi curah hujan stasiun valid tahun {{ idwYear || 'terbaru' }}, dan inventaris permukiman rawan kalurahan.</li>
          <li><strong>Agregasi Representatif:</strong> Perhitungan nilai representatif indikator risiko per Kalurahan menggunakan nilai dominan zonasi dengan bobot luas keterpaparan.</li>
        </ul>
      </div>

      <div class="methodology-card" style="padding: 16px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-hover);">
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
          <AlertTriangle :size="16" style="color: #FB8C00;" />
          <strong style="font-size: 13px;">Batasan Teknis Integrasi</strong>
        </div>
        <ul style="font-size: 12px; color: var(--text-muted); line-height: 1.6; padding-left: 18px; margin: 0;">
          <li><strong>Periode Curah Hujan:</strong> Observasi stasiun pemantau mencakup rentang {{ rainfallPeriodRange }}.</li>
          <li><strong>Geometri Permukiman:</strong> 75 dari 75 Kalurahan (100%) memiliki poligon spasial valid dan terintegrasi utuh dari layanan WFS Geoportal.</li>
          <li><strong>Klasifikasi QC_ONLY:</strong> Batas zonasi mikro risiko berstatus kontrol kualitas analitik dan tidak menggantikan batas peta administrasi resmi daerah.</li>
        </ul>
      </div>
    </div>
  </article>
</template>

<style scoped>
.top10-table tbody tr.is-selected-row {
  background-color: #DBEAFE !important;
  box-shadow: inset 4px 0 0 0 var(--blue-600);
  font-weight: 600;
  color: #0F172A;
}

.top10-table tbody tr.is-selected-row:hover {
  background-color: #BFDBFE !important;
}

[data-theme='dark'] .top10-table tbody tr.is-selected-row {
  background-color: #1E3A5F !important;
  color: #F8FAFC;
}

[data-theme='dark'] .top10-table tbody tr.is-selected-row:hover {
  background-color: #24476F !important;
}

/* =============================================================================
   1. FILTER GLOBAL (MENU RELASI & INTEGRASI DATA)
   ============================================================================= */
.quality-filter-card {
  margin-bottom: 20px;
  background: var(--bg-card);
  border-top: 3px solid var(--blue-600);
  border-radius: 10px;
  padding: 14px 18px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.quality-filter-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 14px;
}

.quality-filter-title {
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.filter-main-label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 14px;
  font-weight: 700;
  color: var(--text-main);
}

.filter-icon {
  color: var(--blue-600);
}

.filter-sub-note {
  font-size: 11.5px;
  color: var(--text-muted);
}

.quality-filter-controls {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.btn-reset-filter {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-main);
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 6px;
  cursor: pointer;
  transition: all 0.2s ease;
}

.btn-reset-filter:hover {
  background: var(--blue-600);
  color: #FFFFFF;
  border-color: var(--blue-600);
}

/* =============================================================================
   3. ALUR INTEGRASI DATA & INSIGHT UTAMA
   ============================================================================= */
.integration-flow-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  padding: 10px 14px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  margin-bottom: 18px;
}

.flow-step-item {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 6px;
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.flow-step-item.highlight {
  border-color: var(--blue-600);
  background: rgba(37, 99, 235, 0.08);
}

.flow-step-num {
  font-size: 10px;
  font-weight: 800;
  color: var(--blue-600);
  background: rgba(37, 99, 235, 0.12);
  padding: 2px 5px;
  border-radius: 4px;
}

.flow-step-label {
  font-size: 11.5px;
  font-weight: 700;
  color: var(--text-main);
  white-space: nowrap;
}

.flow-step-arrow {
  color: var(--text-muted);
  font-size: 13px;
  font-weight: 700;
}

.insight-kpi-grid.three-col {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 20px;
}

.kpi-box-row {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 4px 10px;
  min-width: 0;
}

.kpi-box-row .kpi-box-label {
  margin-bottom: 0;
  flex: 1 1 110px;
  min-width: 0;
  overflow-wrap: normal;
  word-break: normal;
}

.kpi-box-row .kpi-box-num {
  flex: 1 1 auto;
  min-width: 8ch;
  max-width: 100%;
  text-align: right;
  overflow-wrap: break-word;
  word-break: normal;
  hyphens: none;
}

.kpi-box-row .kpi-box-class {
  flex: 0 0 auto;
  font-size: 10.5px;
  color: var(--text-muted);
  white-space: nowrap;
}

.kpi-box-row .badge-risk {
  flex: 0 0 auto;
  max-width: 100%;
}

.insight-kpi-box {
  min-width: 0;
}

.kpi-box-sub {
  margin-top: 2px;
  overflow-wrap: break-word;
  word-break: normal;
}

@media (max-width: 520px) {
  .kpi-box-row {
    flex-wrap: wrap;
  }

  .kpi-box-row .kpi-box-num {
    flex: 1 1 100%;
    text-align: left;
  }
}

@media (max-width: 900px) {
  .insight-kpi-grid.three-col {
    grid-template-columns: 1fr;
  }
}

/* =============================================================================
   4. PETA ANALISIS RISIKO SPASIAL
   ============================================================================= */
.risk-map-card {
  margin-bottom: 24px;
  border-top: 3px solid #0EA5E9;
  background: var(--bg-card);
  transition: all 0.2s ease;
}



.relation-subtitle {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 4px;
  line-height: 1.45;
}





/* =============================================================================
   5. WILAYAH TERPILIH & DETAIL FAKTOR
   ============================================================================= */
.detail-factor-card {
  margin-bottom: 24px;
  border-top: 3px solid #6366F1;
  background: var(--bg-card);
  transition: all 0.2s ease;
}

.detail-factor-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 14px;
  margin-bottom: 16px;
}

.detail-header-left {
  flex: 1;
  min-width: 280px;
}

.detail-header-right {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}













/* Panel Kecil "Wilayah Terpilih" */
.selected-region-panel {
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 10px;
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  overflow-y: auto;
  max-height: 480px;
}

.panel-header-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-bottom: 1px solid var(--border-subtle);
  padding-bottom: 10px;
}

.panel-header-title {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 700;
  color: var(--text-main);
  text-transform: uppercase;
  letter-spacing: 0.4px;
}

.panel-header-icon {
  color: var(--blue-600);
}

.region-focus-pill {
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 700;
  background: rgba(37, 99, 235, 0.1);
  color: var(--blue-600);
  text-transform: uppercase;
}

.selected-region-name-box {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding-bottom: 10px;
  border-bottom: 1px solid var(--border-subtle);
}

.selected-region-title {
  font-size: 16px;
  font-weight: 700;
  color: var(--text-main);
  margin: 0;
}

.selected-region-sub {
  font-size: 12px;
  color: var(--text-muted);
  font-weight: 500;
}

.selected-region-metric {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding-bottom: 10px;
  border-bottom: 1px solid var(--border-subtle);
}

.selected-region-metric.last {
  border-bottom: none;
  padding-bottom: 0;
}

.metric-label {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.3px;
  color: var(--text-muted);
}

.metric-val-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.metric-val-num {
  font-size: 14px;
  font-weight: 700;
  color: var(--text-main);
}

.metric-sub-note {
  font-size: 11px;
  color: var(--text-muted);
}

.metric-callout {
  padding: 8px 10px;
  border-radius: 6px;
  background: var(--bg-card);
  border-left: 3px solid var(--blue-600);
  font-size: 12px;
  color: var(--text-main);
}

.metric-callout-text {
  font-size: 11px;
  color: var(--text-muted);
  margin-top: 2px;
  margin-bottom: 0;
  line-height: 1.35;
}

.fokus-attention-box {
  padding: 8px 10px;
  border-radius: 6px;
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
}

.fokus-attention-text {
  font-size: 11px;
  color: var(--text-main);
  margin: 0;
  line-height: 1.45;
}

/* Tooltip Custom Leaflet */
:deep(.relation-map-tooltip) {
  font-family: inherit;
  font-size: 12px;
  min-width: 210px;
  line-height: 1.4;
}

:deep(.relation-map-tooltip .tooltip-header) {
  font-size: 13px;
  font-weight: 700;
  margin-bottom: 6px;
  border-bottom: 1px solid rgba(0, 0, 0, 0.1);
  padding-bottom: 4px;
  display: flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
}

:deep(.relation-map-tooltip .tooltip-badge-kal) {
  font-size: 9px;
  font-weight: 700;
  text-transform: uppercase;
  padding: 1px 5px;
  border-radius: 3px;
  background: #2563EB;
  color: #FFFFFF;
}

:deep(.relation-map-tooltip .tooltip-region-title) {
  color: #0F172A;
}

:deep(.relation-map-tooltip .tooltip-parent-title) {
  color: #64748B;
  font-weight: 500;
  font-size: 11px;
}

:deep(.relation-map-tooltip .tooltip-body) {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

:deep(.relation-map-tooltip .tooltip-row) {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  font-size: 11px;
}

:deep(.relation-map-tooltip .tooltip-label) {
  color: #64748B;
}

:deep(.relation-map-tooltip .tooltip-val) {
  color: #0F172A;
  text-align: right;
}

:deep(.relation-map-tooltip .tooltip-footer) {
  font-size: 10px;
  color: #2563EB;
  margin-top: 6px;
  border-top: 1px dashed rgba(0, 0, 0, 0.1);
  padding-top: 4px;
  font-style: italic;
  text-align: center;
}

.insight-wilayah-card {
  margin-bottom: 24px;
  border-top: 3px solid var(--blue-600);
  background: var(--bg-card);
  transition: all 0.2s ease;
}

.insight-wilayah-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 16px;
  margin-bottom: 16px;
}

.insight-title-group {
  flex: 1;
  min-width: 280px;
}

.insight-subtitle {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 4px;
  line-height: 1.45;
}

.insight-selector-group {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.region-identifier-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  padding: 10px 14px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  margin-bottom: 18px;
}

.region-name-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.region-type-badge {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  background: var(--blue-600);
  color: #ffffff;
  padding: 2px 7px;
  border-radius: 4px;
}

.region-title {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  color: var(--text-main);
}

.region-parent-text {
  font-size: 12.5px;
  color: var(--text-muted);
}

.region-sample-pill {
  font-size: 10.5px;
  font-weight: 600;
  background: rgba(37, 99, 235, 0.1);
  color: var(--blue-600);
  padding: 2px 8px;
  border-radius: 12px;
}

.region-status-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}

.status-label {
  font-size: 11.5px;
  color: var(--text-muted);
  font-weight: 500;
}

.insight-kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px;
  margin-bottom: 20px;
}

.insight-kpi-box {
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.insight-kpi-box:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.kpi-box-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.3px;
  margin-bottom: 6px;
}

.kpi-box-val-row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 4px;
}

.kpi-box-num {
  font-size: 17px;
  font-weight: 700;
  color: var(--text-main);
}

.kpi-box-sub {
  font-size: 10.5px;
  color: var(--text-muted);
  line-height: 1.35;
}

.kpi-box-sub-pill {
  font-size: 10px;
  font-weight: 600;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  padding: 1px 6px;
  border-radius: 4px;
  color: var(--text-main);
}

.insight-indicators-panel {
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  padding: 14px 16px;
  margin-bottom: 20px;
}

.indicators-panel-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 12px;
}

.subpanel-title {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--text-main);
}

.btn-toggle-microzones {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 11.5px;
  font-weight: 600;
  background: var(--bg-card);
  border: 1px solid var(--border-strong);
  color: var(--text-main);
  padding: 4px 10px;
  border-radius: 6px;
  cursor: pointer;
  transition: all 0.15s ease;
}

.btn-toggle-microzones:hover {
  background: var(--bg-card-hover);
  border-color: var(--blue-600);
  color: var(--blue-600);
}

.indicators-pill-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(135px, 1fr));
  gap: 10px;
}

.indicator-chip {
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
  border-radius: 6px;
  padding: 10px 12px;
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.chip-label {
  font-size: 10.5px;
  color: var(--text-muted);
  font-weight: 500;
}

.chip-val {
  font-size: 15px;
  font-weight: 700;
  color: var(--text-main);
}

.chip-note {
  font-size: 10px;
  color: var(--text-faint);
}

.microzones-table-wrap {
  margin-top: 14px;
  overflow-x: auto;
  border-top: 1px solid var(--border-subtle);
  padding-top: 12px;
}

.microzones-table {
  font-size: 11.5px;
}

.microzones-table th,
.microzones-table td {
  padding: 6px 10px;
}

.insight-narrative-card {
  background: linear-gradient(135deg, rgba(37, 99, 235, 0.05), rgba(59, 130, 246, 0.02));
  border: 1px solid rgba(37, 99, 235, 0.25);
  border-left: 4px solid var(--blue-600);
  border-radius: 8px;
  padding: 16px 20px;
  margin-bottom: 22px;
}

.narrative-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
}

.narrative-badge-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.narrative-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 11px;
  font-weight: 700;
  color: var(--blue-600);
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.narrative-tag {
  font-size: 10.5px;
  color: var(--text-muted);
  background: var(--bg-card);
  padding: 2px 7px;
  border-radius: 4px;
  border: 1px solid var(--border-subtle);
}

.narrative-quote {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.65;
  color: var(--text-main);
  font-weight: 500;
  font-style: normal;
  white-space: pre-line;
}

.narrative-sections-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 12px;
  margin-top: 10px;
}

.narrative-section-block {
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
  border-radius: 6px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
}

.narrative-sec-header {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 8px;
  color: var(--blue-600);
}

.narrative-sec-icon {
  flex-shrink: 0;
}

.narrative-sec-title {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.4px;
  color: var(--text-main);
}

.narrative-sec-content {
  font-size: 12px;
  line-height: 1.6;
  color: var(--text-muted);
  margin: 0;
  white-space: pre-line;
}

.fokus-perhatian-section {
  margin-top: 6px;
}

.fokus-section-header {
  margin-bottom: 12px;
}

.fokus-subtitle {
  display: block;
  font-size: 11.5px;
  color: var(--text-muted);
  margin-top: 3px;
}

.fokus-cards-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 14px;
}

.fokus-card {
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
  border-radius: 10px;
  padding: 15px 17px;
  display: flex;
  flex-direction: column;
  gap: 0;
  border-top: 3px solid transparent;
  transition: box-shadow 0.2s;
}

.fokus-card:hover {
  box-shadow: 0 4px 18px rgba(0,0,0,0.10);
}

.fokus-card-empty {
  opacity: 0.82;
  border-style: dashed;
}

.fokus-card-risk {
  border-top-color: var(--risk-high);
}

.fokus-card-rain {
  border-top-color: var(--blue-600);
}

.fokus-card-settlement {
  border-top-color: var(--risk-medium);
}

.fokus-card-top {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
  flex-wrap: wrap;
}

.fokus-icon-pill {
  width: 26px;
  height: 26px;
  border-radius: 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.fokus-icon-pill.risk {
  background: var(--risk-high-bg);
  color: var(--risk-high);
}

.fokus-icon-pill.rain {
  background: rgba(37, 99, 235, 0.12);
  color: var(--blue-600);
}

.fokus-icon-pill.settlement {
  background: var(--risk-medium-bg);
  color: var(--risk-medium);
}

.fokus-card-heading {
  font-size: 12.5px;
  font-weight: 700;
  color: var(--text-main);
  flex: 1;
  min-width: 0;
}

.fokus-method-tag {
  font-size: 9.5px;
  font-weight: 600;
  padding: 2px 7px;
  border-radius: 20px;
  background: rgba(37, 99, 235, 0.10);
  color: var(--blue-600);
  border: 1px solid rgba(37, 99, 235, 0.2);
  white-space: nowrap;
}

/* Value Rows */
.fokus-value-row {
  display: flex;
  align-items: baseline;
  gap: 6px;
  margin-bottom: 4px;
}

.fokus-nilai-label {
  font-size: 10px;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.3px;
  white-space: nowrap;
  flex-shrink: 0;
}

.fokus-nilai-text {
  font-size: 11.5px;
  color: var(--text-main);
  font-weight: 500;
  line-height: 1.4;
}

.fokus-nilai-num {
  font-size: 14px;
  font-weight: 800;
  color: var(--text-main);
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.fokus-nilai-num.no-data {
  color: var(--text-muted);
  font-size: 12px;
  font-weight: 500;
}

.ml-4 { margin-left: 4px; }

/* Makna */
.fokus-makna-wrap {
  margin-top: 8px;
  padding: 7px 9px;
  background: var(--bg-card-subtle);
  border-radius: 6px;
  border-left: 3px solid var(--border-subtle);
}

.fokus-makna-label {
  display: block;
  font-size: 9.5px;
  font-weight: 700;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.4px;
  margin-bottom: 2px;
}

.fokus-makna-text {
  font-size: 11px;
  line-height: 1.5;
  color: var(--text-main);
}

.fokus-makna-text.unverified {
  color: var(--text-muted);
  font-style: italic;
}

/* Alasan */
.fokus-alasan-wrap {
  margin-top: 7px;
  padding: 6px 9px;
  border-radius: 6px;
  background: var(--bg-card-subtle);
  border-left: 3px solid var(--blue-600);
}

.fokus-alasan-label {
  display: block;
  font-size: 9.5px;
  font-weight: 700;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.4px;
  margin-bottom: 2px;
}

.fokus-alasan-text {
  font-size: 11px;
  line-height: 1.5;
  color: var(--text-main);
}

/* Data Pills */
.fokus-data-pills {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
  padding-top: 8px;
  margin-top: 8px;
  border-top: 1px solid var(--border-subtle);
}

.fokus-data-pills span {
  font-size: 10px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  padding: 2px 6px;
  border-radius: 4px;
  color: var(--text-muted);
  display: inline-flex;
  align-items: center;
  gap: 3px;
}

.fokus-data-pills span strong {
  color: var(--text-main);
}

.fokus-status-pill {
  font-size: 10px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 20px;
}

.fokus-status-pill.pill-ok {
  background: rgba(16, 185, 129, 0.12);
  color: #059669;
  border: 1px solid rgba(16, 185, 129, 0.3);
}

.fokus-status-pill.pill-empty {
  background: rgba(100, 116, 139, 0.12);
  color: var(--text-muted);
  border: 1px solid var(--border-subtle);
}

/* Empty State */
.fokus-empty-state {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 8px 10px;
  margin-top: 6px;
  background: var(--bg-card-subtle);
  border: 1px dashed var(--border-subtle);
  border-radius: 6px;
  font-size: 11px;
  color: var(--text-muted);
  font-style: italic;
}

/* Accordion Button */
.fokus-accordion-btn {
  display: flex;
  align-items: center;
  gap: 5px;
  margin-top: 8px;
  padding: 5px 10px;
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 5px;
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  cursor: pointer;
  width: 100%;
  justify-content: center;
  transition: background 0.15s, color 0.15s;
}

.fokus-accordion-btn:hover {
  background: var(--bg-hover);
  color: var(--text-main);
}

.accordion-chevron {
  transition: transform 0.2s;
  flex-shrink: 0;
}

.accordion-chevron.rotate-180 {
  transform: rotate(180deg);
}

/* Accordion Body */
.fokus-accordion-body {
  margin-top: 10px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  overflow: hidden;
}

.fokus-detail-row {
  background: var(--bg-card-subtle);
  border: 1px solid var(--border-subtle);
  border-radius: 6px;
  padding: 8px 10px;
}

.fokus-detail-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 4px;
  margin-bottom: 4px;
}

.fokus-detail-name {
  font-size: 11px;
  font-weight: 700;
  color: var(--text-main);
}

.fokus-detail-vals {
  font-size: 10px;
  color: var(--text-muted);
}

.fokus-detail-vals strong {
  color: var(--text-main);
}

.fokus-detail-makna {
  margin: 0;
  font-size: 10.5px;
  line-height: 1.5;
  color: var(--text-muted);
}

/* Rekomendasi in accordion */
.fokus-rekomendasi-wrap {
  padding: 7px 10px;
  background: rgba(37, 99, 235, 0.06);
  border: 1px solid rgba(37, 99, 235, 0.15);
  border-radius: 6px;
  display: flex;
  align-items: flex-start;
  gap: 6px;
}

.fokus-rek-label {
  font-size: 10.5px;
  font-weight: 700;
  color: var(--blue-600);
  display: inline-flex;
  align-items: center;
  gap: 3px;
  white-space: nowrap;
  flex-shrink: 0;
  margin-top: 1px;
}

.fokus-rek-text {
  font-size: 11px;
  line-height: 1.5;
  color: var(--text-main);
}

/* Inline rekomendasi (collapsed) */
.fokus-rek-inline {
  display: flex;
  align-items: flex-start;
  gap: 5px;
  margin-top: 6px;
  padding: 5px 8px;
  background: rgba(37, 99, 235, 0.05);
  border-radius: 5px;
  border-left: 2px solid var(--blue-600);
  font-size: 10.5px;
  color: var(--text-muted);
  line-height: 1.45;
}

.fokus-rek-inline svg {
  flex-shrink: 0;
  margin-top: 2px;
  color: var(--blue-600);
}

/* =============================================================================
   TABEL HASIL INTEGRASI MULTI-SEKTOR WILAYAH (TEMA GELAP NAVY KONSISTEN)
   ============================================================================= */
.table-scroll-container {
  max-height: 580px;
  overflow-y: auto;
  overflow-x: auto;
  border: 1px solid var(--border-subtle);
  border-radius: 8px;
  background: var(--bg-card);
}

/* Jarak dan hierarki visual antarkartu/paragraf analisis. */
.insight-wilayah-card,
.detail-factor-card {
  margin-bottom: 18px;
}

.insight-wilayah-header,
.detail-factor-header {
  row-gap: 10px;
}

.region-parent-text,
.relation-subtitle {
  line-height: 1.6;
}

@media (max-width: 768px) {
  .quality-filter-card {
    padding: 12px;
  }

  .module-section-stack {
    gap: 14px;
  }
}

.integrated-sector-table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 12px;
  background: var(--bg-card);
}

/* Sticky Header - Gelap solid, tidak tembus saat scroll */
.integrated-sector-table thead th {
  position: sticky;
  top: 0;
  z-index: 10;
  background: #0B1728 !important;
  color: #94A3B8 !important;
  padding: 10px 12px;
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  border-bottom: 2px solid #1E2E45 !important;
  box-shadow: 0 1px 0 #1E2E45;
  white-space: nowrap;
}

/* Baris Normal (Odd) */
.integrated-sector-table tbody tr {
  background-color: #111D2E !important;
  cursor: pointer;
  transition: background-color 0.15s ease, box-shadow 0.15s ease;
}

.integrated-sector-table tbody tr td {
  padding: 9px 12px;
  border-bottom: 1px solid #1E2E45 !important;
  color: #F8FAFC;
  vertical-align: middle;
}

/* Baris Zebra (Even) - Navy sedikit lebih terang, bebas latar putih */
.integrated-sector-table tbody tr:nth-child(even) {
  background-color: #162438 !important;
}

/* Baris Hover - Navy kebiruan elegan */
.integrated-sector-table tbody tr:hover {
  background-color: #1E2F4A !important;
}

.integrated-sector-table tbody tr:hover td {
  color: #FFFFFF;
}

/* Baris Terpilih (Selected) - Aksen biru navy tegas dengan border kiri, tanpa kontras silau */
.integrated-sector-table tbody tr.is-selected-row {
  background-color: rgba(37, 99, 235, 0.28) !important;
  box-shadow: inset 4px 0 0 0 #3B82F6 !important;
}

.integrated-sector-table tbody tr.is-selected-row td {
  color: #FFFFFF !important;
}

.integrated-sector-table tbody tr.is-selected-row .top10-name-cell {
  color: #60A5FA !important;
  font-weight: 700;
}

.integrated-sector-table tbody tr.is-selected-row .top10-kap-sub {
  color: #93C5FD !important;
}

.integrated-sector-table tbody tr.is-selected-row .top10-rank-num {
  color: #60A5FA !important;
  font-weight: 700;
}

/* Hover pada Baris Terpilih */
.integrated-sector-table tbody tr.is-selected-row:hover {
  background-color: rgba(37, 99, 235, 0.38) !important;
}

/* Fokus Aksesibilitas */
.integrated-sector-table tbody tr:focus-visible {
  outline: 2px solid #3B82F6 !important;
  outline-offset: -2px;
}

/* Tipografi dan Elemen Kolom */
.integrated-sector-table .top10-rank-num {
  font-weight: 700;
  color: #64748B;
  width: 32px;
}

.integrated-sector-table .top10-name-cell {
  font-weight: 600;
  color: #F8FAFC;
  display: block;
}

.integrated-sector-table .top10-kap-sub {
  font-size: 10px;
  color: #94A3B8;
  display: block;
  margin-top: 1px;
}

/* Styling Kolom & Komponen Tabel Integrasi */
.risk-metric-cell {
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.risk-metric-score {
  font-size: 11px;
  color: #94A3B8;
  font-variant-numeric: tabular-nums;
}

.risk-metric-score strong {
  color: #F8FAFC;
}

.risk-class-tag {
  font-size: 10px;
  color: #94A3B8;
  margin-left: 4px;
}

.metric-cell-group {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.metric-val-main {
  font-weight: 600;
  font-size: 12.5px;
  color: #F8FAFC;
}

.tabular-number {
  font-variant-numeric: tabular-nums;
}

.metric-meta-sub {
  font-size: 10.5px;
  color: #94A3B8;
  display: flex;
  align-items: center;
  gap: 4px;
}

.meta-dot {
  opacity: 0.5;
}

.metric-type-pill {
  background: rgba(59, 130, 246, 0.12);
  color: #93C5FD;
  padding: 1px 5px;
  border-radius: 3px;
  font-size: 9.5px;
  font-weight: 500;
  white-space: nowrap;
}

.status-completeness-tag {
  font-size: 9.5px;
  padding: 1px 5px;
  border-radius: 3px;
  font-weight: 500;
  white-space: nowrap;
}

.status-completeness-tag.status-ok {
  background: rgba(16, 185, 129, 0.12);
  color: #6EE7B7;
}

.status-completeness-tag.status-survey {
  background: rgba(251, 140, 0, 0.14);
  color: #FDBA74;
}

.status-completeness-tag.status-empty {
  background: rgba(148, 163, 184, 0.12);
  color: #CBD5E1;
}

.badge-relation-status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 8px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
}

.badge-relation-status .relation-icon {
  flex-shrink: 0;
}

/* Scrollbar styling untuk container tabel */
.table-scroll-container::-webkit-scrollbar {
  width: 6px;
  height: 6px;
}

.table-scroll-container::-webkit-scrollbar-track {
  background: #0B1728;
}

.table-scroll-container::-webkit-scrollbar-thumb {
  background: #2D4363;
  border-radius: 3px;
}

.table-scroll-container::-webkit-scrollbar-thumb:hover {
  background: #3B82F6;
}

/* Tabel integrasi di AnalyticsView menggunakan nuansa gelap pada Light & Dark Mode */
.table-scroll-container .badge-risk-high {
  background: rgba(229, 57, 53, 0.18);
  color: #FCA5A5;
}

.table-scroll-container .badge-risk-medium {
  background: rgba(251, 140, 0, 0.18);
  color: #FCD34D;
}

.table-scroll-container .badge-risk-low {
  background: rgba(253, 216, 53, 0.16);
  color: #FDE047;
}

.table-scroll-container .badge-risk-neutral {
  background: rgba(148, 163, 184, 0.18);
  color: #E2E8F0;
  border: 1px solid rgba(148, 163, 184, 0.35);
}

.table-scroll-container tbody tr.is-selected-row .badge-risk-high {
  background: rgba(255, 255, 255, 0.92);
  color: #991B1B;
}

.table-scroll-container tbody tr.is-selected-row .badge-risk-medium {
  background: rgba(255, 255, 255, 0.92);
  color: #9A3412;
}

.table-scroll-container tbody tr.is-selected-row .badge-risk-low {
  background: rgba(255, 255, 255, 0.92);
  color: #854D0E;
}

.table-scroll-container tbody tr.is-selected-row .badge-risk-neutral {
  background: rgba(255, 255, 255, 0.92);
  color: #334155;
}
/* ===== Narasi Analisis Terstruktur (redesain) ===== */
.narrative-sections-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 16px;
  align-items: start;
}

.narrative-card {
  display: flex;
  flex-direction: column;
  min-width: 0;
  border: 1px solid var(--border-subtle);
  border-radius: 14px;
  background: var(--bg-card);
  box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
  overflow: hidden;
}

.narrative-card-header {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 14px;
  border-bottom: 1px solid var(--border-subtle);
}

.narrative-card-index {
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.08em;
  opacity: 0.9;
}

.narrative-card-title {
  margin: 0;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.3;
}

.narrative-card-body {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 12px 14px;
  min-width: 0;
}

.narrative-card--facts .narrative-card-header { background: rgba(37, 99, 235, 0.12); color: #1D4ED8; border-left: 4px solid #3B82F6; }
.narrative-card--interp .narrative-card-header { background: rgba(139, 92, 246, 0.14); color: #6D28D9; border-left: 4px solid #8B5CF6; }
.narrative-card--rec .narrative-card-header { background: rgba(16, 185, 129, 0.14); color: #047857; border-left: 4px solid #10B981; }
.narrative-card--limits .narrative-card-header { background: rgba(245, 158, 11, 0.16); color: #B45309; border-left: 4px solid #F59E0B; }

.narrative-subcard,
.narrative-numbered-box,
.narrative-general-box,
.narrative-technical-box,
.narrative-action-row,
.narrative-context-box {
  min-width: 0;
  overflow-wrap: anywhere;
}

.narrative-subcard {
  padding: 10px 12px;
  border: 1px solid var(--border-subtle);
  border-radius: 10px;
  background: var(--bg-card-subtle);
  font-size: 12px;
  line-height: 1.6;
  color: var(--text-default);
}

.narrative-context-box {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 8px 10px;
  border-left: 3px solid #3B82F6;
  border-radius: 8px;
  background: rgba(37, 99, 235, 0.06);
  font-size: 11.5px;
  line-height: 1.5;
}

.narrative-context-label {
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  opacity: 0.75;
}

.narrative-indicator-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.narrative-indicator-row {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
  padding: 8px 10px;
  border-radius: 8px;
  background: var(--bg-card-subtle);
  font-size: 11px;
  overflow-wrap: break-word;
  word-break: normal;
}

.narrative-indicator-name {
  min-width: 0;
  font-weight: 700;
  line-height: 1.5;
  overflow-wrap: break-word;
  word-break: normal;
}

.narrative-indicator-pair {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 2px 10px;
  min-width: 0;
}

.narrative-indicator-label {
  flex: 1 1 90px;
  min-width: 0;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--text-muted);
}

.narrative-indicator-value,
.narrative-indicator-score {
  flex: 0 1 auto;
  min-width: 6ch;
  max-width: 100%;
  text-align: right;
  overflow-wrap: normal;
  word-break: keep-all;
}

.narrative-indicator-value { font-weight: 700; }
.narrative-indicator-score { color: var(--text-muted); }

@media (max-width: 520px) {
  .narrative-indicator-value,
  .narrative-indicator-score {
    flex: 1 1 100%;
    text-align: left;
  }
}

.narrative-numbered-box {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  padding: 10px 12px;
  border: 1px solid var(--border-subtle);
  border-radius: 10px;
  background: var(--bg-card-subtle);
}

.narrative-number {
  flex-shrink: 0;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.06em;
  color: var(--text-muted);
  padding-top: 2px;
}

.narrative-box-text {
  margin: 0;
  font-size: 12px;
  line-height: 1.65;
  color: var(--text-default);
}

.narrative-general-box {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(16, 185, 129, 0.08);
  border: 1px solid rgba(16, 185, 129, 0.25);
}

.narrative-technical-box {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(16, 185, 129, 0.05);
  border: 1px dashed rgba(16, 185, 129, 0.35);
}

.narrative-action-row {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 8px 10px;
  border-radius: 8px;
  background: var(--bg-card);
  border: 1px solid var(--border-subtle);
  font-size: 11.5px;
  line-height: 1.55;
}

.narrative-action-row strong { font-size: 11px; }

@media (max-width: 1400px) {
  .narrative-sections-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 800px) {
  .narrative-sections-grid { grid-template-columns: 1fr; }
}
</style>
