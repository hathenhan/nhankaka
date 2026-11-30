<?php

/*
 | Customer account: login, registration, password reset, dashboard (/tai-khoan/...).
 | Module: account (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls. Nothing here is cached or indexed.
 */

use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\AuthController;
use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\Middleware\EnsureCustomerIsActive;
use App\Http\Controllers\Account\Middleware\RedirectIfCustomer;
use App\Http\Controllers\Account\Middleware\RequireCustomer;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\ProfileController;
use Illuminate\Support\Facades\Route;

// EnsureCustomerIsActive is also part of the `web` group (bootstrap/app.php); naming it here keeps
// the account routes safe whatever the group contains (the middleware runs once per request).
Route::prefix('tai-khoan')->middleware(EnsureCustomerIsActive::class)->group(function (): void {
    // Guests only.
    Route::middleware(RedirectIfCustomer::class)->group(function (): void {
        Route::get('dang-nhap', [AuthController::class, 'showLogin'])->name('account.login');
        Route::post('dang-nhap', [AuthController::class, 'login'])->middleware('throttle:login')->name('account.login.submit');
        Route::get('dang-ky', [AuthController::class, 'showRegister'])->name('account.register');
        Route::post('dang-ky', [AuthController::class, 'register'])->middleware('throttle:forms')->name('account.register.submit');
        Route::get('quen-mat-khau', [PasswordController::class, 'showForgot'])->name('account.password.request');
        Route::post('quen-mat-khau', [PasswordController::class, 'sendLink'])->middleware('throttle:forms')->name('account.password.email');
        Route::get('dat-lai-mat-khau/{token}', [PasswordController::class, 'showReset'])->name('account.password.reset');
        Route::post('dat-lai-mat-khau', [PasswordController::class, 'reset'])->middleware('throttle:login')->name('account.password.update');
    });

    // Login state for cached pages (docs/ARCHITECTURE.md §12).
    Route::get('trang-thai', [AuthController::class, 'status'])->name('account.status');

    Route::post('dang-xuat', [AuthController::class, 'logout'])->name('account.logout');

    // Logged-in customers.
    Route::middleware(RequireCustomer::class)->group(function (): void {
        Route::get('/', DashboardController::class)->name('account.dashboard');

        Route::get('don-hang', [OrderController::class, 'index'])->name('account.orders');
        Route::get('don-hang/{code}', [OrderController::class, 'show'])->name('account.orders.show');

        Route::get('dia-chi', [AddressController::class, 'index'])->name('account.addresses');
        Route::get('dia-chi/them', [AddressController::class, 'create'])->name('account.addresses.create');
        Route::post('dia-chi', [AddressController::class, 'store'])->middleware('throttle:forms')->name('account.addresses.store');
        Route::get('dia-chi/{address}/sua', [AddressController::class, 'edit'])->whereNumber('address')->name('account.addresses.edit');
        Route::put('dia-chi/{address}', [AddressController::class, 'update'])->whereNumber('address')->name('account.addresses.update');
        Route::patch('dia-chi/{address}/mac-dinh', [AddressController::class, 'makeDefault'])->whereNumber('address')->name('account.addresses.default');
        Route::delete('dia-chi/{address}', [AddressController::class, 'destroy'])->whereNumber('address')->name('account.addresses.destroy');

        Route::get('thong-tin', [ProfileController::class, 'edit'])->name('account.profile');
        Route::put('thong-tin', [ProfileController::class, 'update'])->middleware('throttle:forms')->name('account.profile.update');
        Route::get('mat-khau', [ProfileController::class, 'editPassword'])->name('account.password');
        Route::put('mat-khau', [ProfileController::class, 'updatePassword'])->middleware('throttle:login')->name('account.password.change');
    });
});
