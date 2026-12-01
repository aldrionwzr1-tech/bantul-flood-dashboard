<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FactPermukimanRawan extends Model
{
    protected $table = 'fact_permukiman_rawan';

    protected $fillable = [
        'kode_wilayah',
        'nama_wilayah',
        'level_wilayah',
        'tahun',
        'luas_permukiman_rawan_ha',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'luas_permukiman_rawan_ha' => 'decimal:4',
    ];
}

