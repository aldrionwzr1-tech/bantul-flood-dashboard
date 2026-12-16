<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─────────────────────────────────────────────────────────────────────────────
// Bantul Flood Intelligence — Scheduler Pembaruan Dataset Terjadwal
//
// Karakteristik Dataset:
// Data curah hujan Satu Data Bantul dan WFS Geoportal adalah agregasi statistik
// berkala bulanan/tahunan (BUKAN sensor telemetri real-time per detik/menit).
// Siklus mingguan & bulanan pada jam sepi server (01:00–02:30 WIB) merupakan
// jadwal yang tepat untuk menjaga stabilitas dan efisiensi sumber daya.
// ─────────────────────────────────────────────────────────────────────────────

// 1. Jadwal Mingguan Pemutakhiran Rutin (Setiap Senin pukul 02:00 WIB, kecuali tanggal 1)
// Catatan: Interpolasi spasial IDW sudah dijalankan otomatis oleh bantul:sync-rainfall
// setelah sinkronisasi selesai (tanpa --no-interpolate), sehingga tidak perlu jadwal terpisah.
Schedule::command('bantul:sync-rainfall --delay=150 --timeout=10')
    ->weeklyOn(1, '02:00')
    ->timezone('Asia/Jakarta')
    ->when(fn () => now('Asia/Jakarta')->day !== 1)
    ->withoutOverlapping()
    ->runInBackground();

// 2. Jadwal Bulanan Pengarsipan Snapshot (Setiap tanggal 1 pukul 01:00 WIB)
Schedule::command('bantul:sync-rainfall --delay=150 --timeout=10 --force')
    ->monthlyOn(1, '01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->runInBackground();

// 3. Jadwal Mingguan Sinkronisasi 4 Layer WFS GeoNode (Setiap Minggu pukul 03:00 WIB)
Schedule::command('bantul:sync-wfs --timeout=60')
    ->weeklyOn(0, '03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->runInBackground();

