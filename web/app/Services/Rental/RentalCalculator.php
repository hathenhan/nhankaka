<?php

namespace App\Services\Rental;

use App\Enums\RentalUnit;
use App\Models\RentalPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Rental maths of ARCHITECTURE §6:
 *
 *     feeTotal       = price_per_unit × duration × quantity
 *     firstPeriodFee = unit == month ? price_per_unit × quantity : feeTotal
 *     depositTotal   = deposit_amount × quantity
 *     endDate        = startDate + duration (days / weeks / months)
 *
 * Invalid input throws InvalidArgumentException with a Vietnamese message that
 * can be shown to the customer as it is.
 */
class RentalCalculator
{
    /**
     * @param  CarbonInterface|null  $start  First rental day (default: today)
     *
     * @throws InvalidArgumentException
     */
    public function quote(RentalPlan $plan, int $duration, int $quantity = 1, ?CarbonInterface $start = null): RentalQuote
    {
        $unit = $plan->unit;
        $minimum = max(1, (int) $plan->min_duration);

        if ($duration < $minimum) {
            throw new InvalidArgumentException("Thời gian thuê tối thiểu là {$minimum} {$unit->unitLabel()}.");
        }

        if ($plan->max_duration !== null && $duration > $plan->max_duration) {
            throw new InvalidArgumentException("Thời gian thuê tối đa là {$plan->max_duration} {$unit->unitLabel()}.");
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException('Số lượng thuê phải từ 1 trở lên.');
        }

        $today = CarbonImmutable::today();
        $startDate = $start === null ? $today : CarbonImmutable::instance($start)->startOfDay();

        if ($startDate->lt($today)) {
            throw new InvalidArgumentException('Ngày bắt đầu thuê không được ở trong quá khứ.');
        }

        $pricePerUnit = (int) $plan->price_per_unit;
        $feeTotal = $pricePerUnit * $duration * $quantity;

        return new RentalQuote(
            feeTotal: $feeTotal,
            firstPeriodFee: $unit === RentalUnit::Month ? $pricePerUnit * $quantity : $feeTotal,
            depositTotal: (int) $plan->deposit_amount * $quantity,
            deliveryFee: $plan->delivery_fee,
            startDate: $startDate,
            endDate: self::endDate($startDate, $unit, $duration),
            unit: $unit,
            pricePerUnit: $pricePerUnit,
            duration: $duration,
            quantity: $quantity,
        );
    }

    /**
     * Month plans do not overflow: 31/01 + 1 month = 28/02 (or 29/02).
     */
    public static function endDate(CarbonInterface $start, RentalUnit $unit, int $duration): CarbonImmutable
    {
        $start = CarbonImmutable::instance($start)->startOfDay();

        return match ($unit) {
            RentalUnit::Day => $start->addDays($duration),
            RentalUnit::Week => $start->addWeeks($duration),
            RentalUnit::Month => $start->addMonthsNoOverflow($duration),
        };
    }
}
