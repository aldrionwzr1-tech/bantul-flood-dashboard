<?php

namespace App\Http\Controllers;

use App\Services\AppCycleSyncService;
use App\Services\DataSourceMetadataService;
use App\Services\FloodRiskService;
use App\Services\PortalRainfallDataService;
use App\Services\RainfallDataService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use RuntimeException;

class DashboardController extends Controller
{
    public function __construct(
        protected ?FloodRiskService $floodRiskService = null,
        protected ?VulnerableSettlementService $settlementService = null,
        protected ?RainfallStationService $stationService = null,
        protected ?RainfallDataService $rainfallService = null,
        protected ?AppCycleSyncService $cycleSyncService = null,
        protected ?DataSourceMetadataService $dataSourceMetadataService = null,
        protected ?PortalRainfallDataService $portalRainfallService = null
    ) {
        $this->floodRiskService ??= app(FloodRiskService::class);
        $this->settlementService ??= app(VulnerableSettlementService::class);
        $this->stationService ??= app(RainfallStationService::class);
        $this->rainfallService ??= app(RainfallDataService::class);
        $this->cycleSyncService ??= app(AppCycleSyncService::class);
        $this->dataSourceMetadataService ??= app(DataSourceMetadataService::class);
        $this->portalRainfallService ??= app(PortalRainfallDataService::class);
    }

    public function index(): View
    {
        return view('dashboard');
    }

    public function data(): JsonResponse
    {
        try {
            // Pemicu otomatis sinkronisasi API Satu Data saat pertama kali dibuka (Non-blocking)
            $syncTrigger = $this->cycleSyncService->checkAndTriggerOnFirstOpen();

            $settlementKalurahanLong = $this->settlementService->getKalurahanLong();
            $settlementKapanewonLong = $this->settlementService->getKapanewonLong();
            $latestSettlementYear = $this->settlementService->getLatestYear() ?? 2023;
            $kalurahanTabular = $this->settlementService->getKalurahanTabular($latestSettlementYear);
            $kapanewonTabular = $this->settlementService->getKapanewonTabular($latestSettlementYear);
            $settlementAnnual = $this->settlementService->getSettlementAnnualSummary();
            $settlementTrend = $this->settlementService->getSettlementTrend();
            $settlementCompleteness = $this->settlementService->getSettlementCompleteness();

            $dimWilayah = $this->floodRiskService->getDimWilayah();

            $validKalurahan = array_map(
                static fn (array $row): string => (string) ($row['wilayah'] ?? ''),
                $settlementKalurahanLong
            );
            $riskRecords = $this->floodRiskService->getRiskRecords($validKalurahan);

            $riskKapanewonAnalytics = $this->floodRiskService->getRiskKapanewonAnalytics();
            $riskClassAnalytics = $this->floodRiskService->getRiskClassAnalytics();
            $riskKapanewonClassDist = $this->floodRiskService->getRiskKapanewonClassDistribution();
            $riskKalurahanSummary = $this->floodRiskService->getRiskKalurahanSummary();
            $riskKapanewonSummary = $this->floodRiskService->getRiskKapanewonSummary();

            $rainfallRecords = $this->rainfallService->getRainfallRecords();
            $annualRainfall = $this->rainfallService->getAnnualSummary();
            $monthlyRainfall = $this->rainfallService->getMonthlySummary();
            $stationSummary = $this->rainfallService->getStationSummary();
            $insights = $this->rainfallService->getInsightsMatrix();
            $geospatialStatus = $this->rainfallService->getGeospatialStatus();
            $stage6Quality = $this->rainfallService->getStage6Quality();

            $kalurahanGeoJson = $this->settlementService->getKalurahanGeoJson();
            $kapanewonGeoJson = $this->settlementService->getKapanewonGeoJson();
            $stationsGeoJson = $this->stationService->getStationsGeoJson();

            $rainfallMeta = $this->rainfallService->getSourceMetadata();
            $riskMeta = $this->floodRiskService->getSourceMetadata();
            $settlementMeta = $this->settlementService->getSourceMetadata();
            $stationMeta = $this->stationService->getSourceMetadata();

            $lastSuccessIso = $rainfallMeta['last_successful_sync'];
            $dataAsOf = null;
            $updatedAtDisplay = 'Waktu pembaruan belum diketahui';

            if ($lastSuccessIso) {
                try {
                    $dt = new \DateTimeImmutable($lastSuccessIso);
                    $dataAsOf = $dt->format('Y-m-d');
                    $updatedAtDisplay = $dt->format('d/m/Y H:i:s T');
                } catch (\Throwable) {
                    $dataAsOf = null;
                    $updatedAtDisplay = 'Waktu pembaruan belum diketahui';
                }
            }

            $isAnyFallback = $rainfallMeta['is_fallback']
                || $riskMeta['is_fallback']
                || $settlementMeta['is_fallback']
                || $stationMeta['is_fallback'];

            $layersMetadata = $this->getLayersMetadata();
            $dataSourceMetadata = $this->dataSourceMetadataService->getAll();
            $portalRainfall = $this->portalRainfallService->getLatest();
            $riskFeatureCount = (int) ($layersMetadata['risk']['featureCount'] ?? 0);
            $kalFeatureCount = (int) ($layersMetadata['settlement']['featureCount'] ?? 0);

            return response()->json([
                'sources' => [
                    'annual' => $annualRainfall,
                    'monthly' => $monthlyRainfall,
                    'stations' => $stationSummary,
                    'settlement' => $settlementAnnual,
                    'settlementQuality' => $settlementCompleteness,
                    'geospatialStatus' => $geospatialStatus,
                    'insights' => $insights,
                    'kalurahan' => $kalurahanTabular,
                    'kapanewon' => $kapanewonTabular,
                    'dimWilayah' => $dimWilayah,
                    'areaDimension' => $dimWilayah,
                    'settlementKalurahanLong' => $settlementKalurahanLong,
                    'settlementKapanewonLong' => $settlementKapanewonLong,
                    'riskRecords' => $this->sanitizeRiskRecords($riskRecords),
                    'riskIndicators' => $this->floodRiskService->getRiskIndicators(),
                    'riskKapanewonClassDist' => $riskKapanewonClassDist,
                    'riskKalurahanSummary' => $riskKalurahanSummary,
                    'riskKapanewonSummary' => $riskKapanewonSummary,
                    'rainfallRecords' => $this->sanitizeRainfallRecords($rainfallRecords),
                    'portalRainfall' => $portalRainfall,
                ],
                'analytics' => [
                    'annual' => $this->rainfallService->getAnnualAnalytics(),
                    'monthly' => $this->rainfallService->getMonthlyAnalytics(),
                    'stations' => $this->rainfallService->getStationAnalytics(),
                    'risk' => $riskKapanewonAnalytics,
                    'riskClass' => $riskClassAnalytics,
                    'settlement' => $settlementTrend,
                    'settlementQuality' => $settlementCompleteness,
                ],
                'geospatial' => [
                    'stations' => $stationsGeoJson,
                    'kalurahan' => $kalurahanGeoJson,
                    'kapanewon' => $kapanewonGeoJson,
                    'layers' => $layersMetadata,
                ],
                'stage6Quality' => $stage6Quality,
                'limitations' => [
                    'riskGeometryCount' => $riskFeatureCount,
                    'truncatedSettlementGeometries' => 0,
                    'kalurahanValidCount' => $kalFeatureCount,
                    'kalurahanTotalCount' => $kalFeatureCount,
                    'validKalurahanRatio' => "{$kalFeatureCount}/{$kalFeatureCount}",
                    'riskCrsConfirmed' => true,
                    'riskMapStatus' => 'API_PRIMARY',
                    'tahap6Status' => 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION',
                    'priorityMapEnabled' => false,
                    'predictionEnabled' => false,
                ],
                'meta' => [
                    'requested_at' => now()->toIso8601String(),
                    'dataAsOf' => $dataAsOf,
                    'last_synced_at' => $lastSuccessIso,
                    'updated_at_display' => $updatedAtDisplay,
                    'is_fallback' => $isAnyFallback,
                    'dataSources' => $dataSourceMetadata,
                    'sources' => [
                        'rainfall' => $rainfallMeta,
                        'risk' => $riskMeta,
                        'settlement' => $settlementMeta,
                        'stations' => $stationMeta,
                    ],
                    'primarySources' => [
                        'risk' => 'WFS Geoportal Bantul (geonode:trisk_banjir)',
                        'settlementKalurahan' => 'WFS Geoportal Bantul (stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan)',
                        'settlementKapanewon' => 'WFS Geoportal Bantul (stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon)',
                        'stations' => 'WFS Geoportal Bantul (geonode:poshujan_pt_5k)',
                        'rainfall' => 'API Satu Data Bantul (satu_data:curah_hujan_bulanan)',
                    ],
                    'sourceStatus' => [
                        'risk' => $riskMeta['source_mode'],
                        'settlement' => $settlementMeta['source_mode'],
                        'stations' => $stationMeta['source_mode'],
                        'rainfall' => $rainfallMeta['source_mode'],
                    ],
                    'sync_cycle' => [
                        'cycle_id'               => $syncTrigger['cycle_id'] ?? $this->cycleSyncService->getCycleState()['cycle_id'],
                        'status'                 => $syncTrigger['status'] ?? $this->cycleSyncService->getCycleState()['status'],
                        'triggered_this_request' => $syncTrigger['triggered'] ?? false,
                        'execution_mode'         => $syncTrigger['execution_mode'] ?? ($this->cycleSyncService->getCycleState()['execution_mode'] ?? null),
                        'trigger_reason'         => $syncTrigger['reason'] ?? null,
                        'triggered_at'           => $this->cycleSyncService->getCycleState()['triggered_at'] ?? null,
                        'completed_at'           => $this->cycleSyncService->getCycleState()['completed_at'] ?? null,
                    ],
                ],
            ])->header('Cache-Control', 'no-store');
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function layers(): JsonResponse
    {
        return response()->json([
            'layers' => $this->getLayersMetadata(),
        ]);
    }

    public function layer(string $layer): \Symfony\Component\HttpFoundation\Response
    {
        if ($layer === 'risk') {
            try {
                $geoJsonString = $this->floodRiskService->getRiskGeoJsonString();

                return response($geoJsonString, 200, [
                    'Content-Type' => 'application/geo+json',
                    'Cache-Control' => 'public, max-age=3600',
                ]);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Layer risiko tidak dapat dimuat: '.$e->getMessage()], 503);
            }
        }

        if ($layer === 'settlement') {
            try {
                $geoJsonString = $this->settlementService->getSettlementLayerGeoJsonString();

                return response($geoJsonString, 200, [
                    'Content-Type' => 'application/geo+json',
                    'Cache-Control' => 'public, max-age=3600',
                ]);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Layer permukiman tidak dapat dimuat: '.$e->getMessage()], 503);
            }
        }

        if ($layer === 'stations') {
            try {
                $geoJsonString = $this->stationService->getStationsGeoJsonString();

                return response($geoJsonString, 200, [
                    'Content-Type' => 'application/geo+json',
                    'Cache-Control' => 'public, max-age=3600',
                ]);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Layer stasiun tidak dapat dimuat: '.$e->getMessage()], 503);
            }
        }

        return response()->json(['message' => 'Layer tidak ditemukan: '.$layer], 404);
    }

    public function getLayersMetadata(): array
    {
        $riskFeatureCount = 0;
        $kalFeatureCount = 0;
        $stationFeatureCount = 0;
        $settlementMinYear = null;
        $settlementMaxYear = null;

        try {


            $riskFeatureCount = \App\Models\FactRisikoBanjir::count();
            $kalFeatureCount = \App\Models\DimKalurahan::count();
            $stationFeatureCount = \App\Models\DimStasiun::count();

            $settlementBounds = \App\Models\FactPermukimanRawan::query()
                ->where('level_wilayah', 'KALURAHAN')
                ->selectRaw('MIN(tahun) as min_tahun, MAX(tahun) as max_tahun')
                ->first();
            if ($settlementBounds && $settlementBounds->min_tahun !== null && $settlementBounds->max_tahun !== null) {
                $settlementMinYear = (int) $settlementBounds->min_tahun;
                $settlementMaxYear = (int) $settlementBounds->max_tahun;
            }
        } catch (\Throwable) {
            // Fallback aman jika database tidak tersedia
        }

        $indicatorCount = $this->rainfallService->getIndicatorCount();

        $settlementYearStatus = null;
        $settlementYearCoverage = null;
        if ($settlementMaxYear !== null) {
            $settlementTotalKapanewon = \App\Models\DimKapanewon::count();
            $settlementCoveredKapanewon = \App\Models\FactPermukimanRawan::query()
                ->where('level_wilayah', 'KAPANEWON')
                ->where('tahun', $settlementMaxYear)
                ->whereNotNull('luas_permukiman_rawan_ha')
                ->distinct()
                ->count('kode_wilayah');
            $settlementYearCoverage = [
                'year' => $settlementMaxYear,
                'covered' => $settlementCoveredKapanewon,
                'total' => $settlementTotalKapanewon,
            ];
            $settlementYearStatus = ($settlementTotalKapanewon > 0 && $settlementCoveredKapanewon >= $settlementTotalKapanewon)
                ? 'FULL'
                : 'PARTIAL';
        }

        if ($settlementMinYear !== null && $settlementMaxYear !== null) {
            $settlementPeriod = $settlementMinYear === $settlementMaxYear
                ? (string) $settlementMaxYear
                : "Historis {$settlementMinYear}–{$settlementMaxYear} (Terbaru {$settlementMaxYear})";
            $settlementCoverageNote = $settlementYearStatus === 'PARTIAL' && $settlementYearCoverage !== null
                ? " Cakupan tahun terbaru: {$settlementYearCoverage['covered']}/{$settlementYearCoverage['total']} Kapanewon (parsial)."
                : '';
            $settlementDescription = "Luas kawasan permukiman rawan banjir menurut {$kalFeatureCount} Kalurahan Kabupaten Bantul (periode {$settlementMinYear}–{$settlementMaxYear}, data terbaru {$settlementMaxYear}).{$settlementCoverageNote}";
        } else {
            $settlementPeriod = 'Belum tersedia';
            $settlementDescription = 'Data kawasan permukiman rawan banjir belum tersedia pada database.';
        }

        return [
            'risk' => [
                'id' => 'risk',
                'title' => 'Layer 2 — Risiko Banjir',
                'shortName' => 'Risiko Banjir',
                'source' => 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
                'sourceUrl' => 'https://geoportal.bantulkab.go.id/geoserver/ows',
                'typeName' => 'geonode:trisk_banjir',
                'featureCount' => $riskFeatureCount,
                'status' => 'API_PRIMARY',
                'statusLabel' => 'Data Statis WFS',
                'dataCategory' => 'Hasil Pemodelan / Zonasi Statis',
                'period' => 'Statis (tanpa tahun referensi)',
                'dataFormat' => 'Vector (GeoJSON)',
                'crs' => 'EPSG:4326',
                'geometryType' => 'MultiPolygon',
                'unit' => 'Skor / Kelas Risiko (TRISK 2–6), Luas (ha)',
                'method' => 'Zonasi poligon mikro langsung dari GeoServer WFS tanpa deduplikasi',
                'lastUpdated' => null,
                'endpoint' => '/api/geospatial/layers/risk',
                'description' => "{$riskFeatureCount} zona poligon tingkat risiko banjir dari WFS Geoportal Bantul (data statis tanpa tahun referensi, grain poligon zona risiko).",
            ],
            'settlement' => [
                'id' => 'settlement',
                'title' => 'Layer 3 — Permukiman Rawan Banjir',
                'shortName' => 'Permukiman Rawan',
                'source' => 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
                'sourceUrl' => 'https://geoportal.bantulkab.go.id/geoserver/ows',
                'typeName' => 'statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan',
                'featureCount' => $kalFeatureCount,
                'status' => 'API_PRIMARY',
                'statusLabel' => 'Data Historis & Berjalan',
                'yearStatus' => $settlementYearStatus,
                'yearCoverage' => $settlementYearCoverage,
                'dataCategory' => 'Data Historis & Analisis Statistik Resmi',
                'period' => $settlementPeriod,
                'dataFormat' => 'Vector (GeoJSON)',
                'crs' => 'EPSG:4326',
                'geometryType' => 'MultiPolygon',
                'unit' => 'Hektar (ha)',
                'method' => "Agregasi luas kawasan permukiman rawan banjir menurut {$kalFeatureCount} Kalurahan (WFS statistik)",
                'lastUpdated' => null,
                'endpoint' => '/api/geospatial/layers/settlement',
                'description' => $settlementDescription,
            ],
            'stations' => [
                'id' => 'stations',
                'title' => 'Layer 4 — Stasiun Hujan Spasial',
                'shortName' => 'Stasiun Hujan',
                'source' => 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
                'sourceUrl' => 'https://geoportal.bantulkab.go.id/geoserver/ows',
                'typeName' => 'geonode:poshujan_pt_5k',
                'featureCount' => $stationFeatureCount,
                'status' => 'API_PRIMARY',
                'statusLabel' => 'Titik Referensi Aktual',
                'dataCategory' => 'Data Referensi Lokasi Aktual',
                'period' => 'Statis (lokasi titik pengamatan)',
                'dataFormat' => 'Vector (GeoJSON)',
                'crs' => 'EPSG:4326',
                'geometryType' => 'Point',
                'unit' => 'Koordinat Geografis (WGS 84)',
                'method' => "{$stationFeatureCount} titik spasial resmi WFS (bagian dari {$indicatorCount} indikator observasi API Satu Data)",
                'lastUpdated' => null,
                'endpoint' => '/api/geospatial/layers/stations',
                'description' => "{$stationFeatureCount} titik stasiun/pos hujan berkoordinat spasial WFS Geoportal (berbeda dari total {$indicatorCount} indikator observasi curah hujan pada API Satu Data Bantul).",
            ],
        ];
    }

    private function sanitizeRiskRecords(array $records): array
    {
        return array_map(static function (array $row): array {
            unset($row['wilayah_kalurahan'], $row['namobj_kalurahan']);

            return $row;
        }, $records);
    }

    private function sanitizeRainfallRecords(array $records): array
    {
        return array_map(static function (array $row): array {
            $statusData = (string) ($row['status_data'] ?? 'tetap');
            $isMissingStatus = strtolower(trim($statusData)) === 'tidakada';
            $rawValue = $row['curah_hujan_mm'] ?? null;
            $curahHujanMm = (! $isMissingStatus && $rawValue !== null && $rawValue !== '' && is_numeric($rawValue))
                ? (float) $rawValue
                : null;

            return [
                'id_data' => (string) ($row['id_data'] ?? ''),
                'base_id_data' => (string) ($row['base_id_data'] ?? ''),
                'nama_stasiun' => $row['nama_stasiun'] ?? '',
                'nama_stasiun_station' => $row['nama_stasiun_station'] ?? '',
                'kapanewon' => $row['kapanewon'] ?? null,
                'is_spatial_station' => (bool) ($row['is_spatial_station'] ?? false),
                'spatial_station_name' => $row['spatial_station_name'] ?? null,
                'tahun' => (int) ($row['tahun'] ?? 0),
                'bulan' => ($row['bulan'] !== '' && $row['bulan'] !== null) ? (int) (float) $row['bulan'] : null,
                'jenis_periode' => $row['jenis_periode'] ?? 'BULANAN',
                'curah_hujan_mm' => $curahHujanMm,
                'status_data' => $statusData,
                'status_standardisasi' => $curahHujanMm === null
                    ? 'NILAI_KOSONG_ATAU_TIDAK_TERSEDIA'
                    : ($row['status_standardisasi'] ?? 'BERHASIL_DIUBAH_NUMERIK'),
                'status_integrasi_stasiun' => $row['status_integrasi_stasiun'] ?? 'MATCHED',
            ];
        }, $records);
    }
}
