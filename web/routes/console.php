<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Payment module: close online payments that were never finished.
Illuminate\Support\Facades\Schedule::command('payments:expire-pending')->everyTenMinutes()->withoutOverlapping();

// Perf module: drop failed queue jobs older than a week (index failed_jobs.failed_at).
Illuminate\Support\Facades\Schedule::command('queue:prune-failed', ['--hours' => 168])->dailyAt('03:17')->withoutOverlapping();

// Scheduled tasks of other modules: add one line each below, prefixed with a comment naming the module.

// b2b module: rental contracts become active on their start date; admin digest of contracts about to end.
Illuminate\Support\Facades\Schedule::command('rentals:sync-status')->dailyAt('00:20')->withoutOverlapping();
Illuminate\Support\Facades\Schedule::command('rentals:remind-expiring')->dailyAt('08:07')->withoutOverlapping();
