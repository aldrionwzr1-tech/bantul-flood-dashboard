<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dim_kalurahan', function (Blueprint $table) {
            $table->string('kode_kalurahan', 10)->primary();
            $table->string('kode_kapanewon', 10)->index();
            $table->string('nama_kalurahan', 100)->unique();
            $table->string('nama_kalurahan_normalisasi', 100)->index();
            $table->decimal('luas_wilayah_ha', 12, 4)->nullable();

            // Pada SQLite (pengujian lokal), gunakan tipe geometri Blueprint
            if (DB::getDriverName() !== 'pgsql') {
                $table->geometry('geom')->nullable();
            }

            $table->foreign('kode_kapanewon')
                ->references('kode_kapanewon')
                ->on('dim_kapanewon')
                ->onUpdate('cascade')
                ->onDelete('restrict');

            $table->timestamps();
        });

        // Pada PostgreSQL, tambahkan kolom PostGIS dan indeks spasial GIST via DB::statement
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dim_kalurahan ADD COLUMN geom geometry(MultiPolygon, 4326);');
            DB::statement('CREATE INDEX idx_dim_kalurahan_geom ON dim_kalurahan USING GIST (geom);');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dim_kalurahan');
    }
};
