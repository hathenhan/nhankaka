<?php

namespace App\Jobs\Crm;

use App\Models\Order;

class PushOrderToCrm extends PushToCrm
{
    public function __construct(Order $order)
    {
        parent::__construct($order);
    }

    protected function action(): string
    {
        return 'push_order';
    }
}
