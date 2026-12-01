<?php

namespace App\Filament\Resources\Sales\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentManager;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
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
     * Order list tab of the cancelled orders that still hold the customer's money.
     */
    public const NEEDS_REFUND_TAB = 'needs_refund';

    /**
     * Cancelled orders with money received (`paid_total > 0`) that nobody has refunded yet:
     * marking the refund moves the order to "Đã hoàn tiền" (or sets the payment status to
     * refunded), which takes it off this list.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public static function whereNeedsRefund(Builder $query): Builder
    {
        return $query
            ->where('status', OrderStatus::Cancelled->value)
            ->where('paid_total', '>', 0)
            ->where('payment_status', '!=', PaymentStatus::Refunded->value);
    }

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
     * Goes through PaymentManager::markSucceeded(): it is idempotent, locks the order,
     * keeps paid_total / payment_status consistent (§6), confirms a pending order once its
     * due amount is covered and fires OrderPaid.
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

        $manager = app(PaymentManager::class);
        $payload = ['manual' => true, 'user_id' => $userId, 'note' => $note];

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'gateway' => $method,
            'purpose' => $manager->purposeFor($order),
            'amount' => $amount,
            'status' => PaymentTxnStatus::Pending,
            'txn_ref' => Payment::generateTxnRef($order),
            'request_payload' => $payload,
        ]);

        $manager->markSucceeded($payment, $payload);
        $order->refresh();

        if (filled($note)) {
            self::addNote($order, 'Ghi nhận thanh toán '.self::MANUAL_METHODS[$method].': '.trim((string) $note), $userId);
        }

        return $payment;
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
