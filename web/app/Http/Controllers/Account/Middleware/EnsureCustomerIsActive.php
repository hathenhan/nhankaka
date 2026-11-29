<?php

namespace App\Http\Controllers\Account\Middleware;

use App\Models\Customer;
use App\Services\Account\CustomerSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every /tai-khoan route. The customer guard checks neither `is_active`
 * nor a password that changed elsewhere, so this does both:
 *  - a customer who was deactivated while logged in is logged out;
 *  - a session whose password fingerprint no longer matches (the password was
 *    changed or reset from another browser) is logged out.
 * The visitor then continues as a guest: protected pages redirect to the login.
 */
class EnsureCustomerIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('customer');

        /** @var Customer|null $customer */
        $customer = $guard->user();

        if ($customer !== null && (! $customer->is_active || ! CustomerSession::matchesPassword($request, $customer))) {
            CustomerSession::logout($request);
        }

        return $next($request);
    }
}
