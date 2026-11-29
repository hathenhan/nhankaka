<?php

namespace Tests\Feature\Sales;

use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Enums\RentalUnit;
use App\Events\OrderPlaced;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Payment\OrderAccess;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

class CheckoutTest extends SalesTestCase
{
    // -----------------------------------------------------------------
    // Page
    // -----------------------------------------------------------------

    public function test_checkout_redirects_to_the_cart_when_it_is_empty(): void
    {
        $this->get('/thanh-toan')->assertRedirect('/gio-hang');
        $this->post('/thanh-toan', [])->assertSessionHasErrors('customer_name');
    }

    public function test_the_checkout_page_lists_lines_totals_and_enabled_gateways(): void
    {
        $this->addSale($this->product(27_990_000, ['name' => 'Ghế massage Toshiko T90']), 1);

        $response = $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('Thanh toán')
            ->assertSee('Ghế massage Toshiko T90')
            ->assertSee('27.990.000đ')
            ->assertSee('Thanh toán khi nhận hàng (COD)')
            ->assertSee('Chuyển khoản ngân hàng (VietQR)')
            ->assertSee('VNPay (ATM / QR / thẻ quốc tế)')
            ->assertDontSee('Trả góp 0%')
            ->assertSee('Đặt cọc 20% trước')
            ->assertSee('Cần thanh toán ngay')
            ->assertSee('Đặt hàng')
            ->assertSee('name="checkout_token"', false);

        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_the_deposit_option_is_hidden_below_the_minimum_order(): void
    {
        $this->addSale($this->product(9_000_000));

        $this->get('/thanh-toan')->assertOk()->assertDontSee('Đặt cọc 20% trước');
    }

    public function test_online_gateways_are_hidden_when_nothing_is_due(): void
    {
        $this->addSale($this->product(2_000_000));
        Coupon::factory()->fixed(5_000_000)->create(['code' => 'TANG100']);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'TANG100'])->assertOk();

        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('Thanh toán khi nhận hàng (COD)')
            ->assertDontSee('VNPay');

        $this->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']))
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_logged_in_customer_gets_the_default_address_prefilled(): void
    {
        $customer = $this->actingAsCustomer(Customer::factory()->create(['name' => 'Trần Thị Bình', 'email' => 'binh@example.com']));
        CustomerAddress::factory()->for($customer)->default()->create([
            'recipient_name' => 'Trần Thị Bình',
            'phone' => '0987654321',
            'province_code' => 'da-nang',
            'ward' => 'Phường Hải Châu',
            'address_line' => '25 Bạch Đằng',
        ]);
        CustomerAddress::factory()->for($customer)->create(['address_line' => '9 Lê Lợi']);

        $this->addSale($this->product());

        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('value="Trần Thị Bình"', false)
            ->assertSee('value="0987654321"', false)
            ->assertSee('value="binh@example.com"', false)
            ->assertSee('value="25 Bạch Đằng"', false)
            ->assertSee('value="Phường Hải Châu"', false)
            ->assertSee('Địa chỉ đã lưu')
            ->assertSee('9 Lê Lợi');
    }

    // -----------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------

    public function test_invalid_input_comes_back_with_errors_and_old_input(): void
    {
        $this->addSale($this->product());

        $form = $this->checkoutForm([
            'customer_name' => '',
            'customer_phone' => '12345',
            'customer_email' => 'not-an-email',
            'province_code' => 'atlantis',
            'ward' => '',
            'address_line' => '',
            'payment_method' => 'bitcoin',
            'agree' => null,
            'note' => 'Gọi trước khi giao',
        ]);

        $this->from('/thanh-toan')->post('/thanh-toan', $form)
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors(['customer_name', 'customer_phone', 'customer_email', 'province_code', 'ward', 'address_line', 'payment_method', 'agree']);

        // Post again: reading the error bag through assertSessionHasErrors() empties it for the next request (JSON sessions).
        $this->from('/thanh-toan')->post('/thanh-toan', $form)->assertRedirect('/thanh-toan');

        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('Chưa đặt được hàng')
            ->assertSee('Vui lòng kiểm tra lại 8 thông tin')
            ->assertSee('Số điện thoại không hợp lệ')
            ->assertSee('Vui lòng nhập họ và tên người nhận.')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('Gọi trước khi giao')
            ->assertSee('value="12345"', false)
            ->assertSee('value="not-an-email"', false);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_company_invoice_needs_name_tax_code_and_address(): void
    {
        $this->addSale($this->product());

        $this->post('/thanh-toan', $this->checkoutForm(['wants_vat_invoice' => '1']))
            ->assertSessionHasErrors(['company_name', 'company_tax_code', 'company_address']);

        foreach (['123456789', '12345678901', 'ABCDEFGHIJ', '12345678901234'] as $taxCode) {
            $this->post('/thanh-toan', $this->checkoutForm([
                'wants_vat_invoice' => '1',
                'company_name' => 'Công ty TNHH Minh Long',
                'company_tax_code' => $taxCode,
                'company_address' => '1 Lê Duẩn, Hà Nội',
            ]))->assertSessionHasErrors('company_tax_code');
        }

        $this->assertSame(0, Order::query()->count());

        $this->post('/thanh-toan', $this->checkoutForm([
            'wants_vat_invoice' => '1',
            'company_name' => 'Công ty TNHH Minh Long',
            'company_tax_code' => '0101234567-001',
            'company_address' => '1 Lê Duẩn, Hà Nội',
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertTrue($order->wants_vat_invoice);
        $this->assertSame('Công ty TNHH Minh Long', $order->company_name);
        $this->assertSame('0101234567001', $order->company_tax_code);
        $this->assertSame('1 Lê Duẩn, Hà Nội', $order->company_address);
    }

    public function test_the_honeypot_blocks_bots(): void
    {
        $this->addSale($this->product());

        $this->post('/thanh-toan', $this->checkoutForm(['website' => 'https://spam.example']))
            ->assertRedirect('/thanh-toan');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_state_changing_routes_require_a_csrf_token(): void
    {
        // The framework skips the check while unit tests run: switch it back on.
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $product = $this->product();
        $line = str_repeat('a', 16);

        $this->post('/gio-hang/them', ['product_id' => $product->getKey()])->assertStatus(419);
        $this->patch("/gio-hang/{$line}", ['quantity' => 2])->assertStatus(419);
        $this->delete("/gio-hang/{$line}")->assertStatus(419);
        $this->post('/gio-hang/ma-giam-gia', ['code' => 'X'])->assertStatus(419);
        $this->delete('/gio-hang/ma-giam-gia')->assertStatus(419);
        $this->post('/thanh-toan', [])->assertStatus(419);
        $this->post('/tra-cuu-don-hang', [])->assertStatus(419);

        // With the session token the same request passes the check.
        $this->get('/gio-hang')->assertOk();
        $this->post('/gio-hang/them', ['product_id' => $product->getKey(), '_token' => session()->token()])->assertRedirect('/gio-hang');
        $this->assertCount(1, $this->lineIds());
    }

    // -----------------------------------------------------------------
    // Happy paths
    // -----------------------------------------------------------------

    public function test_a_sale_order_with_cash_on_delivery(): void
    {
        Event::fake([OrderPlaced::class]);

        $product = $this->product(27_990_000, ['name' => 'Ghế massage Toshiko T90', 'sku' => 'TSK-T90', 'stock_qty' => 5]);
        $product->images()->create(['path' => 'products/t90/1.jpg', 'is_primary' => true, 'sort_order' => 0]);
        $this->addSale($product, 2);

        $response = $this->post('/thanh-toan', $this->checkoutForm());

        $order = Order::query()->with(['items', 'statusHistories', 'payments'])->sole();
        $response->assertRedirect($order->url);

        $this->assertMatchesRegularExpression('/^DH\d{6}-[A-Z0-9]{5}$/', $order->code);
        $this->assertSame(40, strlen($order->access_token));
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame(PaymentOption::Full, $order->payment_option);
        $this->assertNull($order->customer_id);

        $this->assertSame('Nguyễn Văn An', $order->customer_name);
        $this->assertSame('0912345678', $order->customer_phone);
        $this->assertSame('an@example.com', $order->customer_email);
        $this->assertSame('ha-noi', $order->province_code);
        $this->assertSame('Hà Nội', $order->province_name);
        $this->assertSame('Phường Cầu Giấy', $order->ward);
        $this->assertSame('Số 12 Trần Thái Tông', $order->address_line);
        $this->assertSame('Giao giờ hành chính', $order->note);
        $this->assertFalse($order->wants_vat_invoice);

        $this->assertSame(55_980_000, $order->subtotal);
        $this->assertSame(0, $order->rental_total);
        $this->assertSame(0, $order->discount_total);
        $this->assertSame(0, $order->shipping_fee);
        $this->assertSame(0, $order->deposit_total);
        $this->assertSame(55_980_000, $order->grand_total);
        $this->assertSame(55_980_000, $order->amount_due_now);
        $this->assertSame(0, $order->paid_total);
        $this->assertNotNull($order->placed_at);

        $item = $order->items->sole();
        $this->assertSame($product->getKey(), $item->product_id);
        $this->assertSame('Ghế massage Toshiko T90', $item->product_name);
        $this->assertSame('TSK-T90', $item->sku);
        $this->assertSame('products/t90/1.jpg', $item->image_path);
        $this->assertSame(LineType::Sale, $item->line_type);
        $this->assertSame(27_990_000, $item->unit_price);
        $this->assertSame(2, $item->quantity);
        $this->assertSame(55_980_000, $item->line_total);
        $this->assertSame(0, $item->rental_deposit);

        $history = $order->statusHistories->sole();
        $this->assertNull($history->from_status);
        $this->assertSame(OrderStatus::Pending, $history->to_status);

        $payment = $order->payments->sole();
        $this->assertSame('cod', $payment->gateway);
        $this->assertSame(55_980_000, $payment->amount);
        $this->assertSame(PaymentTxnStatus::Pending, $payment->status);

        $this->assertSame(3, $product->fresh()->stock_qty);
        $this->assertSame(2, $product->fresh()->sold_count);
        $this->assertSame([], $this->lineIds(), 'the cart is cleared');
        Event::assertDispatchedTimes(OrderPlaced::class, 1);

        $this->get($order->url)
            ->assertOk()
            ->assertSee('Cảm ơn bạn đã đặt hàng!')
            ->assertSee($order->code)
            ->assertSee('cho nhân viên giao hàng khi nhận hàng');
    }

    public function test_a_mixed_cart_paid_by_bank_transfer_stores_every_amount(): void
    {
        $product = $this->product(27_990_000, ['name' => 'Ghế massage Toshiko T90']);
        $plan = $this->plan('month', 8_000_000, 16_000_000, 500_000, ['name' => 'Thuê theo tháng']);
        $plan->product->update(['name' => 'Xe nâng điện Toshiko FB20']);
        Coupon::factory()->fixed(990_000)->create(['code' => 'GIAM990']);

        $start = now()->addDays(7)->startOfDay();

        $this->addSale($product);
        $this->addRental($plan, 4, 2, $start->toDateString());
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'GIAM990'])->assertOk();

        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('91.500.000đ')
            ->assertSee('75.500.000đ')
            ->assertSee('32.000.000đ');

        $response = $this->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'bank_transfer']));

        $order = Order::query()->with(['items', 'payments'])->sole();
        $response->assertRedirect($order->url);

        $this->assertSame(27_990_000, $order->subtotal);
        $this->assertSame(64_000_000, $order->rental_total, '8.000.000 × 4 months × 2 pieces');
        $this->assertSame(990_000, $order->discount_total);
        $this->assertSame(500_000, $order->shipping_fee, 'the rental plan delivery fee, once for the line');
        $this->assertSame(32_000_000, $order->deposit_total);
        $this->assertSame(91_500_000, $order->grand_total);
        // (27.990.000 − 990.000 + 500.000) + first month 16.000.000 + deposits 32.000.000
        $this->assertSame(75_500_000, $order->amount_due_now);
        $this->assertSame(0, $order->paid_total);
        $this->assertSame('GIAM990', $order->coupon_code);
        $this->assertSame('bank_transfer', $order->payment_method);
        $this->assertSame(PaymentOption::Full, $order->payment_option);
        $this->assertSame(75_500_000, $order->payableTotal());
        $this->assertSame(1, Coupon::query()->where('code', 'GIAM990')->value('used_count'));

        [$sale, $rental] = $order->items->all();

        $this->assertSame(LineType::Sale, $sale->line_type);
        $this->assertSame(27_990_000, $sale->line_total);
        $this->assertNull($sale->rental_plan_id);

        $this->assertSame(LineType::Rental, $rental->line_type);
        $this->assertSame('Xe nâng điện Toshiko FB20', $rental->product_name);
        $this->assertSame(8_000_000, $rental->unit_price);
        $this->assertSame(2, $rental->quantity);
        $this->assertSame(64_000_000, $rental->line_total);
        $this->assertSame($plan->getKey(), $rental->rental_plan_id);
        $this->assertSame(RentalUnit::Month, $rental->rental_unit);
        $this->assertSame(4, $rental->rental_duration);
        $this->assertSame($start->toDateString(), $rental->rental_start_date->toDateString());
        $this->assertSame($start->copy()->addMonthsNoOverflow(4)->toDateString(), $rental->rental_end_date->toDateString());
        $this->assertSame(32_000_000, $rental->rental_deposit);
        $this->assertSame('Thuê theo tháng', $rental->meta['plan_name']);
        $this->assertSame(16_000_000, $rental->meta['first_period_fee']);
        $this->assertSame(500_000, $rental->meta['delivery_fee']);

        $payment = $order->payments->sole();
        $this->assertSame('bank_transfer', $payment->gateway);
        $this->assertSame(75_500_000, $payment->amount);
        $this->assertSame(PaymentTxnStatus::Pending, $payment->status);

        $this->get($order->url)
            ->assertOk()
            ->assertSee('Cảm ơn bạn đã đặt hàng!')
            ->assertSee('Nội dung chuyển khoản')
            ->assertSee('75.500.000đ')
            ->assertSee('<svg', false)
            ->assertSee('hợp đồng thuê')
            ->assertSee('4 tháng');
    }

    public function test_a_deposit_order_with_an_online_gateway_redirects_to_the_gateway(): void
    {
        Http::fake();

        $this->addSale($this->product(30_000_000));

        $response = $this->post('/thanh-toan', $this->checkoutForm(['payment_option' => 'deposit', 'payment_method' => 'vnpay']));

        $order = Order::query()->with('payments')->sole();

        $this->assertSame(PaymentOption::Deposit, $order->payment_option);
        $this->assertSame('vnpay', $order->payment_method);
        $this->assertSame(30_000_000, $order->grand_total);
        $this->assertSame(6_000_000, $order->amount_due_now);

        $payment = $order->payments->sole();
        $this->assertSame('vnpay', $payment->gateway);
        $this->assertSame(6_000_000, $payment->amount);
        $this->assertSame('deposit', $payment->purpose->value);

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('600000000', $query['vnp_Amount'], 'VNPay amounts are in 1/100 đồng');
        $this->assertSame($payment->txn_ref, $query['vnp_TxnRef']);

        Http::assertNothingSent();

        // Coming back without paying: the order page offers to pay again.
        $this->get($order->url)
            ->assertOk()
            ->assertSee('Thanh toán lại')
            ->assertSee('6.000.000đ')
            ->assertSee('action="https://toshiko.test/don-hang/'.$order->code.'/thanh-toan"', false);
    }

    public function test_a_deposit_cannot_be_paid_on_delivery_or_below_the_minimum_order(): void
    {
        $this->addSale($this->product(30_000_000));

        $this->post('/thanh-toan', $this->checkoutForm(['payment_option' => 'deposit', 'payment_method' => 'cod']))
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());

        $this->patchJson('/gio-hang/'.$this->lineIds()[0], ['quantity' => 1])->assertOk();
        Product::query()->update(['price' => 9_000_000]);

        $this->post('/thanh-toan', $this->checkoutForm(['payment_option' => 'deposit', 'payment_method' => 'bank_transfer']))
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors('payment_option');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_failed_online_payment_start_keeps_the_order_and_offers_to_pay_again(): void
    {
        config(['payment.momo' => [
            'enabled' => true,
            'partner_code' => 'MOMOTEST01',
            'access_key' => 'TESTACCESSKEY01',
            'secret_key' => 'TestSecretKeyMomo0123456789abcdef',
            'endpoint' => 'https://test-payment.momo.vn',
            'request_type' => 'captureWallet',
        ]]);
        Http::fake(['*' => Http::response('gateway down', 500)]);

        $this->addSale($this->product(5_000_000));

        $response = $this->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'momo']));

        $order = Order::query()->with('payments')->sole();
        $response->assertRedirect($order->url)->assertSessionHas('payment_error');

        $this->assertSame(PaymentTxnStatus::Failed, $order->payments->sole()->status);
        $this->assertSame([], $this->lineIds());

        $this->get($order->url)
            ->assertOk()
            ->assertSee('Chưa khởi tạo được thanh toán trực tuyến')
            ->assertSee('Thanh toán lại')
            ->assertSee($order->code);
    }

    public function test_a_flash_sale_order_charges_the_flash_price_and_counts_the_sale(): void
    {
        $product = $this->product(20_000_000);
        $item = FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_990_000,
            'quantity_limit' => 3,
            'sold_count' => 1,
        ]);
        $this->addSale($product, 2);

        $this->post('/thanh-toan', $this->checkoutForm())->assertSessionHasNoErrors();

        $order = Order::query()->with('items')->sole();
        $this->assertSame(31_980_000, $order->subtotal);
        $this->assertSame(31_980_000, $order->grand_total);
        $this->assertSame(15_990_000, $order->items->sole()->unit_price);
        $this->assertTrue($order->items->sole()->meta['flash_sale']);
        $this->assertSame(20_000_000, $order->items->sole()->meta['list_price']);
        $this->assertSame(3, $item->fresh()->sold_count);
    }

    public function test_the_flash_quota_cannot_be_oversold(): void
    {
        $product = $this->product(20_000_000);
        $item = FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_990_000,
            'quantity_limit' => 2,
        ]);
        $this->addSale($product, 2);
        $form = $this->checkoutForm();

        // Someone else takes one of the two pieces while this customer fills the form.
        $item->update(['sold_count' => 1]);

        $this->post('/thanh-toan', $form)->assertRedirect('/gio-hang');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, $item->fresh()->sold_count);
        $this->get('/gio-hang')->assertOk()->assertSee('đã được điều chỉnh còn 1');
    }

    public function test_stock_cannot_be_oversold(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 2]);
        $this->addSale($product, 2);
        $form = $this->checkoutForm();

        $product->update(['stock_qty' => 0]);

        $this->post('/thanh-toan', $form)->assertRedirect('/gio-hang');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, $product->fresh()->stock_qty);
    }

    public function test_variant_stock_is_taken_from_the_variant(): void
    {
        $product = $this->product(20_000_000, ['stock_qty' => 50]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'price' => 22_000_000, 'stock_qty' => 4, 'name' => 'Màu nâu', 'sku' => 'T90-NAU']);
        $this->addSale($product, 3, ['variant_id' => $variant->getKey()]);

        $this->post('/thanh-toan', $this->checkoutForm())->assertSessionHasNoErrors();

        $item = Order::query()->with('items')->sole()->items->sole();
        $this->assertSame($variant->getKey(), $item->variant_id);
        $this->assertSame('Màu nâu', $item->variant_name);
        $this->assertSame('T90-NAU', $item->sku);
        $this->assertSame(66_000_000, $item->line_total);
        $this->assertSame(1, $variant->fresh()->stock_qty);
        $this->assertSame(50, $product->fresh()->stock_qty);
    }

    // -----------------------------------------------------------------
    // Security and correctness
    // -----------------------------------------------------------------

    public function test_prices_totals_and_ids_in_the_checkout_request_are_ignored(): void
    {
        $product = $this->product(27_990_000);
        $stranger = Customer::factory()->create();
        $this->addSale($product);

        $this->post('/thanh-toan', $this->checkoutForm([
            'subtotal' => 1,
            'grand_total' => 1,
            'amount_due_now' => 1,
            'discount_total' => 27_000_000,
            'shipping_fee' => -5,
            'paid_total' => 27_990_000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'customer_id' => $stranger->getKey(),
            'code' => 'DH000000-HACK1',
            'access_token' => str_repeat('a', 40),
            'coupon_code' => 'FREE',
            'items' => [['product_id' => $product->getKey(), 'unit_price' => 1, 'quantity' => 1]],
            'source' => 'hack',
            'crm_order_id' => 'X1',
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->with('items')->sole();

        $this->assertSame(27_990_000, $order->subtotal);
        $this->assertSame(27_990_000, $order->grand_total);
        $this->assertSame(27_990_000, $order->amount_due_now);
        $this->assertSame(0, $order->discount_total);
        $this->assertSame(0, $order->shipping_fee);
        $this->assertSame(0, $order->paid_total);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNull($order->customer_id);
        $this->assertNotSame('DH000000-HACK1', $order->code);
        $this->assertNotSame(str_repeat('a', 40), $order->access_token);
        $this->assertNull($order->coupon_code);
        $this->assertSame('web', $order->source);
        $this->assertNull($order->crm_order_id);
        $this->assertSame(27_990_000, $order->items->sole()->unit_price);
    }

    public function test_the_order_is_repriced_from_the_database_at_placement(): void
    {
        $product = $this->product(10_000_000);
        $this->addSale($product, 2);
        $form = $this->checkoutForm();

        $product->update(['price' => 11_000_000]);

        $this->post('/thanh-toan', $form)->assertSessionHasNoErrors();

        $this->assertSame(22_000_000, Order::query()->sole()->grand_total);
    }

    public function test_a_product_switched_off_before_placement_sends_the_customer_back_to_the_cart(): void
    {
        $kept = $this->product(10_000_000);
        $gone = $this->product(5_000_000);
        $this->addSale($kept);
        $this->addSale($gone);
        $form = $this->checkoutForm();

        $gone->update(['is_active' => false]);

        $this->post('/thanh-toan', $form)->assertRedirect('/gio-hang');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_coupon_is_counted_and_cannot_exceed_its_limit_in_two_placements(): void
    {
        $coupon = Coupon::factory()->fixed(500_000)->create(['code' => 'MOTLAN', 'usage_limit' => 1]);
        $product = $this->product(10_000_000);

        // First customer.
        $this->addSale($product);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'MOTLAN'])->assertOk();
        $firstForm = $this->checkoutForm();
        $firstSession = session()->all();

        // Second customer, in another session, applies the same code before either has ordered.
        $this->flushSession();
        $this->addSale($product);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'MOTLAN'])->assertOk();
        $secondForm = $this->checkoutForm(['customer_phone' => '0987654321']);
        $secondSession = session()->all();

        $this->flushSession();
        $this->withSession($firstSession)->post('/thanh-toan', $firstForm)->assertSessionHasNoErrors();

        $first = Order::query()->sole();
        $this->assertSame('MOTLAN', $first->coupon_code);
        $this->assertSame(500_000, $first->discount_total);
        $this->assertSame(9_500_000, $first->grand_total);
        $this->assertSame(1, $coupon->fresh()->used_count);

        $this->flushSession();
        $this->withSession($secondSession)->post('/thanh-toan', $secondForm)
            ->assertRedirect('/gio-hang');

        $this->assertSame(1, Order::query()->count(), 'the second placement is refused');
        $this->assertSame(1, $coupon->fresh()->used_count);

        // Without the code the second customer can order at the full price.
        $this->get('/gio-hang')->assertOk()->assertSee('Đã gỡ mã giảm giá MOTLAN');
        $this->post('/thanh-toan', $this->checkoutForm(['customer_phone' => '0987654321']))->assertSessionHasNoErrors();

        $this->assertSame(10_000_000, Order::query()->latest('id')->first()->grand_total);
    }

    public function test_the_same_checkout_token_posted_twice_yields_one_order(): void
    {
        Event::fake([OrderPlaced::class]);

        $this->addSale($this->product(10_000_000));
        $form = $this->checkoutForm(['payment_method' => 'bank_transfer']);

        $first = $this->post('/thanh-toan', $form);
        $order = Order::query()->sole();
        $first->assertRedirect($order->url);

        // Double click / browser retry: same token, the cart is already empty.
        $this->post('/thanh-toan', $form)->assertRedirect($order->url);
        $this->post('/thanh-toan', $form)->assertRedirect($order->url);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, Payment::query()->count(), 'the payment is started once');
        Event::assertDispatchedTimes(OrderPlaced::class, 1);
    }

    public function test_a_used_token_does_not_open_the_order_for_another_session(): void
    {
        $this->addSale($this->product(10_000_000));
        $form = $this->checkoutForm();
        $this->post('/thanh-toan', $form)->assertSessionHasNoErrors();

        $this->flushSession();
        $this->addSale($this->product(3_000_000));

        $this->post('/thanh-toan', $form)->assertRedirect('/thanh-toan')->assertSessionHasErrors('checkout');
        $this->assertSame(1, Order::query()->count());
    }

    public function test_a_stale_or_forged_token_is_refused(): void
    {
        $this->addSale($this->product(10_000_000));

        $this->post('/thanh-toan', $this->checkoutForm(['checkout_token' => str_repeat('z', 40)]))
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors('checkout');
        $this->post('/thanh-toan', $this->checkoutForm(['checkout_token' => 'short']))
            ->assertSessionHasErrors('checkout_token');

        $this->assertSame(0, Order::query()->count());
        $this->assertCount(1, $this->lineIds(), 'the cart is kept');
    }

    public function test_an_order_placed_while_logged_in_belongs_to_that_customer(): void
    {
        $customer = $this->actingAsCustomer();
        $other = Customer::factory()->create();
        $this->addSale($this->product(10_000_000));

        $this->post('/thanh-toan', $this->checkoutForm(['customer_id' => $other->getKey()]))->assertSessionHasNoErrors();

        $this->assertSame($customer->getKey(), Order::query()->sole()->customer_id);
    }

    public function test_orders_carry_the_attribution_captured_earlier_in_the_session(): void
    {
        $this->get('/gio-hang?utm_source=google&utm_medium=cpc&utm_campaign=ghe-massage-t11&utm_term=ghe+massage&gclid=Cj0KCQ-test')->assertOk();
        $this->get('/gio-hang')->assertOk();

        $this->addSale($this->product(10_000_000));
        $this->post('/thanh-toan', $this->checkoutForm(), ['User-Agent' => 'Mozilla/5.0 Test'])->assertSessionHasNoErrors();

        $order = Order::query()->sole();

        $this->assertSame('web', $order->source);
        $this->assertSame('google', $order->utm_source);
        $this->assertSame('cpc', $order->utm_medium);
        $this->assertSame('ghe-massage-t11', $order->utm_campaign);
        $this->assertSame('ghe massage', $order->utm_term);
        $this->assertSame('Cj0KCQ-test', $order->gclid);
        $this->assertStringContainsString('/gio-hang', (string) $order->landing_page);
        $this->assertNotNull($order->ip);
    }

    public function test_notes_and_names_are_rendered_escaped(): void
    {
        $this->addSale($this->product(10_000_000, ['name' => 'Ghế <img src=x onerror=alert(1)>']));

        $this->post('/thanh-toan', $this->checkoutForm([
            'customer_name' => '<script>alert("x")</script> An',
            'note' => '<b onmouseover=alert(1)>ghi chú</b>',
            'address_line' => '12 <svg/onload=alert(1)>',
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame('<script>alert("x")</script> An', $order->customer_name, 'stored as typed, escaped on output');

        $html = $this->get($order->url)->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert("x")</script>', $html);
        $this->assertStringNotContainsString('<b onmouseover', $html);
        $this->assertStringNotContainsString('<svg/onload', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; An', $html);
        $this->assertStringContainsString('&lt;b onmouseover=alert(1)&gt;ghi chú&lt;/b&gt;', $html);
    }

    public function test_the_placing_session_is_remembered_for_the_order(): void
    {
        $this->addSale($this->product(10_000_000));
        $this->post('/thanh-toan', $this->checkoutForm())->assertSessionHasNoErrors();

        $this->assertSame([Order::query()->sole()->code], session(OrderAccess::SESSION_KEY));
    }

    public function test_placing_orders_is_throttled(): void
    {
        foreach (range(1, 10) as $i) {
            $this->post('/thanh-toan', [])->assertStatus(302);
        }

        $this->post('/thanh-toan', [])->assertStatus(429);
    }
}
