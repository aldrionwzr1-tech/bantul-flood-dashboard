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
}

