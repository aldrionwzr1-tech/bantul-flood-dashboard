<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalRainfallValue extends Model
{
    protected $table = 'portal_rainfall_values';

    protected $fillable = [
        'fetch_id',
        'id_data',
        'data_id_detail',
        'tahun',
        'bulan',
        'nilai',
        'status_raw',
        'status_normalized',
        'is_missing',
        'is_zero',
        'period_type',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'bulan' => 'integer',
        'nilai' => 'decimal:6',
        'is_missing' => 'boolean',
        'is_zero' => 'boolean',
    ];

    public function fetch(): BelongsTo
    {
        return $this->belongsTo(PortalRainfallFetch::class, 'fetch_id');
    }
}
