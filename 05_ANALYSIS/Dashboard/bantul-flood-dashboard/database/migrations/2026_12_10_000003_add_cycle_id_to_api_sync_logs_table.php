<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_sync_logs', function (Blueprint $table) {
            // Nullable: 354 baris historis tetap NULL dan tidak diubah.
            $table->string('cycle_id', 60)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('api_sync_logs', function (Blueprint $table) {
            $table->dropIndex(['cycle_id']);
            $table->dropColumn('cycle_id');
        });
    }
};
