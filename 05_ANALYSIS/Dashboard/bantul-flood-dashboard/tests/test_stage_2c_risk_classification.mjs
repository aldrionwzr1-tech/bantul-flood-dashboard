import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { getRiskCategory, getRiskColor, AVAILABLE_RISK_CATEGORIES } from '../resources/js/utils/riskCalculators.js';

const projectRoot = process.cwd();

// 1. Pastikan kategori 'Sangat Rendah' dan warna '#43A047' tidak lagi muncul di komponen risiko
const homeVue = fs.readFileSync(path.join(projectRoot, 'resources/js/pages/HomeView.vue'), 'utf8');
const riskVue = fs.readFileSync(path.join(projectRoot, 'resources/js/pages/FloodRiskView.vue'), 'utf8');
const calcJs = fs.readFileSync(path.join(projectRoot, 'resources/js/utils/riskCalculators.js'), 'utf8');

assert.ok(!homeVue.includes('Sangat Rendah'), 'HomeView tidak boleh lagi menampilkan kategori Sangat Rendah');
assert.ok(!homeVue.includes('#43A047'), 'HomeView tidak boleh lagi menggunakan warna #43A047');
assert.ok(!riskVue.includes('Sangat Rendah'), 'FloodRiskView tidak boleh menampilkan kategori Sangat Rendah');
assert.ok(!calcJs.includes('Sangat Rendah'), 'riskCalculators.js tidak boleh memiliki kategori Sangat Rendah');
assert.equal(AVAILABLE_RISK_CATEGORIES.length, 3);

// 2. Ambil payload aktual dari DashboardController::data()
const phpCode = `
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
echo app(App\\Http\\Controllers\\DashboardController::class)->data()->getContent();
`;
const rawJson = execFileSync('php', ['-r', phpCode.replace(/\r?\n/g, ' ')], {
  cwd: projectRoot,
  encoding: 'utf8',
  maxBuffer: 50 * 1024 * 1024
});
const payload = JSON.parse(rawJson);

const riskRecords = payload.sources?.riskRecords ?? [];
const dist = payload.sources?.riskKapanewonClassDist ?? [];
assert.equal(riskRecords.length, 249, 'Total riskRecords harus 249 poligon');

// 3. Hitung 3 kelas dari riskRecords (Donut / KPI / Filter / Legenda)
const donutCounts = { Tinggi: 0, Sedang: 0, Rendah: 0 };
for (const r of riskRecords) {
  const kat = getRiskCategory(r);
  donutCounts[kat]++;
}
assert.equal(donutCounts.Tinggi, 107);
assert.equal(donutCounts.Sedang, 15);
assert.equal(donutCounts.Rendah, 127);
assert.equal(donutCounts.Tinggi + donutCounts.Sedang + donutCounts.Rendah, 249);

const pctSum = Number(((donutCounts.Tinggi / 249) * 100).toFixed(1))
  + Number(((donutCounts.Sedang / 249) * 100).toFixed(1))
  + Number(((donutCounts.Rendah / 249) * 100).toFixed(1));
assert.ok(Math.abs(pctSum - 100.0) <= 0.1, `Total persentase harus 100%, dapat ${pctSum}`);

// 4. Hitung 3 kelas dari riskKapanewonClassDist (Stacked Bar)
const stackedCounts = { Tinggi: 0, Sedang: 0, Rendah: 0 };
for (const row of dist) {
  const kat = getRiskCategory({ trisk: Number(row.trisk) });
  stackedCounts[kat] += Number(row.jumlah_record) || 0;
}
assert.deepEqual(stackedCounts, donutCounts, 'Jumlah poligon per kelas di Stacked Bar harus identik 100% dengan Donut/KPI/Legenda');

// 5. Verifikasi warna konsisten
assert.equal(getRiskColor('Tinggi'), '#E53935');
assert.equal(getRiskColor('Sedang'), '#FB8C00');
assert.equal(getRiskColor('Rendah'), '#FDD835');

console.log(JSON.stringify({
  status: 'PASS',
  total_polygons: 249,
  donut_counts: donutCounts,
  stacked_counts: stackedCounts,
  pct_sum: pctSum,
  colors: {
    Tinggi: getRiskColor('Tinggi'),
    Sedang: getRiskColor('Sedang'),
    Rendah: getRiskColor('Rendah')
  }
}, null, 2));
