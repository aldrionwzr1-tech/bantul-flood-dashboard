<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncCycle extends Model
{
    protected $table = 'sync_cycles';

    protected $primaryKey = 'cycle_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'cycle_id',
        'trigger_source',
        'started_at',
        'completed_at',
        'status',
        'rainfall_status',
        'wfs_status',
        'idw_status',
        'synced_count',
        'failed_count',
        'error_message',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'synced_count' => 'integer',
        'failed_count' => 'integer',
    ];
}
