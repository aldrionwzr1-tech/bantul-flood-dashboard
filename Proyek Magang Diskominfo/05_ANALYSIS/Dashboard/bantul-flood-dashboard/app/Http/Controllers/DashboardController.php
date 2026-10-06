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
                ],
                'stage6Quality' => $stage6Quality,
                'limitations' => [
                    'riskGeometryCount' => 249,
                    'truncatedSettlementGeometries' => 15,
                    'riskCrsConfirmed' => false,
                    'riskMapStatus' => 'QC_ONLY',
                    'tahap6Status' => $stage6Quality[0]['status'] ?? 'NOT_AVAILABLE',
                    'priorityMapEnabled' => false,
                    'predictionEnabled' => false,
                ],
            ])->header('Cache-Control', 'no-store');
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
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
}
