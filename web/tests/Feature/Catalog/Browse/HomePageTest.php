<?php

namespace Tests\Feature\Catalog\Browse;

use App\Enums\BannerPlacement;
use App\Enums\Region;
use App\Models\Banner;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Post;
use App\Models\Product;
use App\Models\RentalPlan;
use App\Models\Store;
use App\Services\Catalog\HomePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private function seedStore(): array
    {
        $massage = Category::factory()->featured()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage', 'sort_order' => 1]);
        $child = Category::factory()->childOf($massage)->create(['slug' => 'ghe-cao-cap']);
        $treadmill = Category::factory()->featured()->create(['name' => 'Máy chạy bộ', 'slug' => 'may-chay-bo', 'sort_order' => 2]);
        $sauna = Category::factory()->create(['name' => 'Phòng xông hơi', 'slug' => 'phong-xong-hoi', 'sort_order' => 3]);
        $forklift = Category::factory()->industrial()->featured()->create([
            'name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien', 'rental_name' => 'Thuê xe nâng điện', 'sort_order' => 4,
        ]);

        Product::factory()->count(6)->withImages(1)->create(['category_id' => $massage->id]);
        Product::factory()->count(5)->withImages(1)->create(['category_id' => $child->id]);
        Product::factory()->count(3)->create(['category_id' => $treadmill->id]);
        Product::factory()->count(2)->create(['category_id' => $sauna->id]);
        Product::factory()->inactive()->create(['category_id' => $treadmill->id, 'name' => 'Máy ẩn không hiện']);

        $daily = Product::factory()->create(['category_id' => $forklift->id, 'allows_rental' => true]);
        RentalPlan::factory()->daily()->for($daily)->create(['price_per_unit' => 350_000]);
        $monthly = Product::factory()->create(['category_id' => $forklift->id, 'allows_rental' => true]);
        RentalPlan::factory()->monthly()->for($monthly)->create(['price_per_unit' => 6_500_000]);
        RentalPlan::factory()->monthly()->for($monthly)->create(['price_per_unit' => 7_000_000]);

        $sale = FlashSale::factory()->create(['name' => 'Flash Sale cuối tuần', 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);
        $flashProduct = Product::factory()->create(['category_id' => $treadmill->id, 'name' => 'Máy chạy bộ giá sốc', 'price' => 10_000_000]);
        FlashSaleItem::factory()->create(['flash_sale_id' => $sale->id, 'product_id' => $flashProduct->id, 'sale_price' => 7_000_000]);

        Banner::factory()->count(3)->placement(BannerPlacement::HomeHero)->create();
        Store::factory()->count(2)->inRegion(Region::North)->create();
        Store::factory()->dealer()->inRegion(Region::South)->create();
        Post::factory()->count(7)->published()->create();

        return compact('massage', 'treadmill', 'forklift');
    }

    public function test_home_renders_every_block_with_real_figures(): void
    {
        $this->seedStore();

        $response = $this->get('/')->assertOk();
        $html = (string) $response->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $response->assertSee('Sức khỏe &amp; thể thao', false)
            ->assertSee('Thiết bị công nghiệp')
            ->assertSee('Flash Sale')
            ->assertSee('countdown(', false)
            ->assertSee('Thuê xe nâng điện')
            ->assertSee('6.500.000đ')        // monthly plan wins over the cheaper daily one
            ->assertSee('/tháng', false)
            ->assertSee('/bao-gia?need=rent&amp;category=xe-nang-dien', false)
            ->assertSee('Hệ thống 3 showroom &amp; đại lý', false)
            ->assertSee('Để lại số điện thoại, Toshiko gọi lại ngay')
            ->assertSee('name="website"', false)
            ->assertDontSee('Máy ẩn không hiện');

        // Rails: featured roots only, each with a "see all" link; children's products count for the root.
        $response->assertSee('href="/ghe-massage"', false)->assertSee('href="/may-chay-bo"', false);
        $this->assertSame(6, substr_count($html, 'href="/tin-tuc/'), 'six latest posts');

        // Hero: first slide eager + high priority, the others lazy.
        $this->assertSame(1, preg_match_all('/fetchpriority="high"/', $html) >= 1 ? 1 : 0);
        $this->assertStringContainsString('data-slide="2"', $html);
    }

    public function test_rails_are_capped_and_ranked_featured_first(): void
    {
        ['massage' => $massage] = $this->seedStore();
        $star = Product::factory()->featured()->create(['category_id' => $massage->id, 'name' => 'Ghế ngôi sao']);

        $data = app(HomePage::class)->data();
        $rail = collect($data['rails'])->first(fn ($rail) => $rail['category']->is($massage));

        $this->assertCount(HomePage::RAIL_SIZE, $rail['products']);
        $this->assertTrue($rail['products']->first()->is($star));
        $this->assertSame(['ghe-massage', 'may-chay-bo', 'xe-nang-dien'], collect($data['rails'])->map(fn ($rail) => $rail['category']->slug)->all());
        $this->assertSame(3, $data['stores']['total']);
    }

    public function test_home_without_flash_sale_or_content_still_renders(): void
    {
        Category::factory()->create();

        $this->get('/')->assertOk()->assertDontSee('flash-title', false);
    }

    public function test_home_stays_within_the_query_budget(): void
    {
        $this->seedStore();
        cache()->flush();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // HomePage itself: 12 queries; the layout adds settings + navigation on a cold cache, the session a few.
        $this->assertLessThanOrEqual(18, count($queries), implode("\n", array_column($queries, 'query')));

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(HomePage::class)->data();
        $own = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(13, $own);
    }
}
