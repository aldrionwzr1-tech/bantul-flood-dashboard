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

// 1. Jadwal Mingguan Pemutakhiran Rutin (Setiap Senin pukul 02:00 WIB)
Schedule::command('bantul:sync-rainfall --delay=150')
    ->weeklyOn(1, '02:00')
    ->withoutOverlapping()
    ->runInBackground();

// 2. Jadwal Mingguan Rekalkulasi Interpolasi Spasial IDW (Setiap Senin pukul 02:30 WIB)
Schedule::command('bantul:interpolate-rainfall')
    ->weeklyOn(1, '02:30')
    ->withoutOverlapping()
    ->runInBackground();

// 3. Jadwal Bulanan Pengarsipan Snapshot (Setiap tanggal 1 pukul 01:00 WIB)
Schedule::command('bantul:sync-rainfall --delay=150 --force')
    ->monthlyOn(1, '01:00')
    ->withoutOverlapping()
    ->runInBackground();

