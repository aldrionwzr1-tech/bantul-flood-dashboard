<?php

namespace App\Console\Commands;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactCurahHujanInterpolasi;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportGeospatialCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantul:import-geospatial
                            {--dataset=all : Dataset resmi (all, kapanewon, kalurahan, stasiun, risiko, permukiman); interpolasi = opt-in IDW legacy}
                            {--database= : Koneksi database target (misal: pgsql atau default)}
                            {--batch-size=100 : Ukuran batch untuk proses upsert}
                            {--dry-run : Uji pembacaan dan validasi geometri tanpa menulis ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import dataset geospasial lokal resmi (Kapanewon, Kalurahan, Stasiun, Risiko Banjir, Permukiman Rawan) ke database PostgreSQL + PostGIS / SQLite; interpolasi IDW legacy hanya via opsi eksplisit';

    /**
     * Pemetaan 17 Kapanewon Resmi Kabupaten Bantul ke Kode Wilayah BPS/Kemendagri.
     */
    protected const KAPANEWON_MAP = [
        'Srandakan'    => '3402010',
        'Sanden'       => '3402020',
        'Kretek'       => '3402030',
        'Pundong'      => '3402040',
        'Bambanglipuro' => '3402050',
        'Pandak'       => '3402060',
        'Bantul'       => '3402070',
        'Imogiri'      => '3402080',
        'Dlingo'       => '3402090',
        'Pleret'       => '3402100',
        'Piyungan'     => '3402110',
        'Banguntapan'  => '3402120',
        'Sewon'        => '3402130',
        'Kasihan'      => '3402140',
        'Pajangan'     => '3402150',
        'Sedayu'       => '3402160',
        'Jetis'        => '3402170',
    ];

    /**
     * Pemetaan Toponimi Nama Kalurahan Variatif ke Nama Standar.
     */
    protected const TOPONYM_MAP = [
        'karang tengah' => 'Karangtengah',
        'karangtengah'  => 'Karangtengah',
        'sumber agung'  => 'Sumberagung',
        'sumberagung'   => 'Sumberagung',
        'kebon agung'   => 'Kebonagung',
        'kebonagung'    => 'Kebonagung',
    ];

    /**
     * Master 75 Kalurahan Resmi Kabupaten Bantul beserta kode kalurahan & kapanewon.
     */
    protected array $kalurahanMaster = [];

    /**
     * Inisialisasi master data kalurahan.
     */
    public function __construct()
    {
        parent::__construct();
        $this->initKalurahanMaster();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $startTime = microtime(true);
        $dataset = strtolower(trim((string) $this->option('dataset')));
        $isDryRun = (bool) $this->option('dry-run');
        $batchSize = max(10, (int) $this->option('batch-size'));
        $targetConnection = $this->option('database') ?: config('database.default');

        $this->info('================================================================');
        $this->info('  Bantul Flood Intelligence — Import Data Geospasial Lokal');
        $this->info("  Target Database Connection : {$targetConnection}");
        $this->info("  Pilihan Dataset            : {$dataset}");
        if ($isDryRun) {
            $this->warn('  MODE: DRY-RUN — Hanya validasi geometri & parsing, tanpa menulis ke DB.');
        }
        $this->info('================================================================');

        $geospatialDir = storage_path('app/geospatial');
        if (! is_dir($geospatialDir)) {
            $this->error("Direktori geospasial tidak ditemukan: {$geospatialDir}");
            return self::FAILURE;
        }

        $allSuccess = true;

        // 1. DIMENSI: Kapanewon
        if (in_array($dataset, ['all', 'kapanewon'], true)) {
            $ok = $this->importKapanewon($geospatialDir, $targetConnection, $isDryRun, $batchSize);
            $allSuccess = $allSuccess && $ok;
        }

        // 2. DIMENSI: Kalurahan
        if (in_array($dataset, ['all', 'kalurahan'], true)) {
            $ok = $this->importKalurahan($geospatialDir, $targetConnection, $isDryRun, $batchSize);
            $allSuccess = $allSuccess && $ok;
        }

        // 3. DIMENSI: Stasiun
        if (in_array($dataset, ['all', 'stasiun'], true)) {
            $ok = $this->importStasiun($geospatialDir, $targetConnection, $isDryRun, $batchSize);
            $allSuccess = $allSuccess && $ok;
        }

        // 4. FAKTA: Risiko Banjir
        if (in_array($dataset, ['all', 'risiko'], true)) {
            $ok = $this->importRisikoBanjir($geospatialDir, $targetConnection, $isDryRun, $batchSize);
            $allSuccess = $allSuccess && $ok;
        }

        // 5. FAKTA: Permukiman Rawan Banjir
        if (in_array($dataset, ['all', 'permukiman'], true)) {
            $ok = $this->importPermukimanRawan($geospatialDir, $targetConnection, $isDryRun, $batchSize);
            $allSuccess = $allSuccess && $ok;
        }

        // 6. FAKTA: Interpolasi Curah Hujan IDW (opt-in eksplisit; TIDAK termasuk 'all')
        if ($dataset === 'interpolasi') {
            $this->warn('Menjalankan import IDW legacy secara eksplisit (di luar dataset resmi).');
            $ok = $this->importInterpolasi($geospatialDir, $targetConnection, $isDryRun, $batchSize);
            $allSuccess = $allSuccess && $ok;
        }

        $duration = round(microtime(true) - $startTime, 2);
        $this->newLine();
        if ($allSuccess) {
            $this->info("✓ Seluruh dataset geospasial yang dipilih selesai diproses dalam {$duration} detik.");
            return self::SUCCESS;
        }

        $this->error("Terdapat dataset yang mengalami kegagalan proses dalam {$duration} detik.");
        return self::FAILURE;
    }

    /**
     * 1. Impor Batas Administrasi Kapanewon (17 Kapanewon).
     */
    protected function importKapanewon(string $dir, string $connection, bool $isDryRun, int $batchSize): bool
    {
        $file = $dir.'/settlement_kapanewon_2023.geojson';
        $this->info('--- [1/6] Memproses Batas Administrasi Kapanewon (dim_kapanewon) ---');

        if (! file_exists($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");
            return false;
        }

        $json = json_decode(file_get_contents($file), true);
        $features = $json['features'] ?? [];
        $records = [];
        $errors = [];
        $now = now()->toDateTimeString();

        foreach ($features as $idx => $f) {
            $props = $f['properties'] ?? [];
            $geom = $f['geometry'] ?? null;
            $nama = trim($props['wilayah'] ?? $props['namobj'] ?? '');

            $reason = '';
            if (! $this->validateGeometry($geom, 'MultiPolygon', $reason)) {
                $errors[] = "Feature #{$idx} ({$nama}): {$reason}";
                continue;
            }

            $kode = self::KAPANEWON_MAP[$nama] ?? null;
            if (! $kode) {
                $errors[] = "Feature #{$idx} ({$nama}): Kode Kapanewon tidak ditemukan di master data.";
                continue;
            }

            $wkt = $this->geoJsonToWkt($geom, 4326);

            $records[] = [
                'kode_kapanewon'            => $kode,
                'nama_kapanewon'            => $nama,
                'nama_kapanewon_normalisasi' => strtolower($nama),
                'luas_wilayah_ha'           => null,
                'geom'                      => $wkt,
                'created_at'                => $now,
                'updated_at'                => $now,
            ];
        }

        $this->displayDatasetSummary('Kapanewon', count($features), count($records), $errors);

        if ($isDryRun || empty($records)) {
            return count($errors) === 0;
        }

        try {
            DB::connection($connection)->transaction(function () use ($connection, $records, $batchSize) {
                foreach (array_chunk($records, $batchSize) as $chunk) {
                    DimKapanewon::on($connection)->upsert(
                        $chunk,
                        ['kode_kapanewon'],
                        ['nama_kapanewon', 'nama_kapanewon_normalisasi', 'geom', 'updated_at']
                    );
                }
            });
            $this->info("✓ Berhasil menulis ".count($records)." record ke dim_kapanewon.");
            return true;
        } catch (Throwable $e) {
            $this->error("Gagal menulis ke dim_kapanewon: ".$e->getMessage());
            return false;
        }
    }

    /**
     * 2. Impor Batas Administrasi Kalurahan (75 Kalurahan).
     */
    protected function importKalurahan(string $dir, string $connection, bool $isDryRun, int $batchSize): bool
    {
        $file = $dir.'/settlement_kalurahan_2023.geojson';
        $this->info('--- [2/6] Memproses Batas Administrasi Kalurahan (dim_kalurahan) ---');

        if (! file_exists($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");
            return false;
        }

        $json = json_decode(file_get_contents($file), true);
        $features = $json['features'] ?? [];
        $records = [];
        $errors = [];
        $now = now()->toDateTimeString();

        foreach ($features as $idx => $f) {
            $props = $f['properties'] ?? [];
            $geom = $f['geometry'] ?? null;
            $nama = trim($props['wilayah'] ?? $props['namobj'] ?? '');

            $reason = '';
            if (! $this->validateGeometry($geom, 'MultiPolygon', $reason)) {
                $errors[] = "Feature #{$idx} ({$nama}): {$reason}";
                continue;
            }

            $master = $this->kalurahanMaster[$nama] ?? null;
            if (! $master) {
                $errors[] = "Feature #{$idx} ({$nama}): Kalurahan tidak terdaftar di master kalurahan.";
                continue;
            }

            $wkt = $this->geoJsonToWkt($geom, 4326);

            $records[] = [
                'kode_kalurahan'            => $master['kode_kalurahan'],
                'kode_kapanewon'            => $master['kode_kapanewon'],
                'nama_kalurahan'            => $nama,
                'nama_kalurahan_normalisasi' => strtolower($nama),
                'luas_wilayah_ha'           => null,
                'geom'                      => $wkt,
                'created_at'                => $now,
                'updated_at'                => $now,
            ];
        }

        $this->displayDatasetSummary('Kalurahan', count($features), count($records), $errors);

        if ($isDryRun || empty($records)) {
            return count($errors) === 0;
        }

        try {
            DB::connection($connection)->transaction(function () use ($connection, $records, $batchSize) {
                foreach (array_chunk($records, $batchSize) as $chunk) {
                    DimKalurahan::on($connection)->upsert(
                        $chunk,
                        ['kode_kalurahan'],
                        ['kode_kapanewon', 'nama_kalurahan', 'nama_kalurahan_normalisasi', 'geom', 'updated_at']
                    );
                }
            });
            $this->info("✓ Berhasil menulis ".count($records)." record ke dim_kalurahan.");
            return true;
        } catch (Throwable $e) {
            $this->error("Gagal menulis ke dim_kalurahan: ".$e->getMessage());
            return false;
        }
    }

    /**
     * 3. Impor Titik Stasiun Pemantau Curah Hujan (9 Titik Stasiun).
     */
    protected function importStasiun(string $dir, string $connection, bool $isDryRun, int $batchSize): bool
    {
        $file = $dir.'/rainfall_stations.geojson';
        $this->info('--- [3/6] Memproses Titik Stasiun Hujan (dim_stasiun) ---');

        if (! file_exists($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");
            return false;
        }

        $json = json_decode(file_get_contents($file), true);
        $features = $json['features'] ?? [];
        $records = [];
        $errors = [];
        $now = now()->toDateTimeString();

        foreach ($features as $idx => $f) {
            $props = $f['properties'] ?? [];
            $geom = $f['geometry'] ?? null;
            $nama = trim($props['nama_stasiun'] ?? $props['namobj'] ?? '');

            $reason = '';
            if (! $this->validateGeometry($geom, 'Point', $reason)) {
                $errors[] = "Feature #{$idx} ({$nama}): {$reason}";
                continue;
            }

            $lon = (float) $geom['coordinates'][0];
            $lat = (float) $geom['coordinates'][1];
            $wkt = $this->geoJsonToWkt($geom, 4326);

            $records[] = [
                'nama_stasiun'            => $nama,
                'nama_stasiun_normalisasi' => strtolower($nama),
                'objectid'                => isset($props['objectid']) ? (int) $props['objectid'] : null,
                'fcode'                   => $props['fcode'] ?? null,
                'latitude'                => $lat,
                'longitude'               => $lon,
                'geom'                    => $wkt,
                'raw_properties'          => json_encode($props, JSON_UNESCAPED_SLASHES),
                'created_at'              => $now,
                'updated_at'              => $now,
            ];
        }

        $this->displayDatasetSummary('Stasiun Hujan', count($features), count($records), $errors);

        if ($isDryRun || empty($records)) {
            return count($errors) === 0;
        }

        try {
            DB::connection($connection)->transaction(function () use ($connection, $records, $batchSize) {
                foreach (array_chunk($records, $batchSize) as $chunk) {
                    DimStasiun::on($connection)->upsert(
                        $chunk,
                        ['nama_stasiun'],
                        ['nama_stasiun_normalisasi', 'objectid', 'fcode', 'latitude', 'longitude', 'geom', 'raw_properties', 'updated_at']
                    );
                }
            });
            $this->info("✓ Berhasil menulis ".count($records)." record ke dim_stasiun.");

            // Relasikan station_id pada fact_curah_hujan jika ada nama stasiun yang cocok
            $this->linkStationIdsInFactCurahHujan($connection);

            return true;
        } catch (Throwable $e) {
            $this->error("Gagal menulis ke dim_stasiun: ".$e->getMessage());
            return false;
        }
    }

    /**
     * 4. Impor Zona Risiko Banjir (249 Poligon).
     */
    protected function importRisikoBanjir(string $dir, string $connection, bool $isDryRun, int $batchSize): bool
    {
        $file = $dir.'/risk_flood_zones.geojson';
        $this->info('--- [4/6] Memproses Zona Risiko Banjir (fact_risiko_banjir) ---');

        if (! file_exists($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");
            return false;
        }

        $json = json_decode(file_get_contents($file), true);
        $features = $json['features'] ?? [];
        $records = [];
        $errors = [];
        $now = now()->toDateTimeString();

        foreach ($features as $idx => $f) {
            $props = $f['properties'] ?? [];
            $geom = $f['geometry'] ?? null;
            $ogcFid = isset($props['ogc_fid']) ? (int) $props['ogc_fid'] : ($idx + 1);
            $rawDesa = trim($props['desa'] ?? '');
            $rawKec = trim($props['kecamatan'] ?? '');

            $reason = '';
            if (! $this->validateGeometry($geom, 'MultiPolygon', $reason)) {
                $errors[] = "Feature #{$idx} (FID {$ogcFid}): {$reason}";
                continue;
            }

            // Standarisasi Toponimi Kalurahan (e.g. 'Karang Tengah' -> 'Karangtengah')
            $cleanDesaKey = strtolower($rawDesa);
            $stdDesa = self::TOPONYM_MAP[$cleanDesaKey] ?? $rawDesa;

            $kalurahan = $this->kalurahanMaster[$stdDesa] ?? null;
            $kodeKalurahan = $kalurahan['kode_kalurahan'] ?? null;

            $skorTrisk = isset($props['skor_trisk']) ? (int) $props['skor_trisk'] : 1;
            $kategoriRisiko = match ($skorTrisk) {
                1 => 'Rendah',
                2 => 'Sedang',
                3 => 'Tinggi',
                default => 'Sedang',
            };

            $wkt = $this->geoJsonToWkt($geom, 4326);

            $records[] = [
                'ogc_fid'         => $ogcFid,
                'kode_kalurahan'  => $kodeKalurahan,
                'nama_desa'       => $stdDesa,
                'nama_kecamatan'  => $rawKec,
                'trisk'           => (int) ($props['trisk'] ?? 0),
                'skor_trisk'      => $skorTrisk,
                'kategori_risiko' => $kategoriRisiko,
                'ta_ban'          => isset($props['ta_ban']) ? (int) $props['ta_ban'] : null,
                'skorta_ban'      => isset($props['skorta_ban']) ? (int) $props['skorta_ban'] : null,
                'ipt'             => isset($props['ipt']) ? (float) $props['ipt'] : null,
                'skor_ipt'        => isset($props['skor_ipt']) ? (int) $props['skor_ipt'] : null,
                'iker_ban'        => isset($props['iker_ban']) ? (int) $props['iker_ban'] : null,
                'skoriker'        => isset($props['skoriker']) ? (int) $props['skoriker'] : null,
                'geom'            => $wkt,
                'raw_properties'  => json_encode([
                    'luas' => $props['luas'] ?? null,
                    'kelas' => $props['kelas'] ?? null,
                    'desa_asli' => $rawDesa,
                    'tkap' => $props['tkap'] ?? null,
                    'skor_tkap' => $props['skor_tkap'] ?? null,
                ], JSON_UNESCAPED_SLASHES),
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        $this->displayDatasetSummary('Risiko Banjir (249 Poligon)', count($features), count($records), $errors);

        if ($isDryRun || empty($records)) {
            return count($errors) === 0;
        }

        try {
            DB::connection($connection)->transaction(function () use ($connection, $records, $batchSize) {
                foreach (array_chunk($records, $batchSize) as $chunk) {
                    FactRisikoBanjir::on($connection)->upsert(
                        $chunk,
                        ['ogc_fid'],
                        [
                            'kode_kalurahan',
                            'nama_desa',
                            'nama_kecamatan',
                            'trisk',
                            'skor_trisk',
                            'kategori_risiko',
                            'ta_ban',
                            'skorta_ban',
                            'ipt',
                            'skor_ipt',
                            'iker_ban',
                            'skoriker',
                            'geom',
                            'raw_properties',
                            'updated_at',
                        ]
                    );
                }
            });
            $this->info("✓ Berhasil menulis ".count($records)." record ke fact_risiko_banjir.");
            return true;
        } catch (Throwable $e) {
            $this->error("Gagal menulis ke fact_risiko_banjir: ".$e->getMessage());
            return false;
        }
    }

    /**
     * 5. Impor Data Deret Waktu Permukiman Rawan Banjir (2016-2024).
     */
    protected function importPermukimanRawan(string $dir, string $connection, bool $isDryRun, int $batchSize): bool
    {
        $this->info('--- [5/6] Memproses Permukiman Rawan Banjir (fact_permukiman_rawan) ---');
        $years = [2016, 2017, 2018, 2019, 2020, 2021, 2022, 2023, 2024];
        $records = [];
        $errors = [];
        $now = now()->toDateTimeString();

        // 5a. Kapanewon level (17 Kapanewon x 9 thn = 153 baris)
        $kapFile = $dir.'/settlement_kapanewon_2023.geojson';
        if (file_exists($kapFile)) {
            $kapJson = json_decode(file_get_contents($kapFile), true);
            foreach ($kapJson['features'] ?? [] as $f) {
                $props = $f['properties'] ?? [];
                $nama = trim($props['wilayah'] ?? $props['namobj'] ?? '');
                $kode = self::KAPANEWON_MAP[$nama] ?? '3402000';

                foreach ($years as $year) {
                    $key = "tahun_{$year}";
                    $val = isset($props[$key]) && is_numeric($props[$key]) ? (float) $props[$key] : null;

                    $records[] = [
                        'kode_wilayah'             => $kode,
                        'nama_wilayah'             => $nama,
                        'level_wilayah'            => 'KAPANEWON',
                        'tahun'                    => $year,
                        'luas_permukiman_rawan_ha' => $val,
                        'created_at'               => $now,
                        'updated_at'               => $now,
                    ];
                }
            }
        }

        // 5b. Kalurahan level (75 Kalurahan x 9 thn = 675 baris)
        $kalFile = $dir.'/settlement_kalurahan_2023.geojson';
        if (file_exists($kalFile)) {
            $kalJson = json_decode(file_get_contents($kalFile), true);
            foreach ($kalJson['features'] ?? [] as $f) {
                $props = $f['properties'] ?? [];
                $nama = trim($props['wilayah'] ?? $props['namobj'] ?? '');
                $master = $this->kalurahanMaster[$nama] ?? null;
                $kode = $master['kode_kalurahan'] ?? '3402000000';

                foreach ($years as $year) {
                    $key = "tahun_{$year}";
                    $val = isset($props[$key]) && is_numeric($props[$key]) ? (float) $props[$key] : null;

                    $records[] = [
                        'kode_wilayah'             => $kode,
                        'nama_wilayah'             => $nama,
                        'level_wilayah'            => 'KALURAHAN',
                        'tahun'                    => $year,
                        'luas_permukiman_rawan_ha' => $val,
                        'created_at'               => $now,
                        'updated_at'               => $now,
                    ];
                }
            }
        }

        $expectedTotal = (17 * 9) + (75 * 9); // 153 + 675 = 828
        $this->displayDatasetSummary('Permukiman Rawan (2016-2024)', $expectedTotal, count($records), $errors);

        if ($isDryRun || empty($records)) {
            return count($errors) === 0;
        }

        try {
            DB::connection($connection)->transaction(function () use ($connection, $records, $batchSize) {
                foreach (array_chunk($records, $batchSize) as $chunk) {
                    FactPermukimanRawan::on($connection)->upsert(
                        $chunk,
                        ['nama_wilayah', 'level_wilayah', 'tahun'],
                        ['kode_wilayah', 'luas_permukiman_rawan_ha', 'updated_at']
                    );
                }
            });
            $this->info("✓ Berhasil menulis ".count($records)." record ke fact_permukiman_rawan.");
            return true;
        } catch (Throwable $e) {
            $this->error("Gagal menulis ke fact_permukiman_rawan: ".$e->getMessage());
            return false;
        }
    }

    /**
     * 6. Impor Data Estimasi Curah Hujan Spasial IDW (92 Wilayah).
     */
    protected function importInterpolasi(string $dir, string $connection, bool $isDryRun, int $batchSize): bool
    {
        $file = $dir.'/rainfall_area_estimates.json';
        $this->info('--- [6/6] Memproses Estimasi IDW Spasial (fact_curah_hujan_interpolasi) ---');

        if (! file_exists($file)) {
            $this->error("Berkas tidak ditemukan: {$file}");
            return false;
        }

        $items = json_decode(file_get_contents($file), true);
        if (! is_array($items)) {
            $this->error("Format JSON pada {$file} tidak valid.");
            return false;
        }

        $records = [];
        $errors = [];
        $now = now()->toDateTimeString();

        foreach ($items as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $wilayah = trim((string) ($item['wilayah'] ?? ''));
            $tingkat = strtoupper(trim((string) ($item['tingkat_wilayah'] ?? 'KALURAHAN')));
            $tahun = (int) ($item['tahun'] ?? 2025);
            $curahHujan = (float) ($item['curah_hujan_estimasi_mm'] ?? 0);
            $jarak = isset($item['jarak_stasiun_terdekat_km']) && is_numeric($item['jarak_stasiun_terdekat_km'])
                ? (float) $item['jarak_stasiun_terdekat_km']
                : null;

            if ($wilayah === '') {
                $errors[] = "Item #{$idx}: Nama wilayah kosong.";
                continue;
            }

            $records[] = [
                'tingkat_wilayah'           => $tingkat,
                'wilayah'                   => $wilayah,
                'kecamatan'                 => ! empty($item['kecamatan']) ? trim($item['kecamatan']) : null,
                'tahun'                     => $tahun,
                'curah_hujan_estimasi_mm'   => $curahHujan,
                'jarak_stasiun_terdekat_km' => $jarak,
                'jumlah_stasiun_pengamat'   => (int) ($item['jumlah_lokasi_stasiun'] ?? 9),
                'metode_estimasi'           => (string) ($item['metode_estimasi'] ?? 'IDW_POWER_2_TITIK_REPRESENTATIF'),
                'status_estimasi'           => (string) ($item['status_estimasi'] ?? 'ESTIMASI_SPASIAL_TIDAK_RESMI'),
                'generated_at'              => ! empty($item['generated_at']) ? date('Y-m-d H:i:s', strtotime($item['generated_at'])) : null,
                'created_at'                => $now,
                'updated_at'                => $now,
            ];
        }

        $this->displayDatasetSummary('Interpolasi Curah Hujan IDW', count($items), count($records), $errors);

        if ($isDryRun || empty($records)) {
            return count($errors) === 0;
        }

        try {
            DB::connection($connection)->transaction(function () use ($connection, $records, $batchSize) {
                foreach (array_chunk($records, $batchSize) as $chunk) {
                    FactCurahHujanInterpolasi::on($connection)->upsert(
                        $chunk,
                        ['wilayah', 'tingkat_wilayah', 'tahun'],
                        [
                            'kecamatan',
                            'curah_hujan_estimasi_mm',
                            'jarak_stasiun_terdekat_km',
                            'jumlah_stasiun_pengamat',
                            'metode_estimasi',
                            'status_estimasi',
                            'generated_at',
                            'updated_at',
                        ]
                    );
                }
            });
            $this->info("✓ Berhasil menulis ".count($records)." record ke fact_curah_hujan_interpolasi.");
            return true;
        } catch (Throwable $e) {
            $this->error("Gagal menulis ke fact_curah_hujan_interpolasi: ".$e->getMessage());
            return false;
        }
    }

    /**
     * Memperbarui relasi station_id pada fact_curah_hujan berdasarkan stasiun yang tersimpan.
     */
    protected function linkStationIdsInFactCurahHujan(string $connection): void
    {
        try {
            $stasiuns = DimStasiun::on($connection)->get(['station_id', 'nama_stasiun']);
            $linked = 0;

            foreach ($stasiuns as $st) {
                $count = FactCurahHujan::on($connection)
                    ->whereNull('station_id')
                    ->where('nama_indikator', 'LIKE', '%'.$st->nama_stasiun.'%')
                    ->update(['station_id' => $st->station_id]);

                $linked += $count;
            }

            if ($linked > 0) {
                $this->info("✓ Berhasil menghubungkan {$linked} baris fact_curah_hujan dengan station_id terdaftar.");
            }
        } catch (Throwable $e) {
            $this->warn("Perhatian saat relasi station_id: ".$e->getMessage());
        }
    }

    /**
     * Validasi struktur geometri GeoJSON, batas koordinat, dan keterikatan ring.
     */
    protected function validateGeometry(?array $geom, string $expectedType, string &$reason): bool
    {
        if (! $geom || ! is_array($geom)) {
            $reason = 'Objek geometri kosong atau tidak berbentuk array.';
            return false;
        }

        $type = $geom['type'] ?? '';
        $coords = $geom['coordinates'] ?? null;

        if (! is_array($coords) || empty($coords)) {
            $reason = "Koordinat geometri hilang atau kosong untuk tipe '{$type}'.";
            return false;
        }

        if ($type === 'Point') {
            if ($expectedType !== 'Point') {
                $reason = "Diharapkan tipe {$expectedType}, tetapi ditemukan Point.";
                return false;
            }
            if (count($coords) < 2 || ! is_numeric($coords[0]) || ! is_numeric($coords[1])) {
                $reason = 'Koordinat Point tidak valid (harus berupa [lon, lat] numerik).';
                return false;
            }
            // Batas koordinat regional Bantul / DIY (WGS 84)
            if ($coords[0] < 110.0 || $coords[0] > 111.0 || $coords[1] < -8.5 || $coords[1] > -7.5) {
                $reason = "Koordinat titik [{$coords[0]}, {$coords[1]}] berada di luar batas wilayah Bantul.";
                return false;
            }
            return true;
        }

        if ($type === 'Polygon' || $type === 'MultiPolygon') {
            $polygons = $type === 'Polygon' ? [$coords] : $coords;

            foreach ($polygons as $polyIdx => $rings) {
                if (! is_array($rings) || empty($rings)) {
                    $reason = "Poligon #{$polyIdx} tidak memiliki linear ring.";
                    return false;
                }

                foreach ($rings as $ringIdx => $ring) {
                    if (! is_array($ring) || count($ring) < 4) {
                        $reason = "Ring #{$ringIdx} pada poligon #{$polyIdx} memiliki kurang dari 4 titik.";
                        return false;
                    }

                    $first = reset($ring);
                    $last = end($ring);

                    // Pastikan ring tertutup (titik pertama = titik terakhir)
                    if (abs($first[0] - $last[0]) > 0.000001 || abs($first[1] - $last[1]) > 0.000001) {
                        $reason = "Linear ring tidak tertutup: start [{$first[0]}, {$first[1]}] != end [{$last[0]}, {$last[1]}].";
                        return false;
                    }
                }
            }

            return true;
        }

        $reason = "Tipe geometri tidak didukung: {$type}.";
        return false;
    }

    /**
     * Konversi struktur koordinat GeoJSON ke format PostGIS EWKT (SRID=4326).
     */
    protected function geoJsonToWkt(array $geom, int $srid = 4326): string
    {
        $type = $geom['type'] ?? '';
        $coords = $geom['coordinates'] ?? [];

        if ($type === 'Point') {
            return "SRID={$srid};POINT({$coords[0]} {$coords[1]})";
        }

        if ($type === 'Polygon') {
            $rings = [];
            foreach ($coords as $ring) {
                $pts = array_map(fn ($p) => "{$p[0]} {$p[1]}", $ring);
                $rings[] = '('.implode(', ', $pts).')';
            }
            return "SRID={$srid};MULTIPOLYGON((".implode(', ', $rings).'))';
        }

        if ($type === 'MultiPolygon') {
            $polys = [];
            foreach ($coords as $poly) {
                $rings = [];
                foreach ($poly as $ring) {
                    $pts = array_map(fn ($p) => "{$p[0]} {$p[1]}", $ring);
                    $rings[] = '('.implode(', ', $pts).')';
                }
                $polys[] = '('.implode(', ', $rings).')';
            }
            return "SRID={$srid};MULTIPOLYGON(".implode(', ', $polys).')';
        }

        return '';
    }

    /**
     * Tampilkan tabel ringkasan hasil parsing & validasi dataset.
     */
    protected function displayDatasetSummary(string $datasetName, int $sourceCount, int $validCount, array $errors): void
    {
        $statusText = count($errors) === 0 ? '<info>VALID</info>' : '<fg=yellow>WARNING ('.count($errors).' Gagal)</>';
        $this->table(
            ['Dataset', 'Record Sumber', 'Geometri Valid', 'Status'],
            [
                [$datasetName, $sourceCount, $validCount, $statusText],
            ]
        );

        if (! empty($errors)) {
            $this->warn('Perincian Catatan Validasi:');
            foreach (array_slice($errors, 0, 5) as $err) {
                $this->line("  • {$err}");
            }
            if (count($errors) > 5) {
                $this->line('  • ... dan '.(count($errors) - 5).' catatan lainnya.');
            }
        }
    }

    /**
     * Inisialisasi data referensi 75 Kalurahan resmi Kabupaten Bantul.
     */
    protected function initKalurahanMaster(): void
    {
        $this->kalurahanMaster = [
            'Argodadi'      => ['kode_kalurahan' => '3402160001', 'kode_kapanewon' => '3402160'],
            'Argomulyo'     => ['kode_kalurahan' => '3402160004', 'kode_kapanewon' => '3402160'],
            'Argorejo'      => ['kode_kalurahan' => '3402160002', 'kode_kapanewon' => '3402160'],
            'Argosari'      => ['kode_kalurahan' => '3402160003', 'kode_kapanewon' => '3402160'],
            'Bangunharjo'   => ['kode_kalurahan' => '3402130003', 'kode_kapanewon' => '3402130'],
            'Bangunjiwo'    => ['kode_kalurahan' => '3402140001', 'kode_kapanewon' => '3402140'],
            'Banguntapan'   => ['kode_kalurahan' => '3402120008', 'kode_kapanewon' => '3402120'],
            'Bantul'        => ['kode_kalurahan' => '3402070003', 'kode_kapanewon' => '3402070'],
            'Baturetno'     => ['kode_kalurahan' => '3402120007', 'kode_kapanewon' => '3402120'],
            'Bawuran'       => ['kode_kalurahan' => '3402100004', 'kode_kapanewon' => '3402100'],
            'Canden'        => ['kode_kalurahan' => '3402170004', 'kode_kapanewon' => '3402170'],
            'Caturharjo'    => ['kode_kalurahan' => '3402060001', 'kode_kapanewon' => '3402060'],
            'Dlingo'        => ['kode_kalurahan' => '3402090003', 'kode_kapanewon' => '3402090'],
            'Donotirto'     => ['kode_kalurahan' => '3402030001', 'kode_kapanewon' => '3402030'],
            'Gadingharjo'   => ['kode_kalurahan' => '3402020002', 'kode_kapanewon' => '3402020'],
            'Gadingsari'    => ['kode_kalurahan' => '3402020001', 'kode_kapanewon' => '3402020'],
            'Gilangharjo'   => ['kode_kalurahan' => '3402060003', 'kode_kapanewon' => '3402060'],
            'Girirejo'      => ['kode_kalurahan' => '3402080001', 'kode_kapanewon' => '3402080'],
            'Guwosari'      => ['kode_kalurahan' => '3402150001', 'kode_kapanewon' => '3402150'],
            'Imogiri'       => ['kode_kalurahan' => '3402080003', 'kode_kapanewon' => '3402080'],
            'Jagalan'       => ['kode_kalurahan' => '3402120002', 'kode_kapanewon' => '3402120'],
            'Jambidan'      => ['kode_kalurahan' => '3402120005', 'kode_kapanewon' => '3402120'],
            'Jatimulyo'     => ['kode_kalurahan' => '3402090001', 'kode_kapanewon' => '3402090'],
            'Karangtalun'   => ['kode_kalurahan' => '3402080004', 'kode_kapanewon' => '3402080'],
            'Karangtengah'  => ['kode_kalurahan' => '3402080005', 'kode_kapanewon' => '3402080'],
            'Kebonagung'    => ['kode_kalurahan' => '3402080007', 'kode_kapanewon' => '3402080'],
            'Mangunan'      => ['kode_kalurahan' => '3402090006', 'kode_kapanewon' => '3402090'],
            'Mulyodadi'     => ['kode_kalurahan' => '3402050002', 'kode_kapanewon' => '3402050'],
            'Muntuk'        => ['kode_kalurahan' => '3402090004', 'kode_kapanewon' => '3402090'],
            'Murtigading'   => ['kode_kalurahan' => '3402020004', 'kode_kapanewon' => '3402020'],
            'Ngestiharjo'   => ['kode_kalurahan' => '3402140003', 'kode_kapanewon' => '3402140'],
            'Palbapang'     => ['kode_kalurahan' => '3402070002', 'kode_kapanewon' => '3402070'],
            'Panggungharjo' => ['kode_kalurahan' => '3402130004', 'kode_kapanewon' => '3402130'],
            'Panjangrejo'   => ['kode_kalurahan' => '3402040002', 'kode_kapanewon' => '3402040'],
            'Parangtritis'  => ['kode_kalurahan' => '3402030002', 'kode_kapanewon' => '3402030'],
            'Patalan'       => ['kode_kalurahan' => '3402170001', 'kode_kapanewon' => '3402170'],
            'Pendowoharjo'  => ['kode_kalurahan' => '3402130001', 'kode_kapanewon' => '3402130'],
            'Pleret'        => ['kode_kalurahan' => '3402100003', 'kode_kapanewon' => '3402100'],
            'Poncosari'     => ['kode_kalurahan' => '3402010001', 'kode_kapanewon' => '3402010'],
            'Potorono'      => ['kode_kalurahan' => '3402120006', 'kode_kapanewon' => '3402120'],
            'Ringinharjo'   => ['kode_kalurahan' => '3402070001', 'kode_kapanewon' => '3402070'],
            'Sabdodadi'     => ['kode_kalurahan' => '3402070005', 'kode_kapanewon' => '3402070'],
            'Segoroyoso'    => ['kode_kalurahan' => '3402100002', 'kode_kapanewon' => '3402100'],
            'Seloharjo'     => ['kode_kalurahan' => '3402040001', 'kode_kapanewon' => '3402040'],
            'Selopamioro'   => ['kode_kalurahan' => '3402080008', 'kode_kapanewon' => '3402080'],
            'Sendangsari'   => ['kode_kalurahan' => '3402150002', 'kode_kapanewon' => '3402150'],
            'Sidomulyo'     => ['kode_kalurahan' => '3402050001', 'kode_kapanewon' => '3402050'],
            'Singosaren'    => ['kode_kalurahan' => '3402120003', 'kode_kapanewon' => '3402120'],
            'Sitimulyo'     => ['kode_kalurahan' => '3402110001', 'kode_kapanewon' => '3402110'],
            'Srigading'     => ['kode_kalurahan' => '3402020003', 'kode_kapanewon' => '3402020'],
            'Srihardono'    => ['kode_kalurahan' => '3402040003', 'kode_kapanewon' => '3402040'],
            'Sriharjo'      => ['kode_kalurahan' => '3402080006', 'kode_kapanewon' => '3402080'],
            'Srimartani'    => ['kode_kalurahan' => '3402110003', 'kode_kapanewon' => '3402110'],
            'Srimulyo'      => ['kode_kalurahan' => '3402110002', 'kode_kapanewon' => '3402110'],
            'Sumberagung'   => ['kode_kalurahan' => '3402170002', 'kode_kapanewon' => '3402170'],
            'Sumbermulyo'   => ['kode_kalurahan' => '3402050003', 'kode_kapanewon' => '3402050'],
            'Tamanan'       => ['kode_kalurahan' => '3402120001', 'kode_kapanewon' => '3402120'],
            'Tamantirto'    => ['kode_kalurahan' => '3402140004', 'kode_kapanewon' => '3402140'],
            'Temuwuh'       => ['kode_kalurahan' => '3402090005', 'kode_kapanewon' => '3402090'],
            'Terong'        => ['kode_kalurahan' => '3402090002', 'kode_kapanewon' => '3402090'],
            'Timbulharjo'   => ['kode_kalurahan' => '3402130002', 'kode_kapanewon' => '3402130'],
            'Tirtohargo'    => ['kode_kalurahan' => '3402030003', 'kode_kapanewon' => '3402030'],
            'Tirtomulyo'    => ['kode_kalurahan' => '3402030005', 'kode_kapanewon' => '3402030'],
            'Tirtonirmolo'  => ['kode_kalurahan' => '3402140002', 'kode_kapanewon' => '3402140'],
            'Tirtosari'     => ['kode_kalurahan' => '3402030004', 'kode_kapanewon' => '3402030'],
            'Triharjo'      => ['kode_kalurahan' => '3402060002', 'kode_kapanewon' => '3402060'],
            'Trimulyo'      => ['kode_kalurahan' => '3402170003', 'kode_kapanewon' => '3402170'],
            'Trimurti'      => ['kode_kalurahan' => '3402010002', 'kode_kapanewon' => '3402010'],
            'Trirenggo'     => ['kode_kalurahan' => '3402070004', 'kode_kapanewon' => '3402070'],
            'Triwidadi'     => ['kode_kalurahan' => '3402150003', 'kode_kapanewon' => '3402150'],
            'Wijirejo'      => ['kode_kalurahan' => '3402060004', 'kode_kapanewon' => '3402060'],
            'Wirokerten'    => ['kode_kalurahan' => '3402120004', 'kode_kapanewon' => '3402120'],
            'Wonokromo'     => ['kode_kalurahan' => '3402100005', 'kode_kapanewon' => '3402100'],
            'Wonolelo'      => ['kode_kalurahan' => '3402100001', 'kode_kapanewon' => '3402100'],
            'Wukirsari'     => ['kode_kalurahan' => '3402080002', 'kode_kapanewon' => '3402080'],
        ];
    }
}

