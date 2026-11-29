<?php

namespace App\Services\Sales;

use App\Enums\PaymentOption;
use App\Support\Money;

/**
 * Every amount of an order (docs/ARCHITECTURE.md §6), computed by
 * {@see OrderCalculator::totals()} for the cart, the checkout page and the
 * placed order alike. All amounts are int VND.
 */
final readonly class CartTotals
{
    /**
     * @param  int  $itemCount  Sum of the line quantities
     * @param  int  $subtotal  Sale lines
     * @param  int  $rentalTotal  Rental fees for the whole chosen duration
     * @param  int  $depositTotal  Refundable rental deposits
     * @param  int  $discountTotal  Coupon discount (sale lines only)
     * @param  int  $shippingFee  Sale shipping fee + rental delivery fees that are known
     * @param  int  $rentalDeliveryFee  The part of $shippingFee that comes from rental plans
     * @param  bool  $deliveryQuotedLater  At least one rental line has its delivery fee quoted later
     * @param  int  $firstPeriod  Rental fees collected up front
     * @param  int  $grandTotal  subtotal + rentalTotal − discountTotal + shippingFee
     * @param  int  $payNowFull  amount_due_now with payment option "full"
     * @param  int  $payNowDeposit  amount_due_now with payment option "deposit" (= $payNowFull when not available)
     * @param  bool  $depositAvailable  The deposit option may be chosen for this cart
     * @param  int  $depositPercent  Percentage of the deposit option
     * @param  int  $amountDueNow  amount_due_now for $paymentOption
     */
    public function __construct(
        public int $itemCount,
        public int $subtotal,
        public int $rentalTotal,
        public int $depositTotal,
        public int $discountTotal,
        public int $shippingFee,
        public int $rentalDeliveryFee,
        public bool $deliveryQuotedLater,
        public int $firstPeriod,
        public int $grandTotal,
        public int $payNowFull,
        public int $payNowDeposit,
        public bool $depositAvailable,
        public int $depositPercent,
        public PaymentOption $paymentOption,
        public int $amountDueNow,
        public ?string $couponCode = null,
    ) {}

    /**
     * What the customer owes in the end: grand total plus the refundable deposits.
     */
    public function payable(): int
    {
        return $this->grandTotal + $this->depositTotal;
    }

    /**
     * What is left to pay after the amount due now (later rental periods, the rest after a deposit).
     */
    public function payLater(): int
    {
        return max(0, $this->payable() - $this->amountDueNow);
    }

    /**
     * Sale part of the shipping fee.
     */
    public function saleShippingFee(): int
    {
        return $this->shippingFee - $this->rentalDeliveryFee;
    }

    public function hasSale(): bool
    {
        return $this->subtotal > 0;
    }

    public function hasRental(): bool
    {
        return $this->rentalTotal > 0 || $this->depositTotal > 0;
    }

    /**
     * Plain data for JSON responses: every amount as int and as text.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $amounts = [
            'subtotal' => $this->subtotal,
            'rental_total' => $this->rentalTotal,
            'deposit_total' => $this->depositTotal,
            'discount_total' => $this->discountTotal,
            'shipping_fee' => $this->shippingFee,
            'first_period' => $this->firstPeriod,
            'grand_total' => $this->grandTotal,
            'payable' => $this->payable(),
            'amount_due_now' => $this->amountDueNow,
            'pay_now_full' => $this->payNowFull,
            'pay_now_deposit' => $this->payNowDeposit,
        ];

        $data = ['count' => $this->itemCount];

        foreach ($amounts as $key => $amount) {
            $data[$key] = $amount;
            $data[$key.'_text'] = Money::format($amount);
        }

        return $data + [
            'coupon_code' => $this->couponCode,
            'deposit_available' => $this->depositAvailable,
            'deposit_percent' => $this->depositPercent,
            'delivery_quoted_later' => $this->deliveryQuotedLater,
            'payment_option' => $this->paymentOption->value,
        ];
    }
}
