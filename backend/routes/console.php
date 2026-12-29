<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwal produksi: rekonsiliasi reservasi tanpa mengulang POST berbayar, dan sinkronisasi katalog suara baca-saja.
Schedule::command('kriukarta:reconcile --dry-run')->dailyAt('02:30');
Schedule::command('kriukarta:sync-voices --read-only')->everyFifteenMinutes()->withoutOverlapping();
