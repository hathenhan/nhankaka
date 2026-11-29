<?php

namespace App\Services\Payment\Support;

/**
 * What a gateway says about a payment in a return or a server notification.
 */
enum NotificationStatus: string
{
    /** The money has been collected. */
    case Paid = 'paid';

    /** The attempt ended without payment (declined, wrong OTP, timeout…). */
    case Failed = 'failed';

    /** The customer gave up at the gateway. */
    case Cancelled = 'cancelled';

    /** Not decided yet: nothing may change on our side. */
    case Pending = 'pending';
}
