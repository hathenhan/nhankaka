<?php

namespace Database\Factories;

use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a pending, unpaid guest order paid on delivery, with consistent totals
 * (docs/ARCHITECTURE.md §6) but no lines. `code`, `access_token` and `placed_at`
 * are filled by the model.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $province = $this->vnProvince();

        return [
            'customer_id' => null,
            'status' => OrderStatus::Pending,
            'payment_status' => PaymentStatus::Unpaid,
            'payment_method' => 'cod',
            'payment_option' => PaymentOption::Full,
            'customer_name' => $this->vnName(),
            'customer_phone' => $this->vnPhone(),
            'customer_email' => null,
            'province_code' => $province['code'],
            'province_name' => $province['name'],
            'ward' => $this->vnWard(),
            'address_line' => $this->vnStreetAddress(),
            'note' => null,
            'wants_vat_invoice' => false,
            'company_name' => null,
            'company_tax_code' => null,
            'company_address' => null,
            'subtotal' => $this->vnd(2_990_000, 59_990_000),
            'rental_total' => 0,
            'discount_total' => 0,
            'shipping_fee' => 0,
            'deposit_total' => 0,
            'grand_total' => fn (array $a): int => max(0, $a['subtotal'] + $a['rental_total'] - $a['discount_total'] + $a['shipping_fee']),
            'amount_due_now' => fn (array $a): int => $a['grand_total'] + $a['deposit_total'],
            'paid_total' => 0,
            'coupon_code' => null,
            'installment' => null,
            'source' => 'web',
            'placed_at' => now(),
        ];
    }

    /**
     * Fully paid online (`paid_total` = everything due).
     */
    public function paid(): static
    {
        return $this->state([
            'payment_status' => PaymentStatus::Paid,
            'payment_method' => 'vnpay',
            'paid_total' => fn (array $a): int => $a['payment_option'] === PaymentOption::Full || $a['payment_option'] === PaymentOption::Full->value
                ? $a['amount_due_now']
                : $a['grand_total'] + $a['deposit_total'],
        ]);
    }

    /**
     * Deposit option: 30 % is due now and has been paid.
     */
    public function depositPaid(): static
    {
        return $this->state([
            'payment_status' => PaymentStatus::DepositPaid,
            'payment_method' => 'bank_transfer',
            'payment_option' => PaymentOption::Deposit,
            'amount_due_now' => fn (array $a): int => (int) (ceil($a['grand_total'] * 0.3 / 1_000) * 1_000) + $a['deposit_total'],
            'paid_total' => fn (array $a): int => $a['amount_due_now'],
        ]);
    }

    /**
     * Create $count sale lines and recompute the totals from them.
     */
    public function withItems(int $count = 2): static
    {
        return $this->afterCreating(function (Order $order) use ($count): void {
            OrderItem::factory()->count($count)->for($order)->create();

            $this->syncTotals($order);
        });
    }

    /**
     * Create $count rental lines (monthly, 3 months) and recompute the totals.
     */
    public function withRentalItems(int $count = 1): static
    {
        return $this->afterCreating(function (Order $order) use ($count): void {
            OrderItem::factory()->count($count)->rental()->for($order)->create();

            $this->syncTotals($order);
        });
    }

    public function forCustomer(?Customer $customer = null): static
    {
        return $this->state(function () use ($customer): array {
            $customer ??= Customer::factory()->create();

            return [
                'customer_id' => $customer->getKey(),
                'customer_name' => $customer->name,
                'customer_phone' => $customer->phone,
                'customer_email' => $customer->email,
            ];
        });
    }

    public function withVatInvoice(): static
    {
        return $this->state(fn (): array => [
            'wants_vat_invoice' => true,
            'company_name' => $this->vnCompany(),
            'company_tax_code' => $this->vnTaxCode(),
            'company_address' => $this->vnStreetAddress().', '.$this->vnProvince()['name'],
        ]);
    }

    public function status(OrderStatus $status): static
    {
        return $this->state(fn (): array => array_filter([
            'status' => $status,
            'confirmed_at' => in_array($status, [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipping, OrderStatus::Completed], true) ? now() : null,
            'completed_at' => $status === OrderStatus::Completed ? now() : null,
            'cancelled_at' => $status === OrderStatus::Cancelled ? now() : null,
        ]));
    }

    public function confirmed(): static
    {
        return $this->status(OrderStatus::Confirmed);
    }

    public function completed(): static
    {
        return $this->status(OrderStatus::Completed);
    }

    public function cancelled(): static
    {
        return $this->status(OrderStatus::Cancelled)->state(['cancel_reason' => 'Khách đổi ý, không còn nhu cầu']);
    }

    /**
     * Recompute the order amounts from its lines, keeping discount and shipping,
     * and keep `paid_total` in step for orders created as paid.
     */
    private function syncTotals(Order $order): void
    {
        $items = $order->items()->get();

        $order->subtotal = (int) $items->where('line_type', LineType::Sale)->sum('line_total');
        $order->rental_total = (int) $items->where('line_type', LineType::Rental)->sum('line_total');
        $order->deposit_total = (int) $items->sum('rental_deposit');
        $order->grand_total = max(0, $order->subtotal + $order->rental_total - $order->discount_total + $order->shipping_fee);

        if ($order->payment_option === PaymentOption::Full) {
            // Month rentals collect only the first period up front.
            $firstPeriod = (int) $items->where('line_type', LineType::Rental)->sum(
                fn (OrderItem $item): int => $item->rental_unit?->value === 'month'
                    ? $item->unit_price * $item->quantity
                    : $item->line_total,
            );

            $order->amount_due_now = max(0, $order->subtotal - $order->discount_total + $order->shipping_fee)
                + $firstPeriod
                + $order->deposit_total;
        }

        if ($order->payment_status === PaymentStatus::Paid) {
            $order->paid_total = $order->payableTotal();
        }

        $order->save();
    }
}
