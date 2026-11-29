<?php

namespace App\Http\Controllers\Account\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login, registration and password recovery pages are for guests: a logged-in
 * customer goes to the dashboard. Must run after EnsureCustomerIsActive.
 */
class RedirectIfCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('account.dashboard');
        }

        return $next($request);
    }
}
