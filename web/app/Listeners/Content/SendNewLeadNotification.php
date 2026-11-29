<?php

namespace App\Listeners\Content;

use App\Events\LeadCreated;
use App\Mail\Content\NewLeadAdminMail;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Queues the "new lead" e-mail to the sales team. Never throws: a broken mail setup must not
 * turn a stored lead into an error for the visitor.
 */
class SendNewLeadNotification
{
    public function handle(LeadCreated $event): void
    {
        $to = trim((string) (Settings::get('checkout.lead_notify_email') ?: Settings::get('checkout.order_notify_email')));

        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        try {
            Mail::to($to)->queue(new NewLeadAdminMail($event->lead->loadMissing('product')));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
