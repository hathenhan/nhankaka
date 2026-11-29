<?php

namespace Tests\Feature\Catalog\Browse;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private Category $treadmills;

    protected function setUp(): void
    {
        parent::setUp();

        $this->treadmills = Category::factory()->create(['name' => 'Máy chạy bộ', 'slug' => 'may-chay-bo']);
        Category::factory()->childOf($this->treadmills)->create(['name' => 'Máy chạy bộ gấp gọn', 'slug' => 'may-chay-bo-gap-gon']);
        $chairs = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);

        Product::factory()->create(['category_id' => $this->treadmills->id, 'name' => 'Máy chạy bộ Toshiko GenZ', 'sold_count' => 50]);
        Product::factory()->create(['category_id' => $this->treadmills->id, 'name' => 'Máy chạy bộ đa năng Run Lite', 'sold_count' => 10]);
        Product::factory()->inactive()->create(['category_id' => $this->treadmills->id, 'name' => 'Máy chạy bộ ẩn']);
        Product::factory()->create(['category_id' => $chairs->id, 'name' => 'Ghế massage Toshiko T90', 'model' => 'T90']);
    }

    public function test_search_is_accent_insensitive_and_noindex(): void
    {
        foreach (['may chay bo', 'máy chạy bộ', '  MÁY   chạy bộ  '] as $q) {
            $response = $this->get('/search?q='.urlencode($q))->assertOk();

            $response->assertSee('Máy chạy bộ Toshiko GenZ')
                ->assertSee('Máy chạy bộ đa năng Run Lite')
                ->assertDontSee('Máy chạy bộ ẩn')
                ->assertDontSee('Ghế massage Toshiko T90')
                ->assertSee('content="noindex, follow"', false);
        }
    }

    public function test_matching_categories_come_first_as_chips(): void
    {
        $html = (string) $this->get('/search?q=may+chay+bo')->assertOk()->getContent();

        $chips = strpos($html, 'Danh mục phù hợp');
        $grid = strpos($html, 'id="san-pham"');
        $this->assertNotFalse($chips);
        $this->assertLessThan($grid, $chips);
        $this->assertStringContainsString('href="/may-chay-bo"', $html);
        $this->assertStringContainsString('href="/may-chay-bo/may-chay-bo-gap-gon"', $html);
    }

    public function test_search_by_model_and_sort(): void
    {
        $this->get('/search?q=t90')->assertOk()->assertSee('Ghế massage Toshiko T90');

        $html = (string) $this->get('/search?q=may+chay+bo&sort=ban-chay')->getContent();
        $this->assertLessThan(strpos($html, 'Run Lite'), strpos($html, 'GenZ'));
    }

    public function test_empty_and_unknown_queries_show_helpful_empty_state(): void
    {
        $this->get('/search')->assertOk()->assertSee('Bạn muốn tìm sản phẩm nào?')->assertSee('Danh mục được quan tâm');
        $this->get('/search?q=khongtontai')->assertOk()->assertSee('Không tìm thấy sản phẩm phù hợp')->assertSee('href="/ghe-massage"', false);
        $this->get('/search?q[]=x')->assertOk();
        $this->get('/search?q=may+chay+bo&page=5')->assertNotFound();
    }

    public function test_query_is_trimmed_to_80_characters(): void
    {
        $long = str_repeat('a', 120);

        $this->get('/search?q='.$long)->assertOk()->assertSee('“'.str_repeat('a', 80).'”', false)->assertDontSee(str_repeat('a', 81));
    }

    public function test_suggest_json_shape(): void
    {
        $response = $this->getJson('/search/goi-y?q=may chay')->assertOk();

        $response->assertJsonStructure([
            'query',
            'products' => [['name', 'url', 'image', 'price_text']],
            'categories' => [['name', 'url']],
        ]);
        $this->assertSame('may chay', $response->json('query'));
        $this->assertLessThanOrEqual(6, count($response->json('products')));
        $this->assertLessThanOrEqual(4, count($response->json('categories')));
        $this->assertSame('/may-chay-bo', $response->json('categories.0.url'));
        $this->assertStringEndsWith('đ', $response->json('products.0.price_text'));
        $this->assertStringStartsWith('/may-chay-bo/', $response->json('products.0.url'));

        $this->getJson('/search/goi-y?q=')->assertOk()->assertExactJson(['query' => '', 'products' => [], 'categories' => []]);
    }

    public function test_suggest_is_cached_per_term(): void
    {
        $this->getJson('/search/goi-y?q=genz')->assertOk()->assertJsonCount(1, 'products');

        Product::factory()->create(['category_id' => $this->treadmills->id, 'name' => 'Máy chạy bộ GenZ Plus']);

        $this->getJson('/search/goi-y?q=GENZ')->assertOk()->assertJsonCount(1, 'products');
    }
}
