<?php

namespace App\Services\Payment\BankTransfer;

use App\Models\Payment;

/**
 * What the reconciliation did with one bank transaction.
 */
final readonly class ReconciliationResult
{
    public const CREDITED = 'credited';

    /** The bank transaction had been processed before. */
    public const DUPLICATE = 'duplicate';

    /** No order code was found in the transfer content. */
    public const UNMATCHED = 'unmatched';

    /** Paid into another account than the configured receiving one (or none is configured). */
    public const OTHER_ACCOUNT = 'other_account';

    /** Not an incoming transfer, or unusable data. */
    public const IGNORED = 'ignored';

    /**
     * @param  string|null  $match  for a credited transfer: exact | partial | overpaid
     */
    public function __construct(
        public string $status,
        public ?Payment $payment = null,
        public ?string $match = null,
    ) {}

    public function credited(): bool
    {
        return $this->status === self::CREDITED;
    }
}
