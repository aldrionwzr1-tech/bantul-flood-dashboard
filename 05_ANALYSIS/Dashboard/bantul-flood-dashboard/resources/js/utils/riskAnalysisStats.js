/**
 * Agregasi statistik risiko banjir.
 * Dipakai oleh DashboardApp (filter global) dan FloodRiskView (filter lokal halaman).
 */

export function buildRiskAnalysisStats(records = []) {
  const hasData = records.length > 0;
  if (!hasData) {
    return {
      hasData: false,
      reason: 'Data tidak tersedia untuk wilayah/periode yang dipilih.',
      totalRecords: null,
      uniqueKalurahanCount: 0,
      uniqueKapanewonCount: 0,
      topRecordKapanewon: { name: '-', count: '-' },
      kapRankByRecords: [],
      topMeanKapanewon: { name: '-', meanScore: '-' },
      kapRankByMean: [],
      distribution: {
        tinggi: { count: 0, pct: '0,0' },
        sedang: { count: 0, pct: '0,0' },
        rendah: { count: 0, pct: '0,0' },
        triskDetails: { '2': 0, '3': 0, '4': 0, '5': 0, '6': 0 }
      },
      uniqueHighRiskKalurahanCount: 0,
      highRiskKalurahanList: []
    };
  }

  const totalRecords = records.length;

  const uniqueKalurahanSet = new Set();
  const uniqueKapanewonSet = new Set();
  records.forEach((r) => {
    if (r.desa) uniqueKalurahanSet.add(r.desa.trim().toLowerCase());
    if (r.kecamatan) uniqueKapanewonSet.add(r.kecamatan.trim().toLowerCase());
  });
  const uniqueKalurahanCount = uniqueKalurahanSet.size;
  const uniqueKapanewonCount = uniqueKapanewonSet.size;

  const kapRecordMap = {};
  const kapScoresMap = {};
  records.forEach((r) => {
    const kec = r.kecamatan ? r.kecamatan.trim() : 'Bantul';
    kapRecordMap[kec] = (kapRecordMap[kec] || 0) + 1;
    if (!kapScoresMap[kec]) kapScoresMap[kec] = [];
    kapScoresMap[kec].push(Number(r.skor_trisk) || 1);
  });

  const kapRankByRecords = Object.entries(kapRecordMap)
    .map(([name, count]) => ({ name, count }))
    .sort((a, b) => b.count - a.count);

  const topRecordKapanewon = kapRankByRecords[0] || { name: '-', count: 0 };

  const kapRankByMean = Object.entries(kapScoresMap).map(([name, scores]) => {
    const avg = scores.reduce((s, v) => s + v, 0) / (scores.length || 1);

    return {
      name,
      rawKey: name.toLowerCase(),
      meanScore: Number(avg.toFixed(2)),
      recordCount: scores.length
    };
  }).sort((a, b) => b.meanScore - a.meanScore);

  const topMeanKapanewon = kapRankByMean[0] || { name: '-', meanScore: 0 };

  let countTinggi = 0;
  let countSedang = 0;
  let countRendah = 0;
  const triskBreakdown = { '2': 0, '3': 0, '4': 0, '5': 0, '6': 0 };

  records.forEach((r) => {
    const trisk = String(r.trisk || '');
    if (triskBreakdown[trisk] !== undefined) triskBreakdown[trisk]++;
    const skor = Number(r.skor_trisk) || (Number(r.trisk) >= 5 ? 3 : Number(r.trisk) >= 4 ? 2 : 1);
    if (skor === 3) countTinggi++;
    else if (skor === 2) countSedang++;
    else countRendah++;
  });

  const pctTinggi = totalRecords ? ((countTinggi / totalRecords) * 100).toFixed(1) : '0,0';
  const pctSedang = totalRecords ? ((countSedang / totalRecords) * 100).toFixed(1) : '0,0';
  const pctRendah = totalRecords ? ((countRendah / totalRecords) * 100).toFixed(1) : '0,0';

  const highRiskKalurahanMap = new Map();
  records.forEach((r) => {
    const skor = Number(r.skor_trisk) || (Number(r.trisk) >= 5 ? 3 : Number(r.trisk) >= 4 ? 2 : 1);
    if (skor === 3) {
      const desa = r.desa ? r.desa.trim() : '';
      const kec = r.kecamatan ? r.kecamatan.trim() : '';
      const key = `${desa.toLowerCase()}|${kec.toLowerCase()}`;
      if (!highRiskKalurahanMap.has(key)) {
        highRiskKalurahanMap.set(key, { desa, kec, highRecordCount: 0, triskList: new Set() });
      }
      const item = highRiskKalurahanMap.get(key);
      item.highRecordCount++;
      if (r.trisk) item.triskList.add(r.trisk);
    }
  });

  const highRiskKalurahanList = Array.from(highRiskKalurahanMap.values()).map((item) => ({
    desa: item.desa,
    kecamatan: item.kecamatan,
    highRecordCount: item.highRecordCount,
    triskString: Array.from(item.triskList).sort().join(', ')
  })).sort((a, b) => b.highRecordCount - a.highRecordCount || a.desa.localeCompare(b.desa, 'id-ID'));

  return {
    hasData: true,
    totalRecords,
    uniqueKalurahanCount,
    uniqueKapanewonCount,
    topRecordKapanewon,
    kapRankByRecords,
    topMeanKapanewon,
    kapRankByMean,
    distribution: {
      tinggi: { count: countTinggi, pct: pctTinggi },
      sedang: { count: countSedang, pct: pctSedang },
      rendah: { count: countRendah, pct: pctRendah },
      triskDetails: triskBreakdown
    },
    uniqueHighRiskKalurahanCount: highRiskKalurahanList.length,
    highRiskKalurahanList
  };
}
