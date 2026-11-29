<?php

namespace Database\Factories;

use App\Enums\DepositStatus;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RentalContract;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a pending 3-month contract for a rental line of a new order.
 * `code` is filled by the model.
 *
 * @extends Factory<RentalContract>
 */
class RentalContractFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'order_item_id' => fn (array $a): OrderItemFactory => OrderItem::factory()->rental()->state(['order_id' => $a['order_id']]),
            'customer_id' => null,
            'product_id' => fn (array $a): ?int => OrderItem::query()->whereKey($a['order_item_id'])->value('product_id'),
            'quantity' => 1,
            'unit' => RentalUnit::Month,
            'price_per_unit' => $this->vnd(1_500_000, 12_000_000, 100_000),
            'start_date' => now()->addDays(3)->startOfDay(),
            'end_date' => now()->addDays(3)->addMonthsNoOverflow(3)->startOfDay(),
            'deposit_amount' => 5_000_000,
            'deposit_status' => DepositStatus::Pending,
            'status' => RentalContractStatus::Pending,
            'next_billing_date' => null,
            'returned_at' => null,
            'note' => null,
        ];
    }

    /**
     * Equipment delivered, deposit held, next month billed in a month.
     */
    public function active(): static
    {
        return $this->state(fn (): array => [
            'start_date' => now()->subDays(10)->startOfDay(),
            'end_date' => now()->subDays(10)->addMonthsNoOverflow(3)->startOfDay(),
            'deposit_status' => DepositStatus::Held,
            'status' => RentalContractStatus::Active,
            'next_billing_date' => now()->subDays(10)->addMonthNoOverflow()->startOfDay(),
        ]);
    }

    /**
     * Equipment returned and the deposit refunded.
     */
    public function returned(): static
    {
        return $this->state(fn (): array => [
            'start_date' => now()->subMonthsNoOverflow(4)->startOfDay(),
            'end_date' => now()->subMonthNoOverflow()->startOfDay(),
            'deposit_status' => DepositStatus::Refunded,
            'status' => RentalContractStatus::Returned,
            'returned_at' => now()->subMonthNoOverflow(),
        ]);
    }
}
