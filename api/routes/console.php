<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep the local mirror fresh: incremental every 30 min, full sweep nightly.
// (Runs in the `scheduler` container — see docker-compose.yml.)
Schedule::command('lots:sync --recent=90 --max-pages=60')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

Schedule::command('lots:sync --max-pages=200')
    ->dailyAt('03:00')
    ->withoutOverlapping();
