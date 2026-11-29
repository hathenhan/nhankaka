<?php

namespace Tests\Feature\B2b;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\RentalPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatteryFinderTest extends TestCase
{
    use RefreshDatabase;

    private Category $root;

    private Product $forklift24;

    private Product $forklift48;

    private Product $lith24;

    private Product $lead48;

    private Product $lith48Big;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = Category::factory()->industrial()->withRental()->create(['name' => 'Pin xe nâng', 'slug' => 'pin-xe-nang']);
        $child = Category::factory()->industrial()->childOf($this->root)->create(['name' => 'Pin lithium', 'slug' => 'pin-lithium']);
        $forkRoot = Category::factory()->industrial()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien']);

        $this->forklift24 = Product::factory()->create(['category_id' => $forkRoot->id, 'name' => 'Stacker ST10', 'slug' => 'stacker-st10']);
        $this->forklift48 = Product::factory()->create(['category_id' => $forkRoot->id, 'name' => 'Reach RT16', 'slug' => 'reach-rt16']);

        $this->lith24 = $this->battery($child, 'Pin lithium 24V 100Ah', 24, 100, 'LiFePO4', 18_500_000);
        $this->lead48 = $this->battery($this->root, 'Ắc quy 48V 500Ah', 48, 500, 'Axit-chì', 68_000_000);
        $this->lith48Big = $this->battery($child, 'Pin lithium 48V 450Ah', 48, 450, 'LiFePO4', 142_000_000);

        $this->lith24->compatibleProducts()->attach($this->forklift24);
        $this->lead48->compatibleProducts()->attach($this->forklift48);
        $this->lith48Big->compatibleProducts()->attach($this->forklift48);

        RentalPlan::factory()->monthly()->create(['product_id' => $this->lith24->id, 'price_per_unit' => 520_000]);
    }

    private function battery(Category $category, string $name, int $volt, int $ah, string $tech, int $price): Product
    {
        $product = Product::factory()->create(['category_id' => $category->id, 'name' => $name, 'price' => $price]);

        foreach ([['Công nghệ', $tech], ['Điện áp danh định', $volt.'V'], ['Dung lượng', $ah.' Ah']] as $i => [$label, $value]) {
            ProductSpec::factory()->create(['product_id' => $product->id, 'label' => $label, 'value' => $value, 'sort_order' => $i]);
        }

        return $product;
    }

    public function test_base_page_lists_all_batteries_and_is_indexable(): void
    {
        $response = $this->get('/chon-pin-xe-nang')->assertOk();
        $html = $response->getContent();

        $response->assertSee('Pin lithium 24V 100Ah')->assertSee('Ắc quy 48V 500Ah')->assertSee('Pin lithium 48V 450Ah')
            ->assertSee('Thuê từ 520.000đ/tháng')
            ->assertSee('18.500.000đ');
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/chon-pin-xe-nang').'"', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('FAQPage', $html);
        $this->assertStringContainsString('BreadcrumbList', $html);
    }

    public function test_filter_by_voltage_is_noindex_with_canonical_to_base(): void
    {
        $response = $this->get('/chon-pin-xe-nang?dien-ap=48')->assertOk();
        $html = $response->getContent();

        $response->assertSee('Ắc quy 48V 500Ah')->assertSee('Pin lithium 48V 450Ah')->assertDontSee('Pin lithium 24V 100Ah');
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/chon-pin-xe-nang').'"', $html);
    }

    public function test_filter_by_capacity_range_and_technology(): void
    {
        $this->get('/chon-pin-xe-nang?dung-luong=301-500')->assertSee('Pin lithium 48V 450Ah')->assertSee('Ắc quy 48V 500Ah')->assertDontSee('Pin lithium 24V 100Ah');
        $this->get('/chon-pin-xe-nang?dung-luong=duoi-150')->assertSee('Pin lithium 24V 100Ah')->assertDontSee('Pin lithium 48V 450Ah');
        $this->get('/chon-pin-xe-nang?cong-nghe=axit-chi')->assertSee('Ắc quy 48V 500Ah')->assertDontSee('Pin lithium 48V 450Ah');
        $this->get('/chon-pin-xe-nang?dien-ap=48&cong-nghe=lithium&dung-luong=301-500')->assertSee('Pin lithium 48V 450Ah')->assertDontSee('Ắc quy 48V 500Ah');
    }

    public function test_forklift_model_lists_compatible_batteries_only(): void
    {
        $this->get('/chon-pin-xe-nang?xe=stacker-st10')
            ->assertSee('Pin tương thích với Stacker ST10')
            ->assertSee('Pin lithium 24V 100Ah')
            ->assertDontSee('Ắc quy 48V 500Ah');

        $this->get('/chon-pin-xe-nang?xe=reach-rt16')
            ->assertSee('Pin lithium 48V 450Ah')->assertSee('Ắc quy 48V 500Ah')->assertDontSee('Pin lithium 24V 100Ah');
    }

    public function test_forklift_combined_with_incompatible_filter_gives_empty_state_with_quote_cta(): void
    {
        $this->get('/chon-pin-xe-nang?xe=stacker-st10&dien-ap=48')
            ->assertSee('Chưa có pin khớp bộ lọc này')
            ->assertSee('/bao-gia?need=battery_buy', false);
    }

    public function test_unknown_values_are_ignored_but_page_is_still_noindex(): void
    {
        $response = $this->get('/chon-pin-xe-nang?dien-ap=999&xe=khong-co&dung-luong=abc&cong-nghe=x')->assertOk();

        $response->assertSee('Pin lithium 24V 100Ah')->assertSee('Ắc quy 48V 500Ah');
        $this->assertStringContainsString('noindex', $response->getContent());
    }

    public function test_inactive_batteries_and_incompatible_forklifts_are_hidden(): void
    {
        $this->lith24->update(['is_active' => false]);
        $this->forklift24->update(['is_active' => false]);

        $this->get('/chon-pin-xe-nang')->assertDontSee('Pin lithium 24V 100Ah')->assertDontSee('stacker-st10', false);
    }

    public function test_quote_links_carry_the_product_slug(): void
    {
        $this->get('/chon-pin-xe-nang')->assertSee('/bao-gia?product='.$this->lith24->slug.'&amp;need=battery_buy', false);
    }

    public function test_page_without_battery_category_still_renders(): void
    {
        Category::query()->where('slug', 'pin-xe-nang')->update(['is_active' => false]);

        $this->get('/chon-pin-xe-nang')->assertOk()->assertSee('Chưa có pin khớp bộ lọc này');
    }
}
