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
        Schema::create('fact_curah_hujan_interpolasi', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('tingkat_wilayah', 20)->index(); // 'KALURAHAN' / 'KAPANEWON'
            $table->string('wilayah', 100)->index();
            $table->string('kecamatan', 100)->nullable();
            $table->integer('tahun')->index();
            $table->decimal('curah_hujan_estimasi_mm', 10, 2);
            $table->decimal('jarak_stasiun_terdekat_km', 8, 2)->nullable();
            $table->integer('jumlah_stasiun_pengamat')->default(9);
            $table->string('metode_estimasi', 100)->default('IDW_POWER_2_TITIK_REPRESENTATIF');
            $table->string('status_estimasi', 100)->default('ESTIMASI_SPASIAL_TIDAK_RESMI');
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['wilayah', 'tingkat_wilayah', 'tahun'], 'uq_fact_interpolasi_wilayah_tahun');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fact_curah_hujan_interpolasi');
    }
};

