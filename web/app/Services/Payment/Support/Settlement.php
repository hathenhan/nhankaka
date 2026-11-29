<?php

namespace App\Services\Payment\Support;

use App\Models\Payment;

/**
 * Result of applying a gateway notification to a payment.
 */
final readonly class Settlement
{
    public function __construct(
        public SettlementOutcome $outcome,
        public ?Payment $payment = null,
        public string $message = '',
    ) {}
}
