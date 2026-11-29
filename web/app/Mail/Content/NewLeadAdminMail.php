<?php

namespace App\Mail\Content;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the sales team that a visitor left a callback / contact request.
 */
class NewLeadAdminMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Lead $lead)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Toshiko] '.$this->lead->type->label().': '.$this->lead->phone);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.content.new-lead');
    }
}
