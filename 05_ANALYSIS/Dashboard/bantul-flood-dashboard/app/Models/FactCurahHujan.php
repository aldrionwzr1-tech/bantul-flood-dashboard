<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactCurahHujan extends Model
{
    protected $table = 'fact_curah_hujan';

    protected $fillable = [
        'station_id',
        'id_data',
        'nama_indikator',
        'tahun',
        'bulan',
        'jenis_periode',
        'curah_hujan_mm',
        'value_raw',
        'status_data',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'bulan' => 'integer',
        'curah_hujan_mm' => 'decimal:2',
    ];

    public function stasiun(): BelongsTo
    {
        return $this->belongsTo(DimStasiun::class, 'station_id', 'station_id');
    }
}

