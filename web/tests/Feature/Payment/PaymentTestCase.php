<?php

namespace Tests\Feature\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shared set-up of the payment feature tests: test credentials for every online
 * gateway (never real ones) and small factories.
 */
abstract class PaymentTestCase extends TestCase
{
    use RefreshDatabase;

    protected const VNPAY_SECRET = 'VNPAYTESTSECRET0123456789ABCDEFGH';

    protected const MOMO_ACCESS_KEY = 'TESTACCESSKEY01';

    protected const MOMO_SECRET_KEY = 'TestSecretKeyMomo0123456789abcdef';

    protected const ZALOPAY_KEY1 = 'TestZaloKey1-0123456789abcdefgh';

    protected const ZALOPAY_KEY2 = 'TestZaloKey2-0123456789abcdefgh';

    protected const PAYOS_CHECKSUM_KEY = 'testpayoschecksumkey0123456789abcdef';

    protected const BANK_WEBHOOK_SECRET = 'bank-webhook-test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://toshiko.test',
            'payment.vnpay' => [
                'enabled' => true,
                'tmn_code' => 'TOSHIKO1',
                'hash_secret' => self::VNPAY_SECRET,
                'url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
                'version' => '2.1.0',
                'locale' => 'vn',
            ],
            'payment.momo' => [
                'enabled' => true,
                'partner_code' => 'MOMOTEST01',
                'access_key' => self::MOMO_ACCESS_KEY,
                'secret_key' => self::MOMO_SECRET_KEY,
                'endpoint' => 'https://test-payment.momo.vn',
                'request_type' => 'captureWallet',
            ],
            'payment.zalopay' => [
                'enabled' => true,
                'app_id' => '2553',
                'key1' => self::ZALOPAY_KEY1,
                'key2' => self::ZALOPAY_KEY2,
                'endpoint' => 'https://sb-openapi.zalopay.vn',
            ],
            'payment.payos' => [
                'enabled' => true,
                'client_id' => 'payos-client-id',
                'api_key' => 'payos-api-key',
                'checksum_key' => self::PAYOS_CHECKSUM_KEY,
                'endpoint' => 'https://api-merchant.payos.vn',
            ],
            'payment.bank_transfer.webhook_secret' => self::BANK_WEBHOOK_SECRET,
        ]);

        // route() must build URLs on the configured host, as it does behind the real domain.
        $this->app['url']->forceRootUrl('https://toshiko.test');
        $this->app['url']->forceScheme('https');
    }

    /**
     * POST a raw body, the way a gateway's server does.
     */
    protected function postRaw(string $uri, string $body, string $contentType = 'application/json', array $headers = []): TestResponse
    {
        return $this->call('POST', $uri, [], [], [], $this->transformHeadersToServerVars($headers + [
            'Content-Type' => $contentType,
            'Accept' => 'application/json',
        ]), $body);
    }

    protected function payments(): PaymentManager
    {
        return $this->app->make(PaymentManager::class);
    }

    /**
     * A pending 27.990.000đ order.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function order(array $attributes = []): Order
    {
        return Order::factory()->create($attributes + [
            'code' => 'DH261129-4F7K2',
            'subtotal' => 27_990_000,
            'payment_method' => 'vnpay',
        ]);
    }

    /**
     * A pending payment of the order through a gateway.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function payment(Order $order, string $gateway, array $attributes = []): Payment
    {
        return Payment::factory()->for($order)->create($attributes + [
            'gateway' => $gateway,
            'txn_ref' => $gateway === 'payos' ? '261129123456789' : 'DH2611294F7K2PABCD',
            'amount' => $order->amount_due_now,
        ]);
    }
}
