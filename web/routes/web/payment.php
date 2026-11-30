<?php

/*
 | Payment start, gateway return / IPN, bank-transfer webhook, instalment.
 | Module: payment (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\Http\Controllers\Payment\BankTransferWebhookController;
use App\Http\Controllers\Payment\GatewayIpnController;
use App\Http\Controllers\Payment\GatewayReturnController;
use App\Http\Controllers\Payment\InstallmentController;
use App\Http\Controllers\Payment\StartPaymentController;
use Illuminate\Support\Facades\Route;

// Every throttle carries its own prefix (third argument): un-prefixed `throttle:x,y` routes share one
// counter per IP, so a few search suggestions or compare clicks would lock a customer out of paying.

// Start (or restart) a payment of an order. The amount always comes from the order.
Route::post('/don-hang/{order:code}/thanh-toan', StartPaymentController::class)
    ->middleware('throttle:20,1,payment-start')
    ->name('payment.start');

// The customer's browser coming back from a gateway.
Route::get('/payment/{gateway}/return', GatewayReturnController::class)
    ->where('gateway', '[a-z_]+')
    ->middleware('throttle:60,1,payment-return')
    ->name('payment.return');

// Server-to-server notifications: no session, no cookies, no CSRF token; authenticated by signature.
Route::match(['get', 'post'], '/payment/{gateway}/ipn', GatewayIpnController::class)
    ->where('gateway', '[a-z_]+')
    ->withoutMiddleware('web')
    ->middleware('throttle:payment-ipn')
    ->name('payment.ipn');

Route::post('/webhooks/bank-transfer', BankTransferWebhookController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:payment-ipn')
    ->name('payment.bank-webhook');

// Instalment calculator and request.
Route::get('/tra-gop/{product:slug}', [InstallmentController::class, 'show'])->name('installment.show');
Route::post('/tra-gop/{product:slug}', [InstallmentController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('installment.store');
