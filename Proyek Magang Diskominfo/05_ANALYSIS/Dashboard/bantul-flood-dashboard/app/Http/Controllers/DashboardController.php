<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use RuntimeException;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('dashboard');
    }

    public function data(): JsonResponse
    {
        $analysisRoot = realpath(config('bantul.analysis_root'));

        if ($analysisRoot === false || ! is_dir($analysisRoot)) {
            return response()->json(['message' => 'Folder sumber analisis tidak ditemukan.'], 503);
        }

        $dashboardTables = $analysisRoot.DIRECTORY_SEPARATOR.'Dashboard'.DIRECTORY_SEPARATOR.'tables';
        $insightTables = $analysisRoot.DIRECTORY_SEPARATOR.'Insight_Analytics';
        $geospatial = $analysisRoot.DIRECTORY_SEPARATOR.'Geospatial';
        $projectRoot = dirname($analysisRoot);
        $integrated = $projectRoot.DIRECTORY_SEPARATOR.'04_INTEGRATED_DATA';
        $stage6Quality = $this->readCsvIfAvailable($geospatial.DIRECTORY_SEPARATOR.'geospatial_quality_gate.csv');

        try {
            return response()->json([
                'sources' => [
                    'annual' => $this->readCsv($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_annual_rainfall.csv'),
                    'monthly' => $this->readCsv($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_monthly_rainfall.csv'),
                    'stations' => $this->readCsv($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_station_summary.csv'),
                    // CATATAN: sources.risk / sources.riskClass dihapus (dead payload).
                    // Vue memakai analytics.risk dan analytics.riskClass dari Insight_Analytics.
                    'settlement' => $this->readCsv($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_settlement.csv'),
                    'settlementQuality' => $this->readCsv($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_settlement_completeness.csv'),
                    'geospatialStatus' => $this->readCsv($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_geospatial_layer_status.csv'),
                    'areaRainfallEstimates' => $this->readCsvIfAvailable($dashboardTables.DIRECTORY_SEPARATOR.'dashboard_rainfall_area_estimate.csv'),
                    'insights' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_insight_matrix.csv'),
                    'kalurahan' => $this->readCsv($geospatial.DIRECTORY_SEPARATOR.'settlement_kalurahan_2023_tabular.csv'),
                    'kapanewon' => $this->readCsv($geospatial.DIRECTORY_SEPARATOR.'settlement_kapanewon_2023_tabular.csv'),
                    'dimWilayah' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'dim_wilayah.csv'),
                    'areaDimension' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'dim_wilayah.csv'),
                    'settlementKalurahanLong' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'settlement_kalurahan_long.csv'),
                    'settlementKapanewonLong' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'settlement_kapanewon_long.csv'),
                    'riskRecords' => $this->sanitizeRiskRecords($this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'integrated_risk_settlement_bridge.csv')),
                    'riskKapanewonClassDist' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'risk_kapanewon_class_distribution.csv'),
                    'riskKalurahanSummary' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'risk_summary_kalurahan.csv'),
                    'riskKapanewonSummary' => $this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'risk_kapanewon_eda.csv'),
                    'rainfallRecords' => $this->sanitizeRainfallRecords($this->readCsvIfAvailable($integrated.DIRECTORY_SEPARATOR.'integrated_rainfall_station.csv')),
                ],
                'analytics' => [
                    'annual' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_rainfall_annual.csv'),
                    'monthly' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_rainfall_monthly.csv'),
                    'stations' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_rainfall_station.csv'),
                    'risk' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_risk_kapanewon.csv'),
                    'riskClass' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_risk_class.csv'),
                    'settlement' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_settlement_trend.csv'),
                    'settlementQuality' => $this->readCsv($insightTables.DIRECTORY_SEPARATOR.'dashboard_settlement_completeness.csv'),
                ],
                'geospatial' => [
                    'stations' => $this->readGeoJson($geospatial.DIRECTORY_SEPARATOR.'rainfall_stations.geojson'),
                    'kalurahan' => $this->readGeoJson($geospatial.DIRECTORY_SEPARATOR.'settlement_kalurahan_2023_PARTIAL.geojson'),
                    'kapanewon' => $this->readGeoJson($geospatial.DIRECTORY_SEPARATOR.'settlement_kapanewon_2023_PARTIAL.geojson'),
                    'layers' => $this->getLayersMetadata(),
                ],
                'stage6Quality' => $stage6Quality,
                'limitations' => [
                    'riskGeometryCount' => 249,
                    'truncatedSettlementGeometries' => 15,
                    'riskCrsConfirmed' => false,
                    'riskMapStatus' => 'QC_ONLY',
                    'tahap6Status' => $stage6Quality[0]['status'] ?? 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION',
                    'priorityMapEnabled' => false,
                    'predictionEnabled' => false,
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
        $analysisRoot = realpath(config('bantul.analysis_root'));
        if ($analysisRoot === false || ! is_dir($analysisRoot)) {
            return response()->json(['message' => 'Folder sumber analisis tidak ditemukan.'], 503);
        }
        $geospatial = $analysisRoot.DIRECTORY_SEPARATOR.'Geospatial';

        $layerFiles = [
            'rainfall' => $geospatial.DIRECTORY_SEPARATOR.'rainfall_kalurahan.geojson',
            'risk' => $geospatial.DIRECTORY_SEPARATOR.'risk_flood_zones.geojson',
            'settlement' => $geospatial.DIRECTORY_SEPARATOR.'settlement_kalurahan_2023.geojson',
            'stations' => $geospatial.DIRECTORY_SEPARATOR.'rainfall_stations.geojson',
        ];

        if (! isset($layerFiles[$layer])) {
            return response()->json(['message' => 'Layer tidak ditemukan: '.$layer], 404);
        }

        $filePath = $layerFiles[$layer];
        if (! is_file($filePath) || ! is_readable($filePath)) {
            if ($layer === 'settlement') {
                $filePath = $geospatial.DIRECTORY_SEPARATOR.'settlement_kalurahan_2023_PARTIAL.geojson';
            }
        }

        if (! is_file($filePath) || ! is_readable($filePath)) {
            return response()->json(['message' => 'Berkas layer tidak tersedia.'], 404);
        }

        return response(file_get_contents($filePath), 200, [
            'Content-Type' => 'application/geo+json',
            'Cache-Control' => 'public, max-age=3600',
        ]);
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
                'description' => 'Estimasi curah hujan tahunan (mm) per Kalurahan berdasarkan interpolasi spasial 9 stasiun pemantau.',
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
                'description' => 'Luas kawasan permukiman rawan banjir menurut 75 Kalurahan Kabupaten Bantul.',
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

    private function readCsv(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Berkas sumber analisis tidak tersedia: '.basename($path));
        }

        $file = new \SplFileObject($path, 'r');
        $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);
        $headers = null;
        $rows = [];

        foreach ($file as $row) {
            if (! is_array($row) || $row === [null]) {
                continue;
            }

            if ($headers === null) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
                $headers = array_map(static fn ($header) => trim((string) $header), $row);

                continue;
            }

            $record = [];
            foreach ($headers as $index => $header) {
                $record[$header] = $row[$index] ?? '';
            }
            $rows[] = $record;
        }

        return $rows;
    }

    private function readGeoJson(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Berkas geospasial tidak tersedia: '.basename($path));
        }

        $features = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        if (($features['type'] ?? null) !== 'FeatureCollection') {
            throw new RuntimeException('Format geospasial tidak sesuai untuk '.basename($path));
        }

        return $features;
    }

    private function readGeoJsonIfAvailable(string $path): array
    {
        return is_file($path) && is_readable($path) ? $this->readGeoJson($path) : ['type' => 'FeatureCollection', 'features' => []];
    }

    private function readCsvIfAvailable(string $path): array
    {
        return is_file($path) && is_readable($path) ? $this->readCsv($path) : [];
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
            return [
                'nama_stasiun' => $row['nama_stasiun'] ?? '',
                'nama_stasiun_station' => $row['nama_stasiun_station'] ?? '',
                'tahun' => (int) ($row['tahun'] ?? 0),
                'bulan' => ($row['bulan'] !== '' && $row['bulan'] !== null) ? (int) (float) $row['bulan'] : null,
                'jenis_periode' => $row['jenis_periode'] ?? 'BULANAN',
                'curah_hujan_mm' => is_numeric($row['curah_hujan_mm'] ?? null) ? (float) $row['curah_hujan_mm'] : 0.0,
                'status_data' => $row['status_data'] ?? 'tetap',
                'status_standardisasi' => $row['status_standardisasi'] ?? 'BERHASIL_DIUBAH_NUMERIK',
                'status_integrasi_stasiun' => $row['status_integrasi_stasiun'] ?? 'MATCHED',
            ];
        }, $records);
    }
}

