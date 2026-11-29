<?php

namespace Database\Factories;

use App\Enums\LineType;
use App\Enums\RentalUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a sale line whose snapshot is taken from a freshly made product.
 *
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'variant_id' => null,
            'product_name' => fn (array $a): string => (string) (Product::query()->whereKey($a['product_id'])->value('name') ?? 'Ghế massage Toshiko T90'),
            'variant_name' => null,
            'sku' => null,
            'image_path' => 'demo/products/product-1.webp',
            'line_type' => LineType::Sale,
            'unit_price' => $this->vnd(2_990_000, 39_990_000),
            'quantity' => 1,
            'line_total' => fn (array $a): int => $a['unit_price'] * $a['quantity'],
            'rental_plan_id' => null,
            'rental_unit' => null,
            'rental_duration' => null,
            'rental_start_date' => null,
            'rental_end_date' => null,
            'rental_deposit' => 0,
            'meta' => null,
        ];
    }

    /**
     * A rental line: 3 months starting in three days, with a deposit.
     */
    public function rental(): static
    {
        return $this->state(fn (): array => [
            'line_type' => LineType::Rental,
            'unit_price' => $this->vnd(1_500_000, 12_000_000, 100_000),
            'rental_unit' => RentalUnit::Month,
            'rental_duration' => 3,
            'rental_start_date' => now()->addDays(3)->startOfDay(),
            'rental_end_date' => now()->addDays(3)->addMonthsNoOverflow(3)->startOfDay(),
            'rental_deposit' => fn (array $a): int => 5_000_000 * $a['quantity'],
            'line_total' => fn (array $a): int => $a['unit_price'] * $a['rental_duration'] * $a['quantity'],
        ]);
    }

    public function quantity(int $quantity): static
    {
        return $this->state(['quantity' => $quantity]);
    }
}
