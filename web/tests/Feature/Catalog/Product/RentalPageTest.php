<?php

namespace Tests\Feature\Catalog\Product;

use App\Models\Product;
use App\Models\RentalPlan;
use App\Services\Rental\RentalCalculator;

class RentalPageTest extends ProductPageTestCase
{
    public function test_the_rental_page_renders_a_rental_first_buy_box(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $product = $this->rentableProduct($root);

        $response = $this->get('/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan');

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $response->assertSee('Cho thuê Xe nâng điện ngồi lái 1,5 tấn</h1>', false);
        $response->assertSee('Thuê theo tháng, bảo trì trọn gói.');
        // Plan table: unit price, minimum duration, deposit, delivery fee or "Báo sau".
        $response->assertSee('Bảng giá thuê');
        $response->assertSee('9.500.000đ');
        $response->assertSee('650.000đ');
        $response->assertSee('3 tháng');
        $response->assertSee('30.000.000đ/thiết bị', false);
        $response->assertSee('Báo sau');
        $response->assertSee('1.500.000đ');
        // Calculator and form per §12.
        $response->assertSee('rentalCalc(', false);
        $response->assertSee('name="mode" value="rental"', false);
        $response->assertSee('name="rental_plan_id"', false);
        $response->assertSee('name="rental_duration"', false);
        $response->assertSee('name="rental_start_date"', false);
        $response->assertSee('Đặt thuê ngay');
        $response->assertSee('href="/bao-gia?need=rent&amp;product=xe-nang-dien-ngoi-lai-1-5-tan"', false);
        $response->assertSee('Tổng thanh toán khi nhận máy');
        // Back to the purchase page, rental terms, policy link.
        $response->assertSee('href="/xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan"', false);
        $response->assertSee('Điều kiện thuê');
        $response->assertSee('href="/chinh-sach-cho-thue"', false);
        $response->assertSee('Ký hợp đồng thuê và đặt cọc khi nhận thiết bị');
        // Breadcrumb goes through the rental landing.
        $response->assertSee('href="/thue-xe-nang-dien"', false);
        // Self-canonical.
        $response->assertSee('<link rel="canonical" href="'.url('/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan').'">', false);
        $response->assertSee('<title>Cho thuê Xe nâng điện ngồi lái 1,5 tấn', false);
        $this->assertNotNull($product);
    }

    public function test_the_server_rendered_amounts_follow_the_rental_calculator(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $product = $this->rentableProduct($root);
        $plan = $product->activeRentalPlans()->first();
        $quote = app(RentalCalculator::class)->quote($plan, 3, 1, now()->addDay());

        $response = $this->get('/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan');

        // 9.500.000 × 3 = 28.500.000 fee, first month 9.500.000, deposit 30.000.000, total 39.500.000.
        $this->assertSame(28_500_000, $quote->feeTotal);
        $response->assertSee('28.500.000đ');
        $response->assertSee('39.500.000đ');
        $response->assertSee($quote->endDate->format('d/m/Y'));
    }

    public function test_the_product_rental_terms_replace_the_default_block(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $this->rentableProduct($root, ['rental_terms' => '<p>Điều khoản riêng của xe nâng này.</p>']);

        $response = $this->get('/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan');

        $response->assertSee('<p>Điều khoản riêng của xe nâng này.</p>', false);
        $response->assertDontSee('Ký hợp đồng thuê và đặt cọc khi nhận thiết bị');
    }

    public function test_rental_meta_fields_override_the_defaults(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $this->rentableProduct($root, ['rental_meta_title' => 'Thuê xe nâng 1,5 tấn giá rẻ']);

        $this->get('/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan')->assertSee('<title>Thuê xe nâng 1,5 tấn giá rẻ', false);
    }

    public function test_a_product_that_is_not_rentable_is_redirected_to_its_sale_page(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        Product::factory()->create(['category_id' => $root->getKey(), 'slug' => 'xe-nang-chi-ban']);
        // Rental switched on but no active plan: not rentable either.
        $product = Product::factory()->create(['category_id' => $root->getKey(), 'slug' => 'xe-nang-het-goi', 'allows_rental' => true]);
        RentalPlan::factory()->inactive()->create(['product_id' => $product->getKey()]);

        $this->get('/thue-xe-nang-dien/xe-nang-chi-ban')->assertStatus(301)->assertRedirect('/xe-nang-dien/xe-nang-chi-ban');
        $this->get('/thue-xe-nang-dien/xe-nang-het-goi')->assertStatus(301)->assertRedirect('/xe-nang-dien/xe-nang-het-goi');
    }

    public function test_a_rental_product_under_another_rental_landing_is_redirected_to_its_rental_url(): void
    {
        $forklifts = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $this->industrialRoot('Máy làm đá', 'may-lam-da', 'thue-may-lam-da');
        $this->rentableProduct($forklifts);

        $this->get('/thue-may-lam-da/xe-nang-dien-ngoi-lai-1-5-tan')
            ->assertStatus(301)
            ->assertRedirect('/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan');
    }

    public function test_a_rental_only_product_shows_the_rental_box_on_its_sale_url_and_canonicalises_to_the_rental_url(): void
    {
        $root = $this->industrialRoot('Máy làm đá', 'may-lam-da', 'thue-may-lam-da');
        $this->rentableProduct($root, ['slug' => 'may-lam-da-chi-thue', 'name' => 'Máy làm đá chỉ cho thuê', 'allows_sale' => false]);

        $response = $this->get('/may-lam-da/may-lam-da-chi-thue');

        $response->assertOk();
        $response->assertSee('Cho thuê Máy làm đá chỉ cho thuê</h1>', false);
        $response->assertSee('Đặt thuê ngay');
        $response->assertDontSee('name="buy_now" value="1">'."\n".'        <input type="hidden" name="mode" value="sale"', false);
        $response->assertDontSee('Muốn mua đứt thiết bị?');
        $response->assertSee('<link rel="canonical" href="'.url('/thue-may-lam-da/may-lam-da-chi-thue').'">', false);
    }
}
