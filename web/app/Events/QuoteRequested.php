<?php

namespace App\Events;

use App\Models\QuoteRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A B2B quote request was submitted.
 */
class QuoteRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly QuoteRequest $quoteRequest) {}
}
