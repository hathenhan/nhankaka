<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Signing\VnpaySignature;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

class VnpayGatewayTest extends PaymentTestCase
{
    /**
     * Signed parameters as VNPay sends them to the return and IPN URLs.
     *
     * @param  array<string, string>  $overrides
     */
    private function signedQuery(array $overrides = [], ?string $secret = null): string
    {
        $params = $overrides + [
            'vnp_Amount' => '2799000000',
            'vnp_BankCode' => 'NCB',
            'vnp_BankTranNo' => 'VNP14226112',
            'vnp_CardType' => 'ATM',
            'vnp_OrderInfo' => 'Thanh toan don hang DH2611294F7K2',
            'vnp_PayDate' => '20261129103512',
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => 'TOSHIKO1',
            'vnp_TransactionNo' => '14226112',
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => 'DH2611294F7K2PABCD',
        ];

        $params['vnp_SecureHash'] = VnpaySignature::sign($params, $secret ?? self::VNPAY_SECRET);

        return http_build_query($params);
    }

    // -----------------------------------------------------------------
    // Initiation
    // -----------------------------------------------------------------

    public function test_start_redirects_to_a_signed_vnpay_url(): void
    {
        $this->travelTo('2026-11-29 10:30:00');

        $order = $this->order();

        $result = $this->payments()->start($order, 'vnpay', null, ['bank_code' => 'vnpayqr']);

        $this->assertTrue($result->isRedirect());
        $this->assertStringStartsWith('https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?', $result->redirectUrl);

        parse_str((string) parse_url($result->redirectUrl, PHP_URL_QUERY), $query);
        $payment = Payment::query()->sole();

        $this->assertSame([
            'vnp_Amount' => '2799000000',
            'vnp_BankCode' => 'VNPAYQR',
            'vnp_Command' => 'pay',
            'vnp_CreateDate' => '20261129103000',
            'vnp_CurrCode' => 'VND',
            'vnp_ExpireDate' => '20261129110000',
            'vnp_IpAddr' => '127.0.0.1',
            'vnp_Locale' => 'vn',
            'vnp_OrderInfo' => 'Thanh toan don hang DH2611294F7K2',
            'vnp_OrderType' => 'other',
            'vnp_ReturnUrl' => 'https://toshiko.test/payment/vnpay/return',
            'vnp_TmnCode' => 'TOSHIKO1',
            'vnp_TxnRef' => $payment->txn_ref,
            'vnp_Version' => '2.1.0',
        ], collect($query)->except('vnp_SecureHash')->all());

        // The signature is the last parameter and verifies with the secret.
        $this->assertStringEndsWith('&vnp_SecureHash='.$query['vnp_SecureHash'], $result->redirectUrl);
        $this->assertTrue(VnpaySignature::verify($query, self::VNPAY_SECRET));
        $this->assertSame(
            hash_hmac('sha512', (string) strstr((string) parse_url($result->redirectUrl, PHP_URL_QUERY), '&vnp_SecureHash=', true), self::VNPAY_SECRET),
            $query['vnp_SecureHash'],
            'signed data is exactly the query string that precedes the hash',
        );

        // No secret in the URL.
        $this->assertStringNotContainsString(self::VNPAY_SECRET, $result->redirectUrl);

        $this->assertSame('vnpay', $payment->gateway);
        $this->assertSame(27_990_000, $payment->amount);
        $this->assertSame('VNPAYQR', $payment->bank_code);
        $this->assertSame($result->redirectUrl, $payment->pay_url);
        $this->assertSame('2026-11-29 11:00:00', $payment->expires_at->format('Y-m-d H:i:s'));
        $this->assertSame($payment->txn_ref, $payment->request_payload['request']['vnp_TxnRef']);
        $this->assertStringNotContainsString(self::VNPAY_SECRET, json_encode($payment->request_payload));
    }

    public function test_dates_are_sent_in_vietnam_time_whatever_the_application_time_zone(): void
    {
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');

        try {
            $this->travelTo('2026-11-29 03:30:00');

            $result = $this->payments()->start($this->order(), 'vnpay');

            parse_str((string) parse_url($result->redirectUrl, PHP_URL_QUERY), $query);

            $this->assertSame('20261129103000', $query['vnp_CreateDate']);
            $this->assertSame('20261129110000', $query['vnp_ExpireDate']);
        } finally {
            date_default_timezone_set('Asia/Ho_Chi_Minh');
        }
    }

    public function test_an_amount_outside_the_vnpay_limits_is_refused_without_creating_a_payment(): void
    {
        $order = $this->order(['subtotal' => 1_200_000_000]);

        $result = $this->payments()->start($order, 'vnpay');

        $this->assertSame('payment.failed', $result->view);
        $this->assertStringContainsString('VNPay', $result->viewData['message']);
        $this->assertStringContainsString('999.999.999đ', $result->viewData['message']);
        $this->assertSame(0, Payment::query()->count());
    }

    // -----------------------------------------------------------------
    // IPN
    // -----------------------------------------------------------------

    public function test_a_valid_ipn_credits_the_order_and_confirms_success(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery())
            ->assertOk()
            ->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);

        $payment->refresh();
        $this->assertSame(PaymentTxnStatus::Succeeded, $payment->status);
        $this->assertSame('14226112', $payment->gateway_txn_id);
        $this->assertSame('NCB', $payment->bank_code);
        $this->assertSame('2799000000', $payment->ipn_payload['vnp_Amount']);
        $this->assertArrayHasKey('vnp_SecureHash', $payment->ipn_payload, 'the raw payload keeps its signature');

        $order->refresh();
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_replayed_ipn_is_answered_as_already_confirmed_and_credits_once(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $this->payment($order, 'vnpay');
        $url = '/payment/vnpay/ipn?'.$this->signedQuery();

        $this->get($url)->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);
        $this->get($url)->assertOk()->assertExactJson(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        $this->get($url)->assertExactJson(['RspCode' => '02', 'Message' => 'Order already confirmed']);

        $this->assertSame(27_990_000, $order->refresh()->paid_total);
        $this->assertCount(1, $order->statusHistories()->get());
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_an_ipn_with_a_bad_signature_changes_nothing(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        // Signed with another secret.
        $this->get('/payment/vnpay/ipn?'.$this->signedQuery([], 'attacker-secret'))
            ->assertOk()
            ->assertExactJson(['RspCode' => '97', 'Message' => 'Invalid signature']);

        // A valid signature whose data was changed afterwards.
        $tampered = str_replace('vnp_Amount=2799000000', 'vnp_Amount=100', $this->signedQuery());
        $this->get('/payment/vnpay/ipn?'.$tampered)->assertExactJson(['RspCode' => '97', 'Message' => 'Invalid signature']);

        // No signature at all.
        $this->get('/payment/vnpay/ipn?vnp_TxnRef=DH2611294F7K2PABCD&vnp_ResponseCode=00&vnp_TransactionStatus=00&vnp_Amount=2799000000')
            ->assertExactJson(['RspCode' => '97', 'Message' => 'Invalid signature']);

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertNull($payment->fresh()->ipn_payload);
        $this->assertSame(0, $order->fresh()->paid_total);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_an_ipn_with_the_wrong_amount_is_rejected_and_not_credited(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery(['vnp_Amount' => '100000000']))
            ->assertOk()
            ->assertExactJson(['RspCode' => '04', 'Message' => 'Invalid amount']);

        $payment->refresh();
        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);
        $this->assertStringContainsString('1.000.000đ', $payment->failure_reason);
        $this->assertSame(0, $order->fresh()->paid_total);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_an_ipn_for_an_unknown_reference_answers_order_not_found_and_creates_nothing(): void
    {
        $order = $this->order();

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery(['vnp_TxnRef' => 'NOSUCHREF']))
            ->assertOk()
            ->assertExactJson(['RspCode' => '01', 'Message' => 'Order not found']);

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_a_reference_of_another_gateway_is_not_found(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery())
            ->assertExactJson(['RspCode' => '01', 'Message' => 'Order not found']);

        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_a_failed_transaction_is_recorded_and_acknowledged(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery(['vnp_ResponseCode' => '51', 'vnp_TransactionStatus' => '02']))
            ->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);

        $payment->refresh();
        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);
        $this->assertSame('Tài khoản không đủ số dư để thanh toán.', $payment->failure_reason);
        $this->assertSame(PaymentStatus::Failed, $order->fresh()->payment_status);
        $this->assertSame(0, $order->fresh()->paid_total);

        // The same notification again: already processed.
        $this->get('/payment/vnpay/ipn?'.$this->signedQuery(['vnp_ResponseCode' => '51', 'vnp_TransactionStatus' => '02']))
            ->assertExactJson(['RspCode' => '02', 'Message' => 'Order already confirmed']);

        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_success_needs_both_the_response_code_and_the_transaction_status(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery(['vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '01']))
            ->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_a_late_success_for_an_expired_payment_is_still_credited(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay', ['status' => PaymentTxnStatus::Expired]);

        $this->get('/payment/vnpay/ipn?'.$this->signedQuery())->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);

        $this->assertTrue($payment->fresh()->isSucceeded());
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_the_ipn_also_accepts_a_post_and_needs_no_csrf_token_or_session(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $this->payment($order, 'vnpay');

        $response = $this->postRaw('/payment/vnpay/ipn', $this->signedQuery(), 'application/x-www-form-urlencoded');

        $response->assertOk()->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);
        $this->assertSame([], $response->headers->getCookies(), 'server-to-server answers set no cookies');
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_the_payload_is_never_logged(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->level.' '.$event->message.' '.json_encode($event->context);
        });

        $order = $this->order();
        $this->payment($order, 'vnpay');

        $query = $this->signedQuery();
        parse_str($query, $params);

        $this->get('/payment/vnpay/ipn?'.$query)->assertOk();
        $this->get('/payment/vnpay/ipn?'.$this->signedQuery([], 'wrong'))->assertOk();

        $this->assertCount(2, $logged, 'one line per notification');

        foreach ($logged as $line) {
            $this->assertStringNotContainsString($params['vnp_SecureHash'], $line);
            $this->assertStringNotContainsString('vnp_', $line);
            $this->assertStringNotContainsString(self::VNPAY_SECRET, $line);
        }
    }

    // -----------------------------------------------------------------
    // Return
    // -----------------------------------------------------------------

    public function test_a_valid_return_credits_the_order_and_redirects_to_the_order_page(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $response = $this->get('/payment/vnpay/return?'.$this->signedQuery());

        $response->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=success');
        $response->assertSessionHas('payment_result.status', 'success');

        $payment->refresh();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('2799000000', $payment->response_payload['vnp_Amount']);
        $this->assertNull($payment->ipn_payload, 'the browser return is stored apart from the IPN');
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_return_and_ipn_together_credit_the_order_once(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $this->payment($order, 'vnpay');
        $query = $this->signedQuery();

        $this->get('/payment/vnpay/ipn?'.$query)->assertExactJson(['RspCode' => '00', 'Message' => 'Confirm Success']);
        $this->get('/payment/vnpay/return?'.$query)->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=success');
        $this->get('/payment/vnpay/return?'.$query)->assertRedirect();

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_cancelled_return_marks_the_payment_cancelled(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $this->get('/payment/vnpay/return?'.$this->signedQuery(['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=cancelled')
            ->assertSessionHas('payment_result.message', 'Bạn đã huỷ giao dịch thanh toán.');

        $this->assertSame(PaymentTxnStatus::Cancelled, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status);
    }

    public function test_a_failed_return_reports_the_failure(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        $this->get('/payment/vnpay/return?'.$this->signedQuery(['vnp_ResponseCode' => '13', 'vnp_TransactionStatus' => '02']))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=failed');

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
    }

    public function test_an_unsigned_or_forged_return_changes_nothing_and_reveals_nothing(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'vnpay');

        foreach ([
            $this->signedQuery([], 'attacker-secret'),
            'vnp_TxnRef=DH2611294F7K2PABCD&vnp_ResponseCode=00&vnp_TransactionStatus=00&vnp_Amount=2799000000',
            '',
        ] as $query) {
            $response = $this->get('/payment/vnpay/return?'.$query);

            $response->assertRedirect('/tra-cuu-don-hang?payment=invalid');
            $this->assertStringNotContainsString($order->access_token, (string) $response->headers->get('Location'));
            $this->assertStringNotContainsString($order->code, (string) $response->headers->get('Location'));
        }

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_the_return_target_cannot_be_steered_by_request_parameters(): void
    {
        $order = $this->order();
        $this->payment($order, 'vnpay');

        $response = $this->get('/payment/vnpay/return?'.$this->signedQuery().'&redirect=https://evil.example&return_url=https://evil.example&next=//evil.example');

        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith('https://toshiko.test/don-hang/DH261129-4F7K2?', $location);
        $this->assertStringNotContainsString('evil.example', $location);
    }

    public function test_return_and_ipn_of_offline_or_unknown_gateways_do_not_exist(): void
    {
        foreach (['cod', 'bank_transfer', 'installment', 'paypal'] as $gateway) {
            $this->get("/payment/{$gateway}/return")->assertNotFound();
            $this->get("/payment/{$gateway}/ipn")->assertNotFound();
            $this->post("/payment/{$gateway}/ipn")->assertNotFound();
        }
    }

    public function test_a_valid_return_lets_the_same_browser_pay_again_without_the_token(): void
    {
        $order = $this->order();
        $this->payment($order, 'vnpay');

        $this->post('/don-hang/'.$order->code.'/thanh-toan', ['gateway' => 'cod'])->assertForbidden();

        $this->get('/payment/vnpay/return?'.$this->signedQuery(['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']))->assertRedirect();

        $this->post('/don-hang/'.$order->code.'/thanh-toan', ['gateway' => 'cod'])
            ->assertRedirect('/don-hang/'.$order->code.'?t='.$order->access_token);

        $this->assertSame(1, Order::query()->count());
    }
}
