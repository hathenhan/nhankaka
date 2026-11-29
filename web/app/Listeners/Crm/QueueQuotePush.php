<?php

namespace App\Listeners\Crm;

use App\Events\QuoteRequested;
use App\Jobs\Crm\PushQuoteToCrm;

class QueueQuotePush
{
    public function handle(QuoteRequested $event): void
    {
        PushQuoteToCrm::dispatch($event->quoteRequest);
    }
}
