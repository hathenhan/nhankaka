<?php

namespace Tests\Feature\Sales;

use App\Models\Category;
use App\Models\Product;
use App\Models\RentalPlan;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shared set-up of the sales feature tests: known settings, a VNPay test
 * configuration (never real credentials) and small factories.
 */
abstract class SalesTestCase extends TestCase
{
    use RefreshDatabase;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://toshiko.test',
            'payment.vnpay' => [
                'enabled' => true,
                'tmn_code' => 'TOSHIKO1',
                'hash_secret' => 'VNPAYTESTSECRET0123456789ABCDEFGH',
                'url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
                'version' => '2.1.0',
                'locale' => 'vn',
            ],
        ]);

        $this->app['url']->forceRootUrl('https://toshiko.test');
        $this->app['url']->forceScheme('https');

        Settings::setMany([
            'shipping.flat_fee' => 50_000,
            'shipping.free_threshold' => 0,
            'checkout.deposit_enabled' => true,
            'checkout.deposit_percent' => 20,
            'checkout.deposit_min_order' => 10_000_000,
            'checkout.deposit_min_amount' => 1_000_000,
            'checkout.order_notify_email' => null,
        ]);

        $this->category = Category::factory()->create(['free_shipping' => true]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function product(int $price = 27_990_000, array $attributes = []): Product
    {
        return Product::factory()->create($attributes + [
            'price' => $price,
            'list_price' => null,
            'category_id' => $this->category->getKey(),
        ]);
    }

    /**
     * A rentable product with one plan.
     *
     * @param  array<string, mixed>  $attributes  plan attributes
     */
    protected function plan(string $unit = 'month', int $price = 8_000_000, int $deposit = 16_000_000, ?int $deliveryFee = null, array $attributes = []): RentalPlan
    {
        $product = Product::factory()->create([
            'allows_rental' => true,
            'category_id' => $this->category->getKey(),
            'price' => 300_000_000,
        ]);

        return RentalPlan::factory()->create($attributes + [
            'product_id' => $product->getKey(),
            'unit' => $unit,
            'price_per_unit' => $price,
            'deposit_amount' => $deposit,
            'delivery_fee' => $deliveryFee,
            'min_duration' => 1,
            'max_duration' => null,
        ]);
    }

    protected function addSale(Product $product, int $quantity = 1, array $extra = []): void
    {
        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => $quantity] + $extra)->assertOk();
    }

    protected function addRental(RentalPlan $plan, int $duration, int $quantity = 1, ?string $start = null): void
    {
        $this->postJson('/gio-hang/them', [
            'product_id' => $plan->product_id,
            'mode' => 'rental',
            'rental_plan_id' => $plan->getKey(),
            'rental_duration' => $duration,
            'rental_start_date' => $start ?? now()->addDays(3)->toDateString(),
            'quantity' => $quantity,
        ])->assertOk();
    }

    /**
     * Ids of the lines of the session cart.
     *
     * @return list<string>
     */
    protected function lineIds(): array
    {
        return array_keys(session('cart.lines', []));
    }

    /**
     * A valid checkout form. Opens the checkout page first to get the one-time token.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function checkoutForm(array $overrides = []): array
    {
        $this->get('/thanh-toan')->assertOk();

        return $overrides + [
            'checkout_token' => session('checkout_token'),
            'customer_name' => 'Nguyễn Văn An',
            'customer_phone' => '0912 345 678',
            'customer_email' => 'an@example.com',
            'province_code' => 'ha-noi',
            'ward' => 'Phường Cầu Giấy',
            'address_line' => 'Số 12 Trần Thái Tông',
            'note' => 'Giao giờ hành chính',
            'payment_option' => 'full',
            'payment_method' => 'cod',
            'agree' => '1',
        ];
    }
}
