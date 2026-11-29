<?php

namespace App\Filament\Resources\Sales\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentManager;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Order work done by staff from the admin panel. Kept out of the Filament actions
 * so the rules (and their tests) do not depend on the UI.
 */
final class OrderOperations
{
    /**
     * Ways staff can book money that did not come through a gateway.
     *
     * @var array<string, string>
     */
    public const MANUAL_METHODS = [
        'cash' => 'Tiền mặt',
        'bank_transfer' => 'Chuyển khoản',
        'card' => 'Quẹt thẻ (POS)',
    ];

    /**
     * Vietnamese name of a payment method / gateway code (manual methods included).
     */
    public static function methodLabel(string $code): string
    {
        return self::MANUAL_METHODS[$code] ?? app(PaymentManager::class)->label($code);
    }

    /**
     * Statuses reachable from the current one, except cancelling (its own action, with a reason).
     *
     * @return list<OrderStatus>
     */
    public static function nextStatuses(Order $order): array
    {
        return array_values(array_filter(
            $order->status->allowedTransitions(),
            static fn (OrderStatus $to): bool => $to !== OrderStatus::Cancelled && $order->canTransitionTo($to),
        ));
    }

    /**
     * @throws DomainException when the order may not move there
     */
    public static function transition(Order $order, OrderStatus $to, ?string $note, ?int $userId): void
    {
        $order->transitionTo($to, filled($note) ? trim((string) $note) : null, $userId);
    }

    /**
     * What may still be collected through the order (total plus deposits, minus what was paid).
     */
    public static function collectable(Order $order): int
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)
            || $order->payment_status === PaymentStatus::Refunded) {
            return 0;
        }

        return max(0, $order->grand_total + $order->deposit_total - $order->paid_total);
    }

    /**
     * Book a payment collected outside the gateways (cash, bank counter, POS).
     *
     * Goes through PaymentManager::markSucceeded() when the payment module is present: it
     * is idempotent, locks the order, keeps paid_total / payment_status consistent (§6),
     * confirms a pending order once its due amount is covered and fires OrderPaid. Without
     * it the same effect is applied directly by {@see self::recordDirectly()}.
     *
     * @throws DomainException when the amount is not between 1 and what is still collectable
     */
    public static function recordPayment(Order $order, int $amount, string $method, ?string $note, ?int $userId): Payment
    {
        if (! array_key_exists($method, self::MANUAL_METHODS)) {
            throw new DomainException('Phương thức thanh toán không hợp lệ.');
        }

        $collectable = self::collectable($order);

        if ($amount < 1 || $amount > $collectable) {
            throw new DomainException($collectable === 0
                ? 'Đơn hàng không còn khoản nào cần thu.'
                : 'Số tiền phải từ 1đ đến '.number_format($collectable, 0, ',', '.').'đ (số còn phải thu).');
        }

        if (class_exists(PaymentManager::class)) {
            $manager = app(PaymentManager::class);
            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'gateway' => $method,
                'purpose' => $manager->purposeFor($order),
                'amount' => $amount,
                'status' => PaymentTxnStatus::Pending,
                'txn_ref' => Payment::generateTxnRef($order),
                'request_payload' => ['manual' => true, 'user_id' => $userId, 'note' => $note],
            ]);

            $manager->markSucceeded($payment, ['manual' => true, 'user_id' => $userId, 'note' => $note]);
            $order->refresh();
        } else {
            $payment = self::recordDirectly($order, $amount, $method, $note, $userId);
        }

        if (filled($note)) {
            self::addNote($order, 'Ghi nhận thanh toán '.self::MANUAL_METHODS[$method].': '.trim((string) $note), $userId);
        }

        return $payment;
    }

    /**
     * Fallback of {@see self::recordPayment()} without the payment module: a succeeded
     * payment row, paid_total increased and payment_status recomputed from the totals (§6).
     */
    public static function recordDirectly(Order $order, int $amount, string $method, ?string $note, ?int $userId): Payment
    {
        return DB::transaction(function () use ($order, $amount, $method, $note, $userId): Payment {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $payment = $locked->payments()->create([
                'gateway' => $method,
                'purpose' => $locked->paid_total >= $locked->amount_due_now ? PaymentPurpose::Remaining : PaymentPurpose::Full,
                'amount' => $amount,
                'status' => PaymentTxnStatus::Succeeded,
                'txn_ref' => Payment::generateTxnRef($locked),
                'paid_at' => now(),
                'request_payload' => ['manual' => true, 'user_id' => $userId, 'note' => $note],
            ]);

            $locked->paid_total += $amount;
            $locked->payment_status = $locked->paymentStatusFromTotals();
            $locked->save();

            $locked->statusHistories()->create([
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'note' => 'Đã nhận '.number_format($amount, 0, ',', '.').'đ ('.self::MANUAL_METHODS[$method].').',
                'user_id' => $userId,
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $payment;
        });
    }

    /**
     * Internal note: a timeline row without a status change.
     */
    public static function addNote(Order $order, string $note, ?int $userId): void
    {
        $order->statusHistories()->create([
            'from_status' => $order->status,
            'to_status' => $order->status,
            'note' => Str::limit(trim($note), 1000, ''),
            'user_id' => $userId,
        ]);
    }
}
