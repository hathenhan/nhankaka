<?php

namespace App\Services\Payment;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Decides whether the visitor may act on an order (start a payment for it).
 *
 * Three proofs are accepted, any one is enough:
 *  1. the order's access token, as `t` in the query string or the form body;
 *  2. being logged in as the customer who owns the order;
 *  3. the browser session that placed the order: checkout (and a verified
 *     gateway return) remember the order code under {@see self::SESSION_KEY}.
 */
final class OrderAccess
{
    /**
     * Session key holding the codes of the orders this browser placed.
     */
    public const SESSION_KEY = 'placed_orders';

    /**
     * Codes kept per session; older ones drop off.
     */
    private const REMEMBERED = 20;

    public function allows(Request $request, Order $order): bool
    {
        $token = $request->input('t');

        if (is_string($token) && $order->hasValidAccessToken($token)) {
            return true;
        }

        $customerId = Auth::guard('customer')->id();

        if ($customerId !== null && $order->customer_id !== null && (int) $customerId === (int) $order->customer_id) {
            return true;
        }

        return in_array((string) $order->code, $this->remembered($request), true);
    }

    /**
     * Remember that this browser session may open the order.
     */
    public function remember(Request $request, Order $order): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $codes = $this->remembered($request);
        $codes[] = (string) $order->code;

        $request->session()->put(self::SESSION_KEY, array_slice(array_values(array_unique($codes)), -self::REMEMBERED));
    }

    /**
     * @return list<string>
     */
    private function remembered(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $codes = $request->session()->get(self::SESSION_KEY, []);

        return is_array($codes) ? array_values(array_filter($codes, 'is_string')) : [];
    }
}
