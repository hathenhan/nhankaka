<?php

namespace App\Models;

use App\Enums\InstallmentType;
use Database\Factories\InstallmentPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-configured instalment offer of a provider for one tenor.
 *
 * The interest rate is flat per month on the financed amount (0 = "trả góp 0%");
 * the conversion fee is a one-off percentage of the financed amount. Both are
 * spread evenly over the instalments by {@see self::monthlyPayment()}.
 */
class InstallmentPlan extends Model
{
    /** @use HasFactory<InstallmentPlanFactory> */
    use HasFactory;

    protected $fillable = [
        'provider',
        'type',
        'tenor_months',
        'interest_rate_percent',
        'fee_percent',
        'min_amount',
        'max_amount',
        'min_down_payment_percent',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'interest_rate_percent' => 0,
        'fee_percent' => 0,
        'min_amount' => 0,
        'min_down_payment_percent' => 0,
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InstallmentType::class,
            'tenor_months' => 'integer',
            'interest_rate_percent' => 'float',
            'fee_percent' => 'float',
            'min_amount' => 'integer',
            'max_amount' => 'integer',
            'min_down_payment_percent' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Plans whose amount bounds admit the given price.
     */
    public function scopeForAmount(Builder $query, int $amount): void
    {
        $max = $query->qualifyColumn('max_amount');

        $query->where($query->qualifyColumn('min_amount'), '<=', $amount)
            ->where(static function (Builder $query) use ($max, $amount): void {
                $query->whereNull($max)->orWhere($max, '>=', $amount);
            });
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('sort_order'))
            ->orderBy($query->qualifyColumn('provider'))
            ->orderBy($query->qualifyColumn('tenor_months'));
    }

    public function isZeroInterest(): bool
    {
        return $this->basisPoints($this->interest_rate_percent) === 0;
    }

    public function isEligibleFor(int $amount): bool
    {
        return $amount >= $this->min_amount && ($this->max_amount === null || $amount <= $this->max_amount);
    }

    /**
     * Smallest down payment the provider accepts for a price (rounded up to the đồng).
     */
    public function minDownPayment(int $amount): int
    {
        return intdiv(max(0, $amount) * $this->min_down_payment_percent + 99, 100);
    }

    /**
     * Amount that is actually financed.
     */
    public function financedAmount(int $amount, int $downPayment): int
    {
        return max(0, $amount - max(0, $downPayment));
    }

    /**
     * Interest over the whole tenor (flat rate × months), rounded to the đồng.
     */
    public function totalInterest(int $amount, int $downPayment): int
    {
        $financed = $this->financedAmount($amount, $downPayment);

        return intdiv($financed * $this->basisPoints($this->interest_rate_percent) * $this->tenor_months + 5_000, 10_000);
    }

    /**
     * One-off conversion fee on the financed amount, rounded to the đồng.
     */
    public function conversionFee(int $amount, int $downPayment): int
    {
        $financed = $this->financedAmount($amount, $downPayment);

        return intdiv($financed * $this->basisPoints($this->fee_percent) + 5_000, 10_000);
    }

    /**
     * Monthly instalment in VND, rounded up to the đồng:
     * (financed amount + interest + conversion fee) ÷ tenor.
     */
    public function monthlyPayment(int $amount, int $downPayment): int
    {
        $tenor = max(1, $this->tenor_months);

        $total = $this->financedAmount($amount, $downPayment)
            + $this->totalInterest($amount, $downPayment)
            + $this->conversionFee($amount, $downPayment);

        return intdiv($total + $tenor - 1, $tenor);
    }

    /**
     * Everything the customer ends up paying: down payment plus all instalments.
     */
    public function totalPayable(int $amount, int $downPayment): int
    {
        return min(max(0, $downPayment), max(0, $amount))
            + $this->monthlyPayment($amount, $downPayment) * max(1, $this->tenor_months);
    }

    /**
     * Percent with two decimals as integer basis points (1.50 % => 150), so that
     * money maths stays in integers.
     */
    private function basisPoints(float|int|string|null $percent): int
    {
        return (int) round(((float) $percent) * 100);
    }
}
