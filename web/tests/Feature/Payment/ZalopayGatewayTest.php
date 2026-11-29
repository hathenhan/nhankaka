<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Services\Payment\Gateways\ZalopayGateway;
use App\Services\Payment\Signing\ZalopaySignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class ZalopayGatewayTest extends PaymentTestCase
{
    private const APP_TRANS_ID = '261129_DH2611294F7K2PABCD';

    /**
     * Callback body {data, mac, type} as ZaloPay posts it.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function callbackBody(array $overrides = [], ?string $key2 = null): string
    {
        $data = (string) json_encode($overrides + [
            'app_id' => 2553,
            'app_trans_id' => self::APP_TRANS_ID,
            'app_time' => 1795919400000,
            'app_user' => 'toshiko',
            'amount' => 27990000,
            'embed_data' => '{}',
            'item' => '[]',
            'zp_trans_id' => 261129000000123,
            'server_time' => 1795919712000,
            'channel' => 38,
            'merchant_user_id' => '',
            'user_fee_amount' => 0,
            'discount_amount' => 0,
        ]);

        return (string) json_encode([
            'data' => $data,
            'mac' => ZalopaySignature::signCallback($data, $key2 ?? self::ZALOPAY_KEY2),
            'type' => 1,
        ]);
    }

    private function sendCallback(string $body): TestResponse
    {
        return $this->postRaw('/payment/zalopay/ipn', $body);
    }

    /**
     * Query string of the browser redirect, with its checksum.
     *
     * @param  array<string, string>  $overrides
     */
    private function redirectQuery(array $overrides = [], ?string $key2 = null): string
    {
        $query = $overrides + [
            'appid' => '2553',
            'apptransid' => self::APP_TRANS_ID,
            'pmcid' => '38',
            'bankcode' => 'CC',
            'amount' => '27990000',
            'discountamount' => '0',
            'status' => '1',
        ];

        $query['checksum'] = ZalopaySignature::signRedirect($query, $key2 ?? self::ZALOPAY_KEY2);

        return http_build_query($query);
    }

    // -----------------------------------------------------------------
    // Initiation
    // -----------------------------------------------------------------

    public function test_start_creates_the_order_at_zalopay_and_redirects_to_the_order_url(): void
    {
        $this->travelTo('2026-11-29 10:30:00');

        Http::preventStrayRequests();
        Http::fake([
            'sb-openapi.zalopay.vn/v2/create' => Http::response([
                'return_code' => 1,
                'return_message' => 'Giao dịch thành công',
                'sub_return_code' => 1,
                'zp_trans_token' => 'AC1xyz',
                'order_url' => 'https://qcgateway.zalopay.vn/openinapp?order=eyJ6cHRyYW5zdG9rZW4i',
            ]),
        ]);

        $order = $this->order();
        $result = $this->payments()->start($order, 'zalopay');

        $this->assertTrue($result->isRedirect());
        $this->assertSame('https://qcgateway.zalopay.vn/openinapp?order=eyJ6cHRyYW5zdG9rZW4i', $result->redirectUrl);

        $payment = Payment::query()->sole();

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) use ($payment): bool {
            $body = $request->data();
            $appTransId = '261129_'.$payment->txn_ref;
            $embed = '{"redirecturl":"https://toshiko.test/payment/zalopay/return"}';

            return $request->url() === 'https://sb-openapi.zalopay.vn/v2/create'
                && $request->isForm()
                && (string) $body['app_id'] === '2553'
                && $body['app_user'] === 'toshiko'
                && $body['app_trans_id'] === $appTransId
                && (string) $body['app_time'] === (string) (strtotime('2026-11-29 10:30:00') * 1000)
                && (string) $body['amount'] === '27990000'
                && $body['item'] === '[]'
                && $body['embed_data'] === $embed
                && $body['callback_url'] === 'https://toshiko.test/payment/zalopay/ipn'
                && ($body['bank_code'] ?? '') === ''
                && str_contains($body['description'], 'DH2611294F7K2')
                && $body['mac'] === hash_hmac('sha256', '2553|'.$appTransId.'|toshiko|27990000|'.$body['app_time'].'|'.$embed.'|[]', self::ZALOPAY_KEY1)
                && ! str_contains($request->body(), self::ZALOPAY_KEY1)
                && ! str_contains($request->body(), self::ZALOPAY_KEY2);
        });

        $this->assertSame('zalopay', $payment->gateway);
        $this->assertSame($result->redirectUrl, $payment->pay_url);
        $this->assertSame(1, $payment->request_payload['response']['return_code']);
    }

    public function test_the_app_trans_id_uses_the_vietnam_date(): void
    {
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');

        try {
            // 29 Nov 18:30 UTC is already 30 Nov in Vietnam.
            $this->travelTo('2026-11-29 18:30:00');
            Http::fake(['*' => Http::response(['return_code' => 1, 'order_url' => 'https://qcgateway.zalopay.vn/x'])]);

            $this->payments()->start($this->order(), 'zalopay');

            Http::assertSent(fn (ClientRequest $request): bool => str_starts_with($request->data()['app_trans_id'], '261130_'));
        } finally {
            date_default_timezone_set('Asia/Ho_Chi_Minh');
        }
    }

    public function test_app_trans_id_helpers(): void
    {
        $this->assertSame('261129_ABC123', ZalopayGateway::appTransId('ABC123', '261129'));
        $this->assertSame('ABC123', ZalopayGateway::txnRefFrom('261129_ABC123'));
        $this->assertNull(ZalopayGateway::txnRefFrom('ABC123'));
        $this->assertNull(ZalopayGateway::txnRefFrom('261129_ABC-123'));
        $this->assertNull(ZalopayGateway::txnRefFrom(null));
    }

    public function test_a_refusal_or_an_outage_becomes_a_friendly_failure(): void
    {
        $order = $this->order();

        foreach ([
            fn () => Http::response(['return_code' => 2, 'return_message' => 'Giao dịch thất bại', 'sub_return_code' => -68]),
            fn () => throw new ConnectionException('Connection refused'),
            fn () => Http::response('upstream error', 503),
            fn () => Http::response(['return_code' => 1, 'order_url' => '/relative']),
        ] as $fake) {
            Http::swap(new Factory);
            Http::fake(['*' => $fake]);

            $result = $this->payments()->start($order, 'zalopay');

            $this->assertSame('payment.failed', $result->view);
            $this->assertStringContainsString('ZaloPay', $result->viewData['message']);
        }

        $this->assertSame(4, Payment::query()->where('status', PaymentTxnStatus::Failed->value)->count());
    }

    // -----------------------------------------------------------------
    // Callback
    // -----------------------------------------------------------------

    public function test_a_valid_callback_credits_the_order_and_answers_return_code_1(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');
        $body = $this->callbackBody();

        $this->sendCallback($body)->assertOk()->assertExactJson(['return_code' => 1, 'return_message' => 'success']);

        $payment->refresh();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('261129000000123', $payment->gateway_txn_id);
        $this->assertSame(json_decode($body, true), $payment->ipn_payload, 'data string and mac are stored untouched');

        $order->refresh();
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_replayed_callback_answers_return_code_2_and_credits_once(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $this->payment($order, 'zalopay');

        $this->sendCallback($this->callbackBody())->assertExactJson(['return_code' => 1, 'return_message' => 'success']);
        $this->sendCallback($this->callbackBody())->assertOk()->assertExactJson(['return_code' => 2, 'return_message' => 'duplicate']);

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_callback_with_an_invalid_mac_answers_minus_one_and_changes_nothing(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $expected = ['return_code' => -1, 'return_message' => 'mac not equal'];

        // key1 instead of key2, a tampered data string, a missing mac, garbage.
        $this->sendCallback($this->callbackBody([], self::ZALOPAY_KEY1))->assertOk()->assertExactJson($expected);

        $tampered = json_decode($this->callbackBody(), true);
        $tampered['data'] = str_replace('27990000', '1000', $tampered['data']);
        $this->sendCallback((string) json_encode($tampered))->assertExactJson($expected);

        $this->sendCallback((string) json_encode(['data' => '{}', 'type' => 1]))->assertExactJson($expected);
        $this->sendCallback('garbage')->assertExactJson($expected);

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_a_callback_of_another_app_is_rejected(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->sendCallback($this->callbackBody(['app_id' => 9999]))->assertExactJson(['return_code' => -1, 'return_message' => 'mac not equal']);

        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_a_callback_with_the_wrong_amount_is_rejected(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->sendCallback($this->callbackBody(['amount' => 10000]))->assertExactJson(['return_code' => -1, 'return_message' => 'invalid amount']);

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, $order->fresh()->paid_total);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_a_callback_for_an_unknown_order_creates_nothing(): void
    {
        $this->order();

        $this->sendCallback($this->callbackBody(['app_trans_id' => '261129_NOSUCHREF']))
            ->assertOk()
            ->assertExactJson(['return_code' => -1, 'return_message' => 'order not found']);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_an_internal_error_asks_zalopay_to_call_back_again(): void
    {
        $order = $this->order();
        $this->payment($order, 'zalopay');

        // The history row cannot be written, after the payment and the order were already updated.
        // (Not a dropped table: DDL commits implicitly on MySQL, which would end the test transaction
        // and hide whether the booking itself is atomic.)
        OrderStatusHistory::creating(static function (): never {
            throw new RuntimeException('history cannot be written');
        });

        $this->sendCallback($this->callbackBody())->assertOk()->assertExactJson(['return_code' => 0, 'return_message' => 'internal error']);

        $this->assertSame(0, $order->fresh()->paid_total, 'the failed booking was rolled back as a whole');
        $this->assertTrue(Payment::query()->sole()->isPending());
    }

    // -----------------------------------------------------------------
    // Redirect
    // -----------------------------------------------------------------

    public function test_the_redirect_is_confirmed_with_the_query_api_before_crediting(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
        Http::preventStrayRequests();
        Http::fake([
            'sb-openapi.zalopay.vn/v2/query' => Http::response([
                'return_code' => 1,
                'return_message' => 'Giao dịch thành công',
                'is_processing' => false,
                'amount' => 27990000,
                'zp_trans_id' => 261129000000123,
            ]),
        ]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->get('/payment/zalopay/return?'.$this->redirectQuery())
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=success');

        Http::assertSent(function (ClientRequest $request): bool {
            $body = $request->data();

            return $request->url() === 'https://sb-openapi.zalopay.vn/v2/query'
                && (string) $body['app_id'] === '2553'
                && $body['app_trans_id'] === self::APP_TRANS_ID
                && $body['mac'] === hash_hmac('sha256', '2553|'.self::APP_TRANS_ID.'|'.self::ZALOPAY_KEY1, self::ZALOPAY_KEY1)
                && ! str_contains($request->body(), self::ZALOPAY_KEY1);
        });

        $payment->refresh();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('261129000000123', $payment->gateway_txn_id);
        $this->assertSame('1', $payment->response_payload['redirect']['status']);
        $this->assertSame(27_990_000, $order->fresh()->paid_total);

        // The callback that arrives afterwards is a duplicate.
        $this->sendCallback($this->callbackBody())->assertExactJson(['return_code' => 2, 'return_message' => 'duplicate']);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_redirect_claiming_success_is_not_trusted_while_zalopay_says_processing(): void
    {
        Http::fake(['*' => Http::response(['return_code' => 3, 'is_processing' => true])]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->get('/payment/zalopay/return?'.$this->redirectQuery())
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=pending');

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_a_redirect_stays_pending_when_the_query_api_is_unreachable(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('timeout')]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->get('/payment/zalopay/return?'.$this->redirectQuery())
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=pending');

        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_a_redirect_after_the_callback_needs_no_query(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
        Http::fake();

        $order = $this->order();
        $this->payment($order, 'zalopay');

        $this->sendCallback($this->callbackBody())->assertExactJson(['return_code' => 1, 'return_message' => 'success']);
        $this->get('/payment/zalopay/return?'.$this->redirectQuery())
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=success');

        Http::assertNothingSent();
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_a_failed_or_cancelled_redirect_is_recorded_once_zalopay_confirms_it(): void
    {
        Http::fake(['*' => Http::response(['return_code' => 2, 'return_message' => 'Giao dịch thất bại'])]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->get('/payment/zalopay/return?'.$this->redirectQuery(['status' => '-49']))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=cancelled');

        $this->assertSame(PaymentTxnStatus::Cancelled, $payment->fresh()->status);
    }

    public function test_a_redirect_with_a_bad_checksum_changes_nothing_and_calls_nobody(): void
    {
        Http::fake();

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->get('/payment/zalopay/return?'.$this->redirectQuery([], self::ZALOPAY_KEY1))
            ->assertRedirect('/tra-cuu-don-hang?payment=invalid');
        $this->get('/payment/zalopay/return?apptransid='.self::APP_TRANS_ID.'&status=1&amount=27990000&appid=2553')
            ->assertRedirect('/tra-cuu-don-hang?payment=invalid');

        Http::assertNothingSent();
        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_a_query_reporting_another_amount_does_not_credit(): void
    {
        Http::fake(['*' => Http::response(['return_code' => 1, 'amount' => 5000, 'zp_trans_id' => 1])]);

        $order = $this->order();
        $payment = $this->payment($order, 'zalopay');

        $this->get('/payment/zalopay/return?'.$this->redirectQuery())
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=failed');

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, $order->fresh()->paid_total);
    }
}
