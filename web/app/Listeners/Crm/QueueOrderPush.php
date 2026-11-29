<?php

namespace App\Listeners\Crm;

use App\Events\OrderPlaced;
use App\Jobs\Crm\PushOrderToCrm;

class QueueOrderPush
{
    public function handle(OrderPlaced $event): void
    {
        PushOrderToCrm::dispatch($event->order);
    }
}
