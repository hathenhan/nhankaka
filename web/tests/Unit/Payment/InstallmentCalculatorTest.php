<?php

namespace Tests\Unit\Payment;

use App\Enums\InstallmentType;
use App\Models\InstallmentPlan;
use App\Services\Payment\Installment\InstallmentCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class InstallmentCalculatorTest extends TestCase
{
    private function calculator(): InstallmentCalculator
    {
        return new InstallmentCalculator;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function cardPlan(array $attributes = []): InstallmentPlan
    {
        return new InstallmentPlan($attributes + [
            'provider' => 'Thẻ tín dụng VPBank',
            'type' => InstallmentType::CreditCard,
            'tenor_months' => 6,
            'interest_rate_percent' => 0,
            'fee_percent' => 0,
            'min_amount' => 3_000_000,
            'max_amount' => null,
            'min_down_payment_percent' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function financePlan(array $attributes = []): InstallmentPlan
    {
        return new InstallmentPlan($attributes + [
            'provider' => 'HD SAISON',
            'type' => InstallmentType::FinanceCompany,
            'tenor_months' => 12,
            'interest_rate_percent' => 1.5,
            'fee_percent' => 2,
            'min_amount' => 3_000_000,
            'max_amount' => 50_000_000,
            'min_down_payment_percent' => 20,
            'is_active' => true,
        ]);
    }

    public function test_a_zero_percent_plan_spreads_the_price_without_any_extra_cost(): void
    {
        $schedule = $this->calculator()->schedule($this->cardPlan(), 27_990_000, 0);

        $this->assertSame(0, $schedule->downPayment);
        $this->assertSame(27_990_000, $schedule->financedAmount);
        $this->assertSame(0, $schedule->conversionFee);
        $this->assertSame(0, $schedule->totalInterest);
        $this->assertSame(4_665_000, $schedule->monthlyPayment);
        $this->assertSame(27_990_000, $schedule->totalPayable);
        $this->assertSame(0, $schedule->difference());
    }

    public function test_a_down_payment_reduces_the_financed_amount(): void
    {
        $schedule = $this->calculator()->schedule($this->cardPlan(), 27_990_000, 30);

        $this->assertSame(30, $schedule->downPaymentPercent);
        $this->assertSame(8_397_000, $schedule->downPayment);
        $this->assertSame(19_593_000, $schedule->financedAmount);
        $this->assertSame(3_265_500, $schedule->monthlyPayment);
        $this->assertSame(27_990_000, $schedule->totalPayable);
    }

    public function test_interest_and_conversion_fee_are_charged_on_the_financed_amount(): void
    {
        $schedule = $this->calculator()->schedule($this->financePlan(), 27_990_000, 20);

        $this->assertSame(5_598_000, $schedule->downPayment);
        $this->assertSame(22_392_000, $schedule->financedAmount);
        // 2 % of the financed amount, once.
        $this->assertSame(447_840, $schedule->conversionFee);
        // 1,5 % flat per month × 12 months.
        $this->assertSame(4_030_560, $schedule->totalInterest);
        // (22.392.000 + 4.030.560 + 447.840) ÷ 12
        $this->assertSame(2_239_200, $schedule->monthlyPayment);
        $this->assertSame(32_468_400, $schedule->totalPayable);
        $this->assertSame(4_478_400, $schedule->difference());
    }

    public function test_the_monthly_payment_comes_from_the_plan_and_is_rounded_up_to_the_dong(): void
    {
        $plan = $this->cardPlan(['tenor_months' => 3]);
        $schedule = $this->calculator()->schedule($plan, 10_000_000, 0);

        $this->assertSame($plan->monthlyPayment(10_000_000, 0), $schedule->monthlyPayment);
        $this->assertSame(3_333_334, $schedule->monthlyPayment);

        // The total is the exact cost, not instalment × tenor (10.000.002đ): 0 % stays 0 đồng more.
        $this->assertSame(10_000_000, $schedule->totalPayable);
        $this->assertSame(0, $schedule->difference());
    }

    public function test_the_down_payment_is_rounded_up_to_the_dong(): void
    {
        $schedule = $this->calculator()->schedule($this->cardPlan(['min_down_payment_percent' => 25]), 9_999_999, 25);

        $this->assertSame(2_500_000, $schedule->downPayment);
        $this->assertSame(7_499_999, $schedule->financedAmount);
    }

    public function test_down_payment_options_start_at_the_plan_minimum_and_go_up_in_tens(): void
    {
        $calculator = $this->calculator();

        $this->assertSame([0, 10, 20, 30, 40, 50, 60, 70], $calculator->downPaymentOptions($this->cardPlan()));
        $this->assertSame([20, 30, 40, 50, 60, 70], $calculator->downPaymentOptions($this->financePlan()));
        $this->assertSame([25, 30, 40, 50, 60, 70], $calculator->downPaymentOptions($this->cardPlan(['min_down_payment_percent' => 25])));
        $this->assertSame([70], $calculator->downPaymentOptions($this->cardPlan(['min_down_payment_percent' => 70])));
        // A minimum above the usual ceiling is the only choice.
        $this->assertSame([80], $calculator->downPaymentOptions($this->cardPlan(['min_down_payment_percent' => 80])));
        $this->assertSame(80, $calculator->maxDownPaymentPercent($this->cardPlan(['min_down_payment_percent' => 80])));
    }

    public function test_schedules_lists_one_schedule_per_down_payment_option(): void
    {
        $schedules = $this->calculator()->schedules($this->financePlan(), 27_990_000);

        $this->assertSame([20, 30, 40, 50, 60, 70], array_keys($schedules));
        $this->assertSame(22_392_000, $schedules[20]->financedAmount);
        $this->assertSame(8_397_000, $schedules[70]->financedAmount);

        // More down payment, smaller instalment.
        $monthly = array_map(static fn ($schedule): int => $schedule->monthlyPayment, array_values($schedules));
        $sorted = $monthly;
        rsort($sorted);
        $this->assertSame($sorted, $monthly);
    }

    public function test_a_down_payment_outside_the_plan_range_is_rejected(): void
    {
        $calculator = $this->calculator();

        foreach ([[$this->financePlan(), 19], [$this->financePlan(), 0], [$this->cardPlan(), 71], [$this->cardPlan(), -5], [$this->cardPlan(), 100]] as [$plan, $percent]) {
            try {
                $calculator->schedule($plan, 27_990_000, $percent);
                $this->fail("A down payment of {$percent}% should have been rejected.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('Mức trả trước phải từ', $e->getMessage());
            }
        }

        // The bounds themselves are accepted.
        $this->assertSame(20, $calculator->schedule($this->financePlan(), 27_990_000, 20)->downPaymentPercent);
        $this->assertSame(70, $calculator->schedule($this->cardPlan(), 27_990_000, 70)->downPaymentPercent);
    }

    public function test_a_plan_that_does_not_admit_the_price_or_is_switched_off_is_rejected(): void
    {
        $calculator = $this->calculator();

        foreach ([
            [$this->cardPlan(), 2_999_999],
            [$this->financePlan(), 50_000_001],
            [$this->cardPlan(['is_active' => false]), 27_990_000],
        ] as [$plan, $price]) {
            try {
                $calculator->schedule($plan, $price, 20);
                $this->fail('The plan should have been rejected.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Gói trả góp này không áp dụng cho giá sản phẩm.', $e->getMessage());
            }
        }

        $this->assertSame(3_000_000, $calculator->schedule($this->cardPlan(), 3_000_000, 0)->price);
        $this->assertSame(50_000_000, $calculator->schedule($this->financePlan(), 50_000_000, 20)->price);
    }

    public function test_required_documents_follow_the_price_tiers_of_the_instalment_guide(): void
    {
        $calculator = $this->calculator();

        $basic = ['CMND/CCCD còn hiệu lực', 'Sổ hộ khẩu hoặc bằng lái xe'];
        $utility = 'Hoá đơn điện, nước gần nhất đứng tên theo hộ khẩu';

        // ≤ 13 triệu
        $this->assertSame($basic, $calculator->documentsFor(5_990_000));
        $this->assertSame($basic, $calculator->documentsFor(13_000_000));

        // > 13 triệu
        $this->assertSame([...$basic, $utility], $calculator->documentsFor(13_000_001));
        $this->assertSame([...$basic, $utility], $calculator->documentsFor(29_999_999));

        // ≥ 30 triệu
        $this->assertSame(
            [...$basic, $utility, 'Bảng lương có dấu công ty', 'Sao kê tài khoản ngân hàng'],
            $calculator->documentsFor(30_000_000),
        );
    }

    public function test_the_snapshot_holds_the_plan_and_every_amount(): void
    {
        $calculator = $this->calculator();
        $snapshot = $calculator->snapshot($calculator->schedule($this->financePlan(), 27_990_000, 20));

        $this->assertSame([
            'plan_id' => 0,
            'provider' => 'HD SAISON',
            'type' => 'finance_company',
            'tenor_months' => 12,
            'interest_rate_percent' => 1.5,
            'fee_percent' => 2.0,
            'price' => 27_990_000,
            'down_payment_percent' => 20,
            'down_payment' => 5_598_000,
            'financed_amount' => 22_392_000,
            'conversion_fee' => 447_840,
            'total_interest' => 4_030_560,
            'monthly_payment' => 2_239_200,
            'total_payable' => 32_468_400,
            'difference' => 4_478_400,
        ], $snapshot);
    }

    public function test_no_plan_is_offered_for_a_price_of_zero(): void
    {
        $this->assertCount(0, $this->calculator()->plansFor(0));
        $this->assertCount(0, $this->calculator()->plansFor(-1));
    }
}
