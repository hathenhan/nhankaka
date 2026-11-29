<?php

namespace App\Listeners\B2b;

use App\Events\QuoteRequested;
use App\Mail\B2b\NewQuoteAdminMail;
use App\Mail\B2b\QuoteReceivedMail;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Queues the admin notification of a new quote and, when the customer gave an e-mail address, the
 * confirmation to the customer. Never throws: a broken mail setup must not fail the request.
 */
class SendQuoteNotifications
{
    public function handle(QuoteRequested $event): void
    {
        $quote = $event->quoteRequest->loadMissing('product');

        $admin = trim((string) (Settings::get('checkout.lead_notify_email') ?: Settings::get('checkout.order_notify_email')));

        if ($admin !== '' && filter_var($admin, FILTER_VALIDATE_EMAIL) !== false) {
            $this->send(fn () => Mail::to($admin)->queue(new NewQuoteAdminMail($quote)));
        }

        if (filled($quote->email) && filter_var($quote->email, FILTER_VALIDATE_EMAIL) !== false) {
            $this->send(fn () => Mail::to($quote->email)->queue(new QuoteReceivedMail($quote)));
        }
    }

    private function send(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
