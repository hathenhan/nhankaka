<?php

namespace App\Http\Controllers\Account\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * `auth:customer` for the account routes. A class of its own because Laravel runs the
 * `auth` middleware before any other route middleware, i.e. before EnsureCustomerIsActive
 * has had the chance to log out a deactivated customer. The exception sends guests to
 * /tai-khoan/dang-nhap (bootstrap/app.php: redirectGuestsTo) and remembers the page.
 */
class RequireCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('customer')->check()) {
            throw new AuthenticationException('Unauthenticated.', ['customer']);
        }

        return $next($request);
    }
}
