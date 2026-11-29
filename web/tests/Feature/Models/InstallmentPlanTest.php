<?php

namespace Tests\Feature\Models;

use App\Enums\InstallmentType;
use App\Models\InstallmentPlan;

class InstallmentPlanTest extends ModelTestCase
{
    public function test_zero_percent_plan_splits_the_financed_amount_evenly(): void
    {
        $plan = InstallmentPlan::factory()->tenor(6)->create();

        $this->assertTrue($plan->isZeroInterest());
        $this->assertSame(4_665_000, $plan->monthlyPayment(27_990_000, 0));
        $this->assertSame(3_665_000, $plan->monthlyPayment(27_990_000, 6_000_000));
        $this->assertSame(0, $plan->totalInterest(27_990_000, 0));
        $this->assertSame(0, $plan->conversionFee(27_990_000, 0));
        $this->assertSame(27_990_000, $plan->totalPayable(27_990_000, 0));
        $this->assertSame(27_990_000, $plan->totalPayable(27_990_000, 6_000_000));
    }

    public function test_monthly_payment_is_rounded_up_to_the_dong(): void
    {
        $plan = InstallmentPlan::factory()->tenor(3)->create();

        // 10.000.000 / 3 = 3.333.333,33…
        $this->assertSame(3_333_334, $plan->monthlyPayment(10_000_000, 0));
        $this->assertGreaterThanOrEqual(10_000_000, $plan->totalPayable(10_000_000, 0));
        $this->assertLessThan(10_000_000 + 3, $plan->totalPayable(10_000_000, 0));
    }

    public function test_flat_interest_and_conversion_fee_are_spread_over_the_tenor(): void
    {
        $plan = InstallmentPlan::factory()->financeCompany()->create([
            'tenor_months' => 12,
            'interest_rate_percent' => 1.5,
            'fee_percent' => 2,
            'min_down_payment_percent' => 30,
        ]);

        // Price 30.000.000, 9.000.000 down => 21.000.000 financed.
        $this->assertSame(9_000_000, $plan->minDownPayment(30_000_000));
        $this->assertSame(21_000_000, $plan->financedAmount(30_000_000, 9_000_000));
        $this->assertSame(3_780_000, $plan->totalInterest(30_000_000, 9_000_000), '21.000.000 × 1,5 % × 12');
        $this->assertSame(420_000, $plan->conversionFee(30_000_000, 9_000_000), '21.000.000 × 2 %');
        $this->assertSame(2_100_000, $plan->monthlyPayment(30_000_000, 9_000_000), '(21.000.000 + 3.780.000 + 420.000) / 12');
        $this->assertSame(34_200_000, $plan->totalPayable(30_000_000, 9_000_000));
        $this->assertFalse($plan->isZeroInterest());
    }

    public function test_fractional_rates_keep_integer_precision(): void
    {
        $plan = InstallmentPlan::factory()->create(['tenor_months' => 9, 'interest_rate_percent' => 0.79, 'fee_percent' => 1.99]);

        // 12.345.678 × 0,79 % × 9 = 877.777,7… → 877.778 ; × 1,99 % = 245.678,99… → 245.679
        $this->assertSame(877_778, $plan->totalInterest(12_345_678, 0));
        $this->assertSame(245_679, $plan->conversionFee(12_345_678, 0));
        $this->assertSame(intdiv(12_345_678 + 877_778 + 245_679 + 8, 9), $plan->monthlyPayment(12_345_678, 0));
    }

    public function test_down_payment_edge_cases(): void
    {
        $plan = InstallmentPlan::factory()->tenor(6)->create();

        $this->assertSame(0, $plan->monthlyPayment(5_000_000, 5_000_000));
        $this->assertSame(0, $plan->monthlyPayment(5_000_000, 9_000_000), 'A down payment above the price finances nothing.');
        $this->assertSame(5_000_000, $plan->financedAmount(5_000_000, -1), 'A negative down payment is ignored.');
        $this->assertSame(5_000_000, $plan->totalPayable(5_000_000, 9_000_000));
        $this->assertSame(0, $plan->minDownPayment(5_000_000));

        $withMinimum = InstallmentPlan::factory()->create(['min_down_payment_percent' => 33]);
        $this->assertSame(3_300_001, $withMinimum->minDownPayment(10_000_001), '3.300.000,33 rounded up to the đồng.');
    }

    public function test_eligibility_and_scopes(): void
    {
        $small = InstallmentPlan::factory()->create(['min_amount' => 3_000_000, 'max_amount' => 20_000_000, 'sort_order' => 2]);
        $open = InstallmentPlan::factory()->create(['min_amount' => 10_000_000, 'max_amount' => null, 'sort_order' => 1]);
        $inactive = InstallmentPlan::factory()->inactive()->create(['min_amount' => 0]);

        $this->assertTrue($small->isEligibleFor(3_000_000));
        $this->assertTrue($small->isEligibleFor(20_000_000));
        $this->assertFalse($small->isEligibleFor(2_999_999));
        $this->assertFalse($small->isEligibleFor(20_000_001));
        $this->assertTrue($open->isEligibleFor(500_000_000));

        $this->assertSame([$open->id, $small->id], InstallmentPlan::query()->active()->forAmount(15_000_000)->ordered()->pluck('id')->all());
        $this->assertSame([$small->id], InstallmentPlan::query()->active()->forAmount(5_000_000)->pluck('id')->all());
        $this->assertSame([$open->id], InstallmentPlan::query()->active()->forAmount(25_000_000)->pluck('id')->all());
        $this->assertContains($inactive->id, InstallmentPlan::query()->forAmount(5_000_000)->pluck('id')->all());
    }

    public function test_casts_and_defaults(): void
    {
        $plan = InstallmentPlan::create(['provider' => 'HD SAISON', 'type' => InstallmentType::FinanceCompany, 'tenor_months' => 9, 'interest_rate_percent' => '1.25'])->fresh();

        $this->assertSame(InstallmentType::FinanceCompany, $plan->type);
        $this->assertSame(9, $plan->tenor_months);
        $this->assertSame(1.25, $plan->interest_rate_percent);
        $this->assertSame(0.0, $plan->fee_percent);
        $this->assertSame(0, $plan->min_amount);
        $this->assertNull($plan->max_amount);
        $this->assertSame(0, $plan->min_down_payment_percent);
        $this->assertTrue($plan->is_active);
    }
}
