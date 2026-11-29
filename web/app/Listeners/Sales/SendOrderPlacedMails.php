<?php

namespace App\Listeners\Sales;

use App\Events\OrderPlaced;
use App\Mail\NewOrderAdminMail;
use App\Mail\OrderPlacedMail;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * OrderPlaced → confirmation to the customer (when an e-mail address was given)
 * and a notification to the shop (setting `checkout.order_notify_email`, one or
 * several addresses separated by commas). Both are queued. A failure is reported
 * and swallowed: e-mail must never break checkout.
 */
class SendOrderPlacedMails
{
    public function handle(OrderPlaced $event): void
    {
        $order = $event->order;

        if (filled($order->customer_email)) {
            try {
                Mail::to($order->customer_email)->queue(new OrderPlacedMail($order));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $recipients = self::notifyAddresses();

        if ($recipients !== []) {
            try {
                Mail::to($recipients)->queue(new NewOrderAdminMail($order));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function notifyAddresses(): array
    {
        $value = Settings::get('checkout.order_notify_email');
        $parts = is_array($value) ? $value : preg_split('/[,;\s]+/', (string) $value);

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $part): string => is_string($part) ? trim($part) : '', $parts ?: []),
            static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
        )));
    }
}
