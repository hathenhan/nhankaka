<?php

namespace App\Services\Rental;

use App\Enums\RentalUnit;
use Carbon\CarbonInterface;

/**
 * Amounts and dates of renting one product under one plan. Built by
 * {@see RentalCalculator::quote()}; amounts are int VND (ARCHITECTURE §6).
 */
final readonly class RentalQuote
{
    /**
     * @param  int  $feeTotal  Rental fee of the whole duration: pricePerUnit × duration × quantity
     * @param  int  $firstPeriodFee  Fee due when ordering: one month for monthly plans, the whole fee otherwise
     * @param  int  $depositTotal  Refundable deposit: deposit per piece × quantity
     * @param  int|null  $deliveryFee  Delivery fee of the plan; null = quoted later, not charged online
     * @param  CarbonInterface  $startDate  First day of the rental
     * @param  CarbonInterface  $endDate  $startDate + $duration units
     */
    public function __construct(
        public int $feeTotal,
        public int $firstPeriodFee,
        public int $depositTotal,
        public ?int $deliveryFee,
        public CarbonInterface $startDate,
        public CarbonInterface $endDate,
        public RentalUnit $unit,
        public int $pricePerUnit,
        public int $duration,
        public int $quantity,
    ) {}

    /**
     * Fee billed after the first period (0 for day and week plans).
     */
    public function remainingFee(): int
    {
        return $this->feeTotal - $this->firstPeriodFee;
    }

    /**
     * "3 tháng", "10 ngày".
     */
    public function durationLabel(): string
    {
        return $this->duration.' '.$this->unit->unitLabel();
    }

    /**
     * @return array{fee_total: int, first_period_fee: int, deposit_total: int, delivery_fee: int|null, start_date: string, end_date: string, unit: string, price_per_unit: int, duration: int, quantity: int}
     */
    public function toArray(): array
    {
        return [
            'fee_total' => $this->feeTotal,
            'first_period_fee' => $this->firstPeriodFee,
            'deposit_total' => $this->depositTotal,
            'delivery_fee' => $this->deliveryFee,
            'start_date' => $this->startDate->toDateString(),
            'end_date' => $this->endDate->toDateString(),
            'unit' => $this->unit->value,
            'price_per_unit' => $this->pricePerUnit,
            'duration' => $this->duration,
            'quantity' => $this->quantity,
        ];
    }
}
