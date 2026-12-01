<?php

namespace App\Services\Concerns;

use Illuminate\Support\Facades\DB;

trait ParsesGeospatialEwkt
{
    /**
     * Memilih kolom secara aman dan menambahkan ST_AsEWKT(geom) as geom_ewkt pada koneksi PostgreSQL.
     * Menggunakan alias terpisah 'geom_ewkt' agar tidak menduplikasi nama kolom 'geom'.
     *
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     * @param string $column Nama kolom geometri asli (default: 'geom')
     * @param string $alias Nama alias teks EWKT (default: 'geom_ewkt')
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     */
    protected function withGeomEwkt($query, string $column = 'geom', string $alias = 'geom_ewkt')
    {
        try {
            $connection = method_exists($query, 'getConnection') ? $query->getConnection() : null;
            $driver = $connection ? $connection->getDriverName() : DB::getDriverName();

            if ($driver === 'pgsql') {
                return $query->select('*')->selectRaw("ST_AsEWKT({$column}) as {$alias}");
            }
        } catch (\Throwable) {
            // Jika deteksi driver gagal, biarkan query default tanpa mengubah builder
        }

        return $query;
    }

    /**
     * Konversi string PostGIS EWKT (SRID=4326;...) atau objek/array baris DB ke struktur geometri GeoJSON array.
     * Mendukung geom_ewkt (PostgreSQL) maupun geom (SQLite).
     */
    public function ewktToGeometry(mixed $ewkt): ?array
    {
        // Jika input berupa objek baris database (Eloquent Model atau stdClass)
        if (is_object($ewkt)) {
            $ewkt = $ewkt->geom_ewkt ?? $ewkt->geom ?? null;
        } elseif (is_array($ewkt)) {
            // Jika sudah berupa geometri GeoJSON yang valid
            if (isset($ewkt['type']) && isset($ewkt['coordinates'])) {
                return $ewkt;
            }
            $ewkt = $ewkt['geom_ewkt'] ?? $ewkt['geom'] ?? null;
        }

        if ($ewkt === null || ! is_string($ewkt) || trim($ewkt) === '') {
            return null;
        }

        $clean = preg_replace('/^SRID=\d+;\s*/i', '', trim($ewkt));

        if (preg_match('/^MULTIPOLYGON\s*(.+)$/is', $clean, $m)) {
            $polygons = $this->parseWktBracketTree(trim($m[1]));
            if ($polygons === null || empty($polygons)) {
                return null;
            }

            $validPolygons = [];
            foreach ($polygons as $poly) {
                if (! is_array($poly) || empty($poly)) {
                    continue;
                }
                $validRings = array_values(array_filter($poly, fn ($ring) => is_array($ring) && ! empty($ring)));
                if (! empty($validRings)) {
                    $validPolygons[] = $validRings;
                }
            }

            return ! empty($validPolygons) ? [
                'type' => 'MultiPolygon',
                'coordinates' => $validPolygons,
            ] : null;
        }

        if (preg_match('/^POLYGON\s*(.+)$/is', $clean, $m)) {
            $rings = $this->parseWktBracketTree(trim($m[1]));
            if ($rings === null || empty($rings)) {
                return null;
            }

            $validRings = array_values(array_filter($rings, fn ($ring) => is_array($ring) && ! empty($ring)));

            return ! empty($validRings) ? [
                'type' => 'MultiPolygon',
                'coordinates' => [$validRings],
            ] : null;
        }

        if (preg_match('/^POINT\s*\(\s*([^\s)]+)\s+([^\s)]+)\s*\)/i', $clean, $m)) {
            if (is_numeric($m[1]) && is_numeric($m[2])) {
                return [
                    'type' => 'Point',
                    'coordinates' => [(float) $m[1], (float) $m[2]],
                ];
            }
        }

        return null;
    }

    /**
     * Mem-parsing struktur kurung bertingkat WKT menjadi nested array PHP secara linear (O(n)).
     */
    protected function parseWktBracketTree(string $body): ?array
    {
        if ($body === '' || $body[0] !== '(') {
            return null;
        }

        $stack = [];
        $root = null;
        $buffer = '';
        $len = strlen($body);

        for ($i = 0; $i < $len; $i++) {
            $ch = $body[$i];

            if ($ch === '(') {
                $stack[] = [];
                $buffer = '';
            } elseif ($ch === ')') {
                if (empty($stack)) {
                    return null;
                }

                $current = array_pop($stack);
                $trimmed = trim($buffer, " \t\n\r\0\x0B,");
                if ($trimmed !== '' && empty($current)) {
                    $current = $this->parseWktCoordinateRing($trimmed);
                }
                $buffer = '';

                if (empty($stack)) {
                    $root = $current;
                } else {
                    $parentIdx = count($stack) - 1;
                    if (! empty($current)) {
                        $stack[$parentIdx][] = $current;
                    }
                }
            } else {
                $buffer .= $ch;
            }
        }

        if (! empty($stack)) {
            return null;
        }

        return is_array($root) ? $root : null;
    }

    /**
     * Mem-parsing daftar pasangan koordinat WKT dalam satu ring menjadi array [[lng, lat], ...].
     * Mendukung koma dengan atau tanpa spasi, serta koordinat negatif dan desimal.
     */
    protected function parseWktCoordinateRing(string $ringText): array
    {
        $coordPairs = preg_split('/\s*,\s*/', trim($ringText));
        if (! is_array($coordPairs)) {
            return [];
        }

        $ring = [];
        foreach ($coordPairs as $cp) {
            $parts = preg_split('/\s+/', trim($cp));
            if (is_array($parts) && count($parts) >= 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
                $ring[] = [(float) $parts[0], (float) $parts[1]];
            }
        }

        return $ring;
    }

    /**
     * Memeriksa apakah Http Client sedang difake (dalam pengujian).
     */
    protected function isHttpFaking(): bool
    {
        try {
            $factory = app(\Illuminate\Http\Client\Factory::class);
            $ref = new \ReflectionClass($factory);
            if ($ref->hasProperty('stubCallbacks')) {
                $prop = $ref->getProperty('stubCallbacks');
                $prop->setAccessible(true);
                $stubs = $prop->getValue($factory);

                return $stubs instanceof \Illuminate\Support\Collection && $stubs->isNotEmpty();
            }
        } catch (\Throwable) {
        }

        return false;
    }
}
