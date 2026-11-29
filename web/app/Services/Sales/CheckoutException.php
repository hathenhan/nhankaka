<?php

namespace App\Services\Sales;

use RuntimeException;

/**
 * An order that cannot be placed as submitted (cart changed, coupon used up,
 * stock gone, payment option not available). The message is Vietnamese and can be
 * shown as it is. `cartChanged` tells the controller to send the customer back to
 * the cart instead of the checkout form.
 */
class CheckoutException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $cartChanged = false)
    {
        parent::__construct($message);
    }
}
