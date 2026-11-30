<?php

namespace App\Console\Commands\Sales;

use App\Contracts\Payment\PaymentGateway;
use App\Enums\OrderStatus;
use App\Enums\PaymentTxnStatus;
use App\Models\Order;
use App\Services\Payment\PaymentConfig;
use App\Services\Payment\PaymentManager;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cancels orders that chose an online gateway (VNPay, MoMo, ZaloPay, payOS: every
 * gateway whose isOnline() is true) and are still pending and unpaid after
 * `payment.stale_order_cancel_minutes` (120). The cancellation goes through
 * Order::transitionTo(), which gives the stock, flash-sale quota and coupon use
 * back (App\Services\Sales\OrderReservations). Scheduled every ten minutes.
 *
 * Offline methods (COD, bank transfer, instalment) are never auto-cancelled:
 * staff confirm those by phone. An order whose customer is paying right now (a
 * pending payment that has not expired yet) is left for a later run. A success
 * notification that still arrives afterwards is booked by PaymentManager and
 * flagged on the order timeline for a refund (docs/ARCHITECTURE.md §7).
 */
class CancelStaleOrders extends Command
{
    protected $signature = 'orders:cancel-stale';

    protected $description = 'Huỷ các đơn thanh toán trực tuyến chưa thanh toán quá thời gian cho phép và trả lại tồn kho, suất flash sale, lượt mã giảm giá';

    public function handle(PaymentManager $payments, PaymentConfig $config): int
    {
        $minutes = $config->staleOrderCancelMinutes();
        $online = array_keys(array_filter($payments->gateways(), static fn (PaymentGateway $gateway): bool => $gateway->isOnline()));
        $note = "Tự động huỷ do chưa thanh toán sau {$minutes} phút.";
        $cancelled = 0;

        $candidates = Order::query()
            ->withStatus(OrderStatus::Pending)
            ->where('paid_total', 0)
            ->whereIn('payment_method', $online)
            ->where('placed_at', '<', now()->subMinutes($minutes))
            ->whereDoesntHave('payments', static function ($query): void {
                $query->where('status', PaymentTxnStatus::Pending->value)->where('expires_at', '>', now());
            });

        foreach ($candidates->lazyById(100) as $order) {
            try {
                $done = DB::transaction(static function () use ($order, $note): bool {
                    // A payment may have landed since the query: decide on the locked row.
                    $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

                    if ($locked === null || $locked->status !== OrderStatus::Pending || $locked->paid_total > 0) {
                        return false;
                    }

                    $locked->transitionTo(OrderStatus::Cancelled, $note);

                    return true;
                });
            } catch (DomainException) {
                $done = false;
            }

            $cancelled += $done ? 1 : 0;
        }

        $this->info("Đã tự động huỷ {$cancelled} đơn hàng chưa thanh toán sau {$minutes} phút.");

        return self::SUCCESS;
    }
}
