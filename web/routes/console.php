<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Payment module: close online payments that were never finished.
Illuminate\Support\Facades\Schedule::command('payments:expire-pending')->everyTenMinutes()->withoutOverlapping();
