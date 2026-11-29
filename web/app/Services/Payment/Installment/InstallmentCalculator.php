<?php

namespace App\Services\Payment\Installment;

use App\Models\InstallmentPlan;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Instalment offers of a price: which admin-configured plans apply, which down
 * payments a plan accepts and what the customer pays each month.
 */
final class InstallmentCalculator
{
    /**
     * Step between the down-payment choices, in percent of the price.
     */
    public const DOWN_PAYMENT_STEP = 10;

    /**
     * Largest down payment offered; above it instalments make little sense.
     */
    public const MAX_DOWN_PAYMENT_PERCENT = 70;

    /**
     * Price (VND) above which a finance company asks for utility bills as well.
     */
    public const DOCUMENTS_TIER_UTILITY = 13_000_000;

    /**
     * Price (VND) from which a finance company asks for proof of income as well.
     */
    public const DOCUMENTS_TIER_INCOME = 30_000_000;

    /**
     * Active plans whose amount bounds admit the price, in display order.
     *
     * @return Collection<int, InstallmentPlan>
     */
    public function plansFor(int $price): Collection
    {
        if ($price <= 0) {
            return new Collection;
        }

        return InstallmentPlan::query()->active()->forAmount($price)->ordered()->get();
    }

    /**
     * Down payments (percent of the price) a plan can be taken with: its minimum,
     * then every multiple of ten up to the maximum.
     *
     * @return list<int>
     */
    public function downPaymentOptions(InstallmentPlan $plan): array
    {
        $min = max(0, min(99, $plan->min_down_payment_percent));
        $options = [$min];

        $next = (intdiv($min, self::DOWN_PAYMENT_STEP) + 1) * self::DOWN_PAYMENT_STEP;

        for ($percent = $next; $percent <= self::MAX_DOWN_PAYMENT_PERCENT; $percent += self::DOWN_PAYMENT_STEP) {
            $options[] = $percent;
        }

        return $options;
    }

    public function maxDownPaymentPercent(InstallmentPlan $plan): int
    {
        return max(self::MAX_DOWN_PAYMENT_PERCENT, min(99, $plan->min_down_payment_percent));
    }

    /**
     * @throws InvalidArgumentException when the plan does not apply to the price or the down payment is out of range
     */
    public function schedule(InstallmentPlan $plan, int $price, int $downPaymentPercent): InstallmentSchedule
    {
        if (! $plan->is_active || ! $plan->isEligibleFor($price)) {
            throw new InvalidArgumentException('Gói trả góp này không áp dụng cho giá sản phẩm.');
        }

        if ($downPaymentPercent < $plan->min_down_payment_percent || $downPaymentPercent > $this->maxDownPaymentPercent($plan)) {
            throw new InvalidArgumentException(sprintf(
                'Mức trả trước phải từ %d%% đến %d%% giá sản phẩm.',
                $plan->min_down_payment_percent,
                $this->maxDownPaymentPercent($plan),
            ));
        }

        // Rounded up to the đồng, like InstallmentPlan::minDownPayment().
        $downPayment = intdiv($price * $downPaymentPercent + 99, 100);

        $financed = $plan->financedAmount($price, $downPayment);
        $fee = $plan->conversionFee($price, $downPayment);
        $interest = $plan->totalInterest($price, $downPayment);

        return new InstallmentSchedule(
            plan: $plan,
            price: $price,
            downPaymentPercent: $downPaymentPercent,
            downPayment: $downPayment,
            financedAmount: $financed,
            conversionFee: $fee,
            totalInterest: $interest,
            monthlyPayment: $plan->monthlyPayment($price, $downPayment),
            // The exact cost. The monthly instalment is rounded up to the đồng, so
            // instalment × tenor can exceed this by a few đồng (the last instalment is smaller).
            totalPayable: $downPayment + $financed + $fee + $interest,
        );
    }

    /**
     * Every schedule a plan offers for the price, keyed by down-payment percent.
     *
     * @return array<int, InstallmentSchedule>
     */
    public function schedules(InstallmentPlan $plan, int $price): array
    {
        $schedules = [];

        foreach ($this->downPaymentOptions($plan) as $percent) {
            $schedules[$percent] = $this->schedule($plan, $price, $percent);
        }

        return $schedules;
    }

    /**
     * Papers a finance company asks for, by product price (the store's
     * "Hướng dẫn trả góp" guide). Card instalments only need the credit card.
     *
     * @return list<string>
     */
    public function documentsFor(int $price): array
    {
        $documents = ['CMND/CCCD còn hiệu lực', 'Sổ hộ khẩu hoặc bằng lái xe'];

        if ($price > self::DOCUMENTS_TIER_UTILITY) {
            $documents[] = 'Hoá đơn điện, nước gần nhất đứng tên theo hộ khẩu';
        }

        if ($price >= self::DOCUMENTS_TIER_INCOME) {
            $documents[] = 'Bảng lương có dấu công ty';
            $documents[] = 'Sao kê tài khoản ngân hàng';
        }

        return $documents;
    }

    /**
     * The value stored in `orders.installment` when an order is placed with this offer.
     *
     * @return array<string, int|float|string>
     */
    public function snapshot(InstallmentSchedule $schedule): array
    {
        return $schedule->toArray();
    }
}
