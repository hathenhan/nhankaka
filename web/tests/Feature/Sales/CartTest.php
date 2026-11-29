<?php

namespace Tests\Feature\Sales;

use App\Enums\StockStatus;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class CartTest extends SalesTestCase
{
    public function test_adding_a_product_answers_with_the_cart_envelope(): void
    {
        $product = $this->product(27_990_000);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 2])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'cart' => ['count' => 2, 'total' => 55_980_000, 'total_text' => '55.980.000đ'],
            ])
            ->assertJsonPath('line.unit_price', 27_990_000);
    }

    public function test_the_session_only_stores_ids_and_quantities(): void
    {
        $product = $this->product();
        $this->addSale($product, 2);

        $lines = session('cart.lines');

        $this->assertCount(1, $lines);
        $this->assertSame(
            ['product_id', 'variant_id', 'mode', 'rental_plan_id', 'duration', 'start_date', 'quantity'],
            array_keys(reset($lines)),
        );
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', (string) array_key_first($lines));
    }

    public function test_prices_and_totals_in_the_request_are_ignored(): void
    {
        $product = $this->product(27_990_000);

        $this->postJson('/gio-hang/them', [
            'product_id' => $product->getKey(),
            'quantity' => 1,
            'price' => 1,
            'unit_price' => 1,
            'line_total' => 1,
            'total' => 1,
            'name' => 'Hàng giả',
        ])->assertOk()->assertJsonPath('cart.total', 27_990_000);

        $this->get('/gio-hang')->assertOk()->assertSee('27.990.000đ')->assertDontSee('Hàng giả');
    }

    public function test_the_price_follows_the_database_after_adding(): void
    {
        $product = $this->product(10_000_000);
        $this->addSale($product);

        $product->update(['price' => 12_500_000]);

        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('total', 12_500_000);
    }

    public function test_adding_the_same_product_again_raises_the_quantity_of_one_line(): void
    {
        $product = $this->product();

        $this->addSale($product, 2);
        $this->addSale($product, 3);

        $this->assertCount(1, $this->lineIds());
        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('count', 5);
    }

    public function test_a_line_cannot_exceed_twenty_pieces(): void
    {
        $product = $this->product();
        $this->addSale($product, 15);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 6])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('count', 15);
    }

    #[DataProvider('badQuantities')]
    public function test_invalid_quantities_are_rejected(mixed $quantity): void
    {
        $product = $this->product();

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => $quantity])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonValidationErrors('quantity');

        $this->assertSame([], $this->lineIds());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badQuantities(): array
    {
        return [
            'zero' => [0],
            'negative' => [-3],
            'above the limit' => [21],
            'huge' => [99_999_999_999],
            'fraction' => [1.5],
            'fraction as text' => ['2.5'],
            'text' => ['nhiều'],
            'array' => [[2]],
        ];
    }

    public function test_invalid_quantities_are_rejected_on_update_too(): void
    {
        $product = $this->product();
        $this->addSale($product, 2);
        $id = $this->lineIds()[0];

        foreach ([0, -1, 21, 1.5, 'abc'] as $quantity) {
            $this->patchJson("/gio-hang/{$id}", ['quantity' => $quantity])->assertStatus(422)->assertJsonPath('ok', false);
        }

        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('count', 2);
    }

    public function test_a_price_on_request_product_cannot_be_added(): void
    {
        $product = Product::factory()->onRequest()->create(['category_id' => $this->category->getKey()]);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonFragment(['message' => "Sản phẩm \"{$product->name}\" cần báo giá riêng. Vui lòng gửi yêu cầu báo giá."]);

        $this->assertSame([], $this->lineIds());
    }

    public function test_an_out_of_stock_product_cannot_be_added(): void
    {
        $byStatus = $this->product(5_000_000, ['stock_status' => StockStatus::OutOfStock]);
        $byQuantity = $this->product(5_000_000, ['stock_qty' => 0]);

        foreach ([$byStatus, $byQuantity] as $product) {
            $this->postJson('/gio-hang/them', ['product_id' => $product->getKey()])
                ->assertStatus(422)
                ->assertJsonFragment(['message' => "Sản phẩm \"{$product->name}\" tạm hết hàng."]);
        }

        $this->assertSame([], $this->lineIds());
    }

    public function test_tracked_stock_limits_the_quantity(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 3]);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 4])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => "Sản phẩm \"{$product->name}\" chỉ còn 3 chiếc."]);

        $this->addSale($product, 3);
        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 1])->assertStatus(422);
    }

    public function test_inactive_unknown_and_not_for_sale_products_cannot_be_added(): void
    {
        $inactive = $this->product(5_000_000, ['is_active' => false]);
        $rentalOnly = $this->product(5_000_000, ['allows_sale' => false]);

        $this->postJson('/gio-hang/them', ['product_id' => $inactive->getKey()])->assertStatus(422);
        $this->postJson('/gio-hang/them', ['product_id' => $rentalOnly->getKey()])->assertStatus(422);
        $this->postJson('/gio-hang/them', ['product_id' => 999_999])->assertStatus(422);
        $this->postJson('/gio-hang/them', [])->assertStatus(422)->assertJsonValidationErrors('product_id');

        $this->assertSame([], $this->lineIds());
    }

    public function test_a_flash_sale_product_is_added_at_the_flash_price(): void
    {
        $product = $this->product(20_000_000);
        FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_990_000,
            'quantity_limit' => 2,
        ]);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('cart.total', 31_980_000)
            ->assertJsonPath('line.max_quantity', 2);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 1])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => "Giá flash sale của \"{$product->name}\" chỉ còn 2 suất."]);

        $this->get('/gio-hang')->assertOk()->assertSee('Flash sale')->assertSee('15.990.000đ');
    }

    public function test_a_variant_is_priced_and_must_belong_to_the_product(): void
    {
        $product = $this->product(20_000_000);
        $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'price' => 22_000_000, 'name' => 'Màu nâu']);
        $foreign = ProductVariant::factory()->create(['product_id' => $this->product()->getKey()]);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'variant_id' => $variant->getKey()])
            ->assertOk()
            ->assertJsonPath('cart.total', 22_000_000);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'variant_id' => $foreign->getKey()])
            ->assertStatus(422);
    }

    public function test_a_product_with_variants_is_added_as_its_default_variant(): void
    {
        $product = $this->product(20_000_000);
        ProductVariant::factory()->create(['product_id' => $product->getKey(), 'price' => 25_000_000, 'sort_order' => 1]);
        $default = ProductVariant::factory()->default()->create(['product_id' => $product->getKey(), 'price' => 21_000_000, 'sort_order' => 2]);

        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey()])
            ->assertOk()
            ->assertJsonPath('line.variant_id', $default->getKey())
            ->assertJsonPath('cart.total', 21_000_000);
    }

    public function test_a_rental_line_is_added_with_plan_duration_and_start_date(): void
    {
        $plan = $this->plan('month', 8_000_000, 16_000_000);
        $start = now()->addDays(5)->toDateString();

        $this->postJson('/gio-hang/them', [
            'product_id' => $plan->product_id,
            'mode' => 'rental',
            'rental_plan_id' => $plan->getKey(),
            'rental_duration' => 3,
            'rental_start_date' => $start,
            'quantity' => 2,
        ])
            ->assertOk()
            ->assertJsonPath('line.type', 'rental')
            ->assertJsonPath('line.line_total', 48_000_000)
            ->assertJsonPath('line.rental.deposit', 32_000_000)
            ->assertJsonPath('line.rental.first_period_fee', 16_000_000)
            ->assertJsonPath('line.rental.start_date', $start)
            ->assertJsonPath('cart.total', 48_000_000);
    }

    public function test_the_rental_start_date_defaults_to_tomorrow(): void
    {
        $plan = $this->plan('day', 300_000, 0);

        $this->postJson('/gio-hang/them', [
            'product_id' => $plan->product_id,
            'mode' => 'rental',
            'rental_plan_id' => $plan->getKey(),
            'rental_duration' => 2,
        ])->assertOk()->assertJsonPath('line.rental.start_date', now()->addDay()->toDateString());
    }

    public function test_rental_duration_and_start_date_are_validated_by_the_rental_calculator(): void
    {
        $plan = $this->plan('month', 8_000_000, 0, null, ['min_duration' => 3, 'max_duration' => 12]);
        $other = $this->plan();
        $base = ['product_id' => $plan->product_id, 'mode' => 'rental', 'rental_plan_id' => $plan->getKey(), 'rental_duration' => 3];

        $this->postJson('/gio-hang/them', ['rental_duration' => 2] + $base)
            ->assertStatus(422)->assertJsonValidationErrors('rental_duration')
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'tối thiểu là 3 tháng'));
        $this->postJson('/gio-hang/them', ['rental_duration' => 13] + $base)
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'tối đa là 12 tháng'));
        $this->postJson('/gio-hang/them', ['rental_start_date' => now()->subDay()->toDateString()] + $base)
            ->assertStatus(422)->assertJsonValidationErrors('rental_start_date');
        $this->postJson('/gio-hang/them', ['rental_start_date' => '31/12/2030'] + $base)->assertStatus(422);
        $this->postJson('/gio-hang/them', ['rental_plan_id' => $other->getKey()] + $base)->assertStatus(422);
        $this->postJson('/gio-hang/them', ['product_id' => $plan->product_id, 'mode' => 'rental'])
            ->assertStatus(422)->assertJsonValidationErrors(['rental_plan_id', 'rental_duration']);

        $this->assertSame([], $this->lineIds());
    }

    public function test_a_product_that_is_not_rentable_cannot_be_rented(): void
    {
        $plan = $this->plan();
        $plan->product->update(['allows_rental' => false]);

        $this->postJson('/gio-hang/them', [
            'product_id' => $plan->product_id, 'mode' => 'rental', 'rental_plan_id' => $plan->getKey(), 'rental_duration' => 2,
        ])->assertStatus(422);
    }

    public function test_plain_form_posts_redirect_to_the_cart_or_to_checkout(): void
    {
        $product = $this->product();

        $this->post('/gio-hang/them', ['product_id' => $product->getKey()])->assertRedirect('/gio-hang');
        $this->post('/gio-hang/them', ['product_id' => $product->getKey(), 'buy_now' => 1])->assertRedirect('/thanh-toan');

        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('count', 2);
    }

    public function test_a_failed_plain_form_post_lands_on_the_cart_with_the_reason(): void
    {
        $product = Product::factory()->onRequest()->create(['category_id' => $this->category->getKey()]);

        $this->post('/gio-hang/them', ['product_id' => $product->getKey(), 'buy_now' => 1])
            ->assertRedirect('/gio-hang')
            ->assertSessionHas('cart_error');

        $this->followingRedirects()->post('/gio-hang/them', ['product_id' => $product->getKey()])
            ->assertOk()
            ->assertSee('cần báo giá riêng');
    }

    public function test_updating_a_line_returns_totals_and_the_rendered_cart(): void
    {
        $product = $this->product(10_000_000);
        $this->addSale($product);
        $id = $this->lineIds()[0];

        $response = $this->patchJson("/gio-hang/{$id}", ['quantity' => 3])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'cart' => ['count' => 3, 'total' => 30_000_000],
                'totals' => ['subtotal' => 30_000_000, 'grand_total' => 30_000_000, 'grand_total_text' => '30.000.000đ'],
                'empty' => false,
            ]);

        $this->assertStringContainsString('30.000.000đ', $response->json('html'));
    }

    public function test_updating_the_duration_of_a_rental_line_reprices_it(): void
    {
        $plan = $this->plan('month', 8_000_000, 16_000_000);
        $this->addRental($plan, 3);
        $id = $this->lineIds()[0];

        $this->patchJson("/gio-hang/{$id}", ['quantity' => 1, 'rental_duration' => 6])
            ->assertOk()
            ->assertJsonPath('line.rental.duration', 6)
            ->assertJsonPath('totals.rental_total', 48_000_000);

        $this->assertCount(1, $this->lineIds());
        $this->assertNotSame($id, $this->lineIds()[0], 'the duration is part of the line id');

        $this->patchJson('/gio-hang/'.$this->lineIds()[0], ['quantity' => 1, 'rental_duration' => 0])->assertStatus(422);
    }

    public function test_another_sessions_line_id_cannot_be_modified(): void
    {
        $product = $this->product(10_000_000);
        $this->addSale($product, 2);
        $victimLine = $this->lineIds()[0];
        $victimCart = session('cart');

        // A second visitor: fresh session, knows (or guesses) the line id.
        $this->flushSession();

        $this->patchJson("/gio-hang/{$victimLine}", ['quantity' => 9])->assertNotFound()->assertJsonPath('ok', false);
        $this->deleteJson("/gio-hang/{$victimLine}")->assertNotFound();
        $this->patch("/gio-hang/{$victimLine}", ['quantity' => 9])->assertRedirect('/gio-hang');
        $this->assertSame([], $this->lineIds(), 'nothing was created in the attacker session either');

        // The first visitor's cart is untouched.
        $this->flushSession();
        $this->withSession(['cart' => $victimCart]);
        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('count', 2);
    }

    public function test_a_malformed_line_id_is_not_a_cart_route(): void
    {
        $this->patchJson('/gio-hang/not-a-line', ['quantity' => 2])->assertStatus(405);
        $this->deleteJson('/gio-hang/'.str_repeat('g', 16))->assertStatus(405);
    }

    public function test_removing_a_line(): void
    {
        $keep = $this->product(10_000_000);
        $drop = $this->product(4_000_000);
        $this->addSale($keep);
        $this->addSale($drop);

        $this->deleteJson('/gio-hang/'.$this->lineIds()[1])
            ->assertOk()
            ->assertJsonPath('cart.count', 1)
            ->assertJsonPath('totals.grand_total', 10_000_000);

        $this->delete('/gio-hang/'.$this->lineIds()[0])->assertRedirect('/gio-hang');
        $this->get('/gio-hang')->assertOk()->assertSee('Giỏ hàng đang trống');
    }

    public function test_a_coupon_is_applied_and_removed(): void
    {
        $this->addSale($this->product(30_000_000));
        Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);

        $this->postJson('/gio-hang/ma-giam-gia', ['code' => ' giam10 '])
            ->assertOk()
            ->assertJson(['ok' => true, 'totals' => ['discount_total' => 1_000_000, 'grand_total' => 29_000_000, 'coupon_code' => 'GIAM10']]);

        $this->get('/gio-hang')->assertOk()->assertSee('GIAM10')->assertSee('29.000.000đ');

        $this->deleteJson('/gio-hang/ma-giam-gia')
            ->assertOk()
            ->assertJsonPath('totals.discount_total', 0)
            ->assertJsonPath('totals.coupon_code', null);
    }

    public function test_an_unusable_coupon_is_refused_with_the_reason(): void
    {
        $this->addSale($this->product(3_000_000));

        Coupon::factory()->expired()->create(['code' => 'HETHAN']);
        Coupon::factory()->usedUp()->create(['code' => 'HETLUOT']);
        Coupon::factory()->minOrder(5_000_000)->create(['code' => 'TOITHIEU']);

        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'KHONGCO'])->assertStatus(422)->assertJsonPath('ok', false)->assertJsonValidationErrors('code');
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'HETHAN'])->assertStatus(422)->assertJsonFragment(['message' => 'Mã giảm giá đã hết hạn.']);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'HETLUOT'])->assertStatus(422)->assertJsonFragment(['message' => 'Mã giảm giá đã hết lượt sử dụng.']);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'TOITHIEU'])->assertStatus(422)->assertJsonFragment(['message' => 'Mã giảm giá áp dụng cho đơn hàng từ 5.000.000đ.']);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => ''])->assertStatus(422);
        $this->post('/gio-hang/ma-giam-gia', ['code' => 'HETHAN'])->assertRedirect('/gio-hang')->assertSessionHas('cart_error');

        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('total', 3_000_000);
    }

    public function test_a_coupon_that_stops_being_valid_is_dropped_with_a_notice(): void
    {
        $big = $this->product(6_000_000);
        $small = $this->product(1_000_000);
        $this->addSale($big);
        $this->addSale($small);
        Coupon::factory()->fixed(500_000)->minOrder(5_000_000)->create(['code' => 'TU5TRIEU']);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'TU5TRIEU'])->assertOk();

        $response = $this->deleteJson('/gio-hang/'.$this->lineIds()[0])->assertOk()->assertJsonPath('totals.discount_total', 0);

        $this->assertStringContainsString('Đã gỡ mã giảm giá TU5TRIEU', $response->json('html'));
        $this->assertNull(session('cart.coupon'));
    }

    public function test_the_summary_is_never_cached(): void
    {
        $response = $this->getJson('/gio-hang/tom-tat')
            ->assertOk()
            ->assertExactJson(['count' => 0, 'total' => 0, 'total_text' => '0đ']);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_lines_that_can_no_longer_be_bought_are_dropped_with_a_notice(): void
    {
        $gone = $this->product(5_000_000);
        $onRequest = $this->product(6_000_000);
        $kept = $this->product(7_000_000);
        $plan = $this->plan();

        foreach ([$gone, $onRequest, $kept] as $product) {
            $this->addSale($product);
        }
        $this->addRental($plan, 2);

        $gone->update(['is_active' => false]);
        $onRequest->update(['price_on_request' => true]);
        $plan->update(['is_active' => false]);

        $this->get('/gio-hang')
            ->assertOk()
            ->assertSee('Giỏ hàng vừa được cập nhật')
            ->assertSee('đã ngừng kinh doanh')
            ->assertSee('cần báo giá riêng')
            ->assertSee('không còn áp dụng')
            ->assertSee($kept->name);

        $this->assertCount(1, $this->lineIds());
        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('total', 7_000_000);
    }

    public function test_a_quantity_above_the_remaining_stock_is_lowered(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 10]);
        $this->addSale($product, 8);

        $product->update(['stock_qty' => 3]);

        $this->get('/gio-hang')->assertOk()->assertSee('đã được điều chỉnh còn 3');
        $this->getJson('/gio-hang/tom-tat')->assertJsonPath('count', 3);
    }

    public function test_a_rental_line_whose_start_date_has_passed_is_dropped(): void
    {
        $plan = $this->plan('day', 300_000, 0);
        $this->addRental($plan, 2, 1, now()->addDay()->toDateString());

        $this->travel(3)->days();

        $this->get('/gio-hang')->assertOk()->assertSee('Ngày bắt đầu thuê không được ở trong quá khứ');
        $this->assertSame([], $this->lineIds());
    }

    public function test_the_cart_page_shows_lines_rental_details_and_totals(): void
    {
        $product = $this->product(27_990_000, ['name' => 'Ghế massage Toshiko T90']);
        $plan = $this->plan('month', 8_000_000, 16_000_000, 500_000);
        $this->addSale($product, 2);
        $this->addRental($plan, 3);

        $response = $this->get('/gio-hang')
            ->assertOk()
            ->assertSee('Giỏ hàng của bạn')
            ->assertSee('Ghế massage Toshiko T90')
            ->assertSee('55.980.000đ')
            ->assertSee('Thuê thiết bị')
            ->assertSee('16.000.000đ (hoàn lại)')
            ->assertSee('Tiến hành đặt hàng')
            // 55.980.000 + 24.000.000 + 500.000
            ->assertSee('80.480.000đ')
            // sale 55.980.000 + delivery 500.000 + first month 8.000.000 + deposit 16.000.000
            ->assertSee('80.480.000đ')
            ->assertSee('Cần thanh toán để xác nhận đơn');

        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_the_cart_page_escapes_product_names(): void
    {
        $product = $this->product(5_000_000, ['name' => 'Ghế <script>alert(1)</script> "T90"']);
        $this->addSale($product);

        $response = $this->get('/gio-hang')->assertOk();

        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('Ghế &lt;script&gt;alert(1)&lt;/script&gt;', false);

        $html = $this->patchJson('/gio-hang/'.$this->lineIds()[0], ['quantity' => 2])->json('html');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_loading_the_cart_takes_a_constant_number_of_queries(): void
    {
        foreach (range(1, 2) as $i) {
            $this->addSale($this->product(1_000_000 * $i));
        }

        DB::enableQueryLog();
        $this->getJson('/gio-hang/tom-tat')->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        foreach (range(3, 8) as $i) {
            $this->addSale($this->product(1_000_000 * $i));
        }
        $this->addRental($this->plan(), 2);

        DB::flushQueryLog();
        $this->getJson('/gio-hang/tom-tat')->assertOk()->assertJsonPath('count', 9);
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual($few + 1, $many, 'one more query for the rental plans, none per line');
        $this->assertLessThanOrEqual(8, $many);
    }
}
