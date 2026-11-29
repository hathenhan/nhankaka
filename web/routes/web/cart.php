<?php

/*
 | Cart, checkout, order page and order lookup.
 | Module: sales (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\Http\Controllers\Sales\CartController;
use App\Http\Controllers\Sales\CheckoutController;
use App\Http\Controllers\Sales\OrderController;
use Illuminate\Support\Facades\Route;

// Every throttle below carries its own prefix (third argument): without one, all `throttle:x,y`
// routes of a guest share a single counter per IP, and a few cart updates would lock checkout.

// Cart (session). Fixed paths first: {line} only matches a 16-hex line id.
Route::get('/gio-hang', [CartController::class, 'show'])->name('cart.show');
Route::get('/gio-hang/tom-tat', [CartController::class, 'summary'])->name('cart.summary');

Route::middleware('throttle:90,1,cart')->group(function (): void {
    Route::post('/gio-hang/them', [CartController::class, 'add'])->name('cart.add');
    Route::post('/gio-hang/ma-giam-gia', [CartController::class, 'applyCoupon'])
        ->middleware('throttle:20,1,coupon')
        ->name('cart.coupon.apply');
    Route::delete('/gio-hang/ma-giam-gia', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
    Route::patch('/gio-hang/{line}', [CartController::class, 'update'])
        ->where('line', '[a-f0-9]{16}')
        ->name('cart.update');
    Route::delete('/gio-hang/{line}', [CartController::class, 'remove'])
        ->where('line', '[a-f0-9]{16}')
        ->name('cart.remove');
});

// Checkout: one page, one POST.
Route::get('/thanh-toan', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/thanh-toan', [CheckoutController::class, 'place'])
    ->middleware('throttle:10,1,checkout')
    ->name('checkout.place');

// Order lookup by code + phone, and the order page (token, owner or placing session).
Route::get('/tra-cuu-don-hang', [OrderController::class, 'lookup'])->name('orders.lookup');
Route::post('/tra-cuu-don-hang', [OrderController::class, 'find'])
    ->middleware('throttle:5,1,order-lookup')
    ->name('orders.find');

Route::get('/don-hang/{order:code}', [OrderController::class, 'show'])
    ->where('order', '[A-Za-z0-9-]{4,30}')
    ->name('orders.show');
