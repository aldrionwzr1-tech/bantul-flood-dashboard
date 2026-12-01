<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactRisikoBanjir extends Model
{
    protected $table = 'fact_risiko_banjir';

    protected $fillable = [
        'ogc_fid',
        'kode_kalurahan',
        'nama_desa',
        'nama_kecamatan',
        'trisk',
        'skor_trisk',
        'kategori_risiko',
        'ta_ban',
        'skorta_ban',
        'ipt',
        'skor_ipt',
        'iker_ban',
        'skoriker',
        'geom',
        'raw_properties',
    ];

    protected $casts = [
        'trisk' => 'integer',
        'skor_trisk' => 'integer',
        'ta_ban' => 'integer',
        'skorta_ban' => 'integer',
        'ipt' => 'decimal:3',
        'skor_ipt' => 'integer',
        'iker_ban' => 'integer',
        'skoriker' => 'integer',
        'raw_properties' => 'array',
    ];

    public function kalurahan(): BelongsTo
    {
        return $this->belongsTo(DimKalurahan::class, 'kode_kalurahan', 'kode_kalurahan');
    }
}

