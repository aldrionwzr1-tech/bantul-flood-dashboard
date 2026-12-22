<?php

namespace App\Services;

use App\Models\DimStasiun;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Peta sebaran curah hujan per Kalurahan dari observasi stasiun resmi.
 *
 * Sumber nilai : fact_curah_hujan (TAHUNAN) dari API Satu Data Bantul.
 * Sumber titik : dim_stasiun (WFS Geoportal).
 * Unit geometri: dim_kalurahan (MultiPolygon, EPSG:4326).
 *
 * Stasiun hanya dipakai bila titiknya berada DI DALAM poligon Kalurahan
 * (ST_Contains pada PostgreSQL). Tidak ada interpolasi, ekstrapolasi,
 * penugasan stasiun terdekat, atau pengisian tahun lain.
 */
class RainfallKalurahanService
{
    public const TAHUN_MIN = 2021;

    public const TAHUN_MAX = 2025;

    public const SUMBER = 'Satu Data Bantul (observasi stasiun resmi)';

    public const METODE = 'Agregasi stasiun di dalam poligon Kalurahan; tanpa interpolasi';

    private ?array $kalurahanCache = null;

    private ?array $stationCache = null;

    private ?array $stationValueCache = null;

    private ?array $indicatorValueCache = null;

    private ?array $indicatorRegistryCache = null;

    private ?array $kapanewonContextCache = null;

    public function __construct(private ?RainfallDataService $rainfallService = null) {}

    /**
     * Tahun yang memiliki observasi tahunan resmi.
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $years = DB::table('fact_curah_hujan')
            ->where('jenis_periode', 'TAHUNAN')
            ->whereNotNull('curah_hujan_mm')
            ->distinct()
            ->orderBy('tahun')
            ->pluck('tahun')
            ->map(fn ($year): int => (int) $year)
            ->filter(fn (int $year): bool => $year >= self::TAHUN_MIN && $year <= self::TAHUN_MAX)
            ->values()
            ->all();

        return $years === [] ? [self::TAHUN_MIN, self::TAHUN_MAX] : $years;
    }

    public function defaultYear(): int
    {
        $years = $this->availableYears();

        return (int) max($years);
    }

    /**
     * FeatureCollection 75 Kalurahan untuk tahun terpilih.
     */
    public function buildFeatureCollection(?int $tahun = null): array
    {
        $tahun ??= $this->defaultYear();
        $this->assertValidYear($tahun);

        $kalurahanRows = $this->kalurahanRows();
        $stationRows = $this->stationRows();
        $stationValues = $this->stationValues();

        $features = [];
        $berdata = 0;
        $menyumbang = 0;

        foreach ($kalurahanRows as $kalurahan) {
            $inside = array_values(array_filter(
                $stationRows,
                fn (array $station): bool => $station['kode_kalurahan'] === $kalurahan['kode_kalurahan']
            ));

            $terpetakan = array_map(fn (array $station): string => $station['nama_stasiun'], $inside);

            $contributing = [];
            $years = [];
            foreach ($inside as $station) {
                $values = $stationValues[$station['nama_stasiun']] ?? [];
                foreach (array_keys($values) as $year) {
                    $years[(int) $year] = true;
                }
                if (array_key_exists($tahun, $values)) {
                    $contributing[$station['nama_stasiun']] = $values[$tahun];
                }
            }
            ksort($years);

            if (count($contributing) > 1) {
                throw new RuntimeException(
                    'Agregasi multi-stasiun belum memiliki dasar metodologis yang ditetapkan.'
                );
            }

            $value = count($contributing) === 1 ? (float) array_values($contributing)[0] : null;
            $status = $value !== null ? 'OBSERVED' : 'NO_DATA';
            if ($status === 'OBSERVED') {
                $berdata++;
            }
            $menyumbang += count($contributing);

            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'MultiPolygon',
                    'coordinates' => $kalurahan['coordinates'],
                ],
                'properties' => [
                    'kode_kalurahan' => $kalurahan['kode_kalurahan'],
                    'nama_kalurahan' => $kalurahan['nama_kalurahan'],
                    'kode_kapanewon' => $kalurahan['kode_kapanewon'],
                    'nama_kapanewon' => $kalurahan['nama_kapanewon'],
                    'tahun' => $tahun,
                    'curah_hujan_mm' => $value,
                    'status' => $status,
                    'jumlah_stasiun' => count($contributing),
                    'stasiun' => array_keys($contributing),
                    'stasiun_terpetakan' => $terpetakan,
                    'jumlah_observasi' => count($contributing),
                    'tahun_tersedia' => array_keys($years),
                    'kelengkapan_tahun' => count($years),
                    'sumber' => self::SUMBER,
                    'metode' => self::METODE,
                ],
            ];
        }

        $total = count($features);
        $stationTotal = count($stationRows);
        $stationInside = count(array_filter($stationRows, fn (array $s): bool => $s['kode_kalurahan'] !== null));

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'tahun' => $tahun,
                'satuan' => 'mm/tahun',
                'sumber' => self::SUMBER,
                'metode' => self::METODE,
                'crs' => 'EPSG:4326',
                'kalurahan_total' => $total,
                'kalurahan_berdata' => $berdata,
                'kalurahan_no_data' => $total - $berdata,
                'stasiun_berkoordinat' => $stationTotal,
                'stasiun_dalam_kalurahan' => $stationInside,
                'stasiun_di_luar_batas' => $stationTotal - $stationInside,
                'stasiun_menyumbang' => $menyumbang,
                'tahun_tersedia_global' => $this->availableYears(),
                'klasifikasi' => [],
                'catatan_kualitas' => $this->qualityNotes(),
            ],
        ];
    }

    /**
     * Metadata stasiun, cakupan per tahun, dan keterbatasan.
     */
    public function buildMetadata(): array
    {
        $perTahun = [];
        foreach ($this->availableYears() as $year) {
            $collection = $this->buildFeatureCollection($year);
            $perTahun[] = [
                'tahun' => $year,
                'kalurahan_berdata' => $collection['meta']['kalurahan_berdata'],
                'kalurahan_no_data' => $collection['meta']['kalurahan_no_data'],
                'stasiun_menyumbang' => $collection['meta']['stasiun_menyumbang'],
            ];
        }

        $kalurahanByName = [];
        foreach ($this->kalurahanRows() as $kalurahan) {
            $kalurahanByName[$kalurahan['kode_kalurahan']] = $kalurahan;
        }

        $stations = [];
        foreach ($this->stationRows() as $station) {
            $kalurahan = $station['kode_kalurahan'] !== null
                ? ($kalurahanByName[$station['kode_kalurahan']] ?? null)
                : null;

            $stations[] = [
                'station_id' => $station['station_id'],
                'nama_stasiun' => $station['nama_stasiun'],
                'kalurahan' => $kalurahan['nama_kalurahan'] ?? null,
                'kapanewon' => $kalurahan['nama_kapanewon'] ?? null,
                'status_geometri' => $station['valid'] ? 'VALID' : 'INVALID',
                'srid' => $station['srid'],
                'tahun_tersedia' => array_keys($this->stationValues()[$station['nama_stasiun']] ?? []),
            ];
        }

        $total = count($this->kalurahanRows());
        $stationTotal = count($stations);
        $stationInside = count(array_filter($stations, fn (array $s): bool => $s['kalurahan'] !== null));

        return [
            'tahun_tersedia' => $this->availableYears(),
            'tahun_default' => $this->defaultYear(),
            'per_tahun' => $perTahun,
            'stasiun' => $stations,
            'stasiun_berkoordinat' => $stationTotal,
            'stasiun_dalam_kalurahan' => $stationInside,
            'stasiun_di_luar_batas' => $stationTotal - $stationInside,
            'kalurahan_total' => $total,
            'satuan' => 'mm/tahun',
            'sumber' => self::SUMBER,
            'metode' => self::METODE,
            'klasifikasi' => [],
            'catatan_kualitas' => $this->qualityNotes(),
            'keterbatasan_cakupan' => [
                'kalurahan_total' => $total,
                'kalurahan_berdata_maksimum' => max(array_column($perTahun, 'kalurahan_berdata')),
                'kalurahan_no_data_minimum' => min(array_column($perTahun, 'kalurahan_no_data')),
                'catatan' => 'Sebagian besar Kalurahan berstatus NO_DATA karena tidak memiliki stasiun berkoordinat di dalam poligonnya; tidak ada nilai pengganti.',
            ],
            'periode_multi_tahun' => self::TAHUN_MIN.'–'.self::TAHUN_MAX,
            'ringkasan_multi_tahun' => $this->multiYearSummary(),
        ];
    }

    /**
     * Ringkasan kontrak multi-tahun untuk endpoint metadata.
     */
    private function multiYearSummary(): array
    {
        $collection = $this->buildMultiYearFeatureCollection();
        $meta = $collection['meta'];

        $context = [];
        foreach ($this->kapanewonContextValues() as $kapanewon => $summary) {
            $context[] = [
                'kapanewon' => $kapanewon,
                'curah_hujan_mm' => $summary['curah_hujan_mm'],
                'periode' => $summary['periode'],
                'jumlah_stasiun' => $summary['jumlah_stasiun'],
            ];
        }
        usort($context, fn (array $a, array $b): int => strcmp($a['kapanewon'], $b['kapanewon']));

        return [
            'kalurahan_observed' => $meta['kalurahan_observed'],
            'kalurahan_kapanewon_context' => $meta['kalurahan_kapanewon_context'],
            'kalurahan_no_data' => $meta['kalurahan_no_data'],
            'metode' => $meta['metode'],
            'kapanewon_context' => $context,
        ];
    }

    private function assertValidYear(int $tahun): void
    {
        if ($tahun < self::TAHUN_MIN || $tahun > self::TAHUN_MAX) {
            throw new \InvalidArgumentException("Tahun di luar rentang: {$tahun}");
        }
    }

    private function isPgsql(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /**
     * @return list<array{kode_kalurahan: string, nama_kalurahan: string, kode_kapanewon: string, nama_kapanewon: string, coordinates: array}>
     */
    private function kalurahanRows(): array
    {
        if ($this->kalurahanCache !== null) {
            return $this->kalurahanCache;
        }

        $rows = [];
        if ($this->isPgsql()) {
            $raw = DB::select(<<<'SQL'
select d.kode_kalurahan, d.nama_kalurahan, k.kode_kapanewon, k.nama_kapanewon,
       ST_AsGeoJSON(d.geom) as geojson
from dim_kalurahan d
join dim_kapanewon k on k.kode_kapanewon = d.kode_kapanewon
order by d.kode_kalurahan
SQL);
            foreach ($raw as $r) {
                $geometry = json_decode((string) $r->geojson, true);
                $rows[] = [
                    'kode_kalurahan' => (string) $r->kode_kalurahan,
                    'nama_kalurahan' => (string) $r->nama_kalurahan,
                    'kode_kapanewon' => (string) $r->kode_kapanewon,
                    'nama_kapanewon' => (string) $r->nama_kapanewon,
                    'coordinates' => $geometry['coordinates'] ?? [],
                ];
            }
        } else {
            $raw = DB::table('dim_kalurahan as d')
                ->join('dim_kapanewon as k', 'k.kode_kapanewon', '=', 'd.kode_kapanewon')
                ->select('d.kode_kalurahan', 'd.nama_kalurahan', 'k.kode_kapanewon', 'k.nama_kapanewon', 'd.geom')
                ->orderBy('d.kode_kalurahan')
                ->get();
            foreach ($raw as $r) {
                $geometry = $this->parseEwkt((string) $r->geom);
                $rows[] = [
                    'kode_kalurahan' => (string) $r->kode_kalurahan,
                    'nama_kalurahan' => (string) $r->nama_kalurahan,
                    'kode_kapanewon' => (string) $r->kode_kapanewon,
                    'nama_kapanewon' => (string) $r->nama_kapanewon,
                    'coordinates' => $geometry['coordinates'],
                ];
            }
        }

        return $this->kalurahanCache = $rows;
    }

    /**
     * @return list<array{station_id: int, nama_stasiun: string, srid: int, valid: bool, kode_kalurahan: string|null}>
     */
    private function stationRows(): array
    {
        if ($this->stationCache !== null) {
            return $this->stationCache;
        }

        $rows = [];
        if ($this->isPgsql()) {
            $raw = DB::select(<<<'SQL'
select s.station_id, s.nama_stasiun, ST_SRID(s.geom) as srid,
       case when ST_IsValid(s.geom) then 1 else 0 end as valid_int,
       (select d.kode_kalurahan from dim_kalurahan d where ST_Contains(d.geom, s.geom) limit 1) as kode_kalurahan
from dim_stasiun s
order by s.station_id
SQL);
            foreach ($raw as $r) {
                $rows[] = [
                    'station_id' => (int) $r->station_id,
                    'nama_stasiun' => (string) $r->nama_stasiun,
                    'srid' => (int) $r->srid,
                    'valid' => (int) $r->valid_int === 1,
                    'kode_kalurahan' => $r->kode_kalurahan !== null ? (string) $r->kode_kalurahan : null,
                ];
            }
        } else {
            $raw = DimStasiun::query()->orderBy('station_id')->get(['station_id', 'nama_stasiun', 'geom']);
            $kalurahan = $this->kalurahanRows();
            foreach ($raw as $r) {
                $geometry = $this->parseEwkt((string) $r->geom);
                $matched = null;
                foreach ($kalurahan as $k) {
                    if ($this->containsPoint($k['coordinates'], (float) $geometry['coordinates'][0], (float) $geometry['coordinates'][1])) {
                        $matched = $k['kode_kalurahan'];
                        break;
                    }
                }
                $rows[] = [
                    'station_id' => (int) $r->station_id,
                    'nama_stasiun' => (string) $r->nama_stasiun,
                    'srid' => (int) ($geometry['srid'] ?? 4326),
                    'valid' => $this->isValidGeometry($geometry),
                    'kode_kalurahan' => $matched,
                ];
            }
        }

        return $this->stationCache = $rows;
    }

    /**
     * Nilai observasi tahunan per stasiun spasial (nama stasiun => [tahun => mm]).
     *
     * @return array<string, array<int, float>>
     */
    private function stationValues(): array
    {
        if ($this->stationValueCache !== null) {
            return $this->stationValueCache;
        }

        $byId = $this->indicatorValues();
        $values = [];
        foreach ($this->stationRegistry() as $name => $idData) {
            $values[$name] = $byId[$idData] ?? [];
            ksort($values[$name]);
        }

        return $this->stationValueCache = $values;
    }

    /**
     * Nilai observasi tahunan seluruh indikator registry (id_data => [tahun => mm]).
     *
     * @return array<string, array<int, float>>
     */
    private function indicatorValues(): array
    {
        if ($this->indicatorValueCache !== null) {
            return $this->indicatorValueCache;
        }

        $registry = $this->indicatorRegistry();
        $ids = array_map(fn (array $meta): string => (string) $meta['id_data'], $registry);
        $rows = DB::table('fact_curah_hujan')
            ->select('id_data', 'tahun', 'curah_hujan_mm', 'status_data')
            ->whereIn('id_data', $ids)
            ->where('jenis_periode', 'TAHUNAN')
            ->orderBy('tahun')
            ->get();

        $byId = [];
        foreach ($rows as $row) {
            $status = strtolower(trim((string) $row->status_data));
            if ($row->curah_hujan_mm !== null && $status !== 'tidakada') {
                $byId[(string) $row->id_data][(int) $row->tahun] = (float) $row->curah_hujan_mm;
            }
        }

        return $this->indicatorValueCache = $byId;
    }

    /**
     * @return array<string, string> nama stasiun spasial => id_data
     */
    private function stationRegistry(): array
    {
        $registry = [];
        foreach ($this->indicatorRegistry() as $meta) {
            if (! empty($meta['is_spatial_station']) && ! empty($meta['spatial_station_name'])) {
                $registry[(string) $meta['spatial_station_name']] = (string) $meta['id_data'];
            }
        }

        return $registry;
    }

    /**
     * Registry 22 indikator resmi (sumber identitas yang sama dengan halaman Curah Hujan).
     *
     * @return list<array<string, mixed>>
     */
    private function indicatorRegistry(): array
    {
        if ($this->indicatorRegistryCache !== null) {
            return $this->indicatorRegistryCache;
        }

        $service = $this->rainfallService ?? app(RainfallDataService::class);

        return $this->indicatorRegistryCache = array_values($service->getIndicatorRegistry());
    }

    /**
     * Ringkasan konteks Kapanewon: rata-rata pooled observasi tahunan valid
     * seluruh stasiun yang terdaftar pada Kapanewon induk.
     *
     * @return array<string, array{curah_hujan_mm: float, periode: string, jumlah_tahun_valid: int, curah_hujan_min_mm: float, curah_hujan_max_mm: float, jumlah_stasiun: int, stasiun: list<string>, tahun_tersedia: list<int>}>
     */
    private function kapanewonContextValues(): array
    {
        if ($this->kapanewonContextCache !== null) {
            return $this->kapanewonContextCache;
        }

        $values = $this->indicatorValues();
        $byKapanewon = [];

        foreach ($this->indicatorRegistry() as $meta) {
            $kapanewon = trim((string) ($meta['kapanewon'] ?? ''));
            if ($kapanewon === '') {
                continue;
            }
            $stationName = (string) ($meta['nama_stasiun'] ?? $meta['id_data']);
            foreach ($values[(string) $meta['id_data']] ?? [] as $year => $value) {
                $byKapanewon[$kapanewon]['values'][] = $value;
                $byKapanewon[$kapanewon]['years'][(int) $year] = true;
                $byKapanewon[$kapanewon]['stations'][$stationName] = true;
            }
        }

        $context = [];
        foreach ($byKapanewon as $kapanewon => $data) {
            $context[$kapanewon] = $this->summarizeValues($data['values'], array_keys($data['years']), array_keys($data['stations']));
        }

        return $this->kapanewonContextCache = $context;
    }

    /**
     * FeatureCollection multi-tahun: OBSERVED (stasiun di dalam Kalurahan),
     * KAPANEWON_CONTEXT (agregasi Kapanewon induk), atau NO_DATA.
     */
    public function buildMultiYearFeatureCollection(): array
    {
        $kalurahanRows = $this->kalurahanRows();
        $stationRows = $this->stationRows();
        $stationValues = $this->stationValues();
        $kapanewonContext = $this->kapanewonContextValues();

        $features = [];
        $counts = ['OBSERVED' => 0, 'KAPANEWON_CONTEXT' => 0, 'NO_DATA' => 0];

        foreach ($kalurahanRows as $kalurahan) {
            $inside = array_values(array_filter(
                $stationRows,
                fn (array $station): bool => $station['kode_kalurahan'] === $kalurahan['kode_kalurahan']
            ));

            $summary = null;
            $method = 'Tidak ada observasi valid';

            if ($inside !== []) {
                $values = [];
                $years = [];
                $names = [];
                foreach ($inside as $station) {
                    $stationYearValues = $stationValues[$station['nama_stasiun']] ?? [];
                    if ($stationYearValues === []) {
                        continue;
                    }
                    $names[] = $station['nama_stasiun'];
                    foreach ($stationYearValues as $year => $value) {
                        $values[] = $value;
                        $years[(int) $year] = true;
                    }
                }
                if ($values !== []) {
                    $summary = $this->summarizeValues($values, array_keys($years), $names);
                    $method = 'Rata-rata observasi tahunan valid stasiun di dalam Kalurahan';
                }
            }

            if ($summary !== null) {
                $status = 'OBSERVED';
            } else {
                $context = $kapanewonContext[$kalurahan['nama_kapanewon']] ?? null;
                if ($context !== null) {
                    $summary = $context;
                    $status = 'KAPANEWON_CONTEXT';
                    $method = 'Rata-rata pooled observasi tahunan valid stasiun Kapanewon induk';
                } else {
                    $summary = $this->emptySummary();
                    $status = 'NO_DATA';
                }
            }

            $counts[$status]++;

            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'MultiPolygon',
                    'coordinates' => $kalurahan['coordinates'],
                ],
                'properties' => [
                    'kode_kalurahan' => $kalurahan['kode_kalurahan'],
                    'nama_kalurahan' => $kalurahan['nama_kalurahan'],
                    'kode_kapanewon' => $kalurahan['kode_kapanewon'],
                    'nama_kapanewon' => $kalurahan['nama_kapanewon'],
                    'curah_hujan_mm' => $summary['curah_hujan_mm'],
                    'status' => $status,
                    'metode_agregasi' => $method,
                    'periode' => $summary['periode'],
                    'jumlah_tahun_valid' => $summary['jumlah_tahun_valid'],
                    'curah_hujan_min_mm' => $summary['curah_hujan_min_mm'],
                    'curah_hujan_max_mm' => $summary['curah_hujan_max_mm'],
                    'jumlah_stasiun' => $summary['jumlah_stasiun'],
                    'stasiun' => $summary['stasiun'],
                    'tahun_tersedia' => $summary['tahun_tersedia'],
                    'sumber' => self::SUMBER,
                ],
            ];
        }

        $stationTotal = count($stationRows);
        $stationInside = count(array_filter($stationRows, fn (array $s): bool => $s['kode_kalurahan'] !== null));

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'periode' => self::TAHUN_MIN.'–'.self::TAHUN_MAX,
                'satuan' => 'mm/tahun',
                'sumber' => self::SUMBER,
                'metode' => [
                    'observed' => 'Rata-rata observasi tahunan valid stasiun di dalam poligon Kalurahan.',
                    'kapanewon_context' => 'Rata-rata pooled observasi tahunan valid stasiun yang terdaftar pada Kapanewon induk.',
                ],
                'crs' => 'EPSG:4326',
                'kalurahan_total' => count($features),
                'kalurahan_observed' => $counts['OBSERVED'],
                'kalurahan_kapanewon_context' => $counts['KAPANEWON_CONTEXT'],
                'kalurahan_no_data' => $counts['NO_DATA'],
                'stasiun_berkoordinat' => $stationTotal,
                'stasiun_dalam_kalurahan' => $stationInside,
                'stasiun_di_luar_batas' => $stationTotal - $stationInside,
                'tahun_tersedia_global' => $this->availableYears(),
                'klasifikasi' => [],
                'catatan_kualitas' => $this->qualityNotes(),
            ],
        ];
    }

    /**
     * @param  list<float>  $values
     * @param  list<int>  $years
     * @param  list<string>  $stationNames
     */
    private function summarizeValues(array $values, array $years, array $stationNames): array
    {
        sort($years);

        return [
            'curah_hujan_mm' => round(array_sum($values) / count($values), 2),
            'periode' => $years === [] ? null : min($years).'–'.max($years),
            'jumlah_tahun_valid' => count($years),
            'curah_hujan_min_mm' => round(min($values), 2),
            'curah_hujan_max_mm' => round(max($values), 2),
            'jumlah_stasiun' => count($stationNames),
            'stasiun' => array_values($stationNames),
            'tahun_tersedia' => array_values($years),
        ];
    }

    private function emptySummary(): array
    {
        return [
            'curah_hujan_mm' => null,
            'periode' => null,
            'jumlah_tahun_valid' => 0,
            'curah_hujan_min_mm' => null,
            'curah_hujan_max_mm' => null,
            'jumlah_stasiun' => 0,
            'stasiun' => [],
            'tahun_tersedia' => [],
        ];
    }

    /**
     * @return list<string>
     */
    private function qualityNotes(): array
    {
        return [
            'Cakupan 8/75 Kalurahan pada 2021–2024 dan 7/75 pada 2025.',
            'Satu stasiun tidak mewakili seluruh luas Kalurahan.',
            'Stasiun Kota Gede berada 98 meter di luar batas Kalurahan.',
            'Stasiun Sedayu tidak memiliki nilai 2025.',
            'Anomali observasi 2023: nilai tahunan jauh lebih rendah dibanding tahun lain; kemungkinan tahun tidak lengkap.',
            'Ketidaksesuaian data tahunan dan jumlah bulanan 2021 pada 5 pasangan stasiun-tahun.',
            'Nilai Gedongan 2022 sebesar 5.594 mm.',
            'NULL berbeda dengan nol: NULL berarti tidak ada data; nol adalah nilai valid.',
            'Mapping identitas stasiun menggunakan registry id_data karena station_id NULL.',
            'Tiga belas indikator tidak memiliki koordinat resmi.',
            'Nilai KAPANEWON_CONTEXT adalah konteks Kapanewon induk, bukan pengukuran langsung Kalurahan.',
            'Rata-rata multi-tahun tidak menunjukkan variasi antartahun; nilai minimum dan maksimum ditampilkan terpisah.',
        ];
    }

    // ── Geometri: fallback khusus SQLite (tanpa PostGIS) ─────────────────────

    /**
     * @return array{srid: int|null, type: string, coordinates: array}
     */
    private function parseEwkt(string $ewkt): array
    {
        $ewkt = trim($ewkt);
        $srid = null;
        if (preg_match('/^SRID=(\d+);(.*)$/s', $ewkt, $m)) {
            $srid = (int) $m[1];
            $ewkt = trim($m[2]);
        }

        if (preg_match('/^POINT\s*\(([^)]*)\)$/i', $ewkt, $m)) {
            $parts = preg_split('/\s+/', trim($m[1])) ?: [];
            return ['srid' => $srid, 'type' => 'Point', 'coordinates' => [(float) $parts[0], (float) $parts[1]]];
        }

        if (preg_match('/^MULTIPOLYGON\s*(.*)$/is', $ewkt, $m)) {
            $polygons = [];
            foreach ($this->splitTopLevel($this->stripOuterParens(trim($m[1]))) as $polyRaw) {
                $rings = [];
                foreach ($this->splitTopLevel($this->stripOuterParens($polyRaw)) as $ringRaw) {
                    $ring = [];
                    foreach (explode(',', $this->stripOuterParens($ringRaw)) as $point) {
                        $xy = preg_split('/\s+/', trim($point)) ?: [];
                        $ring[] = [(float) $xy[0], (float) $xy[1]];
                    }
                    $rings[] = $ring;
                }
                $polygons[] = $rings;
            }

            return ['srid' => $srid, 'type' => 'MultiPolygon', 'coordinates' => $polygons];
        }

        return ['srid' => $srid, 'type' => 'Unknown', 'coordinates' => []];
    }

    private function stripOuterParens(string $value): string
    {
        $value = trim($value);
        if ($value === '' || $value[0] !== '(') {
            return $value;
        }

        $depth = 0;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            if ($value[$i] === '(') {
                $depth++;
            } elseif ($value[$i] === ')') {
                $depth--;
                if ($depth === 0 && $i < $length - 1) {
                    return $value;
                }
            }
        }

        return substr($value, 1, -1);
    }

    /**
     * @return list<string>
     */
    private function splitTopLevel(string $value): array
    {
        $parts = [];
        $buffer = '';
        $depth = 0;
        $length = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];
            if ($char === '(') {
                $depth++;
                $buffer .= $char;
            } elseif ($char === ')') {
                $depth--;
                $buffer .= $char;
            } elseif ($char === ',' && $depth === 0) {
                $parts[] = trim($buffer);
                $buffer = '';
            } else {
                $buffer .= $char;
            }
        }
        if (trim($buffer) !== '') {
            $parts[] = trim($buffer);
        }

        return $parts;
    }

    private function containsPoint(array $multiPolygon, float $x, float $y): bool
    {
        foreach ($multiPolygon as $rings) {
            if ($rings === [] || ! $this->pointInRing($x, $y, $rings[0])) {
                continue;
            }
            $inHole = false;
            for ($i = 1, $iMax = count($rings); $i < $iMax; $i++) {
                if ($this->pointInRing($x, $y, $rings[$i])) {
                    $inHole = true;
                    break;
                }
            }
            if (! $inHole) {
                return true;
            }
        }

        return false;
    }

    private function pointInRing(float $x, float $y, array $ring): bool
    {
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if ((($yi > $y) !== ($yj > $y)) && ($x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function isValidGeometry(array $geometry): bool
    {
        if (($geometry['type'] ?? '') === 'Point') {
            $coordinates = $geometry['coordinates'] ?? [];

            return count($coordinates) === 2 && is_finite((float) $coordinates[0]) && is_finite((float) $coordinates[1]);
        }

        if (($geometry['type'] ?? '') !== 'MultiPolygon') {
            return false;
        }

        $polygons = $geometry['coordinates'] ?? [];
        if ($polygons === []) {
            return false;
        }

        foreach ($polygons as $rings) {
            if (! is_array($rings) || $rings === []) {
                return false;
            }
            foreach ($rings as $ring) {
                if (! is_array($ring) || count($ring) < 4) {
                    return false;
                }
                foreach ($ring as $point) {
                    if (! isset($point[0], $point[1]) || ! is_finite((float) $point[0]) || ! is_finite((float) $point[1])) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
