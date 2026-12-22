/**
 * test_2h10k_trisk_display_format.mjs
 * Regresi format tampilan Skor TRISK di halaman Analisis Data:
 * nilai hanya angka/rentang, label tetap ada, perhitungan tidak berubah.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { compileTemplate, parse } from '@vue/compiler-sfc';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Format Tampilan Skor TRISK');
console.log('══════════════════════════════════════════════════════════════════\n');

let passed = 0;
let failed = 0;

function it(name, fn) {
  try {
    fn();
    console.log(`  ✅ PASS  ${name}`);
    passed++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${name}:`, err.message);
    failed++;
  }
}

const source = fs.readFileSync(
  new URL('../resources/js/pages/AnalyticsView.vue', import.meta.url),
  'utf8'
);
const template = source.slice(source.indexOf('<template>'), source.indexOf('<style'));

it('nilai skor TRISK tidak memakai awalan teks TRISK', () => {
  assert.ok(! /kpi-box-num[^>]*>\s*<template[^>]*>TRISK/.test(template));
  assert.ok(! template.includes('TRISK {{'));
  assert.ok(! source.includes('`TRISK ${triskVal}`'));
  assert.ok(! source.includes('const isNumericTrisk'));
});

it('label Skor TRISK tetap dipertahankan', () => {
  assert.ok(template.includes('<span class="kpi-box-label">Skor TRISK</span>'));
  assert.ok(source.includes("valueLabel: 'Skor TRISK'"));
  assert.ok(source.includes('<span class="flow-step-label">Skor TRISK</span>'));
});

it('nilai tetap ditampilkan pada KPI dan kartu fokus', () => {
  assert.ok(template.includes('{{ regionInsightData.triskVal }}'));
  assert.ok(source.includes("nilaiAktual: hasRiskData ? triskVal : '—'"));
});

it('format angka dan rentang tidak berubah', () => {
  assert.ok(source.includes("triskVal = uniqueTrisk.length === 1 ? String(uniqueTrisk[0]) : `${rawTriskNum} (rentang ${uniqueTrisk.join('–')})`;"));
  assert.ok(source.includes("triskText = uniqueTrisk.length === 1 ? String(uniqueTrisk[0]) : `${rawTrisk} (${uniqueTrisk.join('–')})`;"));
});

it('template tetap dapat dikompilasi', () => {
  const { descriptor } = parse(source, { filename: 'AnalyticsView.vue' });
  const { errors } = compileTemplate({
    source: descriptor.template.content,
    filename: 'AnalyticsView.vue',
    id: 'trisk-format-test'
  });

  assert.deepStrictEqual(errors, []);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN FORMAT TRISK: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
