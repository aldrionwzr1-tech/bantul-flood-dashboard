<?php

namespace App\Http\Controllers;

use App\Services\AppCycleSyncService;
use App\Services\FloodRiskService;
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
        protected ?AppCycleSyncService $cycleSyncService = null
    ) {
        $this->floodRiskService ??= app(FloodRiskService::class);
        $this->settlementService ??= app(VulnerableSettlementService::class);
        $this->stationService ??= app(RainfallStationService::class);
        $this->rainfallService ??= app(RainfallDataService::class);
        $this->cycleSyncService ??= app(AppCycleSyncService::class);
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
            $kalurahanTabular = $this->settlementService->getKalurahanTabular(2023);
            $kapanewonTabular = $this->settlementService->getKapanewonTabular(2023);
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
            $areaRainfallEstimates = $this->rainfallService->getAreaRainfallEstimates();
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

            return response()->json([
                'sources' => [
                    'annual' => $annualRainfall,
                    'monthly' => $monthlyRainfall,
                    'stations' => $stationSummary,
                    'settlement' => $settlementAnnual,
                    'settlementQuality' => $settlementCompleteness,
                    'geospatialStatus' => $geospatialStatus,
                    'areaRainfallEstimates' => $areaRainfallEstimates,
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
                    'layers' => $this->getLayersMetadata(),
                ],
                'stage6Quality' => $stage6Quality,
                'limitations' => [
                    'riskGeometryCount' => 249,
                    'truncatedSettlementGeometries' => 0,
                    'kalurahanValidCount' => 75,
                    'kalurahanTotalCount' => 75,
                    'validKalurahanRatio' => '75/75',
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

        if ($layer === 'rainfall') {
            try {
                $geoJsonString = $this->rainfallService->getRainfallLayerGeoJsonString();

                return response($geoJsonString, 200, [
                    'Content-Type' => 'application/geo+json',
                    'Cache-Control' => 'public, max-age=3600',
                ]);
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Layer curah hujan tidak dapat dimuat: '.$e->getMessage()], 503);
            }
        }

        return response()->json(['message' => 'Layer tidak ditemukan: '.$layer], 404);
    }

    public function getLayersMetadata(): array
    {
        return [
            'rainfall' => [
                'id' => 'rainfall',
                'title' => 'Layer 1 — Curah Hujan',
                'shortName' => 'Curah Hujan',
                'source' => 'API Satu Data Bantul (data.bantulkab.go.id)',
                'sourceUrl' => 'https://data.bantulkab.go.id',
                'typeName' => 'satu_data:curah_hujan_bulanan',
                'featureCount' => 75,
                'status' => 'VALIDATED_API',
                'crs' => 'EPSG:4326',
                'geometryType' => 'MultiPolygon',
                'endpoint' => '/api/geospatial/layers/rainfall',
                'description' => 'Estimasi curah hujan tahunan (mm) per 75 Kalurahan berdasarkan interpolasi spasial 9 stasiun pemantau.',
            ],
            'risk' => [
                'id' => 'risk',
                'title' => 'Layer 2 — Risiko Banjir',
                'shortName' => 'Risiko Banjir',
                'source' => 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
                'sourceUrl' => 'https://geoportal.bantulkab.go.id/geoserver/ows',
                'typeName' => 'geonode:trisk_banjir',
                'featureCount' => 249,
                'status' => 'API_PRIMARY',
                'crs' => 'EPSG:4326',
                'geometryType' => 'MultiPolygon',
                'endpoint' => '/api/geospatial/layers/risk',
                'description' => '249 zona poligon tingkat risiko banjir (grain poligon zona risiko, tanpa deduplikasi).',
            ],
            'settlement' => [
                'id' => 'settlement',
                'title' => 'Layer 3 — Permukiman Rawan Banjir',
                'shortName' => 'Permukiman Rawan',
                'source' => 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
                'sourceUrl' => 'https://geoportal.bantulkab.go.id/geoserver/ows',
                'typeName' => 'statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan',
                'featureCount' => 75,
                'status' => 'API_PRIMARY',
                'crs' => 'EPSG:4326',
                'geometryType' => 'MultiPolygon',
                'endpoint' => '/api/geospatial/layers/settlement',
                'description' => 'Luas kawasan permukiman rawan banjir menurut 75 Kalurahan Kabupaten Bantul tervalidasi 100%.',
            ],
            'stations' => [
                'id' => 'stations',
                'title' => 'Layer 4 — Stasiun/Pos Hujan',
                'shortName' => 'Stasiun Hujan',
                'source' => 'WFS Geoportal Bantul (geoportal.bantulkab.go.id)',
                'sourceUrl' => 'https://geoportal.bantulkab.go.id/geoserver/ows',
                'typeName' => 'geonode:poshujan_pt_5k',
                'featureCount' => 9,
                'status' => 'API_PRIMARY',
                'crs' => 'EPSG:4326',
                'geometryType' => 'Point',
                'endpoint' => '/api/geospatial/layers/stations',
                'description' => '9 titik sebaran pos dan stasiun pemantau curah hujan terpetakan spasial.',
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
