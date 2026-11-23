<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduled publications are dispatched every minute; the command claims each row under a lock, so
// two overlapping runs cannot both dispatch the same schedule.
Schedule::command('publications:process-scheduled')->everyMinute()->withoutOverlapping();

// Detect revoked or expired Instagram tokens before a scheduled publication fails.
Schedule::command('accounts:verify')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
