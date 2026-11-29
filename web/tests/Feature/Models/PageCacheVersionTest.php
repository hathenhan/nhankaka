<?php

namespace Tests\Feature\Models;

use App\Enums\OrderStatus;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\Payment;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\ProductFaq;
use App\Models\ProductImage;
use App\Models\ProductQuestion;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\Redirect;
use App\Models\RentalPlan;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Store;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class PageCacheVersionTest extends ModelTestCase
{
    /**
     * Whether the callback changed the page-cache version.
     */
    private function bumps(callable $callback): bool
    {
        $before = PageCacheVersion::current();

        $callback();

        return PageCacheVersion::current() !== $before;
    }

    public function test_current_is_stable_and_bump_increments_it(): void
    {
        $first = PageCacheVersion::current();

        $this->assertIsInt($first);
        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, PageCacheVersion::current(), 'Reading twice gives the same version.');

        PageCacheVersion::bump();
        $this->assertSame($first + 1, PageCacheVersion::current());

        PageCacheVersion::bump();
        PageCacheVersion::bump();
        $this->assertSame($first + 3, PageCacheVersion::current());
    }

    public function test_bump_works_before_the_version_was_ever_read(): void
    {
        Cache::forget(PageCacheVersion::KEY);

        PageCacheVersion::bump();
        $afterFirstBump = PageCacheVersion::current();
        PageCacheVersion::bump();

        $this->assertGreaterThan(0, $afterFirstBump);
        $this->assertSame($afterFirstBump + 1, PageCacheVersion::current());
    }

    public function test_a_flushed_cache_never_hands_out_an_old_version_again(): void
    {
        $this->travelTo('2026-01-01 00:00:00');
        $old = PageCacheVersion::current();
        PageCacheVersion::bump();
        PageCacheVersion::bump();

        Cache::flush();
        $this->travelTo('2026-01-01 00:00:05');

        $this->assertGreaterThan($old + 2, PageCacheVersion::current());
    }

    public function test_the_version_is_kept_forever_in_the_cache_store(): void
    {
        $version = PageCacheVersion::current();

        $this->travel(5)->years();

        $this->assertSame($version, PageCacheVersion::current());
        $this->assertSame($version, (int) Cache::get(PageCacheVersion::KEY));
    }

    public function test_a_broken_cache_store_is_reported_but_does_not_break_the_caller(): void
    {
        Exceptions::fake();
        Cache::shouldReceive('store')->andThrow(new RuntimeException('redis is down'));

        PageCacheVersion::bump();

        $this->assertGreaterThan(0, PageCacheVersion::current());
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'redis is down');
    }

    public function test_saving_a_model_survives_a_broken_cache_store(): void
    {
        Exceptions::fake();
        $brand = Brand::factory()->create();
        Cache::shouldReceive('store')->andThrow(new RuntimeException('redis is down'));

        $brand->update(['name' => 'Thương hiệu đổi tên']);

        $this->assertSame('Thương hiệu đổi tên', $brand->fresh()->name);
        Exceptions::assertReported(RuntimeException::class);
    }

    /**
     * @return array<string, array{0: class-string<Model>}>
     */
    public static function bustingModelProvider(): array
    {
        return [
            'Category' => [Category::class],
            'Product' => [Product::class],
            'ProductImage' => [ProductImage::class],
            'ProductVariant' => [ProductVariant::class],
            'ProductSpec' => [ProductSpec::class],
            'ProductFaq' => [ProductFaq::class],
            'RentalPlan' => [RentalPlan::class],
            'FlashSale' => [FlashSale::class],
            'FlashSaleItem' => [FlashSaleItem::class],
            'Brand' => [Brand::class],
            'FilterGroup' => [FilterGroup::class],
            'FilterOption' => [FilterOption::class],
            'Post' => [Post::class],
            'PostCategory' => [PostCategory::class],
            'Page' => [Page::class],
            'Store' => [Store::class],
            'Banner' => [Banner::class],
            'Setting' => [Setting::class],
            'Redirect' => [Redirect::class],
        ];
    }

    /**
     * @param  class-string<Model>  $class
     */
    #[DataProvider('bustingModelProvider')]
    public function test_creating_updating_and_deleting_a_public_model_bumps_the_version(string $class): void
    {
        $model = null;

        $this->assertTrue($this->bumps(function () use ($class, &$model): void {
            $model = $class::factory()->create();
        }), "Creating a {$class} must bump the version.");

        $fresh = $class::query()->findOrFail($model->getKey());

        $this->assertFalse($this->bumps(fn () => $fresh->save()), 'Saving without changes must not bump.');

        $this->assertTrue($this->bumps(function () use ($fresh): void {
            $fresh->touch();
            $fresh->forceFill($this->visibleChangeFor($fresh))->save();
        }), "Updating a {$class} must bump the version.");

        $this->assertTrue($this->bumps(fn () => $fresh->delete()), "Deleting a {$class} must bump the version.");
    }

    /**
     * A change to a column visitors can see, for any of the models above.
     *
     * @return array<string, mixed>
     */
    private function visibleChangeFor(Model $model): array
    {
        return match (true) {
            $model instanceof Post, $model instanceof Page => ['title' => 'Tiêu đề mới'],
            $model instanceof ProductImage => ['alt' => 'Mô tả ảnh mới'],
            $model instanceof ProductSpec => ['value' => '200 W'],
            $model instanceof ProductFaq => ['answer' => 'Câu trả lời mới'],
            $model instanceof FlashSaleItem => ['sale_price' => 1_230_000],
            $model instanceof Setting => ['value' => 'giá trị mới'],
            $model instanceof Redirect => ['to_url' => '/may-chay-bo'],
            $model instanceof Banner => ['title' => 'Banner mới'],
            default => ['name' => 'Tên mới'],
        };
    }

    public function test_counters_do_not_bump_the_version(): void
    {
        $product = Product::factory()->create();
        $post = Post::factory()->published()->create();
        $redirect = Redirect::factory()->create();

        $this->assertFalse($this->bumps(function () use ($product, $post, $redirect): void {
            $product->increment('view_count');
            $product->update(['view_count' => 99, 'sold_count' => 5]);
            $post->increment('view_count');
            $post->update(['view_count' => 12]);
            $redirect->update(['hits' => 3]);
            $redirect->increment('hits');
            $product->touch();
        }));

        // increment() on a visible column does bump, although it never fires "saved".
        $item = FlashSaleItem::factory()->for($product)->create(['quantity_limit' => 10]);
        $this->assertTrue($this->bumps(fn () => $item->increment('sold_count')));

        // A counter together with a visible column still bumps.
        $this->assertTrue($this->bumps(fn () => $product->update(['view_count' => 100, 'price' => 1_990_000])));
    }

    public function test_rating_refresh_bumps_only_when_the_rating_changes(): void
    {
        $product = Product::factory()->create();
        Review::factory()->for($product)->approved()->rating(5)->create();
        $product->refresh();

        $this->assertFalse($this->bumps(fn () => $product->refreshRating()), 'Nothing changed.');

        Product::query()->whereKey($product->id)->update(['rating_avg' => 1, 'rating_count' => 9]);
        $product->refresh();

        $this->assertTrue($this->bumps(fn () => $product->refreshRating()));
    }

    public function test_reviews_bump_only_when_what_the_public_sees_changes(): void
    {
        $product = Product::factory()->create();
        $review = null;

        $this->assertFalse($this->bumps(function () use (&$review, $product): void {
            $review = Review::factory()->for($product)->create();
        }), 'A pending review is invisible.');

        $this->assertFalse($this->bumps(fn () => $review->update(['content' => 'Sửa lỗi chính tả'])), 'Editing a pending review is invisible.');
        $this->assertTrue($this->bumps(fn () => $review->update(['is_approved' => true])), 'Approving publishes it.');
        $this->assertTrue($this->bumps(fn () => $review->update(['admin_reply' => 'Cảm ơn anh/chị!'])), 'Editing a published review.');
        $this->assertFalse($this->bumps(fn () => $review->save()), 'Saving without changes.');
        $this->assertTrue($this->bumps(fn () => $review->update(['is_approved' => false])), 'Un-approving hides it.');
        $this->assertFalse($this->bumps(fn () => $review->delete()), 'Deleting a hidden review.');

        $approved = null;
        $this->assertTrue($this->bumps(function () use (&$approved, $product): void {
            $approved = Review::factory()->for($product)->approved()->create();
        }), 'Creating an approved review.');
        $this->assertTrue($this->bumps(fn () => $approved->delete()), 'Deleting a published review.');
    }

    public function test_questions_follow_the_same_approval_rule(): void
    {
        $product = Product::factory()->create();
        $question = null;

        $this->assertFalse($this->bumps(function () use (&$question, $product): void {
            $question = ProductQuestion::factory()->for($product)->create();
        }));
        $this->assertFalse($this->bumps(fn () => $question->update(['content' => 'Sửa câu hỏi'])));
        $this->assertTrue($this->bumps(fn () => $question->update(['is_approved' => true])));
        $this->assertTrue($this->bumps(fn () => $question->update(['content' => 'Câu hỏi đã duyệt, sửa lại'])));
        $this->assertTrue($this->bumps(fn () => ProductQuestion::factory()->staffReplyTo($question)->create()));
        $this->assertTrue($this->bumps(fn () => $question->delete()));
    }

    public function test_attaching_and_detaching_product_pivots_bumps_the_version(): void
    {
        $battery = Product::factory()->create();
        $forklift = Product::factory()->create();
        $option = FilterOption::factory()->create();
        $other = FilterOption::factory()->create();

        $this->assertTrue($this->bumps(fn () => $battery->filterOptions()->attach($option)));
        $this->assertFalse($this->bumps(fn () => $battery->filterOptions()->sync([$option->id])), 'Nothing changed.');
        $this->assertTrue($this->bumps(fn () => $battery->filterOptions()->sync([$other->id])));
        $this->assertSame([$other->id], $battery->filterOptions()->pluck('filter_options.id')->all());
        $this->assertTrue($this->bumps(fn () => $other->products()->detach($battery)));
        $this->assertSame(0, $battery->filterOptions()->count());

        $this->assertTrue($this->bumps(fn () => $battery->compatibleProducts()->attach($forklift)));
        $this->assertTrue($this->bumps(fn () => $forklift->compatibleWith()->detach()));
        $this->assertSame(0, $battery->compatibleProducts()->count());
    }

    public function test_models_that_never_show_on_cached_pages_do_not_bump(): void
    {
        $product = Product::factory()->create();

        $this->assertFalse($this->bumps(function () use ($product): void {
            $order = Order::factory()->create();
            OrderItem::factory()->for($order)->for($product)->create();
            $order->update(['note' => 'Giao giờ hành chính']);
            $order->transitionTo(OrderStatus::Confirmed);
            Payment::factory()->for($order)->create();
            Customer::factory()->create();
            Lead::factory()->create();
            Coupon::factory()->create();
        }));
    }
}
