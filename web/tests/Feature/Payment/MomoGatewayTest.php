<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\Payment;
use App\Services\Payment\PaymentConfig;
use App\Services\Payment\Signing\MomoSignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

class MomoGatewayTest extends PaymentTestCase
{
    /**
     * The fields MoMo sends to the IPN (JSON) and to the redirect (query string), signed.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function momoResult(array $overrides = [], ?string $secretKey = null): array
    {
        $data = $overrides + [
            'partnerCode' => 'MOMOTEST01',
            'orderId' => 'DH2611294F7K2PABCD',
            'requestId' => 'DH2611294F7K2PABCD',
            'amount' => 27990000,
            'orderInfo' => 'Thanh toan don hang DH2611294F7K2',
            'orderType' => 'momo_wallet',
            'transId' => 4088878653,
            'resultCode' => 0,
            'message' => 'Successful.',
            'payType' => 'qr',
            'responseTime' => 1795919712000,
            'extraData' => '',
        ];

        $data['signature'] = MomoSignature::signResult($data, self::MOMO_ACCESS_KEY, $secretKey ?? self::MOMO_SECRET_KEY);

        return $data;
    }

    private function ipn(array $data): TestResponse
    {
        return $this->postRaw('/payment/momo/ipn', (string) json_encode($data));
    }

    // -----------------------------------------------------------------
    // Initiation
    // -----------------------------------------------------------------

    public function test_start_creates_the_payment_at_momo_and_redirects_to_the_pay_url(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'test-payment.momo.vn/v2/gateway/api/create' => Http::response([
                'partnerCode' => 'MOMOTEST01',
                'resultCode' => 0,
                'message' => 'Successful.',
                'payUrl' => 'https://test-payment.momo.vn/v2/gateway/pay?t=abc',
                'deeplink' => 'momo://app?action=payWithApp',
            ]),
        ]);

        $order = $this->order();
        $result = $this->payments()->start($order, 'momo');

        $this->assertTrue($result->isRedirect());
        $this->assertSame('https://test-payment.momo.vn/v2/gateway/pay?t=abc', $result->redirectUrl);

        $payment = Payment::query()->sole();

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) use ($payment): bool {
            $body = $request->data();

            $expectedSignature = hash_hmac(
                'sha256',
                'accessKey='.self::MOMO_ACCESS_KEY.'&amount=27990000&extraData=&ipnUrl=https://toshiko.test/payment/momo/ipn'
                .'&orderId='.$payment->txn_ref.'&orderInfo=Thanh toan don hang DH2611294F7K2&partnerCode=MOMOTEST01'
                .'&redirectUrl=https://toshiko.test/payment/momo/return&requestId='.$payment->txn_ref.'&requestType=captureWallet',
                self::MOMO_SECRET_KEY,
            );

            return $request->method() === 'POST'
                && $request->url() === 'https://test-payment.momo.vn/v2/gateway/api/create'
                && $request->isJson()
                && $body['partnerCode'] === 'MOMOTEST01'
                && $body['amount'] === 27990000
                && $body['orderId'] === $payment->txn_ref
                && $body['requestId'] === $payment->txn_ref
                && $body['requestType'] === 'captureWallet'
                && $body['extraData'] === ''
                && $body['lang'] === 'vi'
                && $body['signature'] === $expectedSignature
                && ! array_key_exists('accessKey', $body)
                && ! str_contains($request->body(), self::MOMO_SECRET_KEY);
        });

        $this->assertSame('momo', $payment->gateway);
        $this->assertTrue($payment->isPending());
        $this->assertSame($result->redirectUrl, $payment->pay_url);
        $this->assertSame(0, $payment->request_payload['response']['resultCode']);
        $this->assertStringNotContainsString(self::MOMO_SECRET_KEY, (string) json_encode($payment->request_payload));
        $this->assertSame('momo', $order->fresh()->payment_method);
    }

    public function test_the_request_type_is_configurable(): void
    {
        config(['payment.momo.request_type' => 'payWithMethod']);
        Http::fake(['*' => Http::response(['resultCode' => 0, 'payUrl' => 'https://test-payment.momo.vn/pay'])]);

        $this->payments()->start($this->order(), 'momo');

        Http::assertSent(fn (ClientRequest $request): bool => $request->data()['requestType'] === 'payWithMethod');
    }

    public function test_a_refusal_by_momo_becomes_a_friendly_failure(): void
    {
        Http::fake(['*' => Http::response(['resultCode' => 41, 'message' => 'OrderId is duplicated.'])]);

        $order = $this->order();
        $result = $this->payments()->start($order, 'momo');

        $this->assertSame('payment.failed', $result->view);
        $this->assertStringContainsString('Ví MoMo chưa tạo được giao dịch', $result->viewData['message']);

        $payment = Payment::query()->sole();
        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);
        $this->assertSame(41, $payment->request_payload['response']['resultCode'], 'the refusal is kept for support');
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status, 'nothing was attempted by the customer');
    }

    public function test_a_gateway_that_is_down_never_becomes_a_server_error(): void
    {
        $order = $this->order();

        foreach ([
            fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
            fn () => Http::response('<html>Bad gateway</html>', 502),
            fn () => Http::response(['resultCode' => 0], 500),
            fn () => Http::response(['resultCode' => 0, 'payUrl' => 'javascript:alert(1)']),
            fn () => Http::response(['resultCode' => 0]),
        ] as $fake) {
            Http::swap(new Factory);
            Http::fake(['*' => $fake]);

            $result = $this->payments()->start($order, 'momo');

            $this->assertSame('payment.failed', $result->view);
            $this->assertNotSame('', $result->viewData['message']);
        }

        $this->assertSame(5, Payment::query()->where('status', PaymentTxnStatus::Failed->value)->count());
        $this->assertSame(0, Payment::query()->pending()->count());
    }

    public function test_amounts_above_the_momo_limit_are_refused_before_any_call(): void
    {
        Http::fake();

        $result = $this->payments()->start($this->order(['subtotal' => 59_990_000]), 'momo');

        $this->assertSame('payment.failed', $result->view);
        $this->assertStringContainsString('50.000.000đ', $result->viewData['message']);
        Http::assertNothingSent();
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_calls_carry_the_configured_timeouts(): void
    {
        config(['payment.http_timeout' => 20]);
        Http::fake(['*' => Http::response(['resultCode' => 0, 'payUrl' => 'https://test-payment.momo.vn/pay'])]);

        $this->payments()->start($this->order(), 'momo');

        $config = $this->app->make(PaymentConfig::class);
        $this->assertSame(20, $config->timeout());
        $this->assertSame(10, $config->connectTimeout());

        config(['payment.http_timeout' => 4]);
        $this->assertSame(4, $config->timeout());
        $this->assertSame(4, $config->connectTimeout(), 'never longer than the whole call');
    }

    // -----------------------------------------------------------------
    // IPN
    // -----------------------------------------------------------------

    public function test_a_valid_ipn_credits_the_order_and_is_acknowledged_with_204(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $response = $this->ipn($this->momoResult());

        $response->assertNoContent();
        $this->assertSame('', $response->getContent());

        $payment->refresh();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('4088878653', $payment->gateway_txn_id);
        $this->assertSame('qr', $payment->bank_code);
        $this->assertSame(27990000, $payment->ipn_payload['amount']);
        $this->assertArrayHasKey('signature', $payment->ipn_payload);

        $order->refresh();
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_replayed_ipn_is_acknowledged_again_without_a_second_credit(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $this->payment($order, 'momo');

        $this->ipn($this->momoResult())->assertNoContent();
        $this->ipn($this->momoResult())->assertNoContent();
        $this->ipn($this->momoResult())->assertNoContent();

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_an_ipn_with_a_bad_signature_is_refused_and_changes_nothing(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->ipn($this->momoResult([], 'attacker-key'))->assertStatus(400)->assertExactJson(['message' => 'Invalid signature']);
        $this->ipn(['amount' => 1000] + $this->momoResult())->assertStatus(400);
        $this->ipn(array_diff_key($this->momoResult(), ['signature' => 1]))->assertStatus(400);
        $this->postRaw('/payment/momo/ipn', 'not json')->assertStatus(400);
        $this->postRaw('/payment/momo/ipn', '')->assertStatus(400);

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_an_ipn_signed_for_another_partner_is_refused(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->ipn($this->momoResult(['partnerCode' => 'OTHERSHOP']))->assertStatus(400);

        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_an_ipn_with_the_wrong_amount_fails_the_payment(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->ipn($this->momoResult(['amount' => 10000]))->assertStatus(400)->assertExactJson(['message' => 'Invalid amount']);

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, $order->fresh()->paid_total);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_an_ipn_for_an_unknown_order_answers_404_and_creates_nothing(): void
    {
        $this->order();

        $this->ipn($this->momoResult(['orderId' => 'NOSUCHORDER']))->assertNotFound()->assertExactJson(['message' => 'Order not found']);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_failed_result_is_recorded_and_acknowledged(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->ipn($this->momoResult(['resultCode' => 1005, 'message' => 'Transaction failed: expired.']))->assertNoContent();

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Failed, $order->fresh()->payment_status);
    }

    public function test_a_processing_result_changes_nothing(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->ipn($this->momoResult(['resultCode' => 7002, 'message' => 'Transaction is being processed.']))->assertNoContent();

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    // -----------------------------------------------------------------
    // Return
    // -----------------------------------------------------------------

    public function test_a_valid_return_credits_the_order_and_redirects_to_the_order_page(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->get('/payment/momo/return?'.http_build_query($this->momoResult()))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=success');

        $this->assertTrue($payment->fresh()->isSucceeded());
        $this->assertSame(27_990_000, $order->fresh()->paid_total);

        // The IPN that follows is a duplicate.
        $this->ipn($this->momoResult())->assertNoContent();
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_cancelled_return_marks_the_payment_cancelled(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->get('/payment/momo/return?'.http_build_query($this->momoResult(['resultCode' => 1006, 'message' => 'Transaction denied by user.'])))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=cancelled');

        $this->assertSame(PaymentTxnStatus::Cancelled, $payment->fresh()->status);
    }

    public function test_a_processing_return_leaves_the_payment_pending(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->get('/payment/momo/return?'.http_build_query($this->momoResult(['resultCode' => 7002])))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=pending');

        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_a_forged_return_goes_to_the_lookup_page_and_changes_nothing(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'momo');

        $this->get('/payment/momo/return?'.http_build_query($this->momoResult([], 'attacker-key')))
            ->assertRedirect('/tra-cuu-don-hang?payment=invalid');
        $this->get('/payment/momo/return?'.http_build_query(['resultCode' => 0, 'orderId' => 'DH2611294F7K2PABCD', 'amount' => 27990000]))
            ->assertRedirect('/tra-cuu-don-hang?payment=invalid');

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }
}
