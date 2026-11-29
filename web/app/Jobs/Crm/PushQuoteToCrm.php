<?php

namespace App\Jobs\Crm;

use App\Models\QuoteRequest;

class PushQuoteToCrm extends PushToCrm
{
    public function __construct(QuoteRequest $quoteRequest)
    {
        parent::__construct($quoteRequest);
    }

    protected function action(): string
    {
        return 'push_quote';
    }
}
