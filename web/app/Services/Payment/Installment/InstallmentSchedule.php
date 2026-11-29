<?php

namespace App\Services\Payment\Installment;

use App\Models\InstallmentPlan;

/**
 * The numbers of one instalment offer for a price and a down payment. All
 * amounts are int VND and come from InstallmentPlan's own formulas;
 * `totalPayable` is down payment + financed amount + fee + interest.
 */
final readonly class InstallmentSchedule
{
    public function __construct(
        public InstallmentPlan $plan,
        public int $price,
        public int $downPaymentPercent,
        public int $downPayment,
        public int $financedAmount,
        public int $conversionFee,
        public int $totalInterest,
        public int $monthlyPayment,
        public int $totalPayable,
    ) {}

    /**
     * What the customer pays on top of the cash price: conversion fee plus interest
     * (0 for a "trả góp 0%" plan without fee).
     */
    public function difference(): int
    {
        return $this->totalPayable - $this->price;
    }

    /**
     * Plain numbers for the page script and for `orders.installment`.
     *
     * @return array<string, int|float|string>
     */
    public function toArray(): array
    {
        return [
            'plan_id' => (int) $this->plan->getKey(),
            'provider' => (string) $this->plan->provider,
            'type' => $this->plan->type->value,
            'tenor_months' => $this->plan->tenor_months,
            'interest_rate_percent' => $this->plan->interest_rate_percent,
            'fee_percent' => $this->plan->fee_percent,
            'price' => $this->price,
            'down_payment_percent' => $this->downPaymentPercent,
            'down_payment' => $this->downPayment,
            'financed_amount' => $this->financedAmount,
            'conversion_fee' => $this->conversionFee,
            'total_interest' => $this->totalInterest,
            'monthly_payment' => $this->monthlyPayment,
            'total_payable' => $this->totalPayable,
            'difference' => $this->difference(),
        ];
    }
}
