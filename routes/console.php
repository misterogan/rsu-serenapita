<?php

use Illuminate\Support\Facades\Schedule;

// Dijalankan oleh "php artisan schedule:work" (lokal) atau cron "schedule:run" (server).
// Perintah memeriksa sendiri interval di menu Integrasi SIMRS.
Schedule::command('simrs:sync')->everyMinute()->withoutOverlapping();
Schedule::command('bpjs:sync')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('simrs:sync-kunjungan')->everyFifteenMinutes()->withoutOverlapping()->unlessBetween('02:00', '02:14');
Schedule::command('simrs:sync-stok')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('stok:snapshot')->dailyAt('23:50')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('simrs:sync-kunjungan --full')->dailyAt('02:00')->withoutOverlapping();
