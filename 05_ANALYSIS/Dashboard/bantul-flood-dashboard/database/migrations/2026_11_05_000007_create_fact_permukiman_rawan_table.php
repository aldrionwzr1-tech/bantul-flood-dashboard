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
        Schema::create('fact_permukiman_rawan', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('kode_wilayah', 10)->index();
            $table->string('nama_wilayah', 100)->index();
            $table->string('level_wilayah', 20)->index(); // 'KALURAHAN' / 'KAPANEWON'
            $table->integer('tahun')->index();
            $table->decimal('luas_permukiman_rawan_ha', 12, 4)->nullable(); // Nullable untuk 2016-2019 & 2024 parsial
            $table->timestamps();

            $table->unique(['nama_wilayah', 'level_wilayah', 'tahun'], 'uq_fact_permukiman_wilayah_tahun');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fact_permukiman_rawan');
    }
};

