<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyDashboardTableSource extends Model
{
    protected $table = 'legacy_dashboard_table_sources';

    protected $fillable = [
        'table_name',
        'source_file',
        'source_sha256',
        'row_count',
        'columns',
        'reconstructable_from_operational',
        'classification',
        'notes',
        'imported_at',
    ];

    protected $casts = [
        'row_count' => 'integer',
        'columns' => 'array',
        'reconstructable_from_operational' => 'boolean',
        'imported_at' => 'datetime',
    ];
}
