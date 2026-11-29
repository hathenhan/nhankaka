<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\BankTransfer\VietQrPayload;
use App\Services\Payment\OrderAccess;
use App\Services\Payment\Signing\VnpaySignature;
use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class StartPaymentTest extends PaymentTestCase
{
    private const URL = '/don-hang/DH261129-4F7K2/thanh-toan';

    /**
     * @return array<string, string>
     */
    private function redirectQuery(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    // -----------------------------------------------------------------
    // Who may start a payment
    // -----------------------------------------------------------------

    public function test_a_stranger_cannot_start_a_payment(): void
    {
        $this->order();

        $this->post(self::URL, ['gateway' => 'vnpay'])->assertForbidden();
        $this->post(self::URL, ['gateway' => 'vnpay', 't' => str_repeat('x', 40)])->assertForbidden();
        $this->post(self::URL.'?t=', ['gateway' => 'vnpay'])->assertForbidden();
        $this->postJson(self::URL, ['gateway' => 'cod'])->assertForbidden();

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_access_token_authorises_as_form_field_or_in_the_query_string(): void
    {
        $order = $this->order();

        $this->post(self::URL, ['gateway' => 'cod', 't' => $order->access_token])
            ->assertRedirect($order->signedUrl());

        $this->flushSession();

        $this->post(self::URL.'?t='.$order->access_token, ['gateway' => 'cod'])
            ->assertRedirect($order->signedUrl());

        // One open cash-on-delivery row, however often the method is chosen.
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_the_token_of_another_order_does_not_authorise(): void
    {
        $this->order();
        $other = Order::factory()->create(['code' => 'DH261129-ZZZZZ']);

        $this->post(self::URL, ['gateway' => 'cod', 't' => $other->access_token])->assertForbidden();
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_logged_in_owner_needs_no_token_but_another_customer_does(): void
    {
        $owner = Customer::factory()->create();
        $order = $this->order(['customer_id' => $owner->getKey()]);

        $this->actingAsCustomer(Customer::factory()->create());
        $this->post(self::URL, ['gateway' => 'cod'])->assertForbidden();

        $this->actingAsCustomer($owner);
        $this->post(self::URL, ['gateway' => 'cod'])->assertRedirect($order->signedUrl());

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_guest_order_is_not_opened_by_being_logged_in(): void
    {
        $this->order(['customer_id' => null]);

        $this->actingAsCustomer();
        $this->post(self::URL, ['gateway' => 'cod'])->assertForbidden();
    }

    public function test_the_session_that_placed_the_order_needs_no_token(): void
    {
        $order = $this->order();

        $this->withSession([OrderAccess::SESSION_KEY => ['DH261129-AAAAA']])
            ->post(self::URL, ['gateway' => 'cod'])
            ->assertForbidden();

        $this->withSession([OrderAccess::SESSION_KEY => ['DH261129-AAAAA', 'DH261129-4F7K2']])
            ->post(self::URL, ['gateway' => 'cod'])
            ->assertRedirect($order->signedUrl());
    }

    public function test_after_an_authorised_start_the_same_browser_can_pay_again_without_the_token(): void
    {
        $order = $this->order();

        $this->post(self::URL, ['gateway' => 'cod', 't' => $order->access_token])->assertRedirect();
        $this->post(self::URL, ['gateway' => 'bank_transfer'])->assertOk();

        $this->flushSession();
        $this->post(self::URL, ['gateway' => 'bank_transfer'])->assertForbidden();
    }

    public function test_an_unknown_order_is_not_found(): void
    {
        $this->post('/don-hang/DH000000-NOPE1/thanh-toan', ['gateway' => 'cod'])->assertNotFound();
    }

    // -----------------------------------------------------------------
    // Input
    // -----------------------------------------------------------------

    public function test_the_gateway_must_be_an_enabled_one(): void
    {
        $order = $this->order();
        config(['payment.momo.enabled' => false]);

        $this->from($order->signedUrl())
            ->post(self::URL, ['t' => $order->access_token])
            ->assertRedirect($order->signedUrl())
            ->assertSessionHasErrors(['gateway' => 'Vui lòng chọn phương thức thanh toán.']);

        foreach (['momo', 'paypal', 'VNPAY', ['vnpay']] as $gateway) {
            $this->from($order->signedUrl())
                ->post(self::URL, ['gateway' => $gateway, 't' => $order->access_token])
                ->assertSessionHasErrors('gateway');
        }

        $this->postJson(self::URL, ['gateway' => 'momo', 't' => $order->access_token])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['gateway' => 'Phương thức thanh toán không hợp lệ hoặc đang tạm ngưng.']);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_purpose_and_bank_code_are_validated(): void
    {
        $order = $this->order();

        $this->from($order->signedUrl())
            ->post(self::URL, ['gateway' => 'vnpay', 'purpose' => 'refund', 't' => $order->access_token])
            ->assertSessionHasErrors(['purpose' => 'Loại thanh toán không hợp lệ.']);

        $this->from($order->signedUrl())
            ->post(self::URL, ['gateway' => 'vnpay', 'bank_code' => 'NCB&vnp_Amount=1', 't' => $order->access_token])
            ->assertSessionHasErrors(['bank_code' => 'Mã ngân hàng không hợp lệ.']);

        $this->assertSame(0, Payment::query()->count());
    }

    // -----------------------------------------------------------------
    // What happens next, per kind of gateway
    // -----------------------------------------------------------------

    public function test_an_online_gateway_redirects_to_the_gateway_with_the_amount_of_the_order(): void
    {
        $order = $this->order();

        $response = $this->post(self::URL, [
            'gateway' => 'vnpay',
            'bank_code' => 'ncb',
            't' => $order->access_token,
            // Nothing a client sends can change what is charged.
            'amount' => 1_000,
            'vnp_Amount' => 100_000,
            'total' => 1,
        ]);

        $payment = Payment::query()->sole();

        $this->assertSame('vnpay', $payment->gateway);
        $this->assertSame(27_990_000, $payment->amount);
        $this->assertSame(PaymentPurpose::Full, $payment->purpose);
        $this->assertSame(PaymentTxnStatus::Pending, $payment->status);
        $this->assertSame('NCB', $payment->bank_code);

        $response->assertRedirect($payment->pay_url);
        $this->assertStringStartsWith('https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?', $payment->pay_url);

        $query = $this->redirectQuery($payment->pay_url);

        $this->assertSame('2799000000', $query['vnp_Amount']);
        $this->assertSame($payment->txn_ref, $query['vnp_TxnRef']);
        $this->assertSame('NCB', $query['vnp_BankCode']);
        $this->assertSame('https://toshiko.test/payment/vnpay/return', $query['vnp_ReturnUrl']);
        $this->assertTrue(VnpaySignature::verify($query, self::VNPAY_SECRET));

        // The secret and the order's access token never travel in the URL.
        $this->assertStringNotContainsString(self::VNPAY_SECRET, $payment->pay_url);
        $this->assertStringNotContainsString($order->access_token, $payment->pay_url);

        $this->assertSame('vnpay', $order->fresh()->payment_method);
    }

    public function test_a_json_client_gets_the_redirect_url_instead_of_a_redirect(): void
    {
        $order = $this->order();

        $response = $this->postJson(self::URL, ['gateway' => 'vnpay', 't' => $order->access_token])->assertOk();

        $response->assertExactJson(['ok' => true, 'redirect_url' => Payment::query()->sole()->pay_url]);
    }

    public function test_bank_transfer_shows_the_instruction_page_with_the_vietqr_code(): void
    {
        $order = $this->order();

        $response = $this->post(self::URL, ['gateway' => 'bank_transfer', 't' => $order->access_token]);

        $response->assertOk()
            ->assertViewIs('payment.bank-transfer')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSeeText('Chuyển khoản để hoàn tất đơn hàng')
            ->assertSeeText('Vietcombank')
            ->assertSeeText('1062266999')
            ->assertSeeText('CONG TY TNHH DAU TU VA TMDV NHAN HOA')
            ->assertSeeText('27.990.000đ')
            ->assertSeeText('DH2611294F7K2')
            ->assertSee('<svg role="img"', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));

        $transfer = $response->viewData('transfer');

        $this->assertSame(27_990_000, $transfer->amount);
        $this->assertSame('DH2611294F7K2', $transfer->content);
        $this->assertTrue(VietQrPayload::hasValidCrc($transfer->qrPayload));

        $fields = VietQrPayload::parse($transfer->qrPayload);

        $this->assertSame('12', $fields['01']);
        $this->assertSame('27990000', $fields['54']);
        $this->assertSame('DH2611294F7K2', VietQrPayload::parse($fields['62'])['08']);
        $this->assertSame('9704361062266999', implode('', VietQrPayload::parse(VietQrPayload::parse($fields['38'])['01'])));

        $payment = Payment::query()->sole();

        $this->assertSame('bank_transfer', $payment->gateway);
        $this->assertSame(27_990_000, $payment->amount);
        $this->assertNull($payment->expires_at);
        $this->assertSame('bank_transfer', $order->fresh()->payment_method);
    }

    public function test_the_bank_account_comes_from_the_settings(): void
    {
        Settings::set('bank.name', 'Techcombank');
        Settings::set('bank.bin', '970407');
        Settings::set('bank.account_number', '19036668888');
        Settings::set('bank.account_name', 'CONG TY TOSHIKO VIET NAM');

        $order = $this->order(['payment_option' => PaymentOption::Deposit, 'amount_due_now' => 8_397_000]);

        $response = $this->post(self::URL, ['gateway' => 'bank_transfer', 't' => $order->access_token]);

        $response->assertOk()
            ->assertSeeText('Techcombank')
            ->assertSeeText('19036668888')
            ->assertSeeText('CONG TY TOSHIKO VIET NAM')
            ->assertSeeText('8.397.000đ')
            ->assertSeeText('đặt cọc')
            ->assertDontSeeText('1062266999');

        $fields = VietQrPayload::parse($response->viewData('transfer')->qrPayload);

        $this->assertSame('8397000', $fields['54']);
        $this->assertSame('97040719036668888', implode('', VietQrPayload::parse(VietQrPayload::parse($fields['38'])['01'])));
        $this->assertSame(PaymentPurpose::Deposit, Payment::query()->sole()->purpose);
    }

    public function test_cash_on_delivery_goes_back_to_the_order_page(): void
    {
        $order = $this->order(['payment_method' => 'vnpay']);

        $this->post(self::URL, ['gateway' => 'cod', 't' => $order->access_token])
            ->assertRedirect($order->signedUrl())
            ->assertSessionHas('status', 'Đã ghi nhận phương thức thanh toán: Thanh toán khi nhận hàng (COD).');

        $payment = Payment::query()->sole();

        $this->assertSame('cod', $payment->gateway);
        $this->assertSame(PaymentTxnStatus::Pending, $payment->status);
        $this->assertSame(27_990_000, $payment->amount);

        $order->refresh();

        $this->assertSame('cod', $order->payment_method);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(0, $order->paid_total);

        $this->postJson(self::URL, ['gateway' => 'cod', 't' => $order->access_token])
            ->assertOk()
            ->assertExactJson([
                'ok' => true,
                'message' => 'Đã ghi nhận phương thức thanh toán: Thanh toán khi nhận hàng (COD).',
                'redirect_url' => 'https://toshiko.test'.$order->signedUrl(),
            ]);
    }

    public function test_the_remaining_amount_can_be_paid_after_a_deposit(): void
    {
        $order = $this->order([
            'payment_option' => PaymentOption::Deposit,
            'amount_due_now' => 8_397_000,
            'paid_total' => 8_397_000,
            'payment_status' => PaymentStatus::DepositPaid,
            'status' => OrderStatus::Confirmed,
        ]);

        $this->post(self::URL, ['gateway' => 'vnpay', 'purpose' => 'remaining', 't' => $order->access_token])->assertRedirect();

        $payment = Payment::query()->sole();

        $this->assertSame(PaymentPurpose::Remaining, $payment->purpose);
        $this->assertSame(19_593_000, $payment->amount);
        $this->assertSame('1959300000', $this->redirectQuery($payment->pay_url)['vnp_Amount']);
    }

    // -----------------------------------------------------------------
    // Problems never become a server error
    // -----------------------------------------------------------------

    public function test_a_gateway_that_is_down_shows_a_friendly_page_instead_of_an_error(): void
    {
        Http::preventStrayRequests();
        Http::fake(['test-payment.momo.vn/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);

        $order = $this->order();

        $response = $this->post(self::URL, ['gateway' => 'momo', 't' => $order->access_token]);

        $response->assertOk()
            ->assertViewIs('payment.failed')
            ->assertSeeText('Chưa khởi tạo được thanh toán')
            ->assertSeeText('Chưa kết nối được tới Ví MoMo. Vui lòng thử lại sau ít phút hoặc chọn phương thức thanh toán khác.')
            ->assertSeeText('DH261129-4F7K2')
            ->assertSee('href="'.e($order->signedUrl()).'"', false)
            ->assertDontSeeText('cURL');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $payment = Payment::query()->sole();

        $this->assertSame(PaymentTxnStatus::Failed, $payment->status);

        // The order is untouched: a failed start is not a failed payment.
        $order->refresh();
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame(0, $order->paid_total);
    }

    public function test_a_json_client_gets_422_with_the_message_when_the_gateway_refuses(): void
    {
        Http::preventStrayRequests();
        Http::fake(['test-payment.momo.vn/*' => Http::response(['resultCode' => 11, 'message' => 'Access denied'], 200)]);

        $order = $this->order();

        $this->postJson(self::URL, ['gateway' => 'momo', 't' => $order->access_token])
            ->assertStatus(422)
            ->assertExactJson([
                'ok' => false,
                'message' => 'Ví MoMo chưa tạo được giao dịch cho đơn hàng này. Vui lòng thử lại hoặc chọn phương thức thanh toán khác.',
            ]);
    }

    public function test_an_order_with_nothing_left_to_pay_shows_the_failure_page_for_online_gateways(): void
    {
        $order = Order::factory()->paid()->create(['code' => 'DH261129-4F7K2', 'subtotal' => 27_990_000]);

        $this->post(self::URL, ['gateway' => 'vnpay', 't' => $order->access_token])
            ->assertOk()
            ->assertViewIs('payment.failed')
            ->assertSeeText('Đơn hàng không còn khoản nào cần thanh toán.');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_cancelled_order_cannot_be_paid(): void
    {
        $order = $this->order(['status' => OrderStatus::Cancelled]);

        $this->post(self::URL, ['gateway' => 'vnpay', 't' => $order->access_token])
            ->assertOk()
            ->assertViewIs('payment.failed')
            ->assertSeeText('Đơn hàng đã huỷ nên không thể thanh toán.');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_starting_is_rate_limited(): void
    {
        $order = $this->order();

        for ($i = 0; $i < 20; $i++) {
            $this->post(self::URL, ['gateway' => 'cod', 't' => $order->access_token])->assertRedirect();
        }

        $this->post(self::URL, ['gateway' => 'cod', 't' => $order->access_token])->assertStatus(429);
    }

    // -----------------------------------------------------------------
    // Partials offered to the checkout and order pages
    // -----------------------------------------------------------------

    public function test_the_methods_partial_lists_the_enabled_gateways_as_radio_cards(): void
    {
        config(['payment.zalopay.enabled' => false]);

        $html = view('payment.partials.methods')->render();

        foreach (['cod', 'bank_transfer', 'payos', 'vnpay', 'momo', 'installment'] as $code) {
            $this->assertStringContainsString('name="payment_method"', $html);
            $this->assertMatchesRegularExpression('/<input[^>]+type="radio"[^>]+value="'.$code.'"/s', $html);
        }

        $this->assertStringNotContainsString('value="zalopay"', $html);
        $this->assertStringContainsString('Thanh toán khi nhận hàng (COD)', $html);
        $this->assertStringContainsString('Chuyển khoản ngân hàng (VietQR)', $html);
        $this->assertStringContainsString('VNPay (ATM / QR / thẻ quốc tế)', $html);
        $this->assertStringContainsString('Ví MoMo', $html);
        $this->assertStringContainsString('PayOS (chuyển khoản QR tự động xác nhận)', $html);
        $this->assertStringContainsString('Trả góp 0%', $html);
        $this->assertStringContainsString('<legend', $html);

        // The first method is checked; exactly one is.
        $this->assertSame(1, preg_match_all('/<input[^>]+checked/s', $html));
        $this->assertMatchesRegularExpression('/<input[^>]+value="cod"[^>]+checked/s', $html);

        // No credential of any gateway reaches the page.
        foreach ([self::VNPAY_SECRET, self::MOMO_SECRET_KEY, self::MOMO_ACCESS_KEY, self::ZALOPAY_KEY1, self::ZALOPAY_KEY2, self::PAYOS_CHECKSUM_KEY, self::BANK_WEBHOOK_SECRET, 'payos-api-key'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_the_methods_partial_takes_a_name_a_selection_exclusions_and_an_amount(): void
    {
        $html = view('payment.partials.methods', [
            'name' => 'gateway',
            'selected' => 'vnpay',
            'except' => ['installment', 'cod'],
            // Above the MoMo limit of 50 triệu.
            'amount' => 59_990_000,
            'legend' => 'Thanh toán lại',
        ])->render();

        $this->assertStringContainsString('name="gateway"', $html);
        $this->assertStringNotContainsString('name="payment_method"', $html);
        $this->assertStringContainsString('Thanh toán lại', $html);
        $this->assertStringNotContainsString('value="installment"', $html);
        $this->assertStringNotContainsString('value="cod"', $html);
        $this->assertStringNotContainsString('value="momo"', $html);
        $this->assertStringContainsString('value="zalopay"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]+value="vnpay"[^>]+checked/s', $html);
        $this->assertSame(1, preg_match_all('/<input[^>]+checked/s', $html));
    }

    public function test_the_methods_partial_says_so_when_nothing_is_available(): void
    {
        $html = view('payment.partials.methods', ['gateways' => []])->render();

        $this->assertStringContainsString('Hiện chưa có phương thức thanh toán nào khả dụng', $html);
        $this->assertStringNotContainsString('type="radio"', $html);
    }

    public function test_the_methods_partial_shows_the_validation_error_of_its_field(): void
    {
        $this->withViewErrors(['gateway' => 'Vui lòng chọn phương thức thanh toán.'])
            ->view('payment.partials.methods', ['name' => 'gateway'])
            ->assertSee('Vui lòng chọn phương thức thanh toán.')
            ->assertSee('role="alert"', false);

        $this->withViewErrors(['other' => 'Lỗi khác'])
            ->view('payment.partials.methods', ['name' => 'gateway'])
            ->assertDontSee('role="alert"', false);
    }

    public function test_the_bank_transfer_partial_builds_the_instructions_of_an_order_by_itself(): void
    {
        $order = $this->order([
            'payment_option' => PaymentOption::Deposit,
            'amount_due_now' => 8_397_000,
            'paid_total' => 8_397_000,
            'payment_status' => PaymentStatus::DepositPaid,
        ]);

        // What is left to pay: 27.990.000 − 8.397.000.
        $html = view('payment.partials.bank-transfer', ['order' => $order])->render();

        $this->assertStringContainsString('Thông tin chuyển khoản', $html);
        $this->assertStringContainsString('19.593.000đ', $html);
        $this->assertStringContainsString('DH2611294F7K2', $html);
        $this->assertStringContainsString('1062266999', $html);
        $this->assertStringContainsString('<svg role="img"', $html);
        $this->assertStringContainsString('Mã VietQR chuyển khoản cho đơn hàng DH261129-4F7K2', $html);

        // An explicit amount and no heading.
        $html = view('payment.partials.bank-transfer', ['order' => $order, 'amount' => 5_000_000, 'heading' => ''])->render();

        $this->assertStringContainsString('5.000.000đ', $html);
        $this->assertStringNotContainsString('Thông tin chuyển khoản', $html);

        // Rendering instructions creates no payment.
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_bank_transfer_partial_still_shows_the_account_when_no_qr_can_be_built(): void
    {
        Settings::set('bank.bin', '12');

        $html = view('payment.partials.bank-transfer', ['order' => $this->order()])->render();

        $this->assertStringNotContainsString('<svg role="img"', $html);
        $this->assertStringContainsString('1062266999', $html);
        $this->assertStringContainsString('27.990.000đ', $html);
    }
}
