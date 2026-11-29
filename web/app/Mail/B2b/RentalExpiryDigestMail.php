<?php

namespace App\Mail\B2b;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Daily digest for the admin: rental contracts that end within days and overdue returns.
 * Rows are plain arrays so the queued job does not depend on later data changes.
 */
class RentalExpiryDigestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array<string, mixed>>  $expiring  contracts ending within the window
     * @param  list<array<string, mixed>>  $overdue  ongoing contracts past their end date
     */
    public function __construct(public array $expiring, public array $overdue, public int $windowDays = 7)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: sprintf('[Toshiko] Hợp đồng thuê: %d sắp hết hạn, %d quá hạn trả', count($this->expiring), count($this->overdue)));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.b2b.rental-expiry');
    }
}
