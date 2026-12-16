<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyDashboardTableRow extends Model
{
    protected $table = 'legacy_dashboard_table_rows';

    protected $fillable = [
        'source_sha256',
        'source_row_number',
        'payload',
        'imported_at',
    ];

    protected $casts = [
        'source_row_number' => 'integer',
        'payload' => 'array',
        'imported_at' => 'datetime',
    ];
}
