<?php

namespace App\Listeners\Sales;

use App\Events\OrderPaid;
use App\Mail\OrderPaidMail;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * OrderPaid → "payment received" to the customer, queued. Never throws: a
 * mail problem must not turn a booked payment into an error for the gateway.
 */
class SendOrderPaidMail
{
    public function handle(OrderPaid $event): void
    {
        if (blank($event->order->customer_email)) {
            return;
        }

        try {
            Mail::to($event->order->customer_email)->queue(new OrderPaidMail($event->order, $event->payment));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
