<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wfs_sync_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('cycle_id', 60)->nullable()->index();
            $table->timestamp('executed_at')->index();
            $table->string('layer', 100)->index();
            $table->string('type_name', 150)->nullable();
            $table->string('status', 20)->index(); // SUCCESS / FAILED
            $table->integer('feature_count')->default(0);
            $table->integer('inserted_count')->default(0);
            $table->integer('updated_count')->default(0);
            $table->integer('deleted_count')->default(0);
            $table->integer('unchanged_count')->default(0);
            $table->json('years_detected')->nullable();
            $table->decimal('duration_sec', 10, 3)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wfs_sync_logs');
    }
};
