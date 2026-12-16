<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PortalRainfallFetch extends Model
{
    protected $table = 'portal_rainfall_fetches';

    protected $fillable = [
        'id_data',
        'instansi_code',
        'source_url',
        'html_sha256',
        'http_status',
        'byte_length',
        'fetched_at',
        'parser_version',
        'structure_status',
        'calibration_status',
        'calibration_detail',
        'error_message',
    ];

    protected $casts = [
        'http_status' => 'integer',
        'byte_length' => 'integer',
        'fetched_at' => 'datetime',
        'calibration_detail' => 'array',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(PortalRainfallValue::class, 'fetch_id');
    }
}
