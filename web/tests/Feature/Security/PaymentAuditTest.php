<?php

namespace Tests\Feature\Security;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Signing\MomoSignature;
use App\Services\Payment\Signing\PayosSignature;
use App\Services\Payment\Signing\VnpaySignature;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Payment\PaymentTestCase;

/**
 * The payment flows seen by an attacker and by a finance auditor: money is credited
 * once, only for a verified notification of the very payment it names, and nothing
 * that was really received disappears without a trace.
 */
class PaymentAuditTest extends PaymentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function vnpayQuery(Payment $payment, array $overrides = [], ?string $secret = null): string
    {
        $params = $overrides + [
            'vnp_Amount' => (string) ($payment->amount * 100),
            'vnp_BankCode' => 'NCB',
            'vnp_PayDate' => '20261129103512',
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => 'TOSHIKO1',
            'vnp_TransactionNo' => '14226112',
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => $payment->txn_ref,
        ];

        return VnpaySignature::hashData($params).'&vnp_SecureHash='.VnpaySignature::sign($params, $secret ?? self::VNPAY_SECRET);
    }

    private function bank(array $transaction): void
    {
        $this->postRaw('/webhooks/bank-transfer', (string) json_encode($transaction + [
            'gateway' => 'Vietcombank', 'transactionDate' => '2026-11-29 14:02:37', 'accountNumber' => '1062266999',
            'code' => null, 'transferType' => 'in', 'description' => '',
        ]), 'application/json', ['Authorization' => 'Apikey '.self::BANK_WEBHOOK_SECRET])->assertOk();
    }

    public function test_a_signed_notification_of_one_order_cannot_be_pointed_at_another(): void
    {
        $mine = $this->order(['code' => 'DH261129-AAAAA', 'subtotal' => 100_000]);
        $cheap = $this->payment($mine, 'vnpay', ['txn_ref' => 'CHEAP0001']);
        $victim = $this->order(['code' => 'DH261129-BBBBB', 'subtotal' => 100_000]);
        $target = $this->payment($victim, 'vnpay', ['txn_ref' => 'TARGET0001']);

        // The attacker really paid the cheap order and owns its signed query; the reference is swapped.
        $query = str_replace('CHEAP0001', 'TARGET0001', $this->vnpayQuery($cheap));

        $this->get('/payment/vnpay/ipn?'.$query)->assertOk()->assertJson(['RspCode' => '97']);
        $this->get('/payment/vnpay/return?'.$query)->assertRedirect('/tra-cuu-don-hang?payment=invalid');

        $this->assertSame(PaymentTxnStatus::Pending, $target->refresh()->status);
        $this->assertSame(0, $victim->refresh()->paid_total);
    }

    public function test_a_notification_signed_for_one_gateway_means_nothing_to_the_others(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo', ['txn_ref' => 'CROSS0001']);
        $query = $this->vnpayQuery($payment);
        parse_str($query, $params);

        $this->postRaw('/payment/momo/ipn', (string) json_encode($params + ['orderId' => 'CROSS0001', 'resultCode' => 0, 'amount' => $payment->amount, 'signature' => $params['vnp_SecureHash']]))->assertStatus(400);
        $this->postRaw('/payment/payos/ipn', (string) json_encode(['code' => '00', 'data' => $params + ['orderCode' => 'CROSS0001', 'amount' => $payment->amount], 'signature' => $params['vnp_SecureHash']]))->assertStatus(400);
        $this->postRaw('/payment/zalopay/ipn', (string) json_encode(['data' => json_encode(['app_id' => 2553, 'app_trans_id' => '261129_CROSS0001', 'amount' => $payment->amount]), 'mac' => $params['vnp_SecureHash']]))
            ->assertOk()->assertJson(['return_code' => -1]);
        $this->get('/payment/vnpay/ipn?'.$query)->assertOk()->assertJson(['RspCode' => '01']);

        $this->assertSame(PaymentTxnStatus::Pending, $payment->refresh()->status);
        $this->assertSame(0, $order->refresh()->paid_total);
    }

    public function test_under_paying_or_paying_in_another_currency_is_never_credited_as_paid(): void
    {
        // VNPay: one đồng short, and an amount that is not a whole number of đồng.
        foreach ([(string) (27_990_000 * 100 - 100), '2799000050', '0', '-2799000000', '2799000000.00', '27990000e2'] as $i => $amount) {
            $order = $this->order(['code' => 'DH261129-VN'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)]);
            $payment = $this->payment($order, 'vnpay', ['txn_ref' => 'UNDER'.$i]);

            $this->get('/payment/vnpay/ipn?'.$this->vnpayQuery($payment, ['vnp_Amount' => $amount]))->assertOk()->assertJson(['RspCode' => '04']);

            $this->assertSame(PaymentTxnStatus::Failed, $payment->refresh()->status, "vnp_Amount {$amount}");
            $this->assertSame(0, $order->refresh()->paid_total, "vnp_Amount {$amount}");
            $this->assertSame(OrderStatus::Pending, $order->status);
        }

        // PayOS: the right number in the wrong currency.
        $order = $this->order(['code' => 'DH261129-USD01']);
        $payment = $this->payment($order, 'payos', ['txn_ref' => '261129000000001']);
        $data = ['orderCode' => 261129000000001, 'amount' => $payment->amount, 'description' => 'DH261129USD01', 'reference' => 'FT1', 'currency' => 'USD', 'paymentLinkId' => 'abc', 'code' => '00', 'desc' => 'success'];

        $this->postRaw('/payment/payos/ipn', (string) json_encode(['code' => '00', 'desc' => 'success', 'success' => true, 'data' => $data, 'signature' => PayosSignature::signObject($data, self::PAYOS_CHECKSUM_KEY)]))->assertOk();

        $this->assertSame(PaymentTxnStatus::Failed, $payment->refresh()->status);
        $this->assertSame(0, $order->refresh()->paid_total);

        // MoMo: a fractional amount.
        $order = $this->order(['code' => 'DH261129-MOMO1', 'subtotal' => 1_000_000]);
        $payment = $this->payment($order, 'momo', ['txn_ref' => 'MOMOFRACT1']);
        $ipn = ['partnerCode' => 'MOMOTEST01', 'orderId' => 'MOMOFRACT1', 'requestId' => 'MOMOFRACT1', 'amount' => 1_000_000.5, 'orderInfo' => 'x', 'orderType' => 'momo_wallet', 'transId' => 4088878653, 'resultCode' => 0, 'message' => 'Successful.', 'payType' => 'qr', 'responseTime' => 1700000000000, 'extraData' => ''];
        $ipn['signature'] = MomoSignature::signResult($ipn, self::MOMO_ACCESS_KEY, self::MOMO_SECRET_KEY);

        $this->postRaw('/payment/momo/ipn', (string) json_encode($ipn))->assertStatus(400);
        $this->assertSame(0, $order->refresh()->paid_total);
    }

    public function test_a_verified_success_for_a_payment_held_as_failed_is_flagged_once_and_not_credited(): void
    {
        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->level.' '.$event->message;
        });

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        // The gateway first reports a decline, then (verified, right amount) a success for the same reference.
        $this->get('/payment/vnpay/ipn?'.$this->vnpayQuery($payment, ['vnp_ResponseCode' => '51', 'vnp_TransactionStatus' => '02']))->assertOk();
        $this->assertSame(PaymentTxnStatus::Failed, $payment->refresh()->status);

        for ($i = 0; $i < 3; $i++) {
            $this->get('/payment/vnpay/ipn?'.$this->vnpayQuery($payment))->assertOk()->assertJson(['RspCode' => '02']);
        }

        $order->refresh();
        $this->assertSame(0, $order->paid_total);
        $this->assertSame(PaymentTxnStatus::Failed, $payment->refresh()->status);

        $notes = $order->statusHistories()->pluck('note')->filter(static fn (?string $note): bool => str_contains((string) $note, 'cần đối soát'));
        $this->assertCount(1, $notes, 'flagged exactly once, however often the notification is replayed');
        $this->assertStringContainsString($payment->txn_ref, $notes->first());
        $this->assertStringContainsString('27.990.000đ', $notes->first());
        $this->assertContains('warning payment.paid_closed_payment', $logged);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_bank_transfers_book_exactly_what_arrived_and_flag_every_difference(): void
    {
        $order = $this->order(['subtotal' => 10_000_000, 'payment_method' => 'bank_transfer']);

        // 1. Too little: booked as received, the order waits.
        $this->bank(['id' => 1, 'content' => 'DH2611294F7K2', 'transferAmount' => 4_000_000]);
        $order->refresh();
        $this->assertSame(4_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::DepositPaid, $order->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status);

        // 2. The rest: paid and confirmed.
        $this->bank(['id' => 2, 'content' => 'CK DH261129-4F7K2', 'transferAmount' => 6_000_000]);
        $order->refresh();
        $this->assertSame(10_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);

        // 3. The provider delivers both again (and one with another id but the same bank reference is a new transfer).
        $this->bank(['id' => 1, 'content' => 'DH2611294F7K2', 'transferAmount' => 4_000_000]);
        $this->bank(['id' => 2, 'content' => 'CK DH261129-4F7K2', 'transferAmount' => 6_000_000]);
        $this->assertSame(10_000_000, $order->refresh()->paid_total);

        // 4. A second full transfer after the order is paid: booked (the money is in the account) and flagged for a refund.
        $this->bank(['id' => 3, 'content' => 'DH2611294F7K2', 'transferAmount' => 10_000_000]);
        $order->refresh();
        $this->assertSame(20_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertTrue($order->statusHistories()->get()->contains(static fn ($row): bool => str_contains((string) $row->note, 'thừa')));

        // Outgoing money, a zero amount and a negative amount never touch the order.
        $this->bank(['id' => 4, 'content' => 'DH2611294F7K2', 'transferAmount' => 5_000_000, 'transferType' => 'out']);
        $this->bank(['id' => 5, 'content' => 'DH2611294F7K2', 'transferAmount' => 0]);
        $this->bank(['id' => 6, 'content' => 'DH2611294F7K2', 'transferAmount' => -5_000_000]);
        $this->bank(['id' => 7, 'content' => 'DH2611294F7K2', 'transferAmount' => '5000000.75']);
        $this->assertSame(20_000_000, $order->refresh()->paid_total);

        $this->assertSame(3, Payment::query()->where('order_id', $order->getKey())->where('status', PaymentTxnStatus::Succeeded)->count());
        $this->assertSame(20_000_000, (int) Payment::query()->where('order_id', $order->getKey())->where('status', PaymentTxnStatus::Succeeded)->sum('amount'));
    }

    public function test_an_old_return_url_reports_the_outcome_but_no_longer_opens_the_order(): void
    {
        $order = $this->order(['customer_name' => 'Chủ Đơn Hàng']);
        $payment = $this->payment($order, 'vnpay');
        $query = $this->vnpayQuery($payment);

        // The payer comes back: the order opens in this browser.
        $this->get('/payment/vnpay/return?'.$query)->assertRedirect($order->signedUrl().'&payment=success');
        $this->assertSame(27_990_000, $order->refresh()->paid_total);

        // Days later somebody replays the same URL from a history or an access log in another browser.
        $this->flushSession();
        $this->travel(2)->days();

        $this->get('/payment/vnpay/return?'.$query)->assertRedirect('/tra-cuu-don-hang?payment=success');
        $this->get($order->url)->assertOk()->assertDontSee('Chủ Đơn Hàng');
        $this->assertSame(27_990_000, $order->refresh()->paid_total, 'still credited once');
    }

    public function test_a_paid_order_cannot_start_another_online_payment(): void
    {
        $order = Order::factory()->paid()->create(['subtotal' => 5_000_000, 'payment_method' => 'vnpay']);

        foreach (['vnpay', 'momo', 'zalopay', 'payos'] as $gateway) {
            $this->post($order->url.'/thanh-toan', ['gateway' => $gateway, 't' => $order->access_token, 'purpose' => 'remaining'])
                ->assertOk()
                ->assertSee('không còn khoản nào cần thanh toán');
        }

        Http::assertNothingSent();
        $this->assertSame(0, Payment::query()->where('order_id', $order->getKey())->where('status', PaymentTxnStatus::Pending)->count());
    }

    public function test_secrets_reach_neither_the_pay_url_nor_a_page_nor_the_log_nor_the_stored_exchange(): void
    {
        $secrets = [self::VNPAY_SECRET, self::MOMO_SECRET_KEY, self::MOMO_ACCESS_KEY, self::ZALOPAY_KEY1, self::ZALOPAY_KEY2, self::PAYOS_CHECKSUM_KEY, 'payos-api-key', self::BANK_WEBHOOK_SECRET];
        $seen = [];
        Log::listen(function (MessageLogged $event) use (&$seen): void {
            $seen[] = $event->message.' '.json_encode($event->context);
        });

        // Every gateway call fails: the customer sees the failure page, the error is logged.
        Http::fake(['*' => Http::response(['message' => 'boom', 'resultCode' => 99, 'return_code' => 2, 'code' => '20'], 500)]);

        foreach (['vnpay', 'momo', 'zalopay', 'payos', 'bank_transfer'] as $i => $gateway) {
            $order = Order::factory()->create(['subtotal' => 5_000_000, 'payment_method' => $gateway]);
            $response = $this->post($order->url.'/thanh-toan', ['gateway' => $gateway, 't' => $order->access_token]);

            $seen[] = (string) $response->getContent().' '.$response->headers->get('Location');
            $seen[] = (string) json_encode(Payment::query()->where('order_id', $order->getKey())->get()->toArray());
        }

        // Forged notifications are logged without their content.
        $this->get('/payment/vnpay/ipn?vnp_TxnRef=X&vnp_SecureHash=deadbeef&vnp_Amount=1');
        $this->postRaw('/webhooks/bank-transfer', '{"id":1}', 'application/json', ['Authorization' => 'Apikey nope']);

        $haystack = implode("\n", $seen);
        $this->assertNotSame('', $haystack);

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $haystack);
        }
    }
}
