<?php

namespace App\Services;

use App\Models\FactCurahHujanInterpolasi;
use Illuminate\Support\Facades\Log;
use Throwable;

class RainfallInterpolationService
{
    protected RainfallDataService $rainfallDataService;
    protected RainfallStationService $rainfallStationService;
    protected VulnerableSettlementService $settlementService;
    protected string $geospatialDir;

    public function __construct(
        ?RainfallDataService $rainfallDataService = null,
        ?RainfallStationService $rainfallStationService = null,
        ?VulnerableSettlementService $settlementService = null,
        ?string $geospatialDir = null
    ) {
        $this->rainfallDataService = $rainfallDataService ?? app(RainfallDataService::class);
        $this->rainfallStationService = $rainfallStationService ?? app(RainfallStationService::class);
        $this->settlementService = $settlementService ?? app(VulnerableSettlementService::class);
        $this->geospatialDir = $geospatialDir ?? storage_path('app/geospatial');
    }

    /**
     * Menjalankan proses interpolasi spasial curah hujan IDW Power 2.
     *
     * @param int|null $targetYear Tahun referensi (default: tahun observasi valid terbaru)
     * @return array{
     *   success: bool,
     *   message: string,
     *   year: int|null,
     *   station_count: int,
     *   kalurahan_count: int,
     *   kapanewon_count: int,
     *   generated_at: string
     * }
     */
    public function generateInterpolation(?int $targetYear = null): array
    {
        $generatedAt = now()->toIso8601String();

        // 1. Dapatkan daftar stasiun dengan koordinat EPSG:4326
        $stationsTabular = $this->rainfallStationService->getStationsTabular();
        if (empty($stationsTabular)) {
            return [
                'success' => false,
                'message' => 'Data layer stasiun hujan tidak tersedia untuk kalkulasi interpolasi.',
                'year' => $targetYear,
                'station_count' => 0,
                'kalurahan_count' => 0,
                'kapanewon_count' => 0,
                'generated_at' => $generatedAt,
            ];
        }

        // Petakan koordinat stasiun berdasar normalized keyword
        $stationCoords = [];
        foreach ($stationsTabular as $st) {
            $name = (string) ($st['nama_stasiun'] ?? $st['namobj'] ?? '');
            $lng = (float) ($st['longitude'] ?? 0.0);
            $lat = (float) ($st['latitude'] ?? 0.0);
            if ($lng !== 0.0 && $lat !== 0.0) {
                $stationCoords[$name] = ['lng' => $lng, 'lat' => $lat];
            }
        }

        // 2. Dapatkan rekaman curah hujan tahunan per stasiun
        $records = $this->rainfallDataService->getRainfallRecords();
        if (empty($records)) {
            return [
                'success' => false,
                'message' => 'Data observasi curah hujan tidak tersedia untuk kalkulasi interpolasi.',
                'year' => $targetYear,
                'station_count' => 0,
                'kalurahan_count' => 0,
                'kapanewon_count' => 0,
                'generated_at' => $generatedAt,
            ];
        }

        // Temukan tahun yang tersedia dan bedakan tahun penuh (12 bulan valid) vs tahun berjalan parsial
        $annualStationsByYear = [];
        $monthsByYearStation = [];
        foreach ($records as $r) {
            $y = (int) ($r['tahun'] ?? 0);
            $val = $r['curah_hujan_mm'] ?? null;
            $statusLower = strtolower(trim((string) ($r['status_data'] ?? '')));
            if ($y < 2000 || $statusLower === 'tidakada' || $val === null || ! is_numeric($val)) {
                continue;
            }
            $rawId = trim((string) ($r['base_id_data'] ?? $r['id_data'] ?? ''));
            $stName = trim((string) ($r['nama_stasiun'] ?? ''));
            $identity = $this->rainfallDataService->resolveIndicatorIdentity($rawId !== '' ? $rawId : null, $stName);
            if ($identity === null || empty($identity['is_spatial_station']) || empty($identity['spatial_station_name'])) {
                continue;
            }
            $stKey = (string) $identity['spatial_station_name'];
            if (! isset($stationCoords[$stKey])) {
                continue;
            }

            $period = strtoupper(trim((string) ($r['jenis_periode'] ?? '')));
            if ($period === 'TAHUNAN') {
                $annualStationsByYear[$y][$stKey] = true;
            } elseif ($period === 'BULANAN') {
                $bulan = (int) ($r['bulan'] ?? 0);
                if ($bulan >= 1 && $bulan <= 12) {
                    $monthsByYearStation[$y][$stKey][$bulan] = (float) $val;
                }
            }
        }

        $allCandidateYears = array_unique(array_merge(
            array_keys($annualStationsByYear),
            array_keys($monthsByYearStation)
        ));
        sort($allCandidateYears);

        $fullYears = [];
        $partialYears = [];
        foreach ($allCandidateYears as $y) {
            $stationsMonths = $monthsByYearStation[$y] ?? [];
            $fullMonthStationCount = 0;
            foreach ($stationsMonths as $months) {
                if (count($months) === 12) {
                    $fullMonthStationCount++;
                }
            }

            $annualStationCount = count($annualStationsByYear[$y] ?? []);
            if ($fullMonthStationCount >= 3 || (empty($stationsMonths) && $annualStationCount >= 3)) {
                $fullYears[] = $y;
            } elseif (! empty($stationsMonths) || $annualStationCount > 0) {
                $partialYears[] = $y;
            }
        }

        if (empty($fullYears) && empty($partialYears)) {
            return [
                'success' => false,
                'message' => 'Tidak ditemukan tahun dengan data curah hujan valid.',
                'year' => $targetYear,
                'year_completeness' => null,
                'is_partial' => false,
                'partial_year' => null,
                'partial_status' => null,
                'station_count' => 0,
                'kalurahan_count' => 0,
                'kapanewon_count' => 0,
                'generated_at' => $generatedAt,
            ];
        }

        // Prioritas tahun penuh; tahun parsial tidak menggantikan IDW tahunan penuh utama
        $latestPartialYear = ! empty($partialYears) ? max($partialYears) : null;
        if ($targetYear === null) {
            if (! empty($fullYears)) {
                $targetYear = max($fullYears);
            } else {
                $targetYear = $latestPartialYear;
            }
        } elseif (! in_array($targetYear, $fullYears, true) && ! in_array($targetYear, $partialYears, true)) {
            $targetYear = ! empty($fullYears) ? max($fullYears) : $latestPartialYear;
        }

        $selectedIsPartial = in_array($targetYear, $partialYears, true) && ! in_array($targetYear, $fullYears, true);
        $yearCompleteness = $selectedIsPartial ? 'PARTIAL' : 'FULL';
        $newerPartialYear = ($latestPartialYear !== null && $latestPartialYear > $targetYear)
            ? $latestPartialYear
            : ($selectedIsPartial ? $targetYear : null);

        // Hitung nilai curah hujan TAHUNAN per stasiun untuk tahun target (tanpa mencampur record BULANAN)
        $activeStations = $this->resolveAnnualStationValues($records, $targetYear, $stationCoords);

        // Syarat Quality Gate interpolasi: minimal 3 stasiun memiliki data
        if (count($activeStations) < 3) {
            Log::channel('satu_data_sync')->warning(
                "Interpolasi curah hujan dibatalkan untuk tahun {$targetYear}: stasiun aktif kurang dari 3 titik (ditemukan: ".count($activeStations).').'
            );

            return [
                'success' => false,
                'message' => "Jumlah stasiun dengan data valid untuk tahun {$targetYear} kurang dari 3 titik (ditemukan: ".count($activeStations).'). Minimal dibutuhkan 3 stasiun untuk kalkulasi IDW.',
                'year' => $targetYear,
                'station_count' => count($activeStations),
                'kalurahan_count' => 0,
                'kapanewon_count' => 0,
                'generated_at' => $generatedAt,
            ];
        }

        // 3. Muat Poligon Kalurahan dan Kapanewon
        $kalurahanGeo = $this->settlementService->getKalurahanGeoJson();
        $kapanewonGeo = $this->settlementService->getKapanewonGeoJson();

        $kalurahanFeatures = $kalurahanGeo['features'] ?? [];
        $kapanewonFeatures = $kapanewonGeo['features'] ?? [];

        // 4. Hitung Estimasi IDW untuk Kalurahan & Kapanewon
        $estimates = [];
        $kalurahanInterpolatedFeatures = [];

        // A. Kalurahan (75 wilayah)
        foreach ($kalurahanFeatures as $feature) {
            $props = $feature['properties'] ?? [];
            $name = (string) ($props['wilayah'] ?? $props['desa'] ?? $props['kalurahan'] ?? '');
            $kecamatan = (string) ($props['kecamatan'] ?? $props['kapanewon'] ?? '');
            $geometry = $feature['geometry'] ?? null;

            $centroid = $this->computeCentroid($geometry);
            $idwResult = $this->calculateIdw($centroid['lng'], $centroid['lat'], $activeStations);

            $estMm = round($idwResult['estimate_mm'], 2);
            $nearestKm = round($idwResult['nearest_km'], 2);

            $category = $this->categorizeRainfall($estMm);

            $estimates[] = [
                'tingkat_wilayah' => 'KALURAHAN',
                'wilayah' => $name,
                'kecamatan' => $kecamatan,
                'tahun' => (string) $targetYear,
                'curah_hujan_estimasi_mm' => (string) $estMm,
                'jumlah_lokasi_stasiun' => (string) count($activeStations),
                'jumlah_seri_sumber' => (string) count($activeStations),
                'jarak_stasiun_terdekat_km' => (string) $nearestKm,
                'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
                'metode_geometri_wilayah' => 'TITIK_REPRESENTATIF_POLIGON_KALURAHAN',
                'status_estimasi' => $selectedIsPartial ? 'ESTIMASI_SPASIAL_PARSIAL' : 'ESTIMASI_SPASIAL_TIDAK_RESMI',
                'disclaimer' => 'Data estimasi spasial ini merupakan hasil kalkulasi IDW dan bukan merupakan observasi stasiun cuaca resmi.',
                'generated_at' => $generatedAt,
            ];

            // GeoJSON layer feature
            $outFeature = $feature;
            $outFeature['properties'] = array_merge($props, [
                'wilayah' => $name,
                'kalurahan' => $name,
                'kecamatan' => $kecamatan,
                'curah_hujan_mm' => $estMm,
                'kategori_curah_hujan' => $category,
                'jarak_stasiun_km' => $nearestKm,
                'tahun' => (int) $targetYear,
                'status_data' => $selectedIsPartial ? 'PARTIAL' : 'ESTIMASI_SPASIAL_TIDAK_RESMI',
                'sumber' => 'Interpolasi IDW Stasiun Pemantau (API Satu Data Bantul)',
                'metode' => 'IDW Interpolation dari '.count($activeStations).' Stasiun Terpetakan',
                'disclaimer' => 'Estimasi spasial, bukan observasi resmi stasiun',
                'crs' => 'EPSG:4326',
                'generated_at' => $generatedAt,
            ]);
            $kalurahanInterpolatedFeatures[] = $outFeature;
        }

        // B. Kapanewon (17 wilayah)
        foreach ($kapanewonFeatures as $feature) {
            $props = $feature['properties'] ?? [];
            $name = (string) ($props['wilayah'] ?? $props['kapanewon'] ?? $props['kecamatan'] ?? '');
            $geometry = $feature['geometry'] ?? null;

            $centroid = $this->computeCentroid($geometry);
            $idwResult = $this->calculateIdw($centroid['lng'], $centroid['lat'], $activeStations);

            $estMm = round($idwResult['estimate_mm'], 2);
            $nearestKm = round($idwResult['nearest_km'], 2);

            $estimates[] = [
                'tingkat_wilayah' => 'KAPANEWON',
                'wilayah' => $name,
                'kecamatan' => $name,
                'tahun' => (string) $targetYear,
                'curah_hujan_estimasi_mm' => (string) $estMm,
                'jumlah_lokasi_stasiun' => (string) count($activeStations),
                'jumlah_seri_sumber' => (string) count($activeStations),
                'jarak_stasiun_terdekat_km' => (string) $nearestKm,
                'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
                'metode_geometri_wilayah' => 'TITIK_REPRESENTATIF_POLIGON_KAPANEWON',
                'status_estimasi' => $selectedIsPartial ? 'ESTIMASI_SPASIAL_PARSIAL' : 'ESTIMASI_SPASIAL_TIDAK_RESMI',
                'disclaimer' => 'Data estimasi spasial ini merupakan hasil kalkulasi IDW dan bukan merupakan observasi stasiun cuaca resmi.',
                'generated_at' => $generatedAt,
            ];
        }

        // 5. Simpan Hasil Secara Atomik ke File Fallback
        // Berkas utama = tahun terakhir dijalankan; berkas per-tahun menjaga riwayat
        // agar metadata tahun lain tidak pernah dipasangkan dengan GeoJSON tahun ini.
        $estimatesFile = $this->geospatialDir.DIRECTORY_SEPARATOR.'rainfall_area_estimates.json';
        $this->atomicWriteJson($estimatesFile, $estimates);
        $this->atomicWriteJson($this->geospatialDir.DIRECTORY_SEPARATOR."rainfall_area_estimates_{$targetYear}.json", $estimates);

        $geojsonFile = $this->geospatialDir.DIRECTORY_SEPARATOR.'rainfall_kalurahan.geojson';
        $geoJsonCollection = [
            'type' => 'FeatureCollection',
            'crs' => [
                'type' => 'name',
                'properties' => ['name' => 'urn:ogc:def:crs:OGC:1.3:CRS84'],
            ],
            'features' => $kalurahanInterpolatedFeatures,
        ];
        $this->atomicWriteJson($geojsonFile, $geoJsonCollection);
        $this->atomicWriteJson($this->geospatialDir.DIRECTORY_SEPARATOR."rainfall_kalurahan_{$targetYear}.geojson", $geoJsonCollection);

        // 6. Simpan Hasil Interpolasi ke Database (fact_curah_hujan_interpolasi)
        try {
            $dbRows = [];
            $now = now()->toDateTimeString();
            foreach ($estimates as $e) {
                $dbRows[] = [
                    'tingkat_wilayah' => (string) $e['tingkat_wilayah'],
                    'wilayah' => (string) $e['wilayah'],
                    'kecamatan' => isset($e['kecamatan']) && $e['kecamatan'] !== '' ? (string) $e['kecamatan'] : null,
                    'tahun' => (int) $e['tahun'],
                    'curah_hujan_estimasi_mm' => (float) $e['curah_hujan_estimasi_mm'],
                    'jarak_stasiun_terdekat_km' => isset($e['jarak_stasiun_terdekat_km']) && is_numeric($e['jarak_stasiun_terdekat_km']) ? (float) $e['jarak_stasiun_terdekat_km'] : null,
                    'jumlah_stasiun_pengamat' => isset($e['jumlah_lokasi_stasiun']) ? (int) $e['jumlah_lokasi_stasiun'] : count($activeStations),
                    'metode_estimasi' => (string) ($e['metode_estimasi'] ?? 'IDW_POWER_2_TITIK_REPRESENTATIF'),
                    'status_estimasi' => (string) ($e['status_estimasi'] ?? 'ESTIMASI_SPASIAL_TIDAK_RESMI'),
                    'generated_at' => $generatedAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($dbRows)) {
                FactCurahHujanInterpolasi::upsert(
                    $dbRows,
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
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('Gagal sinkronisasi IDW ke tabel fact_curah_hujan_interpolasi: '.$e->getMessage());
        }

        Log::channel('satu_data_sync')->info(
            "Interpolasi curah hujan IDW berhasil diperbarui untuk tahun {$targetYear}.",
            [
                'tahun' => $targetYear,
                'stasiun_count' => count($activeStations),
                'kalurahan_count' => count($kalurahanInterpolatedFeatures),
                'kapanewon_count' => count($kapanewonFeatures),
                'timestamp' => $generatedAt,
            ]
        );

        return [
            'success' => true,
            'message' => "Interpolasi curah hujan IDW berhasil dihitung untuk tahun {$targetYear} menggunakan ".count($activeStations).' stasiun.',
            'year' => $targetYear,
            'year_completeness' => $yearCompleteness,
            'is_partial' => $selectedIsPartial,
            'partial_year' => $newerPartialYear,
            'partial_status' => $newerPartialYear !== null ? 'PARTIAL' : null,
            'station_count' => count($activeStations),
            'kalurahan_count' => count($kalurahanInterpolatedFeatures),
            'kapanewon_count' => count($kapanewonFeatures),
            'generated_at' => $generatedAt,
        ];
    }

    /**
     * Memisahkan data TAHUNAN dan BULANAN untuk tahun target pada 9 stasiun spasial.
     *
     * Prioritas 1: Nilai eksplisit jenis_periode = 'TAHUNAN' (mengabaikan NULL/'tidakada', mempertahankan 0.0).
     * Prioritas 2: Fallback ke penjumlahan jenis_periode = 'BULANAN' HANYA jika seluruh 12 bulan (1..12) valid.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<string, array{lng: float, lat: float}>  $stationCoords
     * @return array<string, array{lng: float, lat: float, curah_hujan_mm: float, period_source: string, valid_count: int}>
     */
    public function resolveAnnualStationValues(array $records, int $targetYear, array $stationCoords): array
    {
        $spatialRegistry = $this->rainfallDataService->getSpatialStationRegistry();
        if (empty($spatialRegistry)) {
            $spatialRegistry = [
                '1.03.0015' => 'Stasiun Gedongan',
                '1.03.0019' => 'Stasiun Dlingo',
                '1.03.0009' => 'Stasiun Nyemengan',
                '1.03.0012' => 'Stasiun Pundong',
                '1.03.0011' => 'Stasiun Kota Gede',
                '1.03.0013' => 'Stasiun Barongan',
                '1.03.0010' => 'Stasiun Gandok',
                '1.03.0016' => 'Stasiun Piyungan',
                '1.03.0017' => 'Stasiun Sedayu',
            ];
        }

        $annualByStation = [];
        $monthlyByStation = [];

        foreach ($records as $r) {
            if ((int) ($r['tahun'] ?? 0) !== $targetYear) {
                continue;
            }
            $statusLower = strtolower(trim((string) ($r['status_data'] ?? '')));
            $val = $r['curah_hujan_mm'] ?? null;
            if ($statusLower === 'tidakada' || $val === null || ! is_numeric($val)) {
                continue;
            }

            $rawId = trim((string) ($r['base_id_data'] ?? $r['id_data'] ?? ''));
            $stName = trim((string) ($r['nama_stasiun'] ?? ''));
            $identity = $this->rainfallDataService->resolveIndicatorIdentity($rawId !== '' ? $rawId : null, $stName);
            if ($identity === null || empty($identity['is_spatial_station']) || empty($identity['spatial_station_name'])) {
                continue;
            }
            $matchedFormatted = (string) $identity['spatial_station_name'];

            $period = strtoupper(trim((string) ($r['jenis_periode'] ?? '')));
            if ($period === 'TAHUNAN') {
                $annualByStation[$matchedFormatted][] = (float) $val;
            } elseif ($period === 'BULANAN') {
                $bulan = (int) ($r['bulan'] ?? 0);
                if ($bulan >= 1 && $bulan <= 12) {
                    $monthlyByStation[$matchedFormatted][$bulan] = (float) $val;
                }
            }
        }

        $activeStations = [];
        foreach ($spatialRegistry as $baseId => $formattedName) {
            if (! isset($stationCoords[$formattedName])) {
                continue;
            }

            if (! empty($annualByStation[$formattedName])) {
                $vals = $annualByStation[$formattedName];
                $activeStations[$formattedName] = [
                    'id_data' => (string) $baseId,
                    'lng' => $stationCoords[$formattedName]['lng'],
                    'lat' => $stationCoords[$formattedName]['lat'],
                    'curah_hujan_mm' => array_sum($vals) / count($vals),
                    'period_source' => 'TAHUNAN',
                    'valid_count' => count($vals),
                ];
            } elseif (! empty($monthlyByStation[$formattedName]) && count($monthlyByStation[$formattedName]) === 12) {
                $activeStations[$formattedName] = [
                    'id_data' => (string) $baseId,
                    'lng' => $stationCoords[$formattedName]['lng'],
                    'lat' => $stationCoords[$formattedName]['lat'],
                    'curah_hujan_mm' => array_sum($monthlyByStation[$formattedName]),
                    'period_source' => 'BULANAN_12_BULAN_FALLBACK',
                    'valid_count' => 12,
                ];
            }
        }

        return $activeStations;
    }

    /**
     * Menghitung nilai estimasi IDW Power 2 dari himpunan stasiun ke sebuah titik koordinat.
     *
     * @param float $targetLng
     * @param float $targetLat
     * @param array<string, array{lng: float, lat: float, curah_hujan_mm: float}> $stations
     * @return array{estimate_mm: float, nearest_km: float}
     */
    public function calculateIdw(float $targetLng, float $targetLat, array $stations): array
    {
        $weights = [];
        $distances = [];
        $values = [];

        foreach ($stations as $st) {
            $sLng = $st['lng'];
            $sLat = $st['lat'];
            $val = $st['curah_hujan_mm'];

            // Aproksimasi jarak geografis dalam kilometer pada lintang Bantul (~ -7.9°)
            $dx = ($sLng - $targetLng) * cos(deg2rad($targetLat)) * 111.32;
            $dy = ($sLat - $targetLat) * 110.57;
            $distKm = sqrt(($dx * $dx) + ($dy * $dy));

            // Jika jarak sangat dekat (< 10 meter), gunakan observasi stasiun secara langsung
            if ($distKm < 0.01) {
                return [
                    'estimate_mm' => $val,
                    'nearest_km' => $distKm,
                ];
            }

            // Power 2 weight: w = 1 / d^2
            $w = 1.0 / pow(max($distKm, 0.05), 2);

            $weights[] = $w;
            $distances[] = $distKm;
            $values[] = $val;
        }

        $sumWeight = array_sum($weights);
        if ($sumWeight <= 0.0) {
            return [
                'estimate_mm' => 0.0,
                'nearest_km' => min($distances),
            ];
        }

        $weightedSum = 0.0;
        foreach ($values as $i => $v) {
            $weightedSum += $v * $weights[$i];
        }

        return [
            'estimate_mm' => $weightedSum / $sumWeight,
            'nearest_km' => min($distances),
        ];
    }

    /**
     * Menghitung titik centroid rata-rata dari geometri poligon/multipoligon.
     *
     * @param array|null $geometry
     * @return array{lng: float, lat: float}
     */
    public function computeCentroid(?array $geometry): array
    {
        if (! is_array($geometry)) {
            return ['lng' => 110.36, 'lat' => -7.91]; // Pusat Bantul fallback
        }

        $type = $geometry['type'] ?? '';
        $coords = $geometry['coordinates'] ?? [];

        $points = [];
        if ($type === 'Polygon') {
            $points = $coords[0] ?? [];
        } elseif ($type === 'MultiPolygon') {
            foreach ($coords as $poly) {
                foreach ($poly[0] ?? [] as $pt) {
                    $points[] = $pt;
                }
            }
        } elseif ($type === 'Point') {
            return [
                'lng' => (float) ($coords[0] ?? 110.36),
                'lat' => (float) ($coords[1] ?? -7.91),
            ];
        }

        if (empty($points)) {
            return ['lng' => 110.36, 'lat' => -7.91];
        }

        $sumLng = 0.0;
        $sumLat = 0.0;
        $count = count($points);

        foreach ($points as $p) {
            $sumLng += (float) ($p[0] ?? 0.0);
            $sumLat += (float) ($p[1] ?? 0.0);
        }

        return [
            'lng' => $sumLng / $count,
            'lat' => $sumLat / $count,
        ];
    }

    /**
     * Mengkategorisasikan curah hujan berdasarkan kriteria hidrologi.
     */
    protected function categorizeRainfall(float $mm): string
    {
        if ($mm < 1500.0) {
            return 'Rendah';
        }
        if ($mm <= 2500.0) {
            return 'Sedang';
        }
        if ($mm <= 3500.0) {
            return 'Tinggi';
        }

        return 'Sangat Tinggi';
    }

    /**
     * Tulis berkas JSON secara atomik menggunakan file sementara (.tmp) lalu rename.
     */
    protected function atomicWriteJson(string $targetPath, mixed $data): void
    {
        $dir = dirname($targetPath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $tempPath = $targetPath.'.tmp_'.uniqid('', true);
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if ($encoded !== false && @file_put_contents($tempPath, $encoded) !== false) {
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            @rename($tempPath, $targetPath);
        }

        if (file_exists($tempPath)) {
            @unlink($tempPath);
        }
    }
}

