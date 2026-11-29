<?php

namespace App\Services\Account;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Login, logout and the "password changed elsewhere" fingerprint of the customer session.
 *
 * Only the customer guard is touched: the admin panel (guard `web`) shares the
 * session cookie but must stay logged in.
 */
final class CustomerSession
{
    private const FINGERPRINT = 'account.password_fingerprint';

    /**
     * Log the customer in and start a fresh session ID (fixation). The data of the
     * old session, the cart included, is kept.
     */
    public static function login(Request $request, Customer $customer, bool $remember): void
    {
        Auth::guard('customer')->login($customer, $remember);

        $request->session()->regenerate();
        self::remember($request, $customer);

        $customer->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    public static function logout(Request $request): void
    {
        Auth::guard('customer')->logout();

        if ($request->hasSession()) {
            $request->session()->forget(self::FINGERPRINT);
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Store the fingerprint of the current password in this session.
     */
    public static function remember(Request $request, Customer $customer): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::FINGERPRINT, self::fingerprint($customer));
        }
    }

    /**
     * False when the password changed after this session was opened. A session
     * without a fingerprint (remember-me cookie) is adopted.
     */
    public static function matchesPassword(Request $request, Customer $customer): bool
    {
        if (! $request->hasSession()) {
            return true;
        }

        $stored = $request->session()->get(self::FINGERPRINT);

        if (! is_string($stored)) {
            self::remember($request, $customer);

            return true;
        }

        return hash_equals($stored, self::fingerprint($customer));
    }

    private static function fingerprint(Customer $customer): string
    {
        return hash_hmac('sha256', (string) $customer->getAuthPassword(), (string) config('app.key'));
    }
}
