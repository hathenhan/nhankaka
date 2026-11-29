<?php

namespace Database\Factories;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentTxnStatus;
use App\Models\Order;
use App\Models\Payment;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Default: a pending VNPay payment for the full amount.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'gateway' => 'vnpay',
            'purpose' => PaymentPurpose::Full,
            'amount' => function (array $attributes): int {
                $due = (int) Order::query()->whereKey($attributes['order_id'])->value('amount_due_now');

                return $due > 0 ? $due : $this->vnd(2_990_000, 59_990_000);
            },
            'status' => PaymentTxnStatus::Pending,
            'txn_ref' => 'TEST'.Str::upper(Str::random(14)),
            'gateway_txn_id' => null,
            'bank_code' => null,
            'pay_url' => null,
            'request_payload' => null,
            'response_payload' => null,
            'ipn_payload' => null,
            'failure_reason' => null,
            'paid_at' => null,
            'expires_at' => now()->addMinutes(15),
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentTxnStatus::Succeeded,
            'gateway_txn_id' => fake()->numerify('14######'),
            'bank_code' => 'NCB',
            'paid_at' => now(),
        ]);
    }

    public function failed(string $reason = 'Giao dịch bị từ chối bởi ngân hàng phát hành'): static
    {
        return $this->state([
            'status' => PaymentTxnStatus::Failed,
            'failure_reason' => $reason,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentTxnStatus::Expired,
            'expires_at' => now()->subMinutes(5),
        ]);
    }

    public function gateway(string $code): static
    {
        return $this->state(['gateway' => $code]);
    }
}
