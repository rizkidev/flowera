<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Shared chat files live 7 days only. Shared hosting has no daemon,
// so cPanel Cron must run `php artisan schedule:run` every minute;
// this daily job then fires from the scheduler.
Schedule::command('flowera:prune-expired-attachments')
    ->dailyAt('03:15')
    ->withoutOverlapping();
