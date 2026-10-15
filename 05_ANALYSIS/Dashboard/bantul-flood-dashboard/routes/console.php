<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwal berkala sinkronisasi data curah hujan historis dari Satu Data Bantul (mingguan pada hari Senin jam 02:00 WIB)
Schedule::command('bantul:sync-rainfall --delay=150')
    ->weeklyOn(1, '02:00')
    ->withoutOverlapping()
    ->runInBackground();

