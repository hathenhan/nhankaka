<?php

/*
 | Quote requests and the forklift battery finder.
 | Module: b2b (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\Http\Controllers\B2b\BatteryFinderController;
use App\Http\Controllers\B2b\QuoteController;
use Illuminate\Support\Facades\Route;

Route::get('/bao-gia', [QuoteController::class, 'create'])
    ->middleware('page-cache')
    ->name('quote.create');
Route::post('/bao-gia', [QuoteController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('quote.store');
Route::get('/bao-gia/cam-on/{quote:code}', [QuoteController::class, 'thanks'])
    ->where('quote', '[A-Za-z0-9\-]+')
    ->name('quote.thanks');

Route::get('/chon-pin-xe-nang', BatteryFinderController::class)
    ->middleware('page-cache')
    ->name('battery.finder');
