<?php

namespace App\Jobs\Crm;

use App\Models\Lead;

class PushLeadToCrm extends PushToCrm
{
    public function __construct(Lead $lead)
    {
        parent::__construct($lead);
    }

    protected function action(): string
    {
        return 'push_lead';
    }
}
