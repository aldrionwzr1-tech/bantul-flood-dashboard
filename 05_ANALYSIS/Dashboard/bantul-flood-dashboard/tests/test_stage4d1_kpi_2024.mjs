import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { computeCountySettlementSummary } from '../resources/js/utils/periodMetadata.js';
import { formatNumber } from '../resources/js/utils/formatters.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

// 1. Kabupaten 2024 with longKap summing to 956.57 (including valid 0 values)
const longKapFixture = [
  { tahun: '2023', kapanewon: 'Bambanglipuro', luas_permukiman_raw: 120.5 },
  { tahun: '2023', kapanewon: 'Banguntapan', luas_permukiman_raw: 80.25 },
  { tahun: '2024', kapanewon: 'Bambanglipuro', luas_permukiman_raw: 400.57 },
  { tahun: '2024', kapanewon: 'Banguntapan', luas_permukiman_raw: 556.0 },
  { tahun: '2024', kapanewon: 'Imogiri', luas_permukiman_raw: 0 },
  { tahun: '2024', kapanewon: 'Dlingo', luas_permukiman_raw: null },
];

const settTrendFixture = [
  { tahun: '2023', total_nilai: 950.1, jumlah_record: 17 },
];

const res2024 = computeCountySettlementSummary(longKapFixture, settTrendFixture, '2024', '2024');
assert.equal(res2024.hasData, true);
assert.equal(res2024.targetYear, '2024');
assert.equal(Math.round(res2024.sumHa * 100) / 100, 956.57);
assert.equal(res2024.countKapanewon, 3);
assert.equal(formatNumber(res2024.sumHa, 2), '956,57');

// 2. selectedYear = 'all' resolves to latestSettlementYr ('2024')
const resAll = computeCountySettlementSummary(longKapFixture, settTrendFixture, 'all', '2024');
assert.equal(resAll.hasData, true);
assert.equal(resAll.targetYear, '2024');
assert.equal(Math.round(resAll.sumHa * 100) / 100, 956.57);

// 3. Historical year '2023' sums longKap for 2023
const res2023 = computeCountySettlementSummary(longKapFixture, settTrendFixture, '2023', '2024');
assert.equal(res2023.hasData, true);
assert.equal(res2023.targetYear, '2023');
assert.equal(Math.round(res2023.sumHa * 100) / 100, 200.75);

// 4. Empty longKap falls back to settTrend
const resFallback = computeCountySettlementSummary([], settTrendFixture, '2023', '2024');
assert.equal(resFallback.hasData, true);
assert.equal(resFallback.targetYear, '2023');
assert.equal(resFallback.sumHa, 950.1);

// 5. Unavailable year (e.g. '2026' when absent) returns hasData: false
const res2026 = computeCountySettlementSummary(longKapFixture, settTrendFixture, '2026', '2024');
assert.equal(res2026.hasData, false);
assert.equal(res2026.sumHa, null);

// 6. Static narrative checks: outdated 2024 partial wording removed
const filesToCheck = [
  path.join(rootDir, 'resources/js/components/DashboardApp.vue'),
  path.join(rootDir, 'resources/js/pages/HomeView.vue'),
  path.join(rootDir, 'resources/js/pages/ExecutiveSummaryView.vue'),
];

for (const filePath of filesToCheck) {
  const content = fs.readFileSync(filePath, 'utf8');
  assert.equal(
    content.includes('2024 bersifat parsial'),
    false,
    `${path.basename(filePath)} still contains '2024 bersifat parsial'`,
  );
  assert.equal(
    content.includes('Empat Kapanewon masih menunggu penyelesaian survei 2024'),
    false,
    `${path.basename(filePath)} still contains 'Empat Kapanewon masih menunggu penyelesaian survei 2024'`,
  );
}

console.log('PASS: Stage 4D.1 Kabupaten 2024 KPI & narrative regression tests');
