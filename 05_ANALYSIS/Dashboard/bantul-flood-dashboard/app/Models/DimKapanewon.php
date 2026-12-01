<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DimKapanewon extends Model
{
    protected $table = 'dim_kapanewon';
    protected $primaryKey = 'kode_kapanewon';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'kode_kapanewon',
        'nama_kapanewon',
        'nama_kapanewon_normalisasi',
        'luas_wilayah_ha',
        'geom',
    ];

    protected $casts = [
        'luas_wilayah_ha' => 'decimal:4',
    ];

    public function kalurahans(): HasMany
    {
        return $this->hasMany(DimKalurahan::class, 'kode_kapanewon', 'kode_kapanewon');
    }
}

