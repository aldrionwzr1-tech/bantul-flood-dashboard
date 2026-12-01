<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('api_sync_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamp('executed_at')->index();
            $table->string('id_data', 50)->index();
            $table->string('kelompok', 100)->nullable();
            $table->integer('http_status')->nullable();
            $table->decimal('response_time_ms', 10, 2)->nullable();
            $table->integer('record_count')->nullable();
            $table->string('sync_status', 50)->index();
            $table->boolean('fallback_used')->default(false);
            $table->text('error_message')->nullable();
            $table->json('payload_snapshot')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_sync_logs');
    }
};

