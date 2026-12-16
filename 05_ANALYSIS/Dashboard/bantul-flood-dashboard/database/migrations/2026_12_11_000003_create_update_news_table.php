<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_news', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('cycle_id', 60)->unique();
            $table->string('status', 20); // SUCCESS | PARTIAL
            $table->boolean('is_partial')->default(false);
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->string('title', 200);
            $table->text('summary')->nullable();
            $table->boolean('rainfall_changed')->default(false);
            $table->boolean('wfs_changed')->default(false);
            $table->boolean('idw_changed')->default(false);
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('update_news');
    }
};
