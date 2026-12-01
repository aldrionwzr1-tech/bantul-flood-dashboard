<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DimStasiun extends Model
{
    protected $table = 'dim_stasiun';
    protected $primaryKey = 'station_id';

    protected $fillable = [
        'nama_stasiun',
        'nama_stasiun_normalisasi',
        'objectid',
        'fcode',
        'latitude',
        'longitude',
        'geom',
        'raw_properties',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'raw_properties' => 'array',
    ];

    public function curahHujan(): HasMany
    {
        return $this->hasMany(FactCurahHujan::class, 'station_id', 'station_id');
    }
}

