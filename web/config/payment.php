<?php

/*
|--------------------------------------------------------------------------
| Cổng thanh toán
|--------------------------------------------------------------------------
|
| One top-level entry per gateway code: config('payment.vnpay.hash_secret') (App\Contracts\Payment\PaymentGateway::code()).
| Credentials come from .env and can be overridden in the admin settings
| under "payment.<gateway>.<key>" (stored encrypted). The endpoints default
| to each provider's SANDBOX; production needs the live URLs in .env.
| A gateway is offered at checkout when it is enabled AND fully configured.
| Never log these values.
|
*/

return [

    // Minutes a pending online payment stays valid before it is marked expired.
    'pending_expire_minutes' => (int) env('PAYMENT_PENDING_EXPIRE_MINUTES', 30),

    // Minutes after which an order still unpaid through an online gateway (VNPay, MoMo, ZaloPay, payOS)
    // is cancelled by `orders:cancel-stale`, giving its stock, flash-sale quota and coupon use back.
    // COD, bank transfer and instalment orders are never auto-cancelled (staff confirm them by phone).
    'stale_order_cancel_minutes' => (int) env('PAYMENT_STALE_ORDER_CANCEL_MINUTES', 120),

    // Thanh toán khi nhận hàng.
    'cod' => [
        'enabled' => (bool) env('PAYMENT_COD_ENABLED', true),
    ],

    // Chuyển khoản ngân hàng (VietQR). Account details: settings "bank.*".
    'bank_transfer' => [
        'enabled' => (bool) env('PAYMENT_BANK_TRANSFER_ENABLED', true),
        // Shared secret of POST /webhooks/bank-transfer (SePay-compatible). Empty = webhook refused.
        'webhook_secret' => env('BANK_WEBHOOK_SECRET'),
    ],

    'vnpay' => [
        'enabled' => (bool) env('VNPAY_ENABLED', false),
        'tmn_code' => env('VNPAY_TMN_CODE'),
        'hash_secret' => env('VNPAY_HASH_SECRET'),
        'url' => env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
        'version' => '2.1.0',
        'locale' => 'vn',
    ],

    'momo' => [
        'enabled' => (bool) env('MOMO_ENABLED', false),
        'partner_code' => env('MOMO_PARTNER_CODE'),
        'access_key' => env('MOMO_ACCESS_KEY'),
        'secret_key' => env('MOMO_SECRET_KEY'),
        'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn'),
        'request_type' => env('MOMO_REQUEST_TYPE', 'captureWallet'),
    ],

    'zalopay' => [
        'enabled' => (bool) env('ZALOPAY_ENABLED', false),
        'app_id' => env('ZALOPAY_APP_ID'),
        'key1' => env('ZALOPAY_KEY1'),
        'key2' => env('ZALOPAY_KEY2'),
        'endpoint' => env('ZALOPAY_ENDPOINT', 'https://sb-openapi.zalopay.vn'),
    ],

    'payos' => [
        'enabled' => (bool) env('PAYOS_ENABLED', false),
        'client_id' => env('PAYOS_CLIENT_ID'),
        'api_key' => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'endpoint' => env('PAYOS_ENDPOINT', 'https://api-merchant.payos.vn'),
    ],

    // Trả góp: the customer sends a request, staff completes it by phone.
    'installment' => [
        'enabled' => (bool) env('PAYMENT_INSTALLMENT_ENABLED', true),
    ],

    // HTTP timeout (seconds) of server-to-server calls to a gateway.
    'http_timeout' => (int) env('PAYMENT_HTTP_TIMEOUT', 15),

];
