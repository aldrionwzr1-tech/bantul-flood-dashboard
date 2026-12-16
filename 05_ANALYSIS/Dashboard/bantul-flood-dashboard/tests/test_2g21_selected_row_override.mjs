/**
 * test_2g21_selected_row_override.mjs
 * Regresi: tidak ada aturan selected-row yang mengembalikan latar biru terang.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Selected Row Override (2G.21)');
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
const css = source.slice(source.indexOf('<style scoped>'), source.indexOf('</style>'));

function rulesFor(needle) {
  const regex = new RegExp(`([^{}]*${needle}[^{}]*)\\{([^}]*)\\}`, 'g');
  const rules = [];
  let match;
  while ((match = regex.exec(css)) !== null) {
    rules.push({ selector: match[1].trim(), body: match[2] });
  }

  return rules;
}

const selectedRules = rulesFor('is-selected-row');
const forbidden = ['rgba(37, 99, 235', '#DBEAFE', '#BFDBFE', '#1E3A5F', '#24476F'];

it('seluruh aturan is-selected-row tidak memakai latar biru terang', () => {
  assert.ok(selectedRules.length > 0);

  for (const rule of selectedRules) {
    const backgrounds = [...rule.body.matchAll(/background(?:-color)?\s*:\s*([^;]+);/g)].map((m) => m[1]);
    for (const bg of backgrounds) {
      for (const bad of forbidden) {
        assert.ok(! bg.includes(bad), `Latar ${bg} pada selector: ${rule.selector}`);
      }
    }
  }
});

it('baris terpilih tabel integrasi memakai navy normal + aksen', () => {
  const integrated = selectedRules.filter((rule) => rule.selector.includes('.integrated-sector-table'));

  assert.ok(integrated.some((rule) => rule.body.includes('background-color: #111D2E !important')));
  assert.ok(integrated.some((rule) => rule.body.includes('box-shadow: inset 4px 0 0 0 #3B82F6')));
  assert.ok(integrated.some((rule) => rule.selector.includes(':nth-child(even)')));
});

it('hover terpilih tetap gelap', () => {
  const hover = selectedRules.filter((rule) => rule.selector.includes(':hover'));

  assert.ok(hover.length > 0);
  assert.ok(hover.some((rule) => rule.body.includes('background-color: #16273D !important')));
});

it('teks sel terpilih terang di atas latar gelap', () => {
  const cell = selectedRules.find((rule) => rule.selector.endsWith('td'));

  assert.ok(cell);
  assert.ok(cell.body.includes('color: #F8FAFC !important'));
});

it('kontras teks terhadap latar terpilih memenuhi WCAG', () => {
  const toRgb = (hex) => {
    const clean = String(hex).replace('#', '');
    const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean;
    return [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16) / 255);
  };
  const lum = (hex) => {
    const [r, g, b] = toRgb(hex).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };
  const contrast = (a, b) => {
    const [hi, lo] = lum(a) >= lum(b) ? [lum(a), lum(b)] : [lum(b), lum(a)];
    return (hi + 0.05) / (lo + 0.05);
  };

  assert.ok(contrast('#F8FAFC', '#111D2E') >= 7);
  assert.ok(contrast('#F8FAFC', '#16273D') >= 7);
});

it('baris normal tidak berubah', () => {
  assert.ok(css.includes('background-color: #111D2E !important;'));
  assert.ok(css.includes('background-color: #162438 !important;'));
  assert.ok(css.includes('background-color: #1E2F4A !important;'));
});

it('logika pemilihan wilayah tetap utuh', () => {
  assert.ok(source.includes(":class=\"{ 'is-selected-row': normKey(item.kalurahan) === normKey(regionInsightData.targetKalurahan) }\""));
  assert.ok(source.includes('function onSelectIntegratedRow(item)'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN OVERRIDE BARIS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
