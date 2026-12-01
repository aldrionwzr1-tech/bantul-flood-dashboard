<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DimKalurahan extends Model
{
    protected $table = 'dim_kalurahan';
    protected $primaryKey = 'kode_kalurahan';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'kode_kalurahan',
        'kode_kapanewon',
        'nama_kalurahan',
        'nama_kalurahan_normalisasi',
        'luas_wilayah_ha',
        'geom',
    ];

    protected $casts = [
        'luas_wilayah_ha' => 'decimal:4',
    ];

    public function kapanewon(): BelongsTo
    {
        return $this->belongsTo(DimKapanewon::class, 'kode_kapanewon', 'kode_kapanewon');
    }

    public function risikoBanjir(): HasMany
    {
        return $this->hasMany(FactRisikoBanjir::class, 'kode_kalurahan', 'kode_kalurahan');
    }
}

