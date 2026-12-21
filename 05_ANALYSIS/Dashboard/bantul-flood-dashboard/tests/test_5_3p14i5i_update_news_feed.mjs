/**
 * test_5_3p14i5i_update_news_feed.mjs
 * Regresi Tahap P14I.5I: feed berita pembaruan pada Ringkasan Eksekutif.
 */

import assert from 'node:assert';
import {
  formatWibTimestamp,
  getNewsSourceBadges,
  hasMoreNews,
  mapNewsStatus,
  mergeNewsItems,
  shouldShowNewsSection,
  summarizeNewsDetails
} from '../resources/js/utils/updateNews.js';
import { fetchUpdateNews } from '../resources/js/services/dashboardApi.js';
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Update News Feed (Tahap P14I.5I)');
console.log('══════════════════════════════════════════════════════════════════\n');

const tests = [];
let passed = 0;
let failed = 0;

function it(name, fn) {
  tests.push({ name, fn });
}

async function withFetch(mock, fn) {
  const original = global.fetch;
  global.fetch = mock;
  try {
    return await fn();
  } finally {
    global.fetch = original;
  }
}

it('format waktu selalu Asia/Jakarta (WIB)', () => {
  const fromOffset = formatWibTimestamp('2026-12-11T10:51:49+07:00');
  const fromUtc = formatWibTimestamp('2026-12-11T03:51:49Z');

  assert.strictEqual(fromOffset, fromUtc);
  assert.ok(fromOffset.includes('WIB'));
  assert.ok(fromOffset.includes('2026'));
  assert.strictEqual(formatWibTimestamp(null), '');
  assert.strictEqual(formatWibTimestamp('bukan-tanggal'), '');
});

it('badge sumber hanya dari penanda yang benar', () => {
  assert.deepStrictEqual(
    getNewsSourceBadges({ rainfall_changed: true, wfs_changed: false, idw_changed: true }),
    ['Curah Hujan']
  );
  assert.deepStrictEqual(getNewsSourceBadges({}), []);
});

it('status SUCCESS dan PARTIAL dipetakan tanpa label kelengkapan tahun', () => {
  const success = mapNewsStatus({ status: 'SUCCESS' });
  const partial = mapNewsStatus({ status: 'PARTIAL' });

  assert.strictEqual(success.label, 'Berhasil');
  assert.strictEqual(partial.label, 'Sebagian sumber');
  assert.ok(! success.label.includes('PARTIAL'));
  assert.ok(! partial.label.includes('FULL'));
});

it('rincian perubahan diringkas dengan aman', () => {
  const details = summarizeNewsDetails({
    details: {
      rainfall: { count: 2 },
      wfs: { total: 3 },
      idw: { changed: true, baris_baru: 1, baris_berubah: 2, baris_hilang: 0 }
    }
  });

  assert.strictEqual(details.length, 2);
  assert.ok(details[0].includes('2'));
  assert.ok(details[1].includes('3'));
  assert.ok(! details.some((d) => d.toLowerCase().includes('idw')));
  assert.deepStrictEqual(summarizeNewsDetails({ details: {} }), []);
});

it('merge berita: dedupe berdasarkan id dan terbaru lebih dahulu', () => {
  const merged = mergeNewsItems(
    [
      { id: 1, completed_at: '2026-12-10T00:00:00+07:00' },
      { id: 2, completed_at: '2026-12-11T00:00:00+07:00' }
    ],
    [
      { id: 1, completed_at: '2026-12-10T00:00:00+07:00', title: 'versi baru' },
      { id: 3, completed_at: '2026-12-12T00:00:00+07:00' }
    ]
  );

  assert.deepStrictEqual(merged.map((item) => item.id), [3, 2, 1]);
  assert.strictEqual(merged.find((item) => item.id === 1).title, 'versi baru');
});

it('pagination: hasMore dihitung dari total', () => {
  assert.strictEqual(hasMoreNews([{ id: 1 }], 3), true);
  assert.strictEqual(hasMoreNews([{ id: 1 }, { id: 2 }, { id: 3 }], 3), false);
});

it('section disembunyikan saat kosong dan tampil saat loading/error', () => {
  assert.strictEqual(shouldShowNewsSection({ items: [] }), false);
  assert.strictEqual(shouldShowNewsSection({ items: [], loading: true }), true);
  assert.strictEqual(shouldShowNewsSection({ items: [], error: 'x' }), true);
  assert.strictEqual(shouldShowNewsSection({ items: [{ id: 1 }] }), true);
});

it('fetchUpdateNews mengirim limit/offset dan mengembalikan JSON', async () => {
  let captured = '';
  await withFetch(
    async (url) => {
      captured = String(url);
      return { ok: true, json: async () => ({ data: [{ id: 1 }], total: 1 }) };
    },
    async () => {
      const res = await fetchUpdateNews({ limit: 5, offset: 10 });
      assert.strictEqual(res.total, 1);
    }
  );

  assert.ok(captured.includes('/api/update-news?'));
  assert.ok(captured.includes('limit=5'));
  assert.ok(captured.includes('offset=10'));
});

it('fetchUpdateNews melempar error HTTP terstruktur', async () => {
  await withFetch(
    async () => ({ ok: false, status: 500 }),
    async () => {
      await assert.rejects(() => fetchUpdateNews(), (err) => err.status === 500);
    }
  );
});

it('dataRevision bertambah setelah loadDashboard (pemicu refresh feed)', async () => {
  const { dataRevision, loadDashboard } = useDashboardData();
  const before = dataRevision.value;

  await withFetch(
    async () => ({
      ok: true,
      status: 200,
      json: async () => ({ sources: {}, analytics: {}, meta: {}, geospatial: {}, limitations: {}, stage6Quality: [] })
    }),
    async () => {
      await loadDashboard();
    }
  );

  assert.strictEqual(dataRevision.value, before + 1);
});

for (const test of tests) {
  try {
    await test.fn();
    console.log(`  ✅ PASS  ${test.name}`);
    passed++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${test.name}:`, err.message);
    failed++;
  }
}

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN NEWS FEED: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
