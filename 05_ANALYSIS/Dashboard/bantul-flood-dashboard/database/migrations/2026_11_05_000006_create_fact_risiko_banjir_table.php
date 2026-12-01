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
        Schema::create('fact_risiko_banjir', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('ogc_fid')->nullable()->unique();
            $table->string('kode_kalurahan', 10)->nullable()->index();
            $table->string('nama_desa', 100)->index();
            $table->string('nama_kecamatan', 100)->index();
            $table->integer('trisk')->index(); // Nilai 2 - 6
            $table->integer('skor_trisk')->index(); // Nilai 1 - 3
            $table->string('kategori_risiko', 50)->index(); // 'Rendah', 'Sedang', 'Tinggi'
            $table->integer('ta_ban')->nullable();
            $table->integer('skorta_ban')->nullable();
            $table->decimal('ipt', 10, 3)->nullable();
            $table->integer('skor_ipt')->nullable();
            $table->integer('iker_ban')->nullable();
            $table->integer('skoriker')->nullable();

            // Pada SQLite (pengujian lokal), gunakan tipe geometri Blueprint
            if (DB::getDriverName() !== 'pgsql') {
                $table->geometry('geom')->nullable();
            }

            $table->json('raw_properties')->nullable();
            $table->timestamps();

            $table->foreign('kode_kalurahan')
                ->references('kode_kalurahan')
                ->on('dim_kalurahan')
                ->onUpdate('cascade')
                ->onDelete('set null');
        });

        // Pada PostgreSQL, tambahkan kolom PostGIS dan indeks spasial GIST via DB::statement
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE fact_risiko_banjir ADD COLUMN geom geometry(MultiPolygon, 4326);');
            DB::statement('CREATE INDEX idx_fact_risiko_geom ON fact_risiko_banjir USING GIST (geom);');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fact_risiko_banjir');
    }
};
