<?php

namespace App\Services\Payment;

use App\Contracts\Payment\PaymentGateway;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Gateways\AbstractGateway;
use App\Services\Payment\Gateways\BankTransferGateway;
use App\Services\Payment\Gateways\CodGateway;
use App\Services\Payment\Gateways\InstallmentGateway;
use App\Services\Payment\Gateways\MomoGateway;
use App\Services\Payment\Gateways\PayosGateway;
use App\Services\Payment\Gateways\VnpayGateway;
use App\Services\Payment\Gateways\ZalopayGateway;
use App\Services\Payment\Support\Notification;
use App\Services\Payment\Support\NotificationStatus;
use App\Services\Payment\Support\Settlement;
use App\Services\Payment\Support\SettlementOutcome;
use App\Support\Money;
use App\Support\Payment\PaymentInitResult;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Entry point of the payment module (docs/ARCHITECTURE.md §7).
 *
 * - Knows the gateway drivers and which of them are usable.
 * - Starts a payment: the amount always comes from the order, never from a request.
 * - Is the only place that changes the state of a payment and the money columns
 *   of its order. Every change runs in a transaction holding a row lock on the
 *   order and on the payment (always in that order), so a replayed or concurrent
 *   notification cannot credit an order twice.
 *
 * Views used by results: `payment.bank-transfer` (transfer instructions) and
 * `payment.failed` (a payment that could not be started).
 */
#[Singleton]
class PaymentManager
{
    /**
     * Ways staff book money that did not come through a gateway (admin "Ghi nhận thanh toán").
     * They are not gateways, but their code is stored in `payments.gateway` and shown to people.
     *
     * @var array<string, string>
     */
    public const OFFLINE_METHOD_LABELS = [
        'cash' => 'Tiền mặt',
        'card' => 'Quẹt thẻ (POS)',
    ];

    public const FAILED_VIEW = 'payment.failed';

    /**
     * Payments in these states may still be credited by a verified notification:
     * "expired" and "cancelled" are our own bookkeeping, the gateway decides.
     */
    private const CREDITABLE = [
        PaymentTxnStatus::Pending,
        PaymentTxnStatus::Expired,
        PaymentTxnStatus::Cancelled,
    ];

    /** @var array<string, PaymentGateway>|null */
    private ?array $gateways = null;

    public function __construct(private readonly PaymentConfig $config) {}

    // -----------------------------------------------------------------
    // Gateways
    // -----------------------------------------------------------------

    /**
     * Every known gateway keyed by code, in checkout order.
     *
     * @return array<string, PaymentGateway>
     */
    public function gateways(): array
    {
        if ($this->gateways === null) {
            $this->gateways = [];

            foreach ([
                new CodGateway($this, $this->config),
                new BankTransferGateway($this, $this->config),
                new PayosGateway($this, $this->config),
                new VnpayGateway($this, $this->config),
                new MomoGateway($this, $this->config),
                new ZalopayGateway($this, $this->config),
                new InstallmentGateway($this, $this->config),
            ] as $gateway) {
                $this->gateways[$gateway->code()] = $gateway;
            }
        }

        return $this->gateways;
    }

    /**
     * Gateways that are switched on and fully configured.
     *
     * @return array<string, PaymentGateway>
     */
    public function enabled(): array
    {
        return array_filter($this->gateways(), static fn (PaymentGateway $gateway): bool => $gateway->isEnabled());
    }

    /**
     * Enabled gateways that can take an amount (some have per-transaction limits).
     *
     * @return array<string, PaymentGateway>
     */
    public function enabledFor(int $amount): array
    {
        return array_filter(
            $this->enabled(),
            static fn (PaymentGateway $gateway): bool => ! $gateway instanceof AbstractGateway || $gateway->supportsAmount($amount),
        );
    }

    public function find(string $code): ?PaymentGateway
    {
        return $this->gateways()[$code] ?? null;
    }

    /**
     * @throws InvalidArgumentException for an unknown code
     */
    public function gateway(string $code): PaymentGateway
    {
        return $this->find($code) ?? throw new InvalidArgumentException("Unknown payment gateway [{$code}].");
    }

    /**
     * Register (or replace) a driver, e.g. a fake in tests.
     */
    public function extend(PaymentGateway $gateway): void
    {
        $this->gateways();
        $this->gateways[$gateway->code()] = $gateway;
    }

    /**
     * Vietnamese name of a gateway code, also for codes that are no longer registered.
     */
    public function label(string $code): string
    {
        return $this->find($code)?->label() ?? self::OFFLINE_METHOD_LABELS[$code] ?? $code;
    }

    // -----------------------------------------------------------------
    // Amounts
    // -----------------------------------------------------------------

    /**
     * What a payment with this purpose has to collect, from the order alone:
     * first payment (full / deposit) = amount_due_now − paid; remaining =
     * grand_total + deposit_total − paid. Never negative.
     */
    public function amountFor(Order $order, PaymentPurpose $purpose): int
    {
        $target = $purpose === PaymentPurpose::Remaining
            ? $order->grand_total + $order->deposit_total
            : $order->amount_due_now;

        return max(0, $target - $order->paid_total);
    }

    /**
     * The purpose of the next payment of an order. A request may only ask for
     * "remaining" (pay everything that is left); a first payment is a deposit or
     * the full amount according to the option chosen at checkout.
     */
    public function purposeFor(Order $order, ?PaymentPurpose $requested = null): PaymentPurpose
    {
        if ($requested === PaymentPurpose::Remaining || $order->paid_total >= $order->amount_due_now) {
            return PaymentPurpose::Remaining;
        }

        return $order->payment_option === PaymentOption::Deposit
            ? PaymentPurpose::Deposit
            : PaymentPurpose::Full;
    }

    // -----------------------------------------------------------------
    // Starting a payment
    // -----------------------------------------------------------------

    /**
     * Start (or restart) a payment of the order through a gateway.
     *
     * Creates the `payments` row with a unique `txn_ref` and asks the driver how
     * to continue: a redirect to the gateway, a view to render, or nothing (cash
     * on delivery). It never throws for a business or gateway problem: an unknown
     * or disabled gateway, an order with nothing left to pay or a gateway that is
     * down gives the view `payment.failed` with a Vietnamese `message`.
     *
     * At most one payment of an order is pending: starting again cancels the
     * earlier pending attempts (a late success notification is still credited).
     *
     * @param  array{bank_code?: string|null}  $options
     */
    public function start(Order $order, string $gateway, ?PaymentPurpose $purpose = null, array $options = []): PaymentInitResult
    {
        $driver = $this->find($gateway);

        if ($driver === null || ! $driver->isEnabled()) {
            return $this->failure($order, 'Phương thức thanh toán này hiện không khả dụng. Vui lòng chọn phương thức khác.');
        }

        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
            return $this->failure($order, 'Đơn hàng đã huỷ nên không thể thanh toán. Vui lòng đặt lại đơn hàng mới.');
        }

        try {
            $payment = $this->createPayment($order, $driver, $purpose, $options);
        } catch (GatewayException $e) {
            return $this->failure($order, $e->getMessage());
        }

        if ($payment === null) {
            return $driver->isOnline()
                ? $this->failure($order, 'Đơn hàng không còn khoản nào cần thanh toán.')
                : PaymentInitResult::none();
        }

        $payment->setRelation('order', $order);

        try {
            $result = $driver->initiate($payment);
        } catch (GatewayException $e) {
            Log::warning('payment.initiate_failed', ['gateway' => $gateway, 'txn_ref' => $payment->txn_ref] + $e->context);
            $this->failInitiation($payment, $e->getMessage());

            return $this->failure($order, $e->getMessage(), $payment);
        } catch (Throwable $e) {
            report($e);
            $message = 'Chưa khởi tạo được giao dịch thanh toán. Vui lòng thử lại sau ít phút hoặc chọn phương thức khác.';
            $this->failInitiation($payment, $message);

            return $this->failure($order, $message, $payment);
        }

        if ($result->isRedirect()) {
            $payment->pay_url = $result->redirectUrl;
        }

        // The driver may have noted the exchange with the gateway on the model.
        if ($payment->isDirty()) {
            $payment->save();
        }

        return $result;
    }

    // -----------------------------------------------------------------
    // State changes
    // -----------------------------------------------------------------

    /**
     * Record that the payment was collected and credit it to its order.
     *
     * Idempotent: a payment that already succeeded is returned untouched, however
     * often or concurrently this is called. When the gateway reports an amount
     * (`$paidAmount`) that differs from the payment row, the payment is marked
     * failed and nothing is credited. On success `orders.paid_total` grows by the
     * payment amount, `payment_status` is recomputed (§6), a pending order whose
     * due amount is covered becomes confirmed, a status-history line is written
     * and OrderPaid fires once, after the transaction committed.
     *
     * @param  array<string, mixed>  $payload  raw gateway data, stored in payments.ipn_payload
     * @param  int|null  $paidAmount  amount in VND as reported by the gateway; null = not reported
     */
    public function markSucceeded(Payment $payment, array $payload, ?string $gatewayTxnId = null, ?int $paidAmount = null): Payment
    {
        $this->applySuccess($payment, $payload, $gatewayTxnId, $paidAmount);

        return $payment;
    }

    /**
     * Record that the payment attempt failed. A payment that succeeded or was
     * refunded is never changed; an unpaid order shows "thanh toán thất bại".
     *
     * @param  array<string, mixed>  $payload  raw gateway data, stored in payments.ipn_payload
     */
    public function markFailed(Payment $payment, string $reason, array $payload = []): Payment
    {
        $this->applyClosure($payment, PaymentTxnStatus::Failed, $reason, $payload, 'ipn_payload');

        return $payment;
    }

    /**
     * Record that the customer gave up a pending payment. Only pending payments change.
     *
     * @param  array<string, mixed>  $payload
     */
    public function markCancelled(Payment $payment, string $reason = 'Khách huỷ giao dịch.', array $payload = []): Payment
    {
        $this->applyClosure($payment, PaymentTxnStatus::Cancelled, $reason, $payload, 'response_payload');

        return $payment;
    }

    /**
     * Recompute `orders.payment_status` from `paid_total` (§6) and store it.
     * "refunded" is kept; "failed" is kept while nothing has been paid.
     */
    public function refreshOrderPaymentStatus(Order $order): Order
    {
        $status = $this->paymentStatusFor($order);

        if ($order->payment_status !== $status) {
            $order->payment_status = $status;
            $order->save();
        }

        return $order;
    }

    /**
     * Apply a verified and translated gateway notification (return or IPN).
     * An invalid signature or an unknown reference changes and creates nothing.
     *
     * @param  'ipn'|'return'  $channel
     */
    public function settle(PaymentGateway $gateway, Notification $notification, string $channel = 'ipn'): Settlement
    {
        if (! $notification->signatureValid) {
            Log::warning('payment.invalid_signature', ['gateway' => $gateway->code(), 'channel' => $channel]);

            return new Settlement(SettlementOutcome::InvalidSignature, null, 'Không xác thực được kết quả thanh toán.');
        }

        $payment = $notification->txnRef === null ? null : $this->findPayment($gateway->code(), $notification->txnRef);

        if ($payment === null) {
            Log::warning('payment.unknown_reference', ['gateway' => $gateway->code(), 'channel' => $channel]);

            return new Settlement(SettlementOutcome::NotFound, null, 'Không tìm thấy giao dịch thanh toán.');
        }

        $column = $channel === 'ipn' ? 'ipn_payload' : 'response_payload';

        $outcome = match ($notification->status) {
            NotificationStatus::Paid => $this->settlePaid($payment, $notification, $column),
            NotificationStatus::Failed => $this->settleClosed($payment, PaymentTxnStatus::Failed, $notification, $column),
            NotificationStatus::Cancelled => $this->settleClosed($payment, PaymentTxnStatus::Cancelled, $notification, $column),
            NotificationStatus::Pending => SettlementOutcome::Pending,
        };

        Log::info('payment.settled', [
            'gateway' => $gateway->code(),
            'txn_ref' => $payment->txn_ref,
            'channel' => $channel,
            'outcome' => $outcome->value,
        ]);

        return new Settlement($outcome, $payment, $this->messageFor($outcome, $notification));
    }

    /**
     * The payment of a gateway with our reference, with its order.
     */
    public function findPayment(string $gateway, string $txnRef): ?Payment
    {
        if ($txnRef === '' || strlen($txnRef) > 64) {
            return null;
        }

        return Payment::query()
            ->with('order')
            ->where('gateway', $gateway)
            ->where('txn_ref', $txnRef)
            ->first();
    }

    /**
     * Mark pending payments of online gateways as expired once their time is up
     * (`expires_at`, or `payment.pending_expire_minutes` after creation when no
     * expiry was stored). Returns how many payments were expired.
     */
    public function expirePending(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $cutoff = $now->copy()->subMinutes($this->config->pendingExpireMinutes());

        $online = array_keys(array_filter($this->gateways(), static fn (PaymentGateway $gateway): bool => $gateway->isOnline()));
        $expired = 0;

        Payment::query()
            ->pending()
            ->whereIn('gateway', $online)
            ->where(static function ($query) use ($now, $cutoff): void {
                $query->where('expires_at', '<=', $now)
                    ->orWhere(static function ($query) use ($cutoff): void {
                        $query->whereNull('expires_at')->where('created_at', '<=', $cutoff);
                    });
            })
            ->chunkById(200, function (Collection $payments) use (&$expired): void {
                foreach ($payments as $payment) {
                    if ($this->applyClosure($payment, PaymentTxnStatus::Expired, 'Quá thời gian chờ thanh toán.', [], null)) {
                        $expired++;
                    }
                }
            });

        return $expired;
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * @param  array{bank_code?: string|null}  $options
     *
     * @throws GatewayException when the gateway cannot take the amount
     */
    private function createPayment(Order $order, PaymentGateway $driver, ?PaymentPurpose $requested, array $options): ?Payment
    {
        $bankCode = isset($options['bank_code']) && is_string($options['bank_code']) && preg_match('/^[A-Za-z0-9_]{2,30}$/', $options['bank_code']) === 1
            ? strtoupper($options['bank_code'])
            : null;

        $attempts = 0;

        while (true) {
            try {
                return DB::transaction(function () use ($order, $driver, $requested, $bankCode): ?Payment {
                    $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

                    $purpose = $this->purposeFor($locked, $requested);
                    $amount = $this->amountFor($locked, $purpose);

                    if ($amount <= 0) {
                        return null;
                    }

                    if ($driver instanceof AbstractGateway && $driver->isOnline() && ! $driver->supportsAmount($amount)) {
                        throw new GatewayException($driver->amountLimitMessage());
                    }

                    // An offline method keeps one open row per order instead of one per click.
                    $payment = $driver->isOnline() ? null : Payment::query()
                        ->where('order_id', $locked->getKey())
                        ->where('gateway', $driver->code())
                        ->pending()
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->first();

                    $superseded = Payment::query()
                        ->where('order_id', $locked->getKey())
                        ->pending()
                        ->when($payment !== null, static fn ($query) => $query->whereKeyNot($payment->getKey()))
                        ->lockForUpdate()
                        ->get();

                    foreach ($superseded as $earlier) {
                        $earlier->status = PaymentTxnStatus::Cancelled;
                        $earlier->failure_reason = 'Khách bắt đầu một lần thanh toán khác.';
                        $earlier->save();
                    }

                    $numeric = $driver instanceof AbstractGateway && $driver->usesNumericReference();

                    $payment ??= new Payment([
                        'order_id' => $locked->getKey(),
                        'gateway' => $driver->code(),
                        'txn_ref' => Payment::generateTxnRef($locked, $numeric),
                        'status' => PaymentTxnStatus::Pending,
                    ]);

                    $payment->purpose = $purpose;
                    $payment->amount = $amount;
                    $payment->bank_code = $bankCode;
                    $payment->expires_at = $driver->isOnline() ? now()->addMinutes($this->config->pendingExpireMinutes()) : null;
                    $payment->save();

                    $locked->payment_method = $driver->code();

                    // A new attempt is under way: the order is no longer "thanh toán thất bại".
                    if ($locked->payment_status === PaymentStatus::Failed) {
                        $locked->payment_status = $this->paymentStatusFromTotals($locked);
                    }

                    $locked->save();
                    $this->syncModel($order, $locked);

                    return $payment;
                });
            } catch (UniqueConstraintViolationException $e) {
                // Two starts drew the same reference: draw again.
                if (++$attempts >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applySuccess(
        Payment $payment,
        array $payload,
        ?string $gatewayTxnId,
        ?int $paidAmount,
        string $column = 'ipn_payload',
        ?string $bankCode = null,
    ): SettlementOutcome {
        $outcome = DB::transaction(function () use ($payment, $payload, $gatewayTxnId, $paidAmount, $column, $bankCode): SettlementOutcome {
            [$order, $locked] = $this->lock($payment);

            if ($locked->isSucceeded()) {
                $this->syncModel($payment, $locked);

                return SettlementOutcome::AlreadySucceeded;
            }

            if (! in_array($locked->status, self::CREDITABLE, true)) {
                $this->flagSuccessOnClosedPayment($order, $locked, $paidAmount);
                $this->syncModel($payment, $locked);

                return SettlementOutcome::AlreadyFinal;
            }

            if ($paidAmount !== null && $paidAmount !== $locked->amount) {
                $reason = $paidAmount < 0
                    ? 'Cổng thanh toán báo thành công nhưng không kèm số tiền hợp lệ bằng VND.'
                    : sprintf(
                        'Số tiền cổng thanh toán báo về (%s) khác số tiền của giao dịch (%s).',
                        Money::format($paidAmount),
                        Money::format($locked->amount),
                    );

                $this->close($locked, $order, PaymentTxnStatus::Failed, $reason, $payload, $column);
                $this->syncModel($payment, $locked);

                Log::warning('payment.amount_mismatch', ['gateway' => $locked->gateway, 'txn_ref' => $locked->txn_ref]);

                return SettlementOutcome::AmountMismatch;
            }

            $locked->status = PaymentTxnStatus::Succeeded;
            $locked->paid_at = now();
            $locked->failure_reason = null;

            if ($gatewayTxnId !== null && $gatewayTxnId !== '') {
                $locked->gateway_txn_id = Str::limit($gatewayTxnId, 100, '');
            }

            if ($bankCode !== null && $bankCode !== '') {
                $locked->bank_code = Str::limit($bankCode, 30, '');
            }

            if ($payload !== []) {
                $locked->{$column} = $payload;
            }

            $locked->save();

            $order->paid_total += $locked->amount;
            $order->payment_status = $this->paymentStatusFor($order);
            $order->save();

            $note = $this->paidNote($order, $locked);

            if ($order->status === OrderStatus::Pending && $order->paid_total >= $order->amount_due_now) {
                $order->transitionTo(OrderStatus::Confirmed, $note);
            } else {
                $order->statusHistories()->create([
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'note' => $note,
                ]);
            }

            $locked->setRelation('order', $order);
            $this->syncModel($payment, $locked);

            // Mail, CRM push, conversion tracking: only once the money is really booked.
            DB::afterCommit(static function () use ($order, $locked): void {
                OrderPaid::dispatch($order, $locked);
            });

            return SettlementOutcome::Succeeded;
        });

        if ($payment->relationLoaded('order') && $payment->order !== null) {
            $payment->order->refresh();
        }

        return $outcome;
    }

    /**
     * Move a payment to failed / cancelled / expired. Returns whether it changed.
     *
     * @param  array<string, mixed>  $payload
     */
    private function applyClosure(Payment $payment, PaymentTxnStatus $to, string $reason, array $payload, ?string $column, bool $touchOrder = true): bool
    {
        return DB::transaction(function () use ($payment, $to, $reason, $payload, $column, $touchOrder): bool {
            [$order, $locked] = $this->lock($payment);

            $changeable = match ($to) {
                // A failure confirmed by the gateway also closes a row we had expired or cancelled.
                PaymentTxnStatus::Failed => in_array($locked->status, self::CREDITABLE, true),
                default => $locked->isPending(),
            };

            if ($changeable) {
                $this->close($locked, $touchOrder ? $order : null, $to, $reason, $payload, $column);
            }

            $this->syncModel($payment, $locked);

            return $changeable;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function close(Payment $payment, ?Order $order, PaymentTxnStatus $to, string $reason, array $payload, ?string $column): void
    {
        $payment->status = $to;
        $payment->failure_reason = Str::limit($reason, 497);

        if ($payload !== [] && $column !== null) {
            $payment->{$column} = $payload;
        }

        $payment->save();

        // Only a failure reported by the gateway marks the order; giving up or timing out leaves it unpaid.
        if ($order !== null && $to === PaymentTxnStatus::Failed && $order->paid_total <= 0 && $order->payment_status === PaymentStatus::Unpaid) {
            $order->payment_status = PaymentStatus::Failed;
            $order->save();
        }
    }

    /**
     * A verified "paid" for a payment we hold as failed or refunded is never credited
     * automatically, but it must not vanish either: money may have been taken. It is
     * written once to the order timeline and to the log for manual reconciliation.
     */
    private function flagSuccessOnClosedPayment(Order $order, Payment $payment, ?int $paidAmount): void
    {
        $note = sprintf(
            'Cổng %s báo đã thu %s cho giao dịch %s đang ở trạng thái "%s". Chưa cộng vào đơn hàng, cần đối soát với cổng thanh toán.',
            $this->label($payment->gateway),
            Money::format($paidAmount !== null && $paidAmount > 0 ? $paidAmount : $payment->amount),
            $payment->txn_ref,
            $payment->status->label(),
        );

        // A replayed notification says nothing new.
        if ($order->statusHistories()->where('note', $note)->exists()) {
            return;
        }

        $order->statusHistories()->create([
            'from_status' => $order->status,
            'to_status' => $order->status,
            'note' => $note,
        ]);

        Log::warning('payment.paid_closed_payment', [
            'order' => $order->code,
            'gateway' => $payment->gateway,
            'txn_ref' => $payment->txn_ref,
            'status' => $payment->status->value,
        ]);
    }

    private function failInitiation(Payment $payment, string $reason): void
    {
        $exchange = $payment->request_payload;

        $this->applyClosure($payment, PaymentTxnStatus::Failed, $reason, [], null, touchOrder: false);

        if ($exchange !== null) {
            $payment->request_payload = $exchange;
            $payment->save();
        }
    }

    private function settlePaid(Payment $payment, Notification $notification, string $column): SettlementOutcome
    {
        // A success must say how much was paid, in đồng.
        $amount = $notification->amount ?? -1;

        if ($notification->currency !== null && strtoupper($notification->currency) !== 'VND') {
            $amount = -1;
        }

        return $this->applySuccess($payment, $notification->raw, $notification->gatewayTxnId, $amount, $column, $notification->bankCode);
    }

    private function settleClosed(Payment $payment, PaymentTxnStatus $to, Notification $notification, string $column): SettlementOutcome
    {
        if ($notification->amount !== null && $notification->amount !== $payment->amount) {
            return SettlementOutcome::AmountMismatch;
        }

        $reason = $notification->message !== '' ? $notification->message : 'Giao dịch không thành công.';

        if ($this->applyClosure($payment, $to, $reason, $notification->raw, $column)) {
            return $to === PaymentTxnStatus::Cancelled ? SettlementOutcome::Cancelled : SettlementOutcome::Failed;
        }

        return $payment->isSucceeded() ? SettlementOutcome::AlreadySucceeded : SettlementOutcome::AlreadyFinal;
    }

    /**
     * Fresh copies of the order and the payment under a row lock, order first.
     *
     * @return array{0: Order, 1: Payment}
     */
    private function lock(Payment $payment): array
    {
        $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

        return [$order, $locked];
    }

    /**
     * Bring the caller's instance up to date with what was stored.
     */
    private function syncModel(Order|Payment $target, Order|Payment $fresh): void
    {
        if ($target === $fresh) {
            return;
        }

        $target->setRawAttributes($fresh->getAttributes(), true);
    }

    private function paymentStatusFor(Order $order): PaymentStatus
    {
        if ($order->payment_status === PaymentStatus::Refunded) {
            return PaymentStatus::Refunded;
        }

        $status = $this->paymentStatusFromTotals($order);

        return $status === PaymentStatus::Unpaid && $order->payment_status === PaymentStatus::Failed
            ? PaymentStatus::Failed
            : $status;
    }

    private function paymentStatusFromTotals(Order $order): PaymentStatus
    {
        return $order->paymentStatusFromTotals();
    }

    private function paidNote(Order $order, Payment $payment): string
    {
        $note = sprintf('Đã nhận %s qua %s', Money::format($payment->amount), $this->label($payment->gateway));

        if (filled($payment->gateway_txn_id)) {
            $note .= ' (mã giao dịch '.$payment->gateway_txn_id.')';
        }

        $note .= '.';

        $overpaid = $order->paid_total - ($order->grand_total + $order->deposit_total);

        if ($overpaid > 0) {
            $note .= ' Khách đã thanh toán thừa '.Money::format($overpaid).', cần hoàn lại.';
            Log::warning('payment.overpaid', ['order' => $order->code, 'txn_ref' => $payment->txn_ref]);
        }

        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
            $note .= ' Đơn hàng đã đóng nhưng vẫn nhận được tiền, cần liên hệ hoàn tiền cho khách.';

            // A cancellation gave the reserved stock back: whoever reopens or refunds the order must know.
            if ($order->reservations_released_at !== null) {
                $note .= ' Hàng giữ cho đơn đã được trả lại kho khi huỷ: kiểm tra tồn kho trước khi giao.';
            }
            Log::warning('payment.paid_closed_order', ['order' => $order->code, 'txn_ref' => $payment->txn_ref]);
        }

        return $note;
    }

    private function messageFor(SettlementOutcome $outcome, Notification $notification): string
    {
        return match ($outcome) {
            SettlementOutcome::Succeeded, SettlementOutcome::AlreadySucceeded => 'Thanh toán thành công. Cảm ơn bạn đã mua hàng tại Toshiko.',
            SettlementOutcome::AmountMismatch => 'Số tiền thanh toán không khớp với đơn hàng. Vui lòng liên hệ hotline để được hỗ trợ.',
            SettlementOutcome::Cancelled => 'Bạn đã huỷ giao dịch thanh toán.',
            SettlementOutcome::Failed, SettlementOutcome::AlreadyFinal => $notification->message !== '' ? $notification->message : 'Thanh toán không thành công.',
            SettlementOutcome::Pending => $notification->message !== '' ? $notification->message : 'Giao dịch đang được xử lý. Chúng tôi sẽ cập nhật đơn hàng ngay khi nhận được kết quả.',
            SettlementOutcome::InvalidSignature => 'Không xác thực được kết quả thanh toán.',
            SettlementOutcome::NotFound => 'Không tìm thấy giao dịch thanh toán.',
        };
    }

    /**
     * @return PaymentInitResult the view `payment.failed`
     */
    private function failure(Order $order, string $message, ?Payment $payment = null): PaymentInitResult
    {
        return PaymentInitResult::view(self::FAILED_VIEW, [
            'order' => $order,
            'payment' => $payment,
            'message' => $message,
        ]);
    }
}
