<?php

namespace Tests\Feature\Sales;

use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Payment\OrderAccess;

class OrderPageTest extends SalesTestCase
{
    private const LOOKUP_ERROR = 'Không tìm thấy đơn hàng khớp với mã đơn và số điện thoại này. Vui lòng kiểm tra lại.';

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes = []): Order
    {
        $order = Order::factory()->create($attributes + [
            'code' => 'DH261129-4F7K2',
            'customer_name' => 'Nguyễn Văn An',
            'customer_phone' => '0912345678',
            'customer_email' => 'an@example.com',
            'address_line' => 'Số 12 Trần Thái Tông',
            'payment_method' => 'cod',
            'subtotal' => 27_990_000,
            'rental_total' => 0,
            'discount_total' => 0,
            'shipping_fee' => 0,
            'deposit_total' => 0,
            'grand_total' => 27_990_000,
            'amount_due_now' => 27_990_000,
            'paid_total' => 0,
        ]);

        OrderItem::factory()->for($order)->create([
            'product_name' => 'Ghế massage Toshiko T90',
            'variant_name' => null,
            'line_type' => LineType::Sale,
            'unit_price' => 27_990_000,
            'quantity' => 1,
            'line_total' => 27_990_000,
        ]);

        $order->statusHistories()->create(['from_status' => null, 'to_status' => OrderStatus::Pending]);

        return $order;
    }

    // -----------------------------------------------------------------
    // Access control
    // -----------------------------------------------------------------

    public function test_the_access_token_opens_the_order(): void
    {
        $order = $this->order();

        $response = $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('DH261129-4F7K2')
            ->assertSee('Ghế massage Toshiko T90')
            ->assertSee('Nguyễn Văn An')
            ->assertSee('27.990.000đ')
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $this->assertStringNotContainsString($order->access_token, $response->getContent(), 'the token is not echoed into the page');
    }

    public function test_a_stranger_gets_the_lookup_form_without_any_order_data(): void
    {
        $order = $this->order();

        foreach (['/don-hang/DH261129-4F7K2', '/don-hang/DH261129-4F7K2?t=', '/don-hang/DH261129-4F7K2?t='.str_repeat('x', 40), '/don-hang/DH261129-4F7K2?t[]=1'] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('Tra cứu đơn hàng')->getContent();

            foreach (['Nguyễn Văn An', '0912345678', 'an@example.com', 'Trần Thái Tông', 'Ghế massage Toshiko T90', '27.990.000', $order->access_token] as $secret) {
                $this->assertStringNotContainsString($secret, $html);
            }
        }
    }

    public function test_an_unknown_code_answers_exactly_like_a_forbidden_one(): void
    {
        $this->order();

        // Warm the per-process caches of the layout (settings, navigation) so both renders start equal.
        $this->get('/tra-cuu-don-hang')->assertOk();

        $forbidden = $this->get('/don-hang/DH261129-4F7K2');
        $unknown = $this->get('/don-hang/DH261129-ZZZZZ');

        $strip = static fn (string $html): string => preg_replace('/name="_token" value="[^"]+"|content="[^"]*" name="csrf-token"|[A-Za-z0-9]{40}/', '', $html);

        $this->assertSame($forbidden->status(), $unknown->status());
        $this->assertSame($strip($forbidden->getContent()), $strip($unknown->getContent()));
    }

    public function test_the_logged_in_owner_opens_the_order_and_another_customer_does_not(): void
    {
        $owner = Customer::factory()->create();
        $order = $this->order(['customer_id' => $owner->getKey()]);

        $this->actingAsCustomer($owner);
        $this->get($order->url)->assertOk()->assertSee('Ghế massage Toshiko T90');

        $this->flushSession();
        $this->actingAsCustomer(Customer::factory()->create());
        $this->get($order->url)->assertOk()->assertSee('Tra cứu đơn hàng')->assertDontSee('Ghế massage Toshiko T90');
    }

    public function test_the_placing_session_opens_the_order_without_a_token(): void
    {
        $this->addSale($this->product(10_000_000, ['name' => 'Máy chạy bộ Toshiko X9']));
        $this->post('/thanh-toan', $this->checkoutForm())->assertSessionHasNoErrors();
        $order = Order::query()->sole();

        $this->get($order->url)->assertOk()->assertSee('Máy chạy bộ Toshiko X9');

        $this->flushSession();
        $this->get($order->url)->assertOk()->assertDontSee('Máy chạy bộ Toshiko X9')->assertSee('Tra cứu đơn hàng');
    }

    public function test_opening_with_the_token_lets_the_session_pay_without_it(): void
    {
        $order = $this->order(['payment_method' => 'vnpay']);

        $this->get($order->signedUrl())->assertOk();

        $this->assertContains($order->code, session(OrderAccess::SESSION_KEY));
        $this->post("/don-hang/{$order->code}/thanh-toan", ['gateway' => 'cod'])->assertRedirect();
    }

    // -----------------------------------------------------------------
    // Content
    // -----------------------------------------------------------------

    public function test_the_purchase_event_is_printed_exactly_once_per_order(): void
    {
        $order = $this->order();

        $first = $this->get($order->signedUrl())->assertOk()->assertSee('Cảm ơn bạn đã đặt hàng!');
        $this->assertSame(1, substr_count($first->getContent(), 'data-purchase='));
        $first->assertSee('&quot;transaction_id&quot;:&quot;DH261129-4F7K2&quot;', false);
        $first->assertSee('&quot;value&quot;:27990000', false);

        // Reload, another device, the e-mail link: never again.
        $this->get($order->signedUrl())->assertOk()->assertDontSee('data-purchase=', false)->assertDontSee('Cảm ơn bạn đã đặt hàng!');
        $this->flushSession();
        $this->get($order->signedUrl())->assertOk()->assertDontSee('data-purchase=', false);
    }

    public function test_old_and_cancelled_orders_never_report_a_purchase(): void
    {
        $old = $this->order(['placed_at' => now()->subDays(30)]);
        $cancelled = $this->order(['code' => 'DH261129-CANCL', 'status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);

        $this->get($old->signedUrl())->assertOk()->assertDontSee('data-purchase=', false);
        $this->get($cancelled->signedUrl())
            ->assertOk()
            ->assertDontSee('data-purchase=', false)
            ->assertSee('Đơn hàng đã huỷ')
            ->assertDontSee('Thanh toán ngay');
    }

    public function test_a_cod_order_shows_the_cod_note_and_can_switch_method(): void
    {
        $order = $this->order();

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('cho nhân viên giao hàng khi nhận hàng')
            ->assertSee('Đổi phương thức thanh toán')
            ->assertSee('Chuyển khoản ngân hàng (VietQR)')
            ->assertSee('name="gateway"', false)
            ->assertDontSee('Trả góp 0%');
    }

    public function test_a_bank_transfer_order_shows_the_qr_and_transfer_content(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer']);

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('Vui lòng chuyển khoản')
            ->assertSee('Số tài khoản')
            ->assertSee('Nội dung chuyển khoản')
            ->assertSee('DH2611294F7K2')
            ->assertSee('<svg', false);
    }

    public function test_an_unpaid_online_order_offers_to_pay_now_with_a_gateway_switcher(): void
    {
        $order = $this->order(['payment_method' => 'vnpay']);

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('Thanh toán ngay 27.990.000đ')
            ->assertSee('action="https://toshiko.test/don-hang/DH261129-4F7K2/thanh-toan"', false)
            ->assertSee('value="vnpay"', false)
            ->assertSee('value="bank_transfer"', false);
    }

    public function test_a_deposit_order_shows_deposit_and_remaining_amounts(): void
    {
        $order = $this->order([
            'payment_method' => 'bank_transfer',
            'payment_option' => PaymentOption::Deposit,
            'amount_due_now' => 5_598_000,
            'paid_total' => 5_598_000,
            'payment_status' => PaymentStatus::DepositPaid,
            'status' => OrderStatus::Confirmed,
        ]);

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('Đặt cọc trước')
            ->assertSee('5.598.000đ')
            ->assertSee('tiền đặt cọc')
            ->assertSee('Còn phải thanh toán')
            ->assertSee('22.392.000đ')
            ->assertDontSee('Nội dung chuyển khoản');
    }

    public function test_a_paid_order_shows_no_payment_form(): void
    {
        $order = $this->order(['payment_method' => 'vnpay', 'paid_total' => 27_990_000, 'payment_status' => PaymentStatus::Paid, 'status' => OrderStatus::Confirmed]);

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('Toshiko đã nhận đủ')
            ->assertDontSee('name="gateway"', false)
            ->assertDontSee('Còn phải thanh toán');
    }

    public function test_rental_lines_show_the_period_and_the_contract_note(): void
    {
        $order = $this->order(['rental_total' => 16_000_000, 'deposit_total' => 5_000_000, 'grand_total' => 43_990_000, 'amount_due_now' => 40_990_000]);
        OrderItem::factory()->for($order)->create([
            'product_name' => 'Xe nâng điện Toshiko FB20',
            'line_type' => LineType::Rental,
            'unit_price' => 8_000_000,
            'quantity' => 1,
            'line_total' => 16_000_000,
            'rental_unit' => 'month',
            'rental_duration' => 2,
            'rental_start_date' => '2026-12-10',
            'rental_end_date' => '2027-02-10',
            'rental_deposit' => 5_000_000,
        ]);

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('Xe nâng điện Toshiko FB20')
            ->assertSee('2 tháng · 10/12/2026 – 10/02/2027')
            ->assertSee('5.000.000đ (hoàn lại)')
            ->assertSee('hợp đồng thuê')
            ->assertSee('Thanh toán đợt đầu');
    }

    public function test_the_timeline_follows_the_status_and_hides_internal_notes(): void
    {
        $order = $this->order(['status' => OrderStatus::Shipping]);
        $order->statusHistories()->create(['from_status' => OrderStatus::Pending, 'to_status' => OrderStatus::Confirmed, 'note' => 'Khách khó tính, gọi 3 lần']);

        $this->get($order->signedUrl())
            ->assertOk()
            ->assertSee('Đang giao')
            ->assertSee('Tiến trình đơn hàng')
            ->assertDontSee('Khách khó tính');
    }

    // -----------------------------------------------------------------
    // Payment result banner
    // -----------------------------------------------------------------

    public function test_the_result_banner_trusts_the_database_not_the_query_string(): void
    {
        $unpaid = $this->order(['payment_method' => 'vnpay']);

        // A forged "success" flag on an unpaid order claims nothing.
        $this->get($unpaid->signedUrl().'&payment=success')
            ->assertOk()
            ->assertDontSee('Thanh toán thành công')
            ->assertSee('Đang chờ xác nhận thanh toán')
            ->assertSee('Thanh toán ngay');

        Payment::factory()->for($unpaid)->create(['gateway' => 'vnpay', 'amount' => 27_990_000, 'status' => PaymentTxnStatus::Failed]);
        $this->get($unpaid->signedUrl().'&payment=success')
            ->assertOk()
            ->assertSee('Thanh toán chưa thành công')
            ->assertSee('Thanh toán lại');

        $paid = $this->order(['code' => 'DH261129-PAID1', 'payment_method' => 'vnpay', 'paid_total' => 27_990_000, 'payment_status' => PaymentStatus::Paid, 'status' => OrderStatus::Confirmed]);

        // And a "failed" flag on a paid order does not scare the customer.
        $this->get($paid->signedUrl().'&payment=failed')->assertOk()->assertSee('Thanh toán thành công')->assertDontSee('Thanh toán chưa thành công');
        $this->get($paid->signedUrl().'&payment=<script>')->assertOk()->assertDontSee('<script>alert', false);
        $this->get($paid->signedUrl())->assertOk()->assertDontSee('Thanh toán thành công');
    }

    // -----------------------------------------------------------------
    // Lookup
    // -----------------------------------------------------------------

    public function test_the_lookup_page_renders(): void
    {
        $response = $this->get('/tra-cuu-don-hang')
            ->assertOk()
            ->assertSee('Tra cứu đơn hàng')
            ->assertSee('name="code"', false)
            ->assertSee('name="phone"', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_lookup_by_code_and_phone_redirects_to_the_signed_order_url(): void
    {
        $order = $this->order();

        $this->post('/tra-cuu-don-hang', ['code' => ' dh261129-4f7k2 ', 'phone' => '+84 912 345 678'])
            ->assertRedirect($order->signedUrl());

        $this->get($order->url)->assertOk()->assertSee('Ghế massage Toshiko T90');
    }

    public function test_lookup_gives_the_same_error_for_a_wrong_code_and_a_wrong_phone(): void
    {
        $this->order();

        $wrongPhone = $this->post('/tra-cuu-don-hang', ['code' => 'DH261129-4F7K2', 'phone' => '0900000000']);
        $wrongPhone->assertRedirect('/tra-cuu-don-hang')->assertSessionHasErrors(['lookup' => self::LOOKUP_ERROR]);

        $wrongCode = $this->post('/tra-cuu-don-hang', ['code' => 'DH261129-XXXXX', 'phone' => '0912345678']);
        $wrongCode->assertRedirect('/tra-cuu-don-hang')->assertSessionHasErrors(['lookup' => self::LOOKUP_ERROR]);

        $notAPhone = $this->post('/tra-cuu-don-hang', ['code' => 'DH261129-4F7K2', 'phone' => 'abc']);
        $notAPhone->assertRedirect('/tra-cuu-don-hang')->assertSessionHasErrors(['lookup' => self::LOOKUP_ERROR]);

        $this->assertSame($wrongPhone->headers->get('Location'), $wrongCode->headers->get('Location'));
        $this->assertNull(session(OrderAccess::SESSION_KEY));

        $this->post('/tra-cuu-don-hang', ['code' => 'DH261129-XXXXX', 'phone' => '0912345678']);
        $this->get('/tra-cuu-don-hang')->assertOk()->assertSee(self::LOOKUP_ERROR)->assertSee('value="DH261129-XXXXX"', false);
    }

    public function test_lookup_requires_both_fields_and_ignores_bots(): void
    {
        $order = $this->order();

        $this->post('/tra-cuu-don-hang', [])->assertSessionHasErrors(['code', 'phone']);
        $this->post('/tra-cuu-don-hang', ['code' => $order->code, 'phone' => '0912345678', 'website' => 'http://spam'])
            ->assertRedirect('/tra-cuu-don-hang')
            ->assertSessionHasErrors('lookup');
    }

    public function test_lookup_is_throttled_to_five_attempts_a_minute(): void
    {
        $order = $this->order();

        foreach (range(1, 5) as $attempt) {
            $this->post('/tra-cuu-don-hang', ['code' => $order->code, 'phone' => '090000000'.$attempt])->assertRedirect('/tra-cuu-don-hang');
        }

        // Even the right phone number is refused once the limit is hit.
        $this->post('/tra-cuu-don-hang', ['code' => $order->code, 'phone' => '0912345678'])->assertStatus(429);
        $this->postJson('/tra-cuu-don-hang', ['code' => $order->code, 'phone' => '0912345678'])->assertStatus(429);
    }

    public function test_cart_activity_does_not_use_up_the_lookup_or_checkout_limits(): void
    {
        $order = $this->order();
        $product = $this->product(1_000_000);

        foreach (range(1, 12) as $i) {
            $this->postJson('/gio-hang/them', ['product_id' => $product->getKey()])->assertOk();
        }

        $this->post('/tra-cuu-don-hang', ['code' => $order->code, 'phone' => '0912345678'])->assertRedirect($order->signedUrl());
        $this->post('/thanh-toan', $this->checkoutForm())->assertSessionHasNoErrors()->assertStatus(302);
    }
}
