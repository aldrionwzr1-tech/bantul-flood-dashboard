<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 1. Jadwal Mingguan Pemutakhiran Rutin (Setiap Senin pukul 02:00 WIB)
Schedule::command('bantul:sync-rainfall --delay=150')
    ->weeklyOn(1, '02:00')
    ->withoutOverlapping()
    ->runInBackground();

// 2. Jadwal Bulanan Pengarsipan Snapshot (Setiap tanggal 1 pukul 01:00 WIB menjelang penutupan laporan berkala)
Schedule::command('bantul:sync-rainfall --delay=150 --force')
    ->monthlyOn(1, '01:00')
    ->withoutOverlapping()
    ->runInBackground();

