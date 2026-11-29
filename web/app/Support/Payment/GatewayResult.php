<?php

namespace App\Support\Payment;

use App\Models\Payment;

/**
 * Outcome a gateway driver read from a browser return (PaymentGateway::handleReturn()).
 *
 * `success` is only meaningful together with `signatureValid`: a result whose
 * signature did not verify must never change the state of a payment or an order.
 */
final readonly class GatewayResult
{
    /**
     * @param  bool  $success  the gateway reports the payment as paid
     * @param  Payment|null  $payment  our payment row, when the reference could be matched
     * @param  string  $message  Vietnamese message for the customer
     * @param  string|null  $gatewayTxnId  the gateway's own transaction id
     * @param  bool  $signatureValid  false when the checksum / signature did not verify
     * @param  array<string, mixed>  $raw  the gateway parameters, for payments.response_payload
     */
    public function __construct(
        public bool $success,
        public ?Payment $payment,
        public string $message,
        public ?string $gatewayTxnId = null,
        public bool $signatureValid = true,
        public array $raw = [],
    ) {}

    /**
     * Paid and trustworthy: the only case in which a payment may be marked as succeeded.
     */
    public function isTrustedSuccess(): bool
    {
        return $this->success && $this->signatureValid && $this->payment !== null;
    }
}
