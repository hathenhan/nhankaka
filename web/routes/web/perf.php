<?php

/*
 | Resized image derivatives (/img/{width}/{path}).
 | Module: perf (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\View\Styleguide\StyleguideData;
use Illuminate\Support\Facades\Route;

/*
 | Design-system styleguide (owned by the design system, not by perf): every shared
 | component in all its states. Local and testing only; never registered in production.
 */
if (app()->environment('local', 'testing')) {
    Route::get('/__styleguide', static fn (StyleguideData $data) => view('styleguide', $data->get()))
        ->name('styleguide');
}
