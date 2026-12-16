<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_idw_area_estimates', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('source_file', 200);
            $table->string('source_sha256', 64)->index();
            $table->unsignedInteger('source_row_number');
            $table->string('tingkat_wilayah', 20)->index();
            $table->string('wilayah', 100)->index();
            $table->string('kecamatan', 100)->nullable();
            $table->integer('tahun')->index();
            $table->decimal('curah_hujan_estimasi_mm', 14, 6);
            $table->integer('jumlah_lokasi_stasiun')->nullable();
            $table->integer('jumlah_seri_sumber')->nullable();
            $table->decimal('jarak_stasiun_terdekat_km', 12, 6)->nullable();
            $table->string('metode_estimasi', 120)->nullable();
            $table->string('metode_geometri_wilayah', 120)->nullable();
            $table->string('status_estimasi', 120)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->unique(['source_sha256', 'source_row_number'], 'uq_legacy_idw_source_row');
        });

        Schema::create('legacy_dashboard_table_sources', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('table_name', 120)->index();
            $table->string('source_file', 200);
            $table->string('source_sha256', 64)->unique();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('columns')->nullable();
            $table->boolean('reconstructable_from_operational')->default(false);
            $table->string('classification', 30)->default('ARCHIVE');
            $table->text('notes')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('legacy_dashboard_table_rows', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('source_sha256', 64)->index();
            $table->unsignedInteger('source_row_number');
            $table->json('payload');
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->unique(['source_sha256', 'source_row_number'], 'uq_legacy_table_source_row');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_dashboard_table_rows');
        Schema::dropIfExists('legacy_dashboard_table_sources');
        Schema::dropIfExists('legacy_idw_area_estimates');
    }
};
