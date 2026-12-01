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
        Schema::create('fact_curah_hujan', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('station_id')->nullable()->index();
            $table->string('id_data', 50)->index();
            $table->string('nama_indikator', 255);
            $table->integer('tahun')->index();
            $table->integer('bulan')->default(0); // 0 = Tahunan, 1..12 = Bulanan
            $table->string('jenis_periode', 20); // 'BULANAN' / 'TAHUNAN'
            $table->decimal('curah_hujan_mm', 10, 2)->nullable(); // Nullable untuk 'n/a' / 'tidakada'
            $table->string('value_raw', 50)->nullable();
            $table->string('status_data', 50)->nullable();
            $table->timestamps();

            $table->foreign('station_id')
                ->references('station_id')
                ->on('dim_stasiun')
                ->onUpdate('cascade')
                ->onDelete('set null');

            $table->unique(['id_data', 'tahun', 'bulan'], 'uq_fact_curah_hujan_periode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fact_curah_hujan');
    }
};

