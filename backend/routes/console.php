<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the server cron running `php artisan schedule:run` every minute (docs/DEPLOYMENT.md).
Schedule::command('bana:remind-pending-orders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('bana:finish-account-deletions')->hourly()->withoutOverlapping();
Schedule::command('bana:check-payments')->everyFiveMinutes()->withoutOverlapping();
