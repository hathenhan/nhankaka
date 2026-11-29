<?php

namespace Database\Factories;

use App\Enums\RentalUnit;
use App\Models\Product;
use App\Models\RentalPlan;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: an active monthly plan.
 *
 * @extends Factory<RentalPlan>
 */
class RentalPlanFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory()->state(['allows_rental' => true]),
            'name' => 'Thuê theo tháng',
            'unit' => RentalUnit::Month,
            'price_per_unit' => $this->vnd(1_500_000, 12_000_000, 100_000),
            'min_duration' => 1,
            'max_duration' => 24,
            'deposit_amount' => $this->vnd(2_000_000, 20_000_000, 500_000),
            'delivery_fee' => null,
            'includes' => 'Bảo trì định kỳ, thay thế linh kiện hao mòn, hỗ trợ kỹ thuật 24/7',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function daily(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Thuê theo ngày',
            'unit' => RentalUnit::Day,
            'price_per_unit' => $this->vnd(200_000, 900_000, 50_000),
            'min_duration' => 1,
            'max_duration' => 30,
        ]);
    }

    public function weekly(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Thuê theo tuần',
            'unit' => RentalUnit::Week,
            'price_per_unit' => $this->vnd(800_000, 4_000_000, 100_000),
            'min_duration' => 1,
            'max_duration' => 12,
        ]);
    }

    public function monthly(): static
    {
        return $this->state([
            'name' => 'Thuê theo tháng',
            'unit' => RentalUnit::Month,
        ]);
    }

    public function withDeliveryFee(int $fee = 500_000): static
    {
        return $this->state(['delivery_fee' => $fee]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
