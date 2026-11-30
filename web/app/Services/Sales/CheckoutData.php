<?php

namespace App\Services\Sales;

use App\Enums\PaymentOption;

/**
 * Everything a customer decides at checkout, already validated
 * (App\Http\Requests\Sales\CheckoutRequest). An explicit DTO: no request array
 * is ever mass-assigned to an order, and no price or total is taken from it
 * (`expectedTotal` only lets the server notice that the total changed since the
 * customer last saw it).
 */
final readonly class CheckoutData
{
    /**
     * @param  string  $token  One-time checkout token of the form (double-submit protection)
     * @param  string  $paymentMethod  Gateway code, already checked against the enabled gateways
     * @param  array<string, string|null>  $attribution  App\Support\Attribution::toArray()
     * @param  int|null  $expectedTotal  Order total the checkout page showed; only compared, never used as a price
     */
    public function __construct(
        public string $token,
        public string $customerName,
        public string $customerPhone,
        public ?string $customerEmail,
        public string $provinceCode,
        public ?string $ward,
        public string $addressLine,
        public ?string $note,
        public bool $wantsVatInvoice,
        public ?string $companyName,
        public ?string $companyTaxCode,
        public ?string $companyAddress,
        public string $paymentMethod,
        public PaymentOption $paymentOption = PaymentOption::Full,
        public ?int $customerId = null,
        public array $attribution = [],
        public ?int $expectedTotal = null,
    ) {}
}
