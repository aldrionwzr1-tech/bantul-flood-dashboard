/**
 * test_2h10h_universal_subtitles.mjs
 * Audit universal: setiap judul/heading pada seluruh halaman & komponen
 * harus memiliki subtitle penjelas tepat di bawahnya.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Subtitle Universal Dashboard');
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

const root = fileURLToPath(new URL('..', import.meta.url));
const pagesDir = path.join(root, 'resources/js/pages');
const componentsDir = path.join(root, 'resources/js/components');

const pageFiles = fs.readdirSync(pagesDir).filter((f) => f.endsWith('.vue')).sort();
const componentFiles = fs.readdirSync(componentsDir).filter((f) => f.endsWith('.vue')).sort();

// Judul sasaran: tag heading semantik atau elemen yang berperan sebagai judul panel.
const HEADING =
  /<h[1-4][^>]*>|class="[^"]*(?<![\w-])(panel-title|insight-card-title|section-lead-title|subpanel-title|chart-card-title|kpi-card-label)(?![\w-])[^"]*"/g;

// Penanda subtitle: kelas turunan sub/desc/note/caption atau paragraf penjelas.
const SUBTITLE =
  /(?:class="[^"]*(?:-sub\b|subtitle|desc\b|desc-|note\b|makna|alasan|caption|chart-card-sub|relation-subtitle|table-subtitle-text|panel-subtitle|hero-chip-sub|exec-section-sub|section-sub|like-metric-sub|region-parent-text|kpi-card-sub|kpi-subtext|kpi-box-sub|exec-stat-note|distinction-kpi-note|fokus-makna-text|fokus-alasan-text|map-subtitle)(?![\w-])[^"]*")|<p\b/;

const WINDOW = 600;

function stripTags(text) {
  return text
    .replace(/<[^>]+>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

/** Inventarisasi heading pada satu file beserta status subtitle-nya. */
function scanFile(file) {
  const source = fs.readFileSync(file, 'utf8');
  const templateStart = source.indexOf('<template>');
  if (templateStart < 0) return [];

  const styleStart = source.indexOf('<style');
  const template = source.slice(templateStart, styleStart < 0 ? undefined : styleStart);
  const found = [];
  let match;

  HEADING.lastIndex = 0;
  while ((match = HEADING.exec(template)) !== null) {
    const start = match.index;
    const lineStart = template.lastIndexOf('\n', start) + 1;
    const lineEnd = template.indexOf('\n', start);
    const line = template.slice(lineStart, lineEnd < 0 ? undefined : lineEnd);

    // Lewati heading yang berada di dalam komentar HTML.
    if (line.trim().startsWith('<!--')) continue;

    const isHeadingTag = /^<h[1-4]/.test(match[0]);
    const close = isHeadingTag ? template.indexOf('</h', start) : -1;
    const textEnd = close > 0 ? close : start + match[0].length;
    const headingText = stripTags(template.slice(start, textEnd));
    const windowText = template.slice(textEnd, textEnd + WINDOW);

    const subtitleMatch = SUBTITLE.exec(windowText);
    const subtitleStart = textEnd + (subtitleMatch ? subtitleMatch.index : 0);
    const subtitleText = subtitleMatch
      ? stripTags(template.slice(subtitleStart, subtitleStart + 400)).slice(0, 400)
      : '';

    found.push({
      file: path.relative(root, file),
      line: source.slice(0, templateStart + start).split('\n').length,
      headingText,
      hasSubtitle: Boolean(subtitleMatch),
      subtitleText,
    });
  }

  return found;
}

const inventory = [...pageFiles.map((f) => path.join(pagesDir, f)), ...componentFiles.map((f) => path.join(componentsDir, f))].flatMap(scanFile);

const targets = inventory.filter((h) => h.headingText || h.hasSubtitle || true);

it('seluruh halaman sasaran tercakup', () => {
  assert.deepStrictEqual(pageFiles, [
    'AnalyticsView.vue',
    'DataSourcesView.vue',
    'ExecutiveSummaryView.vue',
    'FloodRiskView.vue',
    'GeospatialView.vue',
    'HomeView.vue',
    'RainfallView.vue',
  ]);
});

it('seluruh komponen sasaran tercakup', () => {
  for (const name of ['DashboardApp.vue', 'ErrorBoundary.vue', 'PageHero.vue', 'SourceMeta.vue', 'UpdateNewsFeed.vue']) {
    assert.ok(componentFiles.includes(name), `${name} tidak ditemukan.`);
  }
});

it('inventaris judul tidak kosong (regex masih mendeteksi heading)', () => {
  assert.ok(inventory.length >= 70, `Hanya ${inventory.length} heading terdeteksi; inventaris mencurigakan.`);
});

it('setiap judul sasaran memiliki subtitle tepat di bawahnya', () => {
  const missing = targets.filter((h) => !h.hasSubtitle);
  const detail = missing.map((h) => `${h.file}:${h.line} (${h.headingText.slice(0, 60)})`).join('\n');
  assert.strictEqual(missing.length, 0, `\n${detail}`);
});

it('subtitle tidak kosong', () => {
  const empty = targets.filter((h) => h.hasSubtitle && h.subtitleText.replace(/[^\p{L}\p{N}]/gu, '').length < 3);
  const detail = empty.map((h) => `${h.file}:${h.line} (${h.headingText.slice(0, 60)})`).join('\n');
  assert.strictEqual(empty.length, 0, `\n${detail}`);
});

it('subtitle bukan sekadar pengulangan judul', () => {
  const repeats = targets.filter((h) => {
    if (!h.hasSubtitle || h.headingText.length < 10) return false;
    const title = h.headingText.toLowerCase();
    const sub = h.subtitleText.toLowerCase();
    return sub.startsWith(title) && sub.length < title.length * 1.5;
  });
  const detail = repeats.map((h) => `${h.file}:${h.line} (${h.headingText.slice(0, 60)})`).join('\n');
  assert.strictEqual(repeats.length, 0, `\n${detail}`);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  INVENTARIS: ${inventory.length} judul pada ${pageFiles.length} halaman + ${componentFiles.length} komponen`);
console.log(`  HASIL PENGUJIAN SUBTITLE UNIVERSAL: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
