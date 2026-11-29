<?php

namespace App\Listeners\B2b;

use App\Enums\OrderStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Services\B2b\RentalContractService;
use Throwable;

/**
 * Creates the rental contracts of an order when it is confirmed (OrderStatusChanged to confirmed) and
 * keeps the deposit status in step when a payment arrives afterwards (OrderPaid on an already
 * confirmed order). Both paths are idempotent. A failure is reported, never thrown into the order flow.
 */
class CreateRentalContracts
{
    public function __construct(private readonly RentalContractService $contracts) {}

    public function handle(OrderStatusChanged|OrderPaid $event): void
    {
        if ($event instanceof OrderStatusChanged && $event->to !== OrderStatus::Confirmed) {
            return;
        }

        try {
            $this->contracts->createForOrder($event->order);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
