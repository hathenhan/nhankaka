<?php

namespace App\Services\Payment\Support;

/**
 * What PaymentManager::settle() did with a notification.
 */
enum SettlementOutcome: string
{
    /** Signature check failed: nothing was read or changed. */
    case InvalidSignature = 'invalid_signature';

    /** No payment of this gateway carries the reference: nothing was created. */
    case NotFound = 'not_found';

    /** The reported amount or currency differs from our payment row: not credited. */
    case AmountMismatch = 'amount_mismatch';

    /** The payment was credited to the order by this call. */
    case Succeeded = 'succeeded';

    /** The payment had been credited before: nothing changed (replay / second channel). */
    case AlreadySucceeded = 'already_succeeded';

    /** The failure was recorded by this call. */
    case Failed = 'failed';

    /** The cancellation was recorded by this call. */
    case Cancelled = 'cancelled';

    /** The payment was already failed / refunded: nothing changed. */
    case AlreadyFinal = 'already_final';

    /** The gateway has not decided yet: nothing changed. */
    case Pending = 'pending';

    public function isPaid(): bool
    {
        return $this === self::Succeeded || $this === self::AlreadySucceeded;
    }

    /**
     * The notification was a repeat of something already processed.
     */
    public function isDuplicate(): bool
    {
        return $this === self::AlreadySucceeded || $this === self::AlreadyFinal;
    }
}
