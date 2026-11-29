<?php

namespace App\Services\Crm;

use RuntimeException;

/**
 * The CRM rejected a request, could not be reached or answered with something unexpected.
 * The message is Vietnamese and never contains credentials or tokens.
 */
class CrmException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, public readonly mixed $payload = null)
    {
        parent::__construct($message, $status ?? 0);
    }
}
