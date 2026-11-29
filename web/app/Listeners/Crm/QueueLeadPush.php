<?php

namespace App\Listeners\Crm;

use App\Events\LeadCreated;
use App\Jobs\Crm\PushLeadToCrm;

class QueueLeadPush
{
    public function handle(LeadCreated $event): void
    {
        PushLeadToCrm::dispatch($event->lead);
    }
}
