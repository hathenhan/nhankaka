<?php

namespace Tests\Feature\Design;

use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\RentalPlan;
use App\Services\Catalog\PriceQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductCardTest extends TestCase
{
    use RefreshDatabase;

    private function card(Product $product, string $attributes = ''): string
    {
        $product = Product::query()->withCardData()->findOrFail($product->getKey());

        return Blade::render('<x-product.card :product="$product" '.$attributes.' />', ['product' => $product]);
    }

    private function chair(array $attributes = [], array $states = []): Product
    {
        $category = Category::query()->where('slug', 'ghe-massage')->first()
            ?? Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);

        $factory = Product::factory()->for($category);

        foreach ($states as $state) {
            $factory = $factory->{$state}();
        }

        return $factory->create($attributes + ['name' => 'Ghế massage Toshiko T90', 'slug' => 'ghe-massage-toshiko-t90', 'price' => 27_990_000]);
    }

    public function test_a_sale_card_shows_image_badges_chips_price_and_rating(): void
    {
        $product = $this->chair([
            'list_price' => 39_990_000,
            'highlights' => ['Con lăn 4D', 'Nhiệt hồng ngoại', 'Scan Body AI', 'Chip thứ tư'],
            'rating_avg' => 4.8,
            'rating_count' => 61,
            'sold_count' => 900,
            'is_hot_sale' => true,
        ], ['withInstallment']);
        ProductImage::factory()->primary()->for($product)->create(['path' => 'products/t90/1.jpg']);

        $html = $this->card($product);

        // One real link makes the whole card clickable.
        $this->assertSame(1, substr_count($html, '<a '));
        $this->assertStringContainsString('href="/ghe-massage/ghe-massage-toshiko-t90"', $html);
        $this->assertStringContainsString('<a href="/ghe-massage/ghe-massage-toshiko-t90" class="p-card-link">', $html);
        $this->assertStringContainsString('<h3', $html);
        // The stretched link and the two-line clamp come from the component class in app.css.
        $this->assertMatchesRegularExpression("/\\.p-card-link \\{\\s*@apply line-clamp-2 outline-none after:absolute after:inset-0 after:content-\\[''\\]/", (string) file_get_contents(resource_path('css/app.css')));

        // Image: square, through /img with srcset, lazy.
        $this->assertStringContainsString('src="/img/480/products/t90/1.jpg"', $html);
        $this->assertStringContainsString('srcset="', $html);
        $this->assertStringContainsString('width="480"', $html);
        $this->assertStringContainsString('height="480"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('alt="Ghế massage Toshiko T90"', $html);

        // Badges.
        $this->assertStringContainsString('-30%', $html);
        $this->assertStringContainsString('Trả góp 0%', $html);
        $this->assertStringContainsString('Hot Sale', $html);
        $this->assertStringNotContainsString('Cho thuê', $html);

        // At most three highlight chips.
        $this->assertStringContainsString('Scan Body AI', $html);
        $this->assertStringNotContainsString('Chip thứ tư', $html);

        // Price block and rating (rating wins over the sold count).
        $this->assertStringContainsString('27.990.000đ', $html);
        $this->assertStringContainsString('<del', $html);
        $this->assertStringContainsString('39.990.000đ', $html);
        $this->assertStringContainsString('4,8', $html);
        $this->assertStringContainsString('(61', $html);
        $this->assertStringNotContainsString('Đã bán', $html);

        // Compare button.
        $this->assertStringContainsString('data-compare-id="'.$product->id.'"', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
        $this->assertStringContainsString('aria-label="So sánh Ghế massage Toshiko T90"', $html);
    }

    public function test_without_reviews_the_sold_count_is_shown_and_without_both_nothing(): void
    {
        $sold = $this->card($this->chair(['sold_count' => 1240]));

        $this->assertStringContainsString('Đã bán 1,2k', $sold);
        $this->assertStringNotContainsString('trên 5 sao', $sold);

        $plain = $this->card(Product::factory()->create(['sold_count' => 0, 'rating_count' => 0]));

        $this->assertStringNotContainsString('Đã bán', $plain);
        $this->assertStringNotContainsString('trên 5 sao', $plain);
        $this->assertStringNotContainsString('<del', $plain);
        $this->assertStringNotContainsString('%</span>', $plain);
    }

    public function test_a_flash_sale_price_comes_from_the_pricing_service(): void
    {
        $product = $this->chair(['list_price' => null]);
        FlashSaleItem::factory()->for(FlashSale::factory())->for($product)->create(['sale_price' => 19_990_000]);

        $html = $this->card($product);

        $this->assertStringContainsString('19.990.000đ', $html);
        $this->assertStringContainsString('27.990.000đ</del>', $html);
        $this->assertStringContainsString('-28%', $html);
        $this->assertStringContainsString('Flash sale', $html);
    }

    public function test_a_price_on_request_product_shows_the_quote_call(): void
    {
        $html = $this->card($this->chair([], ['onRequest']));

        $this->assertStringContainsString('Liên hệ báo giá', $html);
        $this->assertStringNotContainsString('0đ', $html);
        $this->assertStringNotContainsString('<del', $html);
    }

    public function test_a_demo_product_is_marked_as_a_sample(): void
    {
        $this->assertStringContainsString('Sản phẩm mẫu', $this->card($this->chair(['is_demo' => true])));
        $this->assertStringNotContainsString('Sản phẩm mẫu', $this->card($this->chair(['is_demo' => false, 'slug' => 'ghe-that'])));
    }

    public function test_a_product_without_image_uses_the_placeholder(): void
    {
        $html = $this->card($this->chair());

        $this->assertStringContainsString('src="/images/placeholder.svg"', $html);
        $this->assertStringNotContainsString('srcset', $html);
    }

    public function test_rental_mode_shows_the_cheapest_plan_and_links_to_the_rental_page(): void
    {
        $category = Category::factory()->industrial()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);
        $product = Product::factory()->for($category)->create([
            'name' => 'Xe nâng điện FB20',
            'slug' => 'xe-nang-dien-fb20',
            'price' => 385_000_000,
            'list_price' => 400_000_000,
            'allows_rental' => true,
            'installment_available' => true,
            'highlights' => ['Tải trọng 2 tấn'],
        ]);
        RentalPlan::factory()->monthly()->for($product)->create(['price_per_unit' => 14_500_000, 'min_duration' => 3]);
        RentalPlan::factory()->monthly()->for($product)->create(['price_per_unit' => 12_000_000, 'min_duration' => 6]);
        RentalPlan::factory()->monthly()->inactive()->for($product)->create(['price_per_unit' => 1_000_000]);

        $rental = $this->card($product, 'mode="rental"');

        $this->assertStringContainsString('href="/thue-xe-nang-dien/xe-nang-dien-fb20"', $rental);
        $this->assertStringContainsString('Thuê từ', $rental);
        $this->assertStringContainsString('12.000.000đ', $rental);
        $this->assertStringContainsString('/tháng', $rental);
        $this->assertStringContainsString('Tối thiểu 6 tháng', $rental);
        $this->assertStringContainsString('Cho thuê', $rental);
        $this->assertStringNotContainsString('385.000.000đ', $rental);
        $this->assertStringNotContainsString('Trả góp 0%', $rental);

        // The same product in a sale listing: sale URL and price, with the rental badge.
        $sale = $this->card($product);

        $this->assertStringContainsString('href="/xe-nang-dien/xe-nang-dien-fb20"', $sale);
        $this->assertStringContainsString('385.000.000đ', $sale);
        $this->assertStringContainsString('Trả góp 0%', $sale);
        $this->assertStringContainsString('Cho thuê', $sale);
        $this->assertStringNotContainsString('Thuê từ', $sale);
    }

    public function test_a_grid_of_cards_runs_no_query_beyond_with_card_data(): void
    {
        $category = Category::factory()->industrial()->create(['name' => 'Máy làm đá', 'slug' => 'may-lam-da', 'rental_slug' => 'thue-may-lam-da']);
        $child = Category::factory()->childOf($category)->create(['name' => 'Máy làm đá viên', 'slug' => 'may-lam-da-vien']);

        Product::factory()->count(3)->for($child)->discounted()->withImages(2)->create();
        Product::factory()->count(2)->for($category)->rentable()->create();
        $flash = Product::factory()->for($category)->create(['price' => 9_000_000]);
        FlashSaleItem::factory()->for(FlashSale::factory())->for($flash)->create(['sale_price' => 7_000_000]);
        Product::factory()->for($category)->onRequest()->create();

        $products = Product::query()->withCardData()->orderBy('id')->get();
        $this->assertCount(7, $products);

        DB::enableQueryLog();

        $sale = Blade::render('<x-product.grid :products="$products" :eager="2" />', ['products' => $products]);
        $rental = Blade::render('<x-product.grid :products="$products" mode="rental" cols="3" />', ['products' => $products]);

        $this->assertSame([], array_column(DB::getQueryLog(), 'query'), 'Cards must render from the eager-loaded relations only.');

        $this->assertSame(7, substr_count($sale, '<article'));
        $this->assertSame(2, substr_count($sale, 'loading="eager"'));
        $this->assertSame(1, substr_count($sale, 'fetchpriority="high"'));
        $this->assertSame(5, substr_count($sale, 'loading="lazy"'));
        $this->assertStringContainsString('grid-cols-2', $sale);
        $this->assertStringContainsString('lg:grid-cols-4', $sale);
        $this->assertStringContainsString('lg:grid-cols-3', $rental);
        $this->assertSame(2, substr_count($rental, 'Thuê từ'));
    }

    public function test_price_accepts_a_quote_or_a_product(): void
    {
        $quote = new PriceQuote(price: 21_990_000, listPrice: 27_990_000, discountPercent: 21);

        $fromQuote = Blade::render('<x-product.price :quote="$quote" size="lg" discount />', ['quote' => $quote]);

        $this->assertStringContainsString('21.990.000đ', $fromQuote);
        $this->assertStringContainsString('27.990.000đ</del>', $fromQuote);
        $this->assertStringContainsString('-21%', $fromQuote);
        // Sale colour from the component class (resources/css/app.css), the size utility on the element.
        $this->assertStringContainsString('<span class="p-price-now text-2xl sm:text-[1.75rem]">21.990.000đ</span>', $fromQuote);
        $this->assertMatchesRegularExpression('/\.p-price-now \{\s*@apply font-display font-bold tracking-tight text-sale;/', (string) file_get_contents(resource_path('css/app.css')));

        $product = Product::query()->withCardData()->findOrFail($this->chair(['list_price' => 30_000_000])->id);
        $fromProduct = Blade::render('<x-product.price :product="$product" />', ['product' => $product]);

        $this->assertStringContainsString('27.990.000đ', $fromProduct);
        $this->assertStringContainsString('30.000.000đ</del>', $fromProduct);
        $this->assertStringNotContainsString('-6%', $fromProduct, 'The discount badge is opt-in.');

        $onRequest = Blade::render('<x-product.price :quote="$quote" />', ['quote' => PriceQuote::onRequest()]);

        $this->assertStringContainsString('Liên hệ báo giá', $onRequest);
        $this->assertStringNotContainsString('đ</span>', $onRequest);
    }

    public function test_names_and_highlights_are_escaped(): void
    {
        $html = $this->card($this->chair(['name' => 'Ghế <b>T90</b> "Pro"', 'highlights' => ['<i>4D</i>']]));

        $this->assertStringNotContainsString('<b>T90</b>', $html);
        $this->assertStringContainsString('Ghế &lt;b&gt;T90&lt;/b&gt; &quot;Pro&quot;', $html);
        $this->assertStringContainsString('&lt;i&gt;4D&lt;/i&gt;', $html);
    }
}
