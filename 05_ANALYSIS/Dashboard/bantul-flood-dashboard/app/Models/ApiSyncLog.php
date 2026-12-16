<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiSyncLog extends Model
{
    protected $table = 'api_sync_logs';

    protected $fillable = [
        'cycle_id',
        'executed_at',
        'id_data',
        'kelompok',
        'http_status',
        'response_time_ms',
        'record_count',
        'sync_status',
        'fallback_used',
        'error_message',
        'payload_snapshot',
    ];

    protected $casts = [
        'executed_at' => 'datetime',
        'http_status' => 'integer',
        'response_time_ms' => 'decimal:2',
        'record_count' => 'integer',
        'fallback_used' => 'boolean',
        'payload_snapshot' => 'array',
    ];
}

