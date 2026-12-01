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
        Schema::create('dim_stasiun', function (Blueprint $table) {
            $table->increments('station_id');
            $table->string('nama_stasiun', 100)->unique();
            $table->string('nama_stasiun_normalisasi', 100)->index();
            $table->integer('objectid')->nullable();
            $table->string('fcode', 50)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            // Pada SQLite (pengujian lokal), gunakan tipe geometri Blueprint
            if (DB::getDriverName() !== 'pgsql') {
                $table->geometry('geom')->nullable();
            }

            $table->json('raw_properties')->nullable();
            $table->timestamps();
        });

        // Pada PostgreSQL, tambahkan kolom PostGIS dan indeks spasial GIST via DB::statement
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dim_stasiun ADD COLUMN geom geometry(Point, 4326);');
            DB::statement('CREATE INDEX idx_dim_stasiun_geom ON dim_stasiun USING GIST (geom);');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dim_stasiun');
    }
};
