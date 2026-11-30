<?php

use Illuminate\Support\Facades\Schedule;

/*
 | Scheduled tasks (cron: `* * * * * php artisan schedule:run`, see deploy/crontab).
 | One line per command, each command exactly once (tests/Feature/Integration/SchedulerTest.php).
 */

// Payment module: close online payments that were never finished.
Schedule::command('payments:expire-pending')->everyTenMinutes()->withoutOverlapping();

// Sales module: cancel orders still unpaid through an online gateway after payment.stale_order_cancel_minutes
// (120), giving back their stock, flash-sale quota and coupon use. COD / bank transfer / instalment are never touched.
Schedule::command('orders:cancel-stale')->everyTenMinutes()->withoutOverlapping();

// CRM module: push again the orders, leads and quote requests whose sync failed (a no-op while CRM is off).
Schedule::command('crm:retry-failed')->hourlyAt(23)->withoutOverlapping();

// b2b module: rental contracts become active on their start date; admin digest of contracts about to end.
Schedule::command('rentals:sync-status')->dailyAt('00:20')->withoutOverlapping();
Schedule::command('rentals:remind-expiring')->dailyAt('08:07')->withoutOverlapping();

// Perf module: drop failed queue jobs older than a week (index failed_jobs.failed_at).
Schedule::command('queue:prune-failed', ['--hours' => 168])->dailyAt('03:17')->withoutOverlapping();

// Perf module: the database cache store never deletes expired rows itself (cached pages, counters, locks).
Schedule::command('cache:prune-expired')->everyFifteenMinutes()->withoutOverlapping();

// Account module: remove expired password-reset tokens (admin and customer brokers).
Schedule::command('auth:clear-resets')->dailyAt('03:37')->withoutOverlapping();
Schedule::command('auth:clear-resets', ['customers'])->dailyAt('03:41')->withoutOverlapping();
