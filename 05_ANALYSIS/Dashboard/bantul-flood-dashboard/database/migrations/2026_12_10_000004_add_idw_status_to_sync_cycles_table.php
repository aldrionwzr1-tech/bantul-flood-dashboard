<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_cycles', function (Blueprint $table) {
            $table->string('idw_status', 20)->nullable()->after('wfs_status');
        });
    }

    public function down(): void
    {
        Schema::table('sync_cycles', function (Blueprint $table) {
            $table->dropColumn('idw_status');
        });
    }
};
