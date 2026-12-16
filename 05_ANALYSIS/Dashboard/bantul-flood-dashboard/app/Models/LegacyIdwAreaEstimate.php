<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyIdwAreaEstimate extends Model
{
    protected $table = 'legacy_idw_area_estimates';

    protected $fillable = [
        'source_file',
        'source_sha256',
        'source_row_number',
        'tingkat_wilayah',
        'wilayah',
        'kecamatan',
        'tahun',
        'curah_hujan_estimasi_mm',
        'jumlah_lokasi_stasiun',
        'jumlah_seri_sumber',
        'jarak_stasiun_terdekat_km',
        'metode_estimasi',
        'metode_geometri_wilayah',
        'status_estimasi',
        'raw_payload',
        'imported_at',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'source_row_number' => 'integer',
        'curah_hujan_estimasi_mm' => 'decimal:6',
        'jumlah_lokasi_stasiun' => 'integer',
        'jumlah_seri_sumber' => 'integer',
        'jarak_stasiun_terdekat_km' => 'decimal:6',
        'raw_payload' => 'array',
        'imported_at' => 'datetime',
    ];
}
