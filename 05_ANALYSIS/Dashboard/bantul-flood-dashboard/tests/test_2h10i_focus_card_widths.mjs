/**
 * test_2h10i_focus_card_widths.mjs
 * Regresi UI: tiga card "Tiga Fokus Analisis" harus berbagi lebar yang sama,
 * tanpa styling khusus pada card Permukiman Rawan (03).
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { compileTemplate, parse } from '@vue/compiler-sfc';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Lebar Card Tiga Fokus Analisis');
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
  new URL('../resources/js/pages/ExecutiveSummaryView.vue', import.meta.url),
  'utf8'
);
const template = source.slice(source.indexOf('<template>'), source.indexOf('<style'));
const style = source.slice(source.indexOf('<style'), source.indexOf('</style>'));

function rule(selector) {
  const match = style.match(new RegExp(`${selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*\\{([^}]*)\\}`));
  return match ? match[1] : '';
}

it('tiga card fokus berada dalam satu grid', () => {
  const grid = template.slice(template.indexOf('exec-focus-grid'), template.indexOf('exec-focus-extra'));

  assert.strictEqual((grid.match(/<article class="exec-focus-card/g) ?? []).length, 3);
  for (const label of ['Risiko Banjir', 'Curah Hujan', 'Permukiman Rawan']) {
    assert.ok(grid.includes(label), `Card "${label}" hilang.`);
  }
});

it('grid membagi ruang sama rata untuk tiga kolom', () => {
  const grid = rule('.exec-focus-grid');

  assert.ok(grid.includes('repeat(3, minmax(0, 1fr))'), 'Grid harus 3 kolom 1fr.');
  assert.ok(grid.includes('align-items: stretch'), 'Card harus sama tinggi dalam satu baris.');
  assert.ok(grid.includes('gap: 16px'), 'Jarak antarcard harus konsisten.');
});

it('setiap card memakai lebar penuh dan boleh menyusut', () => {
  const card = rule('.exec-focus-card');

  assert.ok(card.includes('width: 100%'));
  assert.ok(card.includes('min-width: 0'));
});

it('tidak ada styling lebar khusus untuk card Permukiman Rawan', () => {
  const matches = style.match(/\.exec-focus-card--settlement[^{]*\{[^}]*\}/g) ?? [];

  assert.ok(matches.length > 0, 'Card 03 harus tetap memiliki border aksen.');
  for (const block of matches) {
    assert.ok(! /(width|flex|grid-column|grid-row|justify-self|margin-left)/.test(block), `Styling lebar khusus: ${block}`);
  }
  assert.ok(! /<article class="exec-focus-card[^"]*"[^>]*style=/.test(template), 'Tidak boleh ada inline width pada card.');
});

it('responsif: 2 kolom tablet dan 1 kolom mobile', () => {
  const tablet = style.slice(style.indexOf('@media (max-width: 1200px)'));
  const mobile = style.slice(style.indexOf('@media (max-width: 800px)'));

  assert.ok(/\.exec-focus-grid\s*\{\s*grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\)/.test(tablet));
  assert.ok(mobile.includes('.exec-focus-grid'));
  assert.ok(/grid-template-columns:\s*1fr/.test(mobile.slice(0, 400)));
});

it('template tetap dapat dikompilasi', () => {
  const { descriptor } = parse(source, { filename: 'ExecutiveSummaryView.vue' });
  const { errors } = compileTemplate({
    source: descriptor.template.content,
    filename: 'ExecutiveSummaryView.vue',
    id: 'focus-card-test'
  });

  assert.deepStrictEqual(errors, []);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LEBAR CARD FOKUS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
