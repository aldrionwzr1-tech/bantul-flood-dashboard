<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_cycles', function (Blueprint $table) {
            $table->string('cycle_id', 60)->primary();
            $table->string('trigger_source', 50)->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable()->index();
            $table->string('status', 20)->default('PENDING')->index(); // PENDING/RUNNING/SUCCESS/PARTIAL/FAILED
            $table->string('rainfall_status', 20)->nullable();
            $table->string('wfs_status', 20)->nullable();
            $table->integer('synced_count')->default(0);
            $table->integer('failed_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_cycles');
    }
};
