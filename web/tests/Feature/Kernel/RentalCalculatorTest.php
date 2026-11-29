<?php

namespace Tests\Feature\Kernel;

use App\Enums\RentalUnit;
use App\Models\RentalPlan;
use App\Services\Rental\RentalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class RentalCalculatorTest extends TestCase
{
    private RentalCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new RentalCalculator;
        $this->travelTo('2026-03-10 14:30:00');
    }

    private function plan(array $attributes = []): RentalPlan
    {
        return new RentalPlan([
            'name' => 'Thuê theo tháng',
            'unit' => RentalUnit::Month,
            'price_per_unit' => 12_000_000,
            'min_duration' => 3,
            'max_duration' => 36,
            'deposit_amount' => 30_000_000,
            'delivery_fee' => null,
            ...$attributes,
        ]);
    }

    public function test_monthly_plan_charges_one_month_first(): void
    {
        $quote = $this->calculator->quote($this->plan(), 6, 2, Carbon::parse('2026-03-15 09:45:00'));

        $this->assertSame(144_000_000, $quote->feeTotal);        // 12tr × 6 × 2
        $this->assertSame(24_000_000, $quote->firstPeriodFee);   // 12tr × 2
        $this->assertSame(120_000_000, $quote->remainingFee());
        $this->assertSame(60_000_000, $quote->depositTotal);     // 30tr × 2
        $this->assertNull($quote->deliveryFee);
        $this->assertSame('2026-03-15 00:00:00', $quote->startDate->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-15', $quote->endDate->toDateString());
        $this->assertSame(RentalUnit::Month, $quote->unit);
        $this->assertSame(12_000_000, $quote->pricePerUnit);
        $this->assertSame(6, $quote->duration);
        $this->assertSame(2, $quote->quantity);
        $this->assertSame('6 tháng', $quote->durationLabel());
    }

    public function test_daily_plan_charges_the_whole_fee_up_front(): void
    {
        $plan = $this->plan(['unit' => RentalUnit::Day, 'price_per_unit' => 350_000, 'min_duration' => 1, 'max_duration' => null, 'deposit_amount' => 2_000_000, 'delivery_fee' => 500_000]);

        $quote = $this->calculator->quote($plan, 10, 3);

        $this->assertSame(10_500_000, $quote->feeTotal);
        $this->assertSame(10_500_000, $quote->firstPeriodFee);
        $this->assertSame(0, $quote->remainingFee());
        $this->assertSame(6_000_000, $quote->depositTotal);
        $this->assertSame(500_000, $quote->deliveryFee);
        $this->assertSame('2026-03-10', $quote->startDate->toDateString());
        $this->assertSame('2026-03-20', $quote->endDate->toDateString());
    }

    public function test_weekly_plan(): void
    {
        $plan = $this->plan(['unit' => RentalUnit::Week, 'price_per_unit' => 2_000_000, 'min_duration' => 2, 'max_duration' => 8, 'deposit_amount' => 0, 'delivery_fee' => 0]);

        $quote = $this->calculator->quote($plan, 2);

        $this->assertSame(4_000_000, $quote->feeTotal);
        $this->assertSame(4_000_000, $quote->firstPeriodFee);
        $this->assertSame(0, $quote->depositTotal);
        $this->assertSame(0, $quote->deliveryFee);
        $this->assertSame(1, $quote->quantity);
        $this->assertSame('2026-03-24', $quote->endDate->toDateString());
        $this->assertSame([
            'fee_total' => 4_000_000,
            'first_period_fee' => 4_000_000,
            'deposit_total' => 0,
            'delivery_fee' => 0,
            'start_date' => '2026-03-10',
            'end_date' => '2026-03-24',
            'unit' => 'week',
            'price_per_unit' => 2_000_000,
            'duration' => 2,
            'quantity' => 1,
        ], $quote->toArray());
    }

    public function test_month_end_dates_do_not_overflow(): void
    {
        $this->travelTo('2027-01-01 08:00:00');
        $plan = $this->plan(['min_duration' => 1]);

        $quote = $this->calculator->quote($plan, 1, 1, CarbonImmutable::parse('2027-01-31'));
        $this->assertSame('2027-02-28', $quote->endDate->toDateString());

        $quote = $this->calculator->quote($plan, 13, 1, CarbonImmutable::parse('2027-01-31'));
        $this->assertSame('2028-02-29', $quote->endDate->toDateString());
    }

    public function test_the_start_date_argument_is_not_modified(): void
    {
        $start = Carbon::parse('2026-04-01 10:00:00');

        $this->calculator->quote($this->plan(), 3, 1, $start);

        $this->assertSame('2026-04-01 10:00:00', $start->format('Y-m-d H:i:s'));
    }

    public function test_duration_bounds_are_inclusive(): void
    {
        $this->assertSame(36_000_000, $this->calculator->quote($this->plan(), 3)->feeTotal);
        $this->assertSame(432_000_000, $this->calculator->quote($this->plan(), 36)->feeTotal);

        // No upper bound, and a plan saved with min 0 still needs one unit.
        $open = $this->plan(['min_duration' => 0, 'max_duration' => null]);
        $this->assertSame(1_200_000_000, $this->calculator->quote($open, 100)->feeTotal);
    }

    public function test_too_short_a_duration_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Thời gian thuê tối thiểu là 3 tháng.');

        $this->calculator->quote($this->plan(), 2);
    }

    public function test_zero_duration_is_rejected_even_without_a_minimum(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Thời gian thuê tối thiểu là 1 ngày.');

        $this->calculator->quote($this->plan(['unit' => RentalUnit::Day, 'min_duration' => 0]), 0);
    }

    public function test_too_long_a_duration_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Thời gian thuê tối đa là 36 tháng.');

        $this->calculator->quote($this->plan(), 37);
    }

    public function test_quantity_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Số lượng thuê phải từ 1 trở lên.');

        $this->calculator->quote($this->plan(), 3, 0);
    }

    public function test_start_date_in_the_past_is_rejected_but_today_is_fine(): void
    {
        $today = $this->calculator->quote($this->plan(), 3, 1, Carbon::parse('2026-03-10 00:00:00'));
        $this->assertSame('2026-03-10', $today->startDate->toDateString());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Ngày bắt đầu thuê không được ở trong quá khứ.');

        $this->calculator->quote($this->plan(), 3, 1, Carbon::parse('2026-03-09 23:59:59'));
    }
}
