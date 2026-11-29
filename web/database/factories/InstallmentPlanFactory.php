<?php

namespace Database\Factories;

use App\Enums\InstallmentType;
use App\Models\InstallmentPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: 0 % credit-card instalment over 6 months, no fee, from 3.000.000đ.
 *
 * @extends Factory<InstallmentPlan>
 */
class InstallmentPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => fake()->randomElement(['Thẻ tín dụng VPBank', 'Thẻ tín dụng Techcombank', 'Thẻ tín dụng Sacombank', 'Thẻ tín dụng HSBC']),
            'type' => InstallmentType::CreditCard,
            'tenor_months' => 6,
            'interest_rate_percent' => 0,
            'fee_percent' => 0,
            'min_amount' => 3_000_000,
            'max_amount' => null,
            'min_down_payment_percent' => 0,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * Finance company loan: flat monthly interest and a minimum down payment.
     */
    public function financeCompany(): static
    {
        return $this->state(fn (): array => [
            'provider' => fake()->randomElement(['HD SAISON', 'Home Credit', 'FE Credit', 'Shinhan Finance']),
            'type' => InstallmentType::FinanceCompany,
            'tenor_months' => 12,
            'interest_rate_percent' => 1.5,
            'fee_percent' => 0,
            'min_down_payment_percent' => 20,
        ]);
    }

    public function tenor(int $months): static
    {
        return $this->state(['tenor_months' => $months]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
