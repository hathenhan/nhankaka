<?php

namespace Tests\Feature\Payment;

use App\Contracts\Payment\PaymentGateway;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Tests\TestCase;

class PaymentManagerTest extends TestCase
{
    use RefreshDatabase;

    private PaymentManager $payments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payments = $this->app->make(PaymentManager::class);
    }

    private function order(array $attributes = []): Order
    {
        return Order::factory()->create($attributes + [
            'subtotal' => 20_000_000,
            'payment_method' => 'vnpay',
        ]);
    }

    private function depositOrder(): Order
    {
        // 20.000.000đ order, 4.000.000đ (20 %) due now.
        return $this->order([
            'payment_option' => PaymentOption::Deposit,
            'amount_due_now' => 4_000_000,
        ]);
    }

    private function pendingPayment(Order $order, array $attributes = []): Payment
    {
        return Payment::factory()->for($order)->create($attributes + ['amount' => $order->amount_due_now]);
    }

    // -----------------------------------------------------------------
    // Gateways
    // -----------------------------------------------------------------

    public function test_it_knows_the_seven_gateways_in_checkout_order(): void
    {
        $gateways = $this->payments->gateways();

        $this->assertSame(['cod', 'bank_transfer', 'payos', 'vnpay', 'momo', 'zalopay', 'installment'], array_keys($gateways));

        foreach ($gateways as $code => $gateway) {
            $this->assertInstanceOf(PaymentGateway::class, $gateway);
            $this->assertSame($code, $gateway->code());
            $this->assertNotSame('', $gateway->label());
            $this->assertNotSame('', $gateway->description());
        }

        $this->assertSame('Thanh toán khi nhận hàng (COD)', $gateways['cod']->label());
        $this->assertSame('Chuyển khoản ngân hàng (VietQR)', $gateways['bank_transfer']->label());
        $this->assertSame('VNPay (ATM / QR / thẻ quốc tế)', $gateways['vnpay']->label());
        $this->assertSame('Ví MoMo', $gateways['momo']->label());
        $this->assertSame('ZaloPay', $gateways['zalopay']->label());
        $this->assertSame('PayOS (chuyển khoản QR tự động xác nhận)', $gateways['payos']->label());
        $this->assertSame('Trả góp 0%', $gateways['installment']->label());
    }

    public function test_only_the_four_gateway_backed_methods_are_online(): void
    {
        $online = array_keys(array_filter($this->payments->gateways(), fn (PaymentGateway $g): bool => $g->isOnline()));

        $this->assertSame(['payos', 'vnpay', 'momo', 'zalopay'], $online);
    }

    public function test_the_manager_is_a_singleton_and_rejects_unknown_codes(): void
    {
        $this->assertSame($this->payments, $this->app->make(PaymentManager::class));
        $this->assertNull($this->payments->find('paypal'));
        $this->assertSame('paypal', $this->payments->label('paypal'));

        $this->expectException(InvalidArgumentException::class);
        $this->payments->gateway('paypal');
    }

    public function test_by_default_only_the_offline_methods_are_enabled(): void
    {
        $this->assertSame(['cod', 'bank_transfer', 'installment'], array_keys($this->payments->enabled()));
    }

    public function test_an_online_gateway_needs_the_switch_and_every_credential(): void
    {
        config(['payment.vnpay.enabled' => true, 'payment.vnpay.tmn_code' => 'TOSHIKO1']);
        $this->assertArrayNotHasKey('vnpay', $this->payments->enabled(), 'hash secret missing');

        config(['payment.vnpay.hash_secret' => 'secret']);
        $this->assertArrayHasKey('vnpay', $this->payments->enabled());

        config(['payment.vnpay.enabled' => false]);
        $this->assertArrayNotHasKey('vnpay', $this->payments->enabled());

        config(['payment.momo.enabled' => true, 'payment.momo.partner_code' => 'P', 'payment.momo.access_key' => 'A']);
        $this->assertArrayNotHasKey('momo', $this->payments->enabled());
        config(['payment.momo.secret_key' => 'S']);
        $this->assertArrayHasKey('momo', $this->payments->enabled());

        config(['payment.zalopay.enabled' => true, 'payment.zalopay.app_id' => '2553', 'payment.zalopay.key1' => 'k1']);
        $this->assertArrayNotHasKey('zalopay', $this->payments->enabled());
        config(['payment.zalopay.key2' => 'k2']);
        $this->assertArrayHasKey('zalopay', $this->payments->enabled());

        config(['payment.payos.enabled' => true, 'payment.payos.client_id' => 'c', 'payment.payos.api_key' => 'a']);
        $this->assertArrayNotHasKey('payos', $this->payments->enabled());
        config(['payment.payos.checksum_key' => 'k']);
        $this->assertArrayHasKey('payos', $this->payments->enabled());
    }

    public function test_enabled_for_drops_gateways_whose_limits_exclude_the_amount(): void
    {
        config([
            'payment.momo.enabled' => true, 'payment.momo.partner_code' => 'P', 'payment.momo.access_key' => 'A', 'payment.momo.secret_key' => 'S',
            'payment.vnpay.enabled' => true, 'payment.vnpay.tmn_code' => 'T', 'payment.vnpay.hash_secret' => 'S',
        ]);

        $this->assertArrayHasKey('momo', $this->payments->enabledFor(50_000_000));
        $this->assertArrayNotHasKey('momo', $this->payments->enabledFor(50_000_001));
        $this->assertArrayHasKey('vnpay', $this->payments->enabledFor(50_000_001));
        $this->assertArrayNotHasKey('vnpay', $this->payments->enabledFor(4_999));
        $this->assertArrayHasKey('cod', $this->payments->enabledFor(4_999));
    }

    // -----------------------------------------------------------------
    // Amounts
    // -----------------------------------------------------------------

    public function test_amount_for_a_first_payment_is_what_is_due_now_minus_what_was_paid(): void
    {
        $order = $this->depositOrder();

        $this->assertSame(4_000_000, $this->payments->amountFor($order, PaymentPurpose::Deposit));
        $this->assertSame(4_000_000, $this->payments->amountFor($order, PaymentPurpose::Full));

        $order->paid_total = 1_500_000;
        $this->assertSame(2_500_000, $this->payments->amountFor($order, PaymentPurpose::Deposit));

        $order->paid_total = 9_000_000;
        $this->assertSame(0, $this->payments->amountFor($order, PaymentPurpose::Deposit), 'never negative');
    }

    public function test_amount_for_the_remaining_payment_is_grand_total_plus_deposits_minus_paid(): void
    {
        $order = $this->order([
            'payment_option' => PaymentOption::Deposit,
            'rental_total' => 6_000_000,
            'deposit_total' => 3_000_000,
            'amount_due_now' => 9_000_000,
            'paid_total' => 9_000_000,
        ]);

        // grand_total = 20.000.000 + 6.000.000 = 26.000.000; + deposits 3.000.000 − paid 9.000.000
        $this->assertSame(26_000_000, $order->grand_total);
        $this->assertSame(20_000_000, $this->payments->amountFor($order, PaymentPurpose::Remaining));

        $order->paid_total = 40_000_000;
        $this->assertSame(0, $this->payments->amountFor($order, PaymentPurpose::Remaining));
    }

    public function test_purpose_follows_the_checkout_option_until_the_due_amount_is_covered(): void
    {
        $full = $this->order();
        $deposit = $this->depositOrder();

        $this->assertSame(PaymentPurpose::Full, $this->payments->purposeFor($full));
        $this->assertSame(PaymentPurpose::Full, $this->payments->purposeFor($full, PaymentPurpose::Deposit), 'a request cannot turn a full order into a deposit');
        $this->assertSame(PaymentPurpose::Deposit, $this->payments->purposeFor($deposit));
        $this->assertSame(PaymentPurpose::Deposit, $this->payments->purposeFor($deposit, PaymentPurpose::Full));
        $this->assertSame(PaymentPurpose::Remaining, $this->payments->purposeFor($deposit, PaymentPurpose::Remaining), 'paying everything at once is allowed');

        $deposit->paid_total = 4_000_000;
        $this->assertSame(PaymentPurpose::Remaining, $this->payments->purposeFor($deposit));
    }

    // -----------------------------------------------------------------
    // markSucceeded
    // -----------------------------------------------------------------

    public function test_a_full_payment_credits_the_order_confirms_it_and_fires_order_paid_once(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order);

        $returned = $this->payments->markSucceeded($payment, ['vnp_ResponseCode' => '00'], '14226112', 20_000_000);

        $this->assertSame($payment, $returned);
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('14226112', $payment->gateway_txn_id);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(['vnp_ResponseCode' => '00'], $payment->ipn_payload);

        $order->refresh();
        $this->assertSame(20_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertNotNull($order->confirmed_at);

        $history = $order->statusHistories()->get();
        $this->assertCount(1, $history);
        $this->assertSame(OrderStatus::Pending, $history[0]->from_status);
        $this->assertSame(OrderStatus::Confirmed, $history[0]->to_status);
        $this->assertStringContainsString('Đã nhận 20.000.000đ qua VNPay', $history[0]->note);
        $this->assertStringContainsString('14226112', $history[0]->note);

        Event::assertDispatchedTimes(OrderPaid::class, 1);
        Event::assertDispatched(OrderPaid::class, fn (OrderPaid $event): bool => $event->order->is($order)
            && $event->payment->is($payment)
            && $event->order->paid_total === 20_000_000);
        Event::assertDispatchedTimes(OrderStatusChanged::class, 1);
    }

    public function test_marking_a_succeeded_payment_again_changes_nothing(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order);

        $this->payments->markSucceeded($payment, ['first' => true], 'TXN-1', 20_000_000);
        $paidAt = $payment->paid_at;

        $this->travel(5)->minutes();
        $again = $this->payments->markSucceeded($payment, ['second' => true], 'TXN-2', 20_000_000);

        $this->assertTrue($again->isSucceeded());
        $this->assertSame('TXN-1', $again->gateway_txn_id);
        $this->assertSame(['first' => true], $again->ipn_payload);
        $this->assertEquals($paidAt, $again->paid_at);

        $order->refresh();
        $this->assertSame(20_000_000, $order->paid_total, 'credited once');
        $this->assertCount(1, $order->statusHistories()->get());
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_second_call_on_a_stale_instance_does_not_credit_twice(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order);

        // Two deliveries loaded the payment while it was still pending.
        $first = Payment::query()->findOrFail($payment->getKey());
        $second = Payment::query()->findOrFail($payment->getKey());

        $this->assertTrue($first->isPending());
        $this->assertTrue($second->isPending());

        $this->payments->markSucceeded($first, ['delivery' => 1], 'TXN-1', 20_000_000);
        $this->payments->markSucceeded($second, ['delivery' => 2], 'TXN-1', 20_000_000);

        $this->assertTrue($second->isSucceeded(), 'the stale instance is brought up to date');
        $this->assertSame(['delivery' => 1], $second->ipn_payload);
        $this->assertSame(20_000_000, $order->refresh()->paid_total);
        $this->assertSame(1, Payment::query()->succeeded()->count());
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_an_amount_mismatch_marks_the_payment_failed_and_credits_nothing(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order);

        $this->payments->markSucceeded($payment, ['amount' => 1_000], 'TXN-1', 1_000);

        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);
        $this->assertStringContainsString('1.000đ', $payment->failure_reason);
        $this->assertStringContainsString('20.000.000đ', $payment->failure_reason);
        $this->assertSame(['amount' => 1_000], $payment->ipn_payload);
        $this->assertNull($payment->paid_at);

        $order->refresh();
        $this->assertSame(0, $order->paid_total);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(PaymentStatus::Failed, $order->payment_status);
        $this->assertCount(0, $order->statusHistories()->get());
        Event::assertNotDispatched(OrderPaid::class);

        // A later notification with the right amount cannot revive a failed payment.
        $this->payments->markSucceeded($payment, ['amount' => 20_000_000], 'TXN-1', 20_000_000);
        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);
        $this->assertSame(0, $order->refresh()->paid_total);
    }

    public function test_without_a_reported_amount_the_payment_amount_is_credited(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order, ['gateway' => 'cod']);

        // Staff confirming cash on delivery.
        $this->payments->markSucceeded($payment, ['confirmed_by' => 'admin']);

        $this->assertTrue($payment->isSucceeded());
        $this->assertNull($payment->gateway_txn_id);
        $this->assertSame(20_000_000, $order->refresh()->paid_total);
    }

    public function test_a_deposit_marks_the_order_deposit_paid_and_confirms_it(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->depositOrder();
        $payment = $this->pendingPayment($order, ['purpose' => PaymentPurpose::Deposit]);

        $this->payments->markSucceeded($payment, [], 'DEP-1', 4_000_000);

        $order->refresh();
        $this->assertSame(4_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::DepositPaid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status, 'the due amount is covered');
    }

    public function test_the_remaining_payment_completes_a_deposit_order_without_changing_its_status(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->depositOrder();
        $this->payments->markSucceeded($this->pendingPayment($order, ['purpose' => PaymentPurpose::Deposit]), [], 'DEP-1', 4_000_000);

        $order->refresh();
        $order->transitionTo(OrderStatus::Processing);

        $remaining = Payment::factory()->for($order)->create([
            'purpose' => PaymentPurpose::Remaining,
            'amount' => $this->payments->amountFor($order, PaymentPurpose::Remaining),
        ]);

        $this->assertSame(16_000_000, $remaining->amount);

        $this->payments->markSucceeded($remaining, [], 'REM-1', 16_000_000);

        $order->refresh();
        $this->assertSame(20_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Processing, $order->status);

        $last = $order->statusHistories()->get()->last();
        $this->assertSame(OrderStatus::Processing, $last->from_status);
        $this->assertSame(OrderStatus::Processing, $last->to_status);
        $this->assertStringContainsString('Đã nhận 16.000.000đ', $last->note);

        Event::assertDispatchedTimes(OrderPaid::class, 2);
    }

    public function test_a_payment_below_the_due_amount_leaves_the_order_pending(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order, ['amount' => 5_000_000, 'gateway' => 'bank_transfer']);

        $this->payments->markSucceeded($payment, [], 'BANK-1', 5_000_000);

        $order->refresh();
        $this->assertSame(5_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::DepositPaid, $order->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertCount(1, $order->statusHistories()->get(), 'the payment is still noted in the history');
        Event::assertNotDispatched(OrderStatusChanged::class);
    }

    public function test_a_month_rental_paid_up_front_counts_as_paid(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        // 3 months × 5.000.000đ, only the first month + the 10.000.000đ deposit are collected now.
        $order = Order::factory()->create([
            'subtotal' => 0,
            'rental_total' => 15_000_000,
            'deposit_total' => 10_000_000,
            'amount_due_now' => 15_000_000,
            'payment_option' => PaymentOption::Full,
        ]);

        $payment = $this->pendingPayment($order);
        $this->payments->markSucceeded($payment, [], 'R-1', 15_000_000);

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
    }

    public function test_an_expired_or_cancelled_payment_is_still_credited_when_the_gateway_confirms_it(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        foreach ([PaymentTxnStatus::Expired, PaymentTxnStatus::Cancelled] as $status) {
            $order = $this->order();
            $payment = $this->pendingPayment($order, ['status' => $status, 'failure_reason' => 'Quá thời gian chờ thanh toán.']);

            $this->payments->markSucceeded($payment, [], 'LATE-'.$status->value, 20_000_000);

            $this->assertTrue($payment->isSucceeded(), $status->value);
            $this->assertNull($payment->failure_reason);
            $this->assertSame(20_000_000, $order->refresh()->paid_total);
        }
    }

    public function test_a_failed_or_refunded_payment_is_never_credited(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        foreach ([PaymentTxnStatus::Failed, PaymentTxnStatus::Refunded] as $status) {
            $order = $this->order();
            $payment = $this->pendingPayment($order, ['status' => $status]);

            $this->payments->markSucceeded($payment, [], 'X', 20_000_000);

            $this->assertSame($status, $payment->status);
            $this->assertSame(0, $order->refresh()->paid_total);
        }

        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_money_for_a_cancelled_order_is_booked_and_flagged_but_does_not_reopen_it(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = Order::factory()->cancelled()->create(['subtotal' => 20_000_000]);
        $payment = $this->pendingPayment($order);

        $this->payments->markSucceeded($payment, [], 'LATE', 20_000_000);

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(20_000_000, $order->paid_total);
        $this->assertStringContainsString('cần liên hệ hoàn tiền', $order->statusHistories()->get()->last()->note);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_paying_more_than_the_order_is_worth_is_flagged_in_the_history(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order(['paid_total' => 20_000_000, 'payment_status' => PaymentStatus::Paid, 'status' => OrderStatus::Confirmed]);
        $payment = Payment::factory()->for($order)->create(['amount' => 500_000, 'gateway' => 'bank_transfer']);

        $this->payments->markSucceeded($payment, [], 'EXTRA', 500_000);

        $order->refresh();
        $this->assertSame(20_500_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertStringContainsString('thanh toán thừa 500.000đ', $order->statusHistories()->get()->last()->note);
    }

    public function test_order_paid_is_not_fired_when_the_surrounding_transaction_rolls_back(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->pendingPayment($order);

        try {
            DB::transaction(function () use ($payment): void {
                $this->payments->markSucceeded($payment, [], 'TXN', 20_000_000);

                throw new \RuntimeException('caller failed');
            });
        } catch (\RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(OrderPaid::class);
        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->refresh()->paid_total);
    }

    // -----------------------------------------------------------------
    // markFailed / markCancelled / refresh
    // -----------------------------------------------------------------

    public function test_mark_failed_records_the_reason_and_flags_an_unpaid_order(): void
    {
        $order = $this->order();
        $payment = $this->pendingPayment($order);

        $returned = $this->payments->markFailed($payment, 'Tài khoản không đủ số dư để thanh toán.', ['vnp_ResponseCode' => '51']);

        $this->assertSame($payment, $returned);
        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);
        $this->assertSame('Tài khoản không đủ số dư để thanh toán.', $payment->failure_reason);
        $this->assertSame(['vnp_ResponseCode' => '51'], $payment->ipn_payload);
        $this->assertSame(PaymentStatus::Failed, $order->refresh()->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status);
    }

    public function test_mark_failed_never_touches_a_succeeded_payment_or_a_partly_paid_order(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->depositOrder();
        $deposit = $this->pendingPayment($order);
        $this->payments->markSucceeded($deposit, [], 'D', 4_000_000);

        $this->payments->markFailed($deposit, 'late failure');
        $this->assertTrue($deposit->isSucceeded());
        $this->assertNull($deposit->failure_reason);

        $remaining = Payment::factory()->for($order)->create(['amount' => 16_000_000, 'purpose' => PaymentPurpose::Remaining]);
        $this->payments->markFailed($remaining, 'declined');

        $this->assertSame(PaymentTxnStatus::Failed, $remaining->status);
        $this->assertSame(PaymentStatus::DepositPaid, $order->refresh()->payment_status, 'money already received keeps its status');
    }

    public function test_a_very_long_failure_reason_is_cut_to_fit_the_column(): void
    {
        $payment = $this->pendingPayment($this->order());

        $this->payments->markFailed($payment, str_repeat('Lỗi ', 400));

        $this->assertLessThanOrEqual(500, mb_strlen($payment->failure_reason));
    }

    public function test_mark_cancelled_only_changes_pending_payments_and_leaves_the_order_unpaid(): void
    {
        $order = $this->order();
        $payment = $this->pendingPayment($order);

        $this->payments->markCancelled($payment, 'Khách huỷ giao dịch.', ['cancel' => 'true']);

        $this->assertSame(PaymentTxnStatus::Cancelled, $payment->status);
        $this->assertSame(['cancel' => 'true'], $payment->response_payload);
        $this->assertSame(PaymentStatus::Unpaid, $order->refresh()->payment_status);

        $failed = $this->pendingPayment($order, ['status' => PaymentTxnStatus::Failed]);
        $this->payments->markCancelled($failed);
        $this->assertSame(PaymentTxnStatus::Failed, $failed->status);
    }

    public function test_refresh_order_payment_status_follows_the_totals(): void
    {
        $order = $this->depositOrder();

        $order->paid_total = 4_000_000;
        $this->assertSame(PaymentStatus::DepositPaid, $this->payments->refreshOrderPaymentStatus($order)->payment_status);
        $this->assertSame(PaymentStatus::DepositPaid, $order->fresh()->payment_status);

        $order->paid_total = 20_000_000;
        $this->assertSame(PaymentStatus::Paid, $this->payments->refreshOrderPaymentStatus($order)->payment_status);

        $order->paid_total = 0;
        $this->assertSame(PaymentStatus::Unpaid, $this->payments->refreshOrderPaymentStatus($order)->payment_status);

        $order->payment_status = PaymentStatus::Failed;
        $this->assertSame(PaymentStatus::Failed, $this->payments->refreshOrderPaymentStatus($order)->payment_status, 'failed stays while nothing is paid');

        $order->payment_status = PaymentStatus::Refunded;
        $order->paid_total = 20_000_000;
        $this->assertSame(PaymentStatus::Refunded, $this->payments->refreshOrderPaymentStatus($order)->payment_status, 'a refund is never overwritten');
    }

    // -----------------------------------------------------------------
    // start
    // -----------------------------------------------------------------

    public function test_start_with_cash_on_delivery_creates_a_pending_row_and_needs_no_action(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer']);

        $result = $this->payments->start($order, 'cod');

        $this->assertTrue($result->isNone());

        $payment = Payment::query()->sole();
        $this->assertSame('cod', $payment->gateway);
        $this->assertSame(PaymentPurpose::Full, $payment->purpose);
        $this->assertSame(20_000_000, $payment->amount);
        $this->assertTrue($payment->isPending());
        $this->assertNull($payment->expires_at, 'offline payments do not expire');
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10,64}$/', $payment->txn_ref);
        $this->assertSame('cod', $order->payment_method, 'the caller\'s order is kept in step');
        $this->assertSame('cod', $order->fresh()->payment_method);
    }

    public function test_start_takes_the_amount_from_the_order_and_the_purpose_from_the_checkout_option(): void
    {
        $order = $this->depositOrder();

        $this->payments->start($order, 'cod', PaymentPurpose::Full);

        $payment = Payment::query()->sole();
        $this->assertSame(PaymentPurpose::Deposit, $payment->purpose);
        $this->assertSame(4_000_000, $payment->amount);
    }

    public function test_start_for_the_remaining_amount_after_a_deposit(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->depositOrder();
        $this->payments->start($order, 'cod');
        $this->payments->markSucceeded(Payment::query()->sole(), [], null, 4_000_000);

        $this->payments->start($order->refresh(), 'cod');

        $remaining = Payment::query()->pending()->sole();
        $this->assertSame(PaymentPurpose::Remaining, $remaining->purpose);
        $this->assertSame(16_000_000, $remaining->amount);
    }

    public function test_an_offline_method_reuses_its_pending_row_instead_of_adding_one_per_click(): void
    {
        $order = $this->order();

        $this->payments->start($order, 'bank_transfer');
        $first = Payment::query()->sole();

        $this->payments->start($order, 'bank_transfer');

        $this->assertSame(1, Payment::query()->count());
        $this->assertSame($first->txn_ref, Payment::query()->sole()->txn_ref);
    }

    public function test_switching_method_cancels_the_other_pending_payments(): void
    {
        $order = $this->order();

        $this->payments->start($order, 'cod');
        $this->payments->start($order, 'bank_transfer');

        $this->assertSame(['cod' => 'cancelled', 'bank_transfer' => 'pending'], Payment::query()->orderBy('id')->get()->mapWithKeys(
            fn (Payment $payment): array => [$payment->gateway => $payment->status->value],
        )->all());
        $this->assertSame(1, Payment::query()->pending()->count());
        $this->assertSame('bank_transfer', $order->fresh()->payment_method);
    }

    public function test_start_with_a_bank_transfer_returns_the_instruction_view(): void
    {
        $order = $this->order();

        $result = $this->payments->start($order, 'bank_transfer');

        $this->assertTrue($result->isView());
        $this->assertSame('payment.bank-transfer', $result->view);
        $this->assertTrue($result->viewData['order']->is($order));
        $this->assertSame(20_000_000, $result->viewData['transfer']->amount);
        $this->assertSame(str_replace('-', '', $order->code), $result->viewData['transfer']->content);
    }

    public function test_start_never_throws_for_an_unknown_or_disabled_gateway(): void
    {
        $order = $this->order();

        foreach (['paypal', 'vnpay', 'momo'] as $gateway) {
            $result = $this->payments->start($order, $gateway);

            $this->assertTrue($result->isView(), $gateway);
            $this->assertSame(PaymentManager::FAILED_VIEW, $result->view);
            $this->assertStringContainsString('không khả dụng', $result->viewData['message']);
            $this->assertTrue($result->viewData['order']->is($order));
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame('vnpay', $order->fresh()->payment_method, 'nothing changed');
    }

    public function test_start_refuses_cancelled_orders(): void
    {
        $order = Order::factory()->cancelled()->create();

        $result = $this->payments->start($order, 'cod');

        $this->assertSame(PaymentManager::FAILED_VIEW, $result->view);
        $this->assertStringContainsString('đã huỷ', $result->viewData['message']);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_start_on_a_fully_paid_order_creates_nothing(): void
    {
        $order = Order::factory()->paid()->create();

        $this->assertTrue($this->payments->start($order, 'cod')->isNone());
        $this->assertSame(0, Payment::query()->count());

        config(['payment.vnpay.enabled' => true, 'payment.vnpay.tmn_code' => 'T', 'payment.vnpay.hash_secret' => 'S']);

        $result = $this->payments->start($order, 'vnpay');
        $this->assertSame(PaymentManager::FAILED_VIEW, $result->view);
        $this->assertStringContainsString('không còn khoản nào cần thanh toán', $result->viewData['message']);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_new_attempt_clears_the_failed_flag_of_the_order(): void
    {
        $order = $this->order();
        $this->payments->markFailed($this->pendingPayment($order), 'declined');
        $this->assertSame(PaymentStatus::Failed, $order->refresh()->payment_status);

        $this->payments->start($order, 'cod');

        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status);
    }

    public function test_references_are_unique_at_database_level(): void
    {
        $order = $this->order();
        Payment::factory()->for($order)->create(['txn_ref' => 'DUPLICATE1']);

        $this->expectException(QueryException::class);
        Payment::factory()->for($order)->create(['txn_ref' => 'DUPLICATE1']);
    }

    // -----------------------------------------------------------------
    // Expiry
    // -----------------------------------------------------------------

    public function test_expire_pending_closes_overdue_online_payments_only(): void
    {
        $order = $this->order();

        $overdue = $this->pendingPayment($order, ['gateway' => 'vnpay', 'expires_at' => now()->subMinute()]);
        $fresh = $this->pendingPayment($order, ['gateway' => 'momo', 'expires_at' => now()->addMinutes(10)]);
        $noExpiryOld = $this->pendingPayment($order, ['gateway' => 'zalopay', 'expires_at' => null, 'created_at' => now()->subMinutes(31)]);
        $noExpiryNew = $this->pendingPayment($order, ['gateway' => 'payos', 'expires_at' => null, 'created_at' => now()->subMinutes(29)]);
        $offline = $this->pendingPayment($order, ['gateway' => 'bank_transfer', 'expires_at' => null, 'created_at' => now()->subDays(3)]);
        $cod = $this->pendingPayment($order, ['gateway' => 'cod', 'expires_at' => now()->subDay()]);
        $done = Payment::factory()->for($order)->succeeded()->create(['expires_at' => now()->subHour()]);

        $this->assertSame(2, $this->payments->expirePending());

        $this->assertSame(PaymentTxnStatus::Expired, $overdue->fresh()->status);
        $this->assertSame('Quá thời gian chờ thanh toán.', $overdue->fresh()->failure_reason);
        $this->assertSame(PaymentTxnStatus::Expired, $noExpiryOld->fresh()->status);
        $this->assertTrue($fresh->fresh()->isPending());
        $this->assertTrue($noExpiryNew->fresh()->isPending());
        $this->assertTrue($offline->fresh()->isPending());
        $this->assertTrue($cod->fresh()->isPending());
        $this->assertTrue($done->fresh()->isSucceeded());
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status, 'an abandoned payment does not mark the order failed');

        $this->assertSame(0, $this->payments->expirePending(), 'second run finds nothing');
    }

    public function test_the_expiry_window_comes_from_the_configuration(): void
    {
        config(['payment.pending_expire_minutes' => 5]);

        $payment = $this->pendingPayment($this->order(), ['expires_at' => null, 'created_at' => now()->subMinutes(6)]);

        $this->assertSame(1, $this->payments->expirePending());
        $this->assertSame(PaymentTxnStatus::Expired, $payment->fresh()->status);
    }

    public function test_the_command_expires_payments_and_is_scheduled_every_ten_minutes(): void
    {
        $payment = $this->pendingPayment($this->order(), ['expires_at' => now()->subMinute()]);

        $this->artisan('payments:expire-pending')
            ->expectsOutputToContain('Đã đánh dấu hết hạn 1 giao dịch thanh toán.')
            ->assertSuccessful();

        $this->assertSame(PaymentTxnStatus::Expired, $payment->fresh()->status);

        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'payments:expire-pending'));

        $this->assertCount(1, $events);
        $this->assertSame('*/10 * * * *', $events->first()->expression);
    }
}
