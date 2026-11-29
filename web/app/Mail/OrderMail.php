<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\Payment\PaymentManager;
use App\View\Storefront;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Base of the order e-mails: queued, Vietnamese, an HTML part in the brand
 * colours (resources/views/mail/layout) plus a plain-text part.
 *
 * Every template receives: $order (with items), $site (Storefront::site()),
 * $orderUrl (absolute link with the access token), $methodLabel.
 */
abstract class OrderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * A failed send is retried a few times, then dropped: an e-mail never blocks an order.
     */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public Order $order) {}

    abstract protected function subjectLine(): string;

    /**
     * Template name below `mail.orders.`; the text part is `<name>-text`.
     */
    abstract protected function template(): string;

    /**
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        return [];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        $this->order->loadMissing('items');

        return new Content(
            view: 'mail.orders.'.$this->template(),
            text: 'mail.orders.'.$this->template().'-text',
            with: [
                'order' => $this->order,
                'site' => Storefront::site(),
                'orderUrl' => url($this->order->signedUrl()),
                'methodLabel' => app(PaymentManager::class)->label((string) $this->order->payment_method),
            ] + $this->extraData(),
        );
    }

    protected function siteName(): string
    {
        return (string) (Storefront::site()['name'] ?? config('app.name'));
    }
}
