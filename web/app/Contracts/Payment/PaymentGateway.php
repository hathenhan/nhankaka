<?php

namespace App\Contracts\Payment;

use App\Models\Payment;
use App\Support\Payment\GatewayResult;
use App\Support\Payment\IpnResult;
use App\Support\Payment\PaymentInitResult;
use Illuminate\Http\Request;

/**
 * Driver of one payment method (docs/ARCHITECTURE.md §7). Implementations live in
 * App\Services\Payment\Gateways and are registered with the PaymentManager.
 *
 * A driver never changes an order or a payment row itself: it verifies and
 * translates what the gateway sent, and the PaymentManager applies the result
 * (markSucceeded / markFailed), which keeps the state changes idempotent.
 */
interface PaymentGateway
{
    /**
     * Stable code stored in orders.payment_method and payments.gateway:
     * cod, bank_transfer, vnpay, momo, zalopay, payos, installment.
     */
    public function code(): string;

    /**
     * Vietnamese name shown at checkout.
     */
    public function label(): string;

    /**
     * Vietnamese one-line explanation shown under the label.
     */
    public function description(): string;

    /**
     * Configured and switched on.
     */
    public function isEnabled(): bool;

    /**
     * True when the customer pays now through the gateway (redirect or QR);
     * false for cash on delivery and other offline methods.
     */
    public function isOnline(): bool;

    /**
     * Start the payment: a redirect to the gateway, a view to render (QR, bank
     * details) or nothing at all.
     */
    public function initiate(Payment $payment): PaymentInitResult;

    /**
     * The customer's browser coming back from the gateway. Must not be trusted
     * for more than display unless the signature is valid.
     */
    public function handleReturn(Request $request): GatewayResult;

    /**
     * Server-to-server notification. The returned body, status and headers are
     * sent back to the gateway verbatim.
     */
    public function handleIpn(Request $request): IpnResult;
}
