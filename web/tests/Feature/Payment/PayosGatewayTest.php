<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Signing\PayosSignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

class PayosGatewayTest extends PaymentTestCase
{
    private const ORDER_CODE = '261129123456789';

    private const LINK_ID = '124c33293c43417ab7879e14c8d9eb18';

    /**
     * Webhook body {code, desc, success, data, signature}.
     *
     * @param  array<string, mixed>  $overrides  fields of `data`
     * @return array<string, mixed>
     */
    private function webhookBody(array $overrides = [], ?string $key = null): array
    {
        $data = $overrides + [
            'orderCode' => (int) self::ORDER_CODE,
            'amount' => 27990000,
            'description' => 'DH2611294F7K2',
            'accountNumber' => '12345678',
            'reference' => 'TF230204212323',
            'transactionDateTime' => '2026-11-29 10:35:12',
            'currency' => 'VND',
            'paymentLinkId' => self::LINK_ID,
            'code' => '00',
            'desc' => 'Thành công',
            'counterAccountBankId' => '',
            'counterAccountBankName' => '',
            'counterAccountName' => '',
            'counterAccountNumber' => '',
            'virtualAccountName' => '',
            'virtualAccountNumber' => '',
        ];

        return [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $data,
            'signature' => PayosSignature::signObject($data, $key ?? self::PAYOS_CHECKSUM_KEY),
        ];
    }

    private function sendWebhook(array $body): TestResponse
    {
        return $this->postRaw('/payment/payos/ipn', (string) json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    /**
     * A pending PayOS payment that already knows its payment-link id.
     */
    private function payosPayment(Order $order): Payment
    {
        return $this->payment($order, 'payos', [
            'request_payload' => [
                'request' => ['orderCode' => (int) self::ORDER_CODE],
                'response' => ['code' => '00', 'data' => ['paymentLinkId' => self::LINK_ID, 'checkoutUrl' => 'https://pay.payos.vn/web/'.self::LINK_ID]],
            ],
        ]);
    }

    private function returnQuery(array $overrides = []): string
    {
        return http_build_query($overrides + [
            'code' => '00',
            'id' => self::LINK_ID,
            'cancel' => 'false',
            'status' => 'PAID',
            'orderCode' => self::ORDER_CODE,
        ]);
    }

    // -----------------------------------------------------------------
    // Initiation
    // -----------------------------------------------------------------

    public function test_start_creates_a_payment_link_and_redirects_to_the_checkout_url(): void
    {
        $this->travelTo('2026-11-29 10:30:00');

        Http::preventStrayRequests();
        Http::fake([
            'api-merchant.payos.vn/v2/payment-requests' => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'bin' => '970422',
                    'accountNumber' => '113366668888',
                    'amount' => 27990000,
                    'description' => 'DH2611294F7K2',
                    'orderCode' => 1,
                    'paymentLinkId' => self::LINK_ID,
                    'status' => 'PENDING',
                    'checkoutUrl' => 'https://pay.payos.vn/web/'.self::LINK_ID,
                ],
                'signature' => 'abc',
            ]),
        ]);

        $order = $this->order();
        $result = $this->payments()->start($order, 'payos');

        $this->assertTrue($result->isRedirect());
        $this->assertSame('https://pay.payos.vn/web/'.self::LINK_ID, $result->redirectUrl);

        $payment = Payment::query()->sole();

        $this->assertMatchesRegularExpression('/^[1-9]\d{14}$/', $payment->txn_ref, 'PayOS order codes are numeric');
        $this->assertStringStartsWith('261129', $payment->txn_ref);

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) use ($payment): bool {
            $body = $request->data();
            $expiredAt = strtotime('2026-11-29 11:00:00');

            return $request->method() === 'POST'
                && $request->url() === 'https://api-merchant.payos.vn/v2/payment-requests'
                && $request->isJson()
                && $request->header('x-client-id') === ['payos-client-id']
                && $request->header('x-api-key') === ['payos-api-key']
                && $body['orderCode'] === (int) $payment->txn_ref
                && $body['amount'] === 27990000
                && $body['description'] === 'DH2611294F7K2'
                && strlen($body['description']) <= 25
                && $body['returnUrl'] === 'https://toshiko.test/payment/payos/return'
                && $body['cancelUrl'] === 'https://toshiko.test/payment/payos/return'
                && $body['expiredAt'] === $expiredAt
                && $body['signature'] === hash_hmac(
                    'sha256',
                    'amount=27990000&cancelUrl=https://toshiko.test/payment/payos/return&description=DH2611294F7K2'
                    .'&orderCode='.$payment->txn_ref.'&returnUrl=https://toshiko.test/payment/payos/return',
                    self::PAYOS_CHECKSUM_KEY,
                )
                && ! str_contains($request->body(), 'payos-api-key')
                && ! str_contains($request->body(), self::PAYOS_CHECKSUM_KEY);
        });

        $this->assertSame(self::LINK_ID, $payment->request_payload['response']['data']['paymentLinkId']);
        $stored = (string) json_encode($payment->request_payload);
        $this->assertStringNotContainsString('payos-api-key', $stored);
        $this->assertStringNotContainsString(self::PAYOS_CHECKSUM_KEY, $stored);
    }

    public function test_a_refusal_or_an_outage_becomes_a_friendly_failure(): void
    {
        $order = $this->order();

        foreach ([
            fn () => Http::response(['code' => '231', 'desc' => 'Đơn thanh toán đã tồn tại'], 200),
            fn () => Http::response(['code' => '20', 'desc' => 'Thông tin truyền lên không đúng'], 400),
            fn () => throw new ConnectionException('timeout'),
            fn () => Http::response(['code' => '00', 'data' => ['checkoutUrl' => 'ftp://x']]),
        ] as $fake) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => $fake]);

            $result = $this->payments()->start($order, 'payos');

            $this->assertSame('payment.failed', $result->view);
            $this->assertStringContainsString('PayOS', $result->viewData['message']);
        }

        $this->assertSame(4, Payment::query()->where('status', PaymentTxnStatus::Failed->value)->count());
    }

    // -----------------------------------------------------------------
    // Webhook
    // -----------------------------------------------------------------

    public function test_a_valid_webhook_credits_the_order_and_answers_success(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payosPayment($order);
        $body = $this->webhookBody();

        $this->sendWebhook($body)->assertOk()->assertExactJson(['success' => true]);

        $payment->refresh();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('TF230204212323', $payment->gateway_txn_id);
        $this->assertSame($body['signature'], $payment->ipn_payload['signature']);
        $this->assertSame('Thành công', $payment->ipn_payload['data']['desc']);

        $order->refresh();
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_replayed_webhook_credits_once(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $this->payosPayment($order);

        $this->sendWebhook($this->webhookBody())->assertExactJson(['success' => true]);
        $this->sendWebhook($this->webhookBody())->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_webhook_with_a_bad_signature_is_refused_and_changes_nothing(): void
    {
        $order = $this->order();
        $payment = $this->payosPayment($order);

        $this->sendWebhook($this->webhookBody([], 'attacker-key'))
            ->assertStatus(400)
            ->assertExactJson(['success' => false, 'message' => 'Invalid signature']);

        $tampered = $this->webhookBody();
        $tampered['data']['amount'] = 1000;
        $this->sendWebhook($tampered)->assertStatus(400);

        $unsigned = $this->webhookBody();
        unset($unsigned['signature']);
        $this->sendWebhook($unsigned)->assertStatus(400);

        $this->postRaw('/payment/payos/ipn', '{}')->assertStatus(400);

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_a_webhook_with_the_wrong_amount_or_currency_is_not_credited(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);

        $order = $this->order();
        $payment = $this->payosPayment($order);

        $this->sendWebhook($this->webhookBody(['amount' => 2000]))->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(PaymentTxnStatus::Failed, $payment->fresh()->status);
        $this->assertStringContainsString('2.000đ', $payment->fresh()->failure_reason);
        $this->assertSame(0, $order->fresh()->paid_total);

        $other = Order::factory()->create(['subtotal' => 27_990_000]);
        $usd = Payment::factory()->for($other)->create(['gateway' => 'payos', 'txn_ref' => '261129000000002', 'amount' => 27_990_000]);

        $this->sendWebhook($this->webhookBody(['orderCode' => 261129000000002, 'currency' => 'USD']))->assertOk();

        $this->assertSame(PaymentTxnStatus::Failed, $usd->fresh()->status);
        $this->assertStringContainsString('VND', $usd->fresh()->failure_reason);
        $this->assertSame(0, $other->fresh()->paid_total);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_the_registration_test_call_with_an_unknown_order_code_is_acknowledged_without_creating_data(): void
    {
        $this->order();

        // What PayOS sends when the webhook URL is saved: a signed sample.
        $this->sendWebhook($this->webhookBody(['orderCode' => 123, 'amount' => 3000, 'description' => 'VQRIO123']))
            ->assertOk()
            ->assertExactJson(['success' => true]);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_webhook_that_does_not_report_success_changes_nothing(): void
    {
        $order = $this->order();
        $payment = $this->payosPayment($order);

        $body = $this->webhookBody();
        $body['code'] = '01';
        $body['success'] = false;

        $this->sendWebhook($body)->assertOk()->assertExactJson(['success' => true]);

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    // -----------------------------------------------------------------
    // Return / cancel URL
    // -----------------------------------------------------------------

    public function test_the_return_url_shows_paid_only_after_asking_payos(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
        Http::preventStrayRequests();
        Http::fake([
            'api-merchant.payos.vn/v2/payment-requests/'.self::ORDER_CODE => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'id' => self::LINK_ID,
                    'orderCode' => (int) self::ORDER_CODE,
                    'amount' => 27990000,
                    'amountPaid' => 27990000,
                    'amountRemaining' => 0,
                    'status' => 'PAID',
                    'transactions' => [['reference' => 'FT26333123456', 'amount' => 27990000]],
                ],
            ]),
        ]);

        $order = $this->order();
        $payment = $this->payosPayment($order);

        $this->get('/payment/payos/return?'.$this->returnQuery())
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=success');

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'GET'
            && $request->header('x-client-id') === ['payos-client-id']
            && $request->header('x-api-key') === ['payos-api-key']);

        $payment->refresh();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('FT26333123456', $payment->gateway_txn_id);
        $this->assertSame(27_990_000, $order->fresh()->paid_total);

        // The webhook that follows is a duplicate.
        $this->sendWebhook($this->webhookBody())->assertExactJson(['success' => true]);
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_an_unconfirmed_paid_return_stays_pending(): void
    {
        $order = $this->order();
        $payment = $this->payosPayment($order);

        foreach ([
            fn () => Http::response(['code' => '00', 'data' => ['status' => 'PENDING', 'amountPaid' => 0]]),
            fn () => throw new ConnectionException('timeout'),
            fn () => Http::response(['code' => '101', 'desc' => 'not found'], 404),
        ] as $fake) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => $fake]);

            $this->get('/payment/payos/return?'.$this->returnQuery())
                ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=pending');
        }

        $this->assertTrue($payment->fresh()->isPending());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_the_cancel_url_marks_the_payment_cancelled_and_a_later_webhook_still_credits_it(): void
    {
        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
        Http::fake();

        $order = $this->order();
        $payment = $this->payosPayment($order);

        $this->get('/payment/payos/return?'.$this->returnQuery(['cancel' => 'true', 'status' => 'CANCELLED']))
            ->assertRedirect('/don-hang/DH261129-4F7K2?t='.$order->access_token.'&payment=cancelled');

        Http::assertNothingSent();
        $this->assertSame(PaymentTxnStatus::Cancelled, $payment->fresh()->status);
        $this->assertSame('true', $payment->fresh()->response_payload['cancel']);
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status);

        // The customer paid after all: the signed webhook wins.
        $this->sendWebhook($this->webhookBody())->assertExactJson(['success' => true]);
        $this->assertTrue($payment->fresh()->isSucceeded());
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_a_return_without_the_right_payment_link_id_changes_nothing(): void
    {
        Http::fake();

        $order = $this->order();
        $payment = $this->payosPayment($order);

        foreach ([
            $this->returnQuery(['id' => 'ffffffffffffffffffffffffffffffff', 'cancel' => 'true', 'status' => 'CANCELLED']),
            http_build_query(['orderCode' => self::ORDER_CODE, 'cancel' => 'true', 'status' => 'CANCELLED']),
            $this->returnQuery(['orderCode' => '999']),
            '',
        ] as $query) {
            $this->get('/payment/payos/return?'.$query)->assertRedirect('/tra-cuu-don-hang?payment=invalid');
        }

        Http::assertNothingSent();
        $this->assertTrue($payment->fresh()->isPending());
    }

    public function test_a_payment_that_never_reached_payos_cannot_be_cancelled_by_url(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, 'payos');

        $this->get('/payment/payos/return?'.$this->returnQuery(['id' => '', 'cancel' => 'true']))
            ->assertRedirect('/tra-cuu-don-hang?payment=invalid');

        $this->assertTrue($payment->fresh()->isPending());
    }
}
