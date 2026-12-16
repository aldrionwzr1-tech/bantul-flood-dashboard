<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FactCurahHujanInterpolasi extends Model
{
    protected $table = 'fact_curah_hujan_interpolasi';

    protected $fillable = [
        'tingkat_wilayah',
        'wilayah',
        'kecamatan',
        'tahun',
        'curah_hujan_estimasi_mm',
        'jarak_stasiun_terdekat_km',
        'jumlah_stasiun_pengamat',
        'metode_estimasi',
        'status_estimasi',
        'generated_at',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'curah_hujan_estimasi_mm' => 'decimal:2',
        'jarak_stasiun_terdekat_km' => 'decimal:2',
        'jumlah_stasiun_pengamat' => 'integer',
        'generated_at' => 'datetime',
    ];

    /**
     * Tahun IDW utama yang dipakai untuk metadata: tahun penuh terbaru diprioritaskan,
     * tahun parsial hanya dipakai bila tidak ada tahun penuh sama sekali.
     *
     * @return array{tahun: int, is_partial: bool}|null
     */
    public static function preferredYear(): ?array
    {
        $rows = static::query()
            ->selectRaw(
                'tahun, MAX(CASE WHEN status_estimasi = ? THEN 1 ELSE 0 END) as is_partial',
                ['ESTIMASI_SPASIAL_PARSIAL']
            )
            ->groupBy('tahun')
            ->orderByDesc('tahun')
            ->get();

        $preferred = $rows->first(fn ($row) => (int) $row->is_partial === 0) ?? $rows->first();
        if ($preferred === null) {
            return null;
        }

        return [
            'tahun' => (int) $preferred->tahun,
            'is_partial' => (int) $preferred->is_partial === 1,
        ];
    }
}

