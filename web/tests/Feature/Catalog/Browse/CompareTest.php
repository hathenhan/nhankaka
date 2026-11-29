<?php

namespace Tests\Feature\Catalog\Browse;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompareTest extends TestCase
{
    use RefreshDatabase;

    private Category $chairs;

    private Category $treadmills;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chairs = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        $this->treadmills = Category::factory()->create(['name' => 'Máy chạy bộ', 'slug' => 'may-chay-bo']);
    }

    private function chair(array $attributes = []): Product
    {
        return Product::factory()->create(['category_id' => $this->chairs->id, ...$attributes]);
    }

    public function test_add_up_to_three_products_of_one_root(): void
    {
        [$a, $b, $c, $d] = [$this->chair(), $this->chair(), $this->chair(), $this->chair()];

        $this->postJson('/so-sanh/them', ['product_id' => $a->id])
            ->assertOk()
            ->assertJson(['ok' => true, 'count' => 1, 'ids' => [$a->id], 'replaced' => false]);
        $this->postJson('/so-sanh/them', ['product_id' => $b->id])->assertJson(['count' => 2]);
        $this->postJson('/so-sanh/them', ['product_id' => $b->id])->assertJson(['ok' => true, 'count' => 2]);
        $this->postJson('/so-sanh/them', ['product_id' => $c->id])->assertJson(['count' => 3, 'ids' => [$a->id, $b->id, $c->id]]);

        $this->postJson('/so-sanh/them', ['product_id' => $d->id])
            ->assertOk()
            ->assertJson(['ok' => false, 'count' => 3, 'ids' => [$a->id, $b->id, $c->id]])
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'tối đa 3'));

        $this->getJson('/so-sanh/trang-thai')
            ->assertOk()
            ->assertExactJson(['count' => 3, 'ids' => [$a->id, $b->id, $c->id]])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_product_of_another_root_replaces_the_list(): void
    {
        $child = Category::factory()->childOf($this->chairs)->create();
        $a = $this->chair();
        $sameRoot = Product::factory()->create(['category_id' => $child->id]);
        $treadmill = Product::factory()->create(['category_id' => $this->treadmills->id]);

        $this->postJson('/so-sanh/them', ['product_id' => $a->id]);
        $this->postJson('/so-sanh/them', ['product_id' => $sameRoot->id])->assertJson(['count' => 2, 'replaced' => false]);

        $this->postJson('/so-sanh/them', ['product_id' => $treadmill->id])
            ->assertOk()
            ->assertJson(['ok' => true, 'count' => 1, 'ids' => [$treadmill->id], 'replaced' => true])
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'cùng danh mục'));
    }

    public function test_remove_and_clear(): void
    {
        [$a, $b] = [$this->chair(), $this->chair()];
        $this->postJson('/so-sanh/them', ['product_id' => $a->id]);
        $this->postJson('/so-sanh/them', ['product_id' => $b->id]);

        $this->postJson('/so-sanh/xoa', ['product_id' => $a->id])->assertOk()->assertJson(['ok' => true, 'count' => 1, 'ids' => [$b->id]]);
        $this->postJson('/so-sanh/xoa-tat-ca')->assertOk()->assertJson(['ok' => true, 'count' => 0, 'ids' => []]);
        $this->getJson('/so-sanh/trang-thai')->assertExactJson(['count' => 0, 'ids' => []]);
    }

    public function test_invalid_or_inactive_products_are_rejected(): void
    {
        $hidden = $this->chair(['is_active' => false]);

        $this->postJson('/so-sanh/them', [])->assertStatus(422);
        $this->postJson('/so-sanh/them', ['product_id' => 'abc'])->assertStatus(422);
        $this->postJson('/so-sanh/them', ['product_id' => 999999])->assertStatus(422)->assertJson(['ok' => false]);
        $this->postJson('/so-sanh/them', ['product_id' => $hidden->id])->assertStatus(422)->assertJson(['ok' => false, 'count' => 0]);
    }

    public function test_plain_form_post_redirects_to_the_page(): void
    {
        $a = $this->chair();

        $this->post('/so-sanh/them', ['product_id' => $a->id])->assertRedirect('/so-sanh');
        $this->post('/so-sanh/xoa', ['product_id' => $a->id])->assertRedirect('/so-sanh');
    }

    public function test_compare_page_shows_union_of_specs_and_dims_equal_rows(): void
    {
        $a = $this->chair(['name' => 'Ghế Alpha']);
        $b = $this->chair(['name' => 'Ghế Beta']);
        ProductSpec::factory()->for($a)->create(['label' => 'Con lăn', 'value' => '3D', 'sort_order' => 1]);
        ProductSpec::factory()->for($a)->create(['label' => 'Điện áp', 'value' => '220V', 'sort_order' => 2]);
        ProductSpec::factory()->for($b)->create(['label' => 'Con lăn', 'value' => '4D', 'sort_order' => 1]);
        ProductSpec::factory()->for($b)->create(['label' => 'Điện áp', 'value' => '220V', 'sort_order' => 2]);
        ProductSpec::factory()->for($b)->create(['label' => 'Túi khí', 'value' => '24 túi', 'sort_order' => 3]);

        $this->get('/so-sanh')->assertOk()->assertSee('Chưa có sản phẩm nào để so sánh');

        $this->postJson('/so-sanh/them', ['product_id' => $a->id]);
        $this->postJson('/so-sanh/them', ['product_id' => $b->id]);

        $response = $this->get('/so-sanh')->assertOk();
        $response->assertSee('Ghế Alpha')->assertSee('Ghế Beta')
            ->assertSee('Con lăn')->assertSee('Túi khí')->assertSee('24 túi')
            ->assertSee('content="noindex, follow"', false)
            ->assertSee('Thêm sản phẩm')
            ->assertSee('Bỏ Ghế Alpha khỏi so sánh');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $html = (string) $response->getContent();
        // The "220V" row is identical for both products: hidden by the "differences only" toggle.
        $this->assertMatchesRegularExpression('#<tr\s+x-show="!diff"\s*>\s*<th scope="row"[^>]*>Điện áp</th>#u', $html);
        $this->assertDoesNotMatchRegularExpression('#<tr\s+x-show="!diff"\s*>\s*<th scope="row"[^>]*>Con lăn</th>#u', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }
}
