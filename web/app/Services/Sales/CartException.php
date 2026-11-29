<?php

namespace App\Services\Sales;

use RuntimeException;

/**
 * A cart operation that cannot be carried out. The message is Vietnamese and can
 * be shown to the customer as it is; `field` names the input it belongs to.
 */
class CartException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'product_id')
    {
        parent::__construct($message);
    }
}
