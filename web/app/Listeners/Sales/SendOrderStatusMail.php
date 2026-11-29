<?php

namespace App\Listeners\Sales;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Mail\OrderStatusMail;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * OrderStatusChanged → status e-mail for the changes a customer cares about
 * (confirmed, shipping, completed, cancelled), queued, never throwing.
 *
 * A confirmation that was caused by a payment is not mailed: the "payment
 * received" e-mail of OrderPaid already says the order is confirmed.
 */
class SendOrderStatusMail
{
    public function handle(OrderStatusChanged $event): void
    {
        $order = $event->order;

        if (blank($order->customer_email) || ! OrderStatusMail::notifies($event->to)) {
            return;
        }

        if ($event->to === OrderStatus::Confirmed && $event->from === OrderStatus::Pending && $order->paid_total > 0) {
            return;
        }

        try {
            Mail::to($order->customer_email)->queue(new OrderStatusMail($order, $event->to));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
