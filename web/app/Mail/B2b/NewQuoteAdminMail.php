<?php

namespace App\Mail\B2b;

use App\Models\QuoteRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the sales team that a B2B quote was requested.
 */
class NewQuoteAdminMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public QuoteRequest $quote)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: sprintf('[Toshiko] Yêu cầu báo giá %s: %s', $this->quote->code, $this->quote->customer_name));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.b2b.new-quote');
    }
}
