<?php

namespace Tests\Feature\Models;

use App\Enums\LeadType;
use App\Enums\QuoteNeed;
use App\Events\OrderPlaced;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Models\RentalContract;
use App\Models\Store;
use Illuminate\Support\Facades\Event;

/**
 * Columns a row cannot exist without are filled by save() itself, not by model
 * events, so they are also there when events are faked or muted.
 */
class SaveHooksTest extends ModelTestCase
{
    public function test_essential_columns_are_filled_while_every_event_is_faked(): void
    {
        Event::fake();

        $category = Category::create(['name' => 'Xe nâng điện']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Xe nâng điện đứng lái 1,5 tấn', 'sku' => 'FL-15']);
        $order = Order::create(['payment_method' => 'cod', 'customer_name' => 'Nguyễn Văn An', 'customer_phone' => '0981580000', 'fbclid' => str_repeat('f', 600)]);
        $quote = QuoteRequest::create(['customer_name' => 'Trần Thị Bình', 'phone' => '0912345678', 'need' => QuoteNeed::Rent, 'gclid' => str_repeat('g', 600)]);
        $lead = Lead::create(['type' => LeadType::Callback, 'phone' => '0912345678', 'utm_term' => str_repeat('t', 600)]);
        $contract = RentalContract::factory()->create();

        $this->assertSame('xe-nang-dien', $category->slug);
        $this->assertSame('xe-nang-dien-dung-lai-15-tan', $product->slug);
        $this->assertSame('xe nang dien dung lai 1,5 tan fl-15', $product->search_text);
        $this->assertMatchesRegularExpression('/^DH\d{6}-[A-Z2-9]{5}$/', $order->code);
        $this->assertSame(40, strlen($order->access_token));
        $this->assertNotNull($order->placed_at);
        $this->assertSame(255, strlen($order->fresh()->fbclid));
        $this->assertMatchesRegularExpression('/^BG-\d{6}-[A-Z2-9]{5}$/', $quote->code);
        $this->assertSame(255, strlen($quote->fresh()->gclid));
        $this->assertSame(255, strlen($lead->fresh()->utm_term));
        $this->assertMatchesRegularExpression('/^HD-\d{6}-[A-Z2-9]{5}$/', $contract->code);

        $this->assertSame('toshiko-care', Brand::create(['name' => 'Toshiko Care'])->slug);
        $this->assertSame('tin-khuyen-mai', PostCategory::create(['name' => 'Tin khuyến mãi'])->slug);
        $this->assertSame('5-loi-ich-cua-xong-hoi', Post::create(['title' => '5 lợi ích của xông hơi', 'content' => '<p>…</p>'])->slug);
        $this->assertSame('chinh-sach-doi-tra', Page::create(['title' => 'Chính sách đổi trả', 'content' => '<p>…</p>'])->slug);
        $this->assertSame('showroom-toshiko-da-nang', Store::factory()->create(['name' => 'Showroom Toshiko Đà Nẵng', 'slug' => null])->slug);

        // Application events can still be asserted alongside.
        OrderPlaced::dispatch($order);
        Event::assertDispatched(OrderPlaced::class);
    }

    public function test_essential_columns_are_filled_when_saving_quietly(): void
    {
        $category = Category::factory()->create();

        $product = new Product(['category_id' => $category->id, 'name' => 'Máy làm đá viên 200kg/ngày']);
        $product->saveQuietly();

        $order = new Order(['payment_method' => 'cod', 'customer_name' => 'Lê Hoài Nam', 'customer_phone' => '0356789012']);
        $order->saveQuietly();

        $this->assertSame('may-lam-da-vien-200kgngay', $product->fresh()->slug);
        $this->assertSame('may lam da vien 200kg/ngay', $product->fresh()->search_text);
        $this->assertNotEmpty($order->fresh()->code);
        $this->assertNotEmpty($order->fresh()->access_token);
    }

    public function test_code_and_token_are_only_minted_for_new_rows(): void
    {
        $order = Order::factory()->create();
        $code = $order->code;
        $token = $order->access_token;
        $placedAt = $order->placed_at->copy();

        $this->travel(3)->days();
        $order->update(['note' => 'Gọi trước khi giao']);
        Order::query()->findOrFail($order->id)->update(['note' => 'Giao buổi sáng']);

        $fresh = $order->fresh();
        $this->assertSame($code, $fresh->code);
        $this->assertSame($token, $fresh->access_token);
        $this->assertTrue($placedAt->equalTo($fresh->placed_at));
    }

    public function test_saving_a_partially_selected_model_does_not_rebuild_what_was_not_loaded(): void
    {
        $product = Product::factory()->create(['name' => 'Ghế massage Toshiko T90', 'sku' => 'TSK-T90', 'model' => 'T90']);

        $partial = Product::query()->select(['id', 'view_count'])->findOrFail($product->id);
        $partial->view_count = 7;
        $partial->save();

        $fresh = $product->fresh();
        $this->assertSame(7, $fresh->view_count);
        $this->assertSame($product->slug, $fresh->slug);
        $this->assertSame('ghe massage toshiko t90 tsk-t90 t90', $fresh->search_text);

        $order = Order::factory()->create();
        $partialOrder = Order::query()->select(['id', 'note'])->findOrFail($order->id);
        $partialOrder->note = 'Ghi chú';
        $partialOrder->save();

        $this->assertSame($order->code, $order->fresh()->code);
        $this->assertSame('Ghi chú', $order->fresh()->note);
    }
}
