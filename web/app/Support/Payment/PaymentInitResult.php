<?php

namespace App\Support\Payment;

/**
 * What a gateway wants the browser to do after PaymentGateway::initiate():
 * go to the gateway (redirect), show one of our views (QR code, bank details),
 * or nothing (cash on delivery).
 */
final readonly class PaymentInitResult
{
    /**
     * @param  array<string, mixed>  $viewData
     */
    private function __construct(
        public ?string $redirectUrl = null,
        public ?string $view = null,
        public array $viewData = [],
    ) {}

    public static function redirect(string $url): self
    {
        return new self(redirectUrl: $url);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function view(string $view, array $data = []): self
    {
        return new self(view: $view, viewData: $data);
    }

    public static function none(): self
    {
        return new self;
    }

    public function isRedirect(): bool
    {
        return $this->redirectUrl !== null && $this->redirectUrl !== '';
    }

    public function isView(): bool
    {
        return $this->view !== null && $this->view !== '';
    }

    public function isNone(): bool
    {
        return ! $this->isRedirect() && ! $this->isView();
    }
}
