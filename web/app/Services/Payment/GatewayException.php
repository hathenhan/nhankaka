<?php

namespace App\Services\Payment;

use RuntimeException;
use Throwable;

/**
 * A gateway could not start a payment (unreachable, refused the request,
 * amount outside its limits…). The message is Vietnamese and safe to show to
 * the customer; the context is for the log and never holds credentials.
 */
final class GatewayException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, public readonly array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
