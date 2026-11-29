<?php

namespace Tests\Feature\Catalog\Product;

use App\Models\Product;
use App\Models\ProductQuestion;
use App\Support\Cache\PageCacheVersion;

class QuestionAndViewTest extends ProductPageTestCase
{
    public function test_a_question_is_stored_unapproved(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->postJson('/san-pham/'.$product->slug.'/hoi-dap', [
            'author_name' => 'Lê Thiên Phước',
            'phone' => '0912345678',
            'content' => 'Ghế có dùng được cho người cao 1m85 không?',
            'website' => '',
        ]);

        $response->assertOk()->assertJson(['ok' => true]);
        $question = ProductQuestion::query()->sole();
        $this->assertFalse($question->is_approved);
        $this->assertFalse($question->is_staff);
        $this->assertNull($question->parent_id);
        $this->get($product->url)->assertDontSee('Ghế có dùng được cho người cao 1m85 không?');
    }

    public function test_a_reply_must_point_to_an_approved_question_of_the_same_product(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        $other = Product::factory()->create();
        $approved = ProductQuestion::factory()->approved()->create(['product_id' => $product->getKey()]);
        $foreign = ProductQuestion::factory()->approved()->create(['product_id' => $other->getKey()]);
        $data = ['author_name' => 'Khách', 'phone' => '0912345678', 'content' => 'Mình cũng muốn hỏi thêm về bảo hành.'];

        $this->postJson('/san-pham/'.$product->slug.'/hoi-dap', $data + ['parent_id' => $foreign->getKey()])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->postJson('/san-pham/'.$product->slug.'/hoi-dap', $data + ['parent_id' => $approved->getKey()])->assertOk();

        $this->assertSame($approved->getKey(), ProductQuestion::query()->latest('id')->first()->parent_id);
    }

    public function test_question_validation_and_honeypot(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $this->postJson('/san-pham/'.$product->slug.'/hoi-dap', ['author_name' => '', 'phone' => 'abc', 'content' => 'ngắn'])
            ->assertStatus(422)->assertJsonValidationErrors(['author_name', 'phone', 'content']);

        $this->postJson('/san-pham/'.$product->slug.'/hoi-dap', [
            'author_name' => 'Bot', 'phone' => '0912345678', 'content' => 'Mua thuốc giá rẻ tại đây nhé', 'website' => 'x',
        ])->assertOk();

        $this->assertSame(0, ProductQuestion::query()->count());
    }

    public function test_the_view_beacon_counts_without_touching_updated_at_or_the_page_cache(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        $this->travel(1)->hours();
        $updatedAt = $product->fresh()->updated_at->toDateTimeString();
        $version = PageCacheVersion::current();

        $this->post('/san-pham/'.$product->slug.'/luot-xem')->assertNoContent();
        $this->postJson('/san-pham/'.$product->slug.'/luot-xem')->assertNoContent();

        $fresh = $product->fresh();
        $this->assertSame(2, $fresh->view_count);
        $this->assertSame($updatedAt, $fresh->updated_at->toDateTimeString());
        $this->assertSame($version, PageCacheVersion::current());
    }

    public function test_the_view_beacon_ignores_inactive_products_and_is_throttled(): void
    {
        $inactive = Product::factory()->inactive()->create();
        $this->post('/san-pham/'.$inactive->slug.'/luot-xem')->assertNoContent();
        $this->assertSame(0, $inactive->fresh()->view_count);

        $product = Product::factory()->create();

        for ($i = 0; $i < 30; $i++) {
            $this->post('/san-pham/'.$product->slug.'/luot-xem');
        }

        $this->post('/san-pham/'.$product->slug.'/luot-xem')->assertStatus(429);
    }
}
