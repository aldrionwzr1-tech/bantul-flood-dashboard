<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UpdateNews extends Model
{
    protected $table = 'update_news';

    protected $fillable = [
        'cycle_id',
        'status',
        'is_partial',
        'completed_at',
        'published_at',
        'title',
        'summary',
        'rainfall_changed',
        'wfs_changed',
        'idw_changed',
        'details',
    ];

    protected $casts = [
        'is_partial' => 'boolean',
        'completed_at' => 'datetime',
        'published_at' => 'datetime',
        'rainfall_changed' => 'boolean',
        'wfs_changed' => 'boolean',
        'idw_changed' => 'boolean',
        'details' => 'array',
    ];
}
