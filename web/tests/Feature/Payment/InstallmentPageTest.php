<?php

namespace Tests\Feature\Payment;

use App\Enums\InstallmentType;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Events\LeadCreated;
use App\Http\Controllers\Payment\InstallmentController;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\InstallmentPlan;
use App\Models\Lead;
use App\Models\Product;
use Illuminate\Support\Facades\Event;

class InstallmentPageTest extends PaymentTestCase
{
    private function product(array $attributes = []): Product
    {
        $category = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);

        return Product::factory()->withInstallment()->for($category)->create($attributes + [
            'name' => 'Ghế massage Toshiko T90',
            'slug' => 'ghe-massage-toshiko-t90',
            'price' => 27_990_000,
        ]);
    }

    private function cardPlan(array $attributes = []): InstallmentPlan
    {
        return InstallmentPlan::factory()->create($attributes + [
            'provider' => 'Thẻ tín dụng VPBank',
            'type' => InstallmentType::CreditCard,
            'tenor_months' => 6,
            'min_amount' => 3_000_000,
            'sort_order' => 1,
        ]);
    }

    private function financePlan(array $attributes = []): InstallmentPlan
    {
        return InstallmentPlan::factory()->financeCompany()->create($attributes + [
            'provider' => 'HD SAISON',
            'tenor_months' => 12,
            'interest_rate_percent' => 1.5,
            'fee_percent' => 2,
            'min_down_payment_percent' => 20,
            'min_amount' => 3_000_000,
            'max_amount' => 50_000_000,
            'sort_order' => 2,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function request(InstallmentPlan $plan, array $overrides = []): array
    {
        return $overrides + [
            'plan_id' => $plan->getKey(),
            'down_payment_percent' => $plan->min_down_payment_percent,
            'name' => 'Nguyễn Văn An',
            'phone' => '0981 580 000',
            'province_code' => 'ha-noi',
            'note' => 'Gọi sau 18h',
        ];
    }

    // -----------------------------------------------------------------
    // Calculator page
    // -----------------------------------------------------------------

    public function test_the_page_shows_the_plans_and_the_schedule_of_the_first_plan(): void
    {
        $product = $this->product();
        $this->cardPlan();
        $this->financePlan();

        $response = $this->get('/tra-gop/ghe-massage-toshiko-t90');

        $response->assertOk()
            ->assertViewIs('payment.installment.show')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSeeText('Mua trả góp Ghế massage Toshiko T90')
            ->assertSeeText('Thẻ tín dụng VPBank')
            ->assertSeeText('HD SAISON')
            ->assertSeeText('Bảng tính trả góp')
            // 27.990.000 ÷ 6 at 0 %, nothing down.
            ->assertSeeText('4.665.000đ')
            ->assertSeeText('Gửi đăng ký trả góp')
            ->assertSee('action="/tra-gop/ghe-massage-toshiko-t90"', false)
            ->assertSee('name="website"', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));

        $offers = $response->viewData('offers');

        $this->assertSame(['Thẻ tín dụng VPBank', 'HD SAISON'], array_column($offers, 'provider'));
        $this->assertSame(['credit_card' => 'Thẻ tín dụng', 'finance_company' => 'Công ty tài chính'], $response->viewData('types'));
        $this->assertSame($offers[0]['id'], $response->viewData('selectedPlanId'));
        $this->assertSame(0, $response->viewData('selectedPercent'));

        // The numbers handed to the page script are the server's own.
        $this->assertSame([0, 10, 20, 30, 40, 50, 60, 70], array_column($offers[0]['schedules'], 'percent'));
        $this->assertSame(4_665_000, $offers[0]['schedules'][0]['monthly']);
        $this->assertSame('0%', $offers[0]['interest_label']);
        $this->assertSame('Miễn phí', $offers[0]['fee_label']);

        $this->assertSame([20, 30, 40, 50, 60, 70], array_column($offers[1]['schedules'], 'percent'));
        $this->assertSame([
            'percent' => 20,
            'down' => 5_598_000,
            'financed' => 22_392_000,
            'fee' => 447_840,
            'interest' => 4_030_560,
            'monthly' => 2_239_200,
            'total' => 32_468_400,
            'difference' => 4_478_400,
        ], $offers[1]['schedules'][0]);
        $this->assertSame('1,5%/tháng', $offers[1]['interest_label']);
        $this->assertSame('2%', $offers[1]['fee_label']);

        $this->assertSame($product->getKey(), $response->viewData('product')->getKey());
    }

    public function test_the_query_string_preselects_a_plan_and_a_down_payment(): void
    {
        $this->product();
        $this->cardPlan();
        $finance = $this->financePlan();

        $response = $this->get('/tra-gop/ghe-massage-toshiko-t90?plan='.$finance->getKey().'&down=30');

        $response->assertOk();
        $this->assertSame($finance->getKey(), $response->viewData('selectedPlanId'));
        $this->assertSame(30, $response->viewData('selectedPercent'));

        // 30 % down: 19.593.000 financed + 18 % interest + 2 % fee, over 12 months.
        $response->assertSeeText('1.959.300đ');

        // A down payment the plan does not accept falls back to its minimum.
        $response = $this->get('/tra-gop/ghe-massage-toshiko-t90?plan='.$finance->getKey().'&down=5');
        $this->assertSame(20, $response->viewData('selectedPercent'));

        // An unknown plan falls back to the first one.
        $response = $this->get('/tra-gop/ghe-massage-toshiko-t90?plan=999999&down=abc');
        $this->assertSame('Thẻ tín dụng VPBank', collect($response->viewData('offers'))->firstWhere('id', $response->viewData('selectedPlanId'))['provider']);
        $this->assertSame(0, $response->viewData('selectedPercent'));
    }

    public function test_only_active_plans_that_admit_the_price_are_offered(): void
    {
        $this->product(['price' => 12_000_000]);

        $this->cardPlan();
        $this->cardPlan(['provider' => 'Thẻ tín dụng HSBC', 'min_amount' => 15_000_000]);
        $this->cardPlan(['provider' => 'Thẻ tín dụng Sacombank', 'max_amount' => 10_000_000]);
        $this->cardPlan(['provider' => 'Thẻ tín dụng Techcombank', 'is_active' => false]);

        $response = $this->get('/tra-gop/ghe-massage-toshiko-t90');

        $this->assertSame(['Thẻ tín dụng VPBank'], array_column($response->viewData('offers'), 'provider'));
        $response->assertDontSeeText('HSBC')->assertDontSeeText('Sacombank')->assertDontSeeText('Techcombank');
    }

    public function test_the_documents_note_follows_the_price(): void
    {
        $this->product(['price' => 12_990_000]);
        $this->financePlan();

        $this->get('/tra-gop/ghe-massage-toshiko-t90')
            ->assertOk()
            ->assertSeeText('Sổ hộ khẩu hoặc bằng lái xe')
            ->assertDontSeeText('Hoá đơn điện, nước')
            ->assertDontSeeText('Sao kê tài khoản ngân hàng');

        Product::query()->update(['price' => 30_000_000]);

        $this->get('/tra-gop/ghe-massage-toshiko-t90')
            ->assertOk()
            ->assertSeeText('Hoá đơn điện, nước gần nhất đứng tên theo hộ khẩu')
            ->assertSeeText('Bảng lương có dấu công ty')
            ->assertSeeText('Sao kê tài khoản ngân hàng');
    }

    public function test_the_flash_sale_price_is_the_price_that_is_financed(): void
    {
        $product = $this->product();
        $this->cardPlan();

        $sale = FlashSale::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'is_active' => true]);
        FlashSaleItem::factory()->for($sale)->for($product)->create(['sale_price' => 24_000_000, 'quantity_limit' => null, 'sold_count' => 0]);

        $response = $this->get('/tra-gop/ghe-massage-toshiko-t90');

        $this->assertSame(24_000_000, $response->viewData('quote')->price);
        $this->assertSame(4_000_000, $response->viewData('offers')[0]['schedules'][0]['monthly']);
    }

    public function test_without_a_matching_plan_the_page_offers_a_callback_instead(): void
    {
        $this->product();

        $this->get('/tra-gop/ghe-massage-toshiko-t90')
            ->assertOk()
            ->assertSeeText('Chưa có gói trả góp phù hợp trên website')
            ->assertSeeText('Tư vấn trả góp cho tôi')
            ->assertDontSeeText('Gửi đăng ký trả góp');
    }

    public function test_a_product_without_instalment_goes_back_to_its_page(): void
    {
        $this->cardPlan();

        $category = Category::factory()->create(['slug' => 'may-chay-bo']);
        Product::factory()->for($category)->create(['slug' => 'khong-tra-gop', 'installment_available' => false]);
        Product::factory()->for($category)->withInstallment()->onRequest()->create(['slug' => 'gia-lien-he']);
        Product::factory()->for($category)->withInstallment()->create(['slug' => 'khong-ban', 'allows_sale' => false]);

        $this->get('/tra-gop/khong-tra-gop')->assertRedirect('/may-chay-bo/khong-tra-gop');
        $this->get('/tra-gop/gia-lien-he')->assertRedirect('/may-chay-bo/gia-lien-he');
        $this->get('/tra-gop/khong-ban')->assertRedirect('/may-chay-bo/khong-ban');

        $this->post('/tra-gop/khong-tra-gop', ['plan_id' => 1])->assertNotFound();
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_hidden_and_unknown_products_are_not_found(): void
    {
        $category = Category::factory()->create(['slug' => 'ghe-massage']);
        Product::factory()->for($category)->withInstallment()->inactive()->create(['slug' => 'da-an']);

        $this->get('/tra-gop/da-an')->assertNotFound();
        $this->get('/tra-gop/khong-co-san-pham-nay')->assertNotFound();
        $this->post('/tra-gop/da-an', [])->assertNotFound();
    }

    // -----------------------------------------------------------------
    // Request
    // -----------------------------------------------------------------

    public function test_a_request_stores_an_instalment_lead_with_the_offer_and_fires_lead_created(): void
    {
        Event::fake([LeadCreated::class]);

        $product = $this->product();
        $plan = $this->financePlan();

        $response = $this->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['down_payment_percent' => 30]));

        $response->assertRedirect('https://toshiko.test/tra-gop/ghe-massage-toshiko-t90')
            ->assertSessionHasNoErrors()
            ->assertSessionHas(InstallmentController::FLASH_KEY);

        $lead = Lead::query()->sole();

        $this->assertSame(LeadType::Installment, $lead->type);
        $this->assertSame(LeadStatus::New, $lead->status);
        $this->assertSame('Nguyễn Văn An', $lead->name);
        $this->assertSame('0981580000', $lead->phone);
        $this->assertSame($product->getKey(), $lead->product_id);
        $this->assertSame('https://toshiko.test/tra-gop/ghe-massage-toshiko-t90', $lead->page_url);
        $this->assertSame('web', $lead->source);

        $this->assertSame(implode("\n", [
            'Đăng ký trả góp: Ghế massage Toshiko T90 (giá 27.990.000đ)',
            'Hình thức: Công ty tài chính – HD SAISON, kỳ hạn 12 tháng',
            'Trả trước 30%: 8.397.000đ',
            'Số tiền trả góp: 19.593.000đ',
            'Phí chuyển đổi: 391.860đ; lãi: 3.526.740đ',
            'Góp mỗi tháng: 1.959.300đ × 12 tháng',
            'Tổng thanh toán: 31.908.600đ (chênh lệch 3.918.600đ so với giá bán)',
            'Tỉnh / thành phố: Hà Nội',
            'Ghi chú: Gọi sau 18h',
        ]), $lead->message);

        Event::assertDispatchedTimes(LeadCreated::class, 1);
        Event::assertDispatched(LeadCreated::class, static fn (LeadCreated $event): bool => $event->lead->is($lead));

        // Thank-you state on the page the visitor lands on.
        $this->get('/tra-gop/ghe-massage-toshiko-t90')
            ->assertOk()
            ->assertSeeText('Đã nhận đăng ký trả góp')
            ->assertSeeText('HD SAISON, 12 tháng')
            ->assertSeeText('1.959.300đ')
            ->assertSee('data-installment-submitted', false)
            ->assertDontSeeText('Gửi đăng ký trả góp');

        // Shown once.
        $this->get('/tra-gop/ghe-massage-toshiko-t90')->assertDontSeeText('Đã nhận đăng ký trả góp');
    }

    public function test_amounts_sent_by_the_client_are_ignored(): void
    {
        Event::fake([LeadCreated::class]);

        $this->product();
        $plan = $this->cardPlan();

        $this->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, [
            'price' => 1_000,
            'monthly_payment' => 1,
            'down_payment' => 5,
            'total' => 6,
        ]))->assertSessionHasNoErrors();

        $message = Lead::query()->sole()->message;

        $this->assertStringContainsString('(giá 27.990.000đ)', $message);
        $this->assertStringContainsString('Góp mỗi tháng: 4.665.000đ × 6 tháng', $message);
        $this->assertStringContainsString('Tổng thanh toán: 27.990.000đ (chênh lệch 0đ so với giá bán)', $message);
    }

    public function test_a_json_request_gets_a_json_answer(): void
    {
        Event::fake([LeadCreated::class]);

        $this->product();
        $plan = $this->cardPlan();

        $this->postJson('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan))
            ->assertOk()
            ->assertExactJson([
                'ok' => true,
                'message' => 'Toshiko đã nhận đăng ký trả góp của bạn. Nhân viên sẽ gọi lại trong giờ làm việc để hoàn tất hồ sơ.',
            ]);

        $this->assertSame(1, Lead::query()->count());

        $this->postJson('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['phone' => '123']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    public function test_the_plan_must_be_one_that_is_offered_for_the_product(): void
    {
        Event::fake([LeadCreated::class]);

        $this->product();
        $this->cardPlan();

        $inactive = $this->cardPlan(['provider' => 'Thẻ tín dụng HSBC', 'is_active' => false]);
        $tooExpensive = $this->cardPlan(['provider' => 'Thẻ tín dụng Sacombank', 'min_amount' => 40_000_000]);

        foreach ([$inactive->getKey(), $tooExpensive->getKey(), 999_999, 'abc', null] as $planId) {
            $this->from('/tra-gop/ghe-massage-toshiko-t90')
                ->post('/tra-gop/ghe-massage-toshiko-t90', ['plan_id' => $planId] + $this->request($inactive))
                ->assertRedirect('/tra-gop/ghe-massage-toshiko-t90')
                ->assertSessionHasErrors(['plan_id' => 'Vui lòng chọn một gói trả góp đang áp dụng cho sản phẩm.']);
        }

        $this->assertSame(0, Lead::query()->count());
        Event::assertNotDispatched(LeadCreated::class);
    }

    public function test_the_down_payment_must_respect_the_minimum_of_the_plan(): void
    {
        Event::fake([LeadCreated::class]);

        $this->product();
        $plan = $this->financePlan();

        $this->from('/tra-gop/ghe-massage-toshiko-t90')
            ->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['down_payment_percent' => 10]))
            ->assertRedirect('/tra-gop/ghe-massage-toshiko-t90')
            ->assertSessionHasErrors(['down_payment_percent' => 'Mức trả trước phải từ 20% đến 70% giá sản phẩm.']);

        $this->from('/tra-gop/ghe-massage-toshiko-t90')
            ->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['down_payment_percent' => 80]))
            ->assertSessionHasErrors('down_payment_percent');

        $this->from('/tra-gop/ghe-massage-toshiko-t90')
            ->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['down_payment_percent' => '20.5']))
            ->assertSessionHasErrors('down_payment_percent');

        $this->assertSame(0, Lead::query()->count());

        // The page comes back with the visitor's choice and the error.
        $this->from('/tra-gop/ghe-massage-toshiko-t90')
            ->followingRedirects()
            ->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['down_payment_percent' => 10]))
            ->assertOk()
            ->assertSeeText('Mức trả trước phải từ 20% đến 70% giá sản phẩm.')
            ->assertSee('value="Nguyễn Văn An"', false);
    }

    public function test_contact_details_are_validated(): void
    {
        $this->product();
        $plan = $this->cardPlan();

        $this->from('/tra-gop/ghe-massage-toshiko-t90')
            ->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, [
                'name' => '',
                'phone' => '12345',
                'province_code' => 'atlantis',
                'note' => str_repeat('a', 1001),
            ]))
            ->assertSessionHasErrors([
                'name' => 'Vui lòng nhập họ và tên.',
                'phone' => 'Số điện thoại không hợp lệ. Ví dụ: 0981 580 000.',
                'province_code' => 'Vui lòng chọn tỉnh / thành phố.',
                'note',
            ]);

        $this->from('/tra-gop/ghe-massage-toshiko-t90')
            ->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['phone' => '']))
            ->assertSessionHasErrors(['phone' => 'Vui lòng nhập số điện thoại.']);

        $this->assertSame(0, Lead::query()->count());
    }

    public function test_a_filled_honeypot_gets_the_same_answer_but_stores_nothing(): void
    {
        Event::fake([LeadCreated::class]);

        $this->product();
        $plan = $this->cardPlan();

        $this->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan, ['website' => 'https://spam.example']))
            ->assertRedirect('https://toshiko.test/tra-gop/ghe-massage-toshiko-t90')
            ->assertSessionHas(InstallmentController::FLASH_KEY);

        $this->assertSame(0, Lead::query()->count());
        Event::assertNotDispatched(LeadCreated::class);
    }

    public function test_requests_are_throttled_by_the_forms_limiter(): void
    {
        Event::fake([LeadCreated::class]);

        $this->product();
        $plan = $this->cardPlan();

        for ($i = 0; $i < 6; $i++) {
            $this->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan))->assertRedirect();
        }

        $this->post('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan))->assertStatus(429);
        $this->postJson('/tra-gop/ghe-massage-toshiko-t90', $this->request($plan))->assertStatus(429)->assertJson(['ok' => false]);

        $this->assertSame(6, Lead::query()->count());

        // Looking at the calculator is not limited.
        $this->get('/tra-gop/ghe-massage-toshiko-t90')->assertOk();
    }
}
