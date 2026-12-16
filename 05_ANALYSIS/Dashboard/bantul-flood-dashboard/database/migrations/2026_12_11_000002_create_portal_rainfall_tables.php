<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_rainfall_fetches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('id_data', 20)->index();
            $table->string('instansi_code', 10)->nullable();
            $table->text('source_url');
            $table->char('html_sha256', 64)->index();
            $table->integer('http_status')->nullable();
            $table->unsignedBigInteger('byte_length')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->string('parser_version', 20)->default('v1');
            $table->string('structure_status', 20)->default('INVALID');
            $table->string('calibration_status', 20)->default('SKIPPED');
            $table->json('calibration_detail')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique(['id_data', 'html_sha256'], 'uq_portal_fetch_indicator_sha');
        });

        Schema::create('portal_rainfall_values', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('fetch_id')->constrained('portal_rainfall_fetches')->cascadeOnDelete();
            $table->string('id_data', 20)->index();
            $table->string('data_id_detail', 30);
            $table->smallInteger('tahun');
            $table->smallInteger('bulan'); // 1..12; 0 = ringkasan indikator
            $table->decimal('nilai', 14, 6)->nullable();
            $table->string('status_raw', 30)->nullable();
            $table->string('status_normalized', 30)->nullable();
            $table->boolean('is_missing')->default(false);
            $table->boolean('is_zero')->default(false);
            $table->string('period_type', 20)->default('BULANAN');
            $table->timestamps();

            $table->unique(
                ['fetch_id', 'data_id_detail', 'tahun', 'bulan'],
                'uq_portal_value_fetch_detail_year_month'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_rainfall_values');
        Schema::dropIfExists('portal_rainfall_fetches');
    }
};
