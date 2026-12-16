<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WfsSyncLog extends Model
{
    protected $table = 'wfs_sync_logs';

    protected $fillable = [
        'cycle_id',
        'executed_at',
        'layer',
        'type_name',
        'status',
        'feature_count',
        'inserted_count',
        'updated_count',
        'deleted_count',
        'unchanged_count',
        'years_detected',
        'duration_sec',
        'error_message',
    ];

    protected $casts = [
        'executed_at' => 'datetime',
        'years_detected' => 'array',
        'duration_sec' => 'decimal:3',
        'feature_count' => 'integer',
        'inserted_count' => 'integer',
        'updated_count' => 'integer',
        'deleted_count' => 'integer',
        'unchanged_count' => 'integer',
    ];
}
