# Fixture Pengujian Deterministik

Direktori ini menyimpan data beku yang dipakai oleh `Database\Seeders\TestingSeeder`.

## Berkas

| Berkas | Isi |
|---|---|
| `testing-dataset.json` | Snapshot baris tabel domain: `dim_kapanewon` (17), `dim_kalurahan` (75), `dim_stasiun` (9), `fact_curah_hujan` (1430), `fact_risiko_banjir` (249), `fact_permukiman_rawan` (828), `fact_curah_hujan_interpolasi` (92), `api_sync_logs` (0). |

## Cara Kerja

1. `phpunit.xml` memaksa `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`.
2. `Tests\TestCase` memakai `RefreshDatabase` dan `TestingSeeder`.
3. Pada test pertama, `migrate:fresh` dijalankan pada database in-memory, lalu `TestingSeeder` memasukkan snapshot JSON.
4. Setiap test dibungkus transaksi dan di-rollback. Database aplikasi tidak pernah dibuka.

`TestingSeeder` menolak berjalan jika `APP_ENV` bukan `testing`, sehingga seeder tidak
dapat dipakai untuk mengisi database pengembangan/produksi secara tidak sengaja.

## Asal Data

Snapshot dibuat sekali dari `database/database.sqlite` (dibaca read-only) pada
2026-12-10. Isinya adalah kondisi dataset yang menjadi acuan test tahap 4–5.
Karena berupa artefak beku, test tidak lagi bergantung pada isi database aplikasi
saat dijalankan.

Regenerasi snapshot (hanya jika dataset acuan berubah dan test sudah disesuaikan):

```powershell
python - <<'PY'
import sqlite3, json
tables = ['dim_kapanewon','dim_kalurahan','dim_stasiun','fact_curah_hujan',
          'fact_risiko_banjir','fact_permukiman_rawan','fact_curah_hujan_interpolasi',
          'api_sync_logs']
con = sqlite3.connect('file:database/database.sqlite?mode=ro', uri=True)
con.row_factory = sqlite3.Row
payload = {'_meta': {'source': 'database/database.sqlite (read-only)'}, 'tables': {}}
for t in tables:
    payload['tables'][t] = [dict(r) for r in con.execute(f'SELECT * FROM "{t}"')]
with open('tests/fixtures/testing-dataset.json', 'w', encoding='utf-8') as f:
    json.dump(payload, f, ensure_ascii=True, separators=(',', ':'))
PY
```

## Ketergantungan Statis Lain

Test integrasi import/sync (`ImportGeospatialCommandTest`, `ImportRainfallCommandTest`,
`Rainfall2026E2eSimulationTest`, `Wfs2026E2eSimulationTest`, dan sejenisnya) memakai
berkas sumber statis di:

- `storage/app/geospatial/`
- `storage/app/rainfall_api_json/`

Berkas tersebut adalah input statis, bukan isi database aplikasi. Berkas itu belum
masuk version control karena berada di bawah `storage/`. Untuk menjalankan seluruh
suite di mesin baru, kedua direktori tersebut harus tersedia (misalnya dipindahkan
ke fixture berversi pada tahap berikutnya).
