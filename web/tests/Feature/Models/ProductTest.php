<?php

namespace Tests\Feature\Models;

use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FilterOption;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Lead;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductFaq;
use App\Models\ProductImage;
use App\Models\ProductQuestion;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\QuoteRequest;
use App\Models\RentalPlan;
use App\Models\Review;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\LazyLoadingViolationException;

class ProductTest extends ModelTestCase
{
    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function test_category_and_brand(): void
    {
        $category = Category::factory()->create();
        $brand = Brand::factory()->create();
        $product = Product::factory()->for($category)->for($brand)->create();

        $this->assertTrue($product->category->is($category));
        $this->assertTrue($product->brand->is($brand));
        $this->assertTrue($brand->products->first()->is($product));
        $this->assertNull(Product::factory()->create()->brand);

        $brand->delete();
        $this->assertNull($product->fresh()->brand_id, 'Deleting a brand keeps its products.');
    }

    public function test_images_are_ordered_and_primary_image_is_resolved(): void
    {
        $product = Product::factory()->create();
        $third = ProductImage::factory()->for($product)->create(['sort_order' => 3, 'path' => 'p/third.webp']);
        $primary = ProductImage::factory()->for($product)->primary()->create(['sort_order' => 9, 'path' => 'p/primary.webp']);
        $first = ProductImage::factory()->for($product)->create(['sort_order' => 1, 'path' => 'p/first.webp']);

        $this->assertSame([$primary->id, $first->id, $third->id], $product->images->pluck('id')->all());
        $this->assertTrue($product->primaryImage->is($primary));
        $this->assertTrue($primary->product->is($product));

        // Without a flagged image the lowest sort order wins, then the lowest id.
        $primary->delete();
        $this->assertTrue($product->fresh()->primaryImage->is($first));

        $tie = ProductImage::factory()->for($product)->create(['sort_order' => 1]);
        $this->assertTrue($product->fresh()->primaryImage->is($first));
        $this->assertFalse($product->fresh()->primaryImage->is($tie));

        $this->assertNull(Product::factory()->create()->primaryImage);
    }

    public function test_primary_image_is_one_row_per_product_when_eager_loaded(): void
    {
        $a = Product::factory()->withImages(4)->create();
        $b = Product::factory()->withImages(2)->create();
        $c = Product::factory()->create();

        $loaded = [];
        $products = Product::query()->with('primaryImage')->orderBy('id')->get();
        foreach ($products as $product) {
            $loaded[$product->id] = $product->primaryImage;
        }

        $this->assertTrue($loaded[$a->id]->is_primary);
        $this->assertSame($a->id, $loaded[$a->id]->product_id);
        $this->assertSame($b->id, $loaded[$b->id]->product_id);
        $this->assertNull($loaded[$c->id]);
    }

    public function test_variants_specs_and_faqs_are_ordered(): void
    {
        $product = Product::factory()->create();

        $variantB = ProductVariant::factory()->for($product)->create(['sort_order' => 2]);
        $variantA = ProductVariant::factory()->for($product)->default()->create(['sort_order' => 1]);
        $hidden = ProductVariant::factory()->for($product)->inactive()->create(['sort_order' => 0]);
        $specB = ProductSpec::factory()->for($product)->create(['sort_order' => 2]);
        $specA = ProductSpec::factory()->for($product)->create(['sort_order' => 1]);
        $faqB = ProductFaq::factory()->for($product)->create(['sort_order' => 2]);
        $faqA = ProductFaq::factory()->for($product)->create(['sort_order' => 1]);

        $this->assertSame([$hidden->id, $variantA->id, $variantB->id], $product->variants->pluck('id')->all());
        $this->assertSame([$variantA->id, $variantB->id], $product->activeVariants->pluck('id')->all());
        $this->assertSame([$variantA->id, $variantB->id], ProductVariant::query()->active()->orderBy('sort_order')->pluck('id')->all());
        $this->assertSame([$specA->id, $specB->id], $product->specs->pluck('id')->all());
        $this->assertSame([$faqA->id, $faqB->id], $product->faqs->pluck('id')->all());
        $this->assertTrue($variantA->product->is($product));
        $this->assertTrue($specA->product->is($product));
        $this->assertTrue($faqA->product->is($product));
    }

    public function test_rental_plan_relationships_and_cheapest_active_plan(): void
    {
        $product = Product::factory()->create(['allows_rental' => true]);
        $monthly = RentalPlan::factory()->for($product)->create(['price_per_unit' => 6_000_000, 'sort_order' => 2]);
        $daily = RentalPlan::factory()->for($product)->daily()->create(['price_per_unit' => 400_000, 'sort_order' => 1]);
        $inactive = RentalPlan::factory()->for($product)->inactive()->create(['price_per_unit' => 100_000, 'sort_order' => 3]);

        $this->assertSame([$daily->id, $monthly->id, $inactive->id], $product->rentalPlans->pluck('id')->all());
        $this->assertSame([$daily->id, $monthly->id], $product->activeRentalPlans->pluck('id')->all());
        $this->assertTrue($product->minRentalPlan->is($daily), 'The lowest price per unit among active plans.');
        $this->assertTrue($daily->product->is($product));

        $daily->update(['is_active' => false]);
        $this->assertTrue($product->fresh()->minRentalPlan->is($monthly));

        $monthly->update(['is_active' => false]);
        $this->assertNull($product->fresh()->minRentalPlan);
    }

    public function test_reviews_and_questions(): void
    {
        $product = Product::factory()->create();
        $approved = Review::factory()->for($product)->approved()->create();
        $pending = Review::factory()->for($product)->create();
        $question = ProductQuestion::factory()->for($product)->approved()->create();
        $pendingQuestion = ProductQuestion::factory()->for($product)->create();
        $reply = ProductQuestion::factory()->staffReplyTo($question)->create();

        $this->assertEqualsCanonicalizing([$approved->id, $pending->id], $product->reviews->pluck('id')->all());
        $this->assertSame([$approved->id], $product->approvedReviews->pluck('id')->all());
        $this->assertSame([$approved->id], Review::query()->approved()->pluck('id')->all());
        $this->assertSame([$pending->id], Review::query()->pending()->pluck('id')->all());
        $this->assertTrue($approved->product->is($product));

        $this->assertEqualsCanonicalizing([$question->id, $pendingQuestion->id, $reply->id], $product->questions->pluck('id')->all());
        $this->assertSame([$question->id], $product->approvedQuestions->pluck('id')->all(), 'Only approved top-level questions.');
        $this->assertSame([$reply->id], $question->replies->pluck('id')->all());
        $this->assertSame([$reply->id], $question->approvedReplies->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$question->id, $pendingQuestion->id], ProductQuestion::query()->roots()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$question->id, $reply->id], ProductQuestion::query()->approved()->pluck('id')->all());
    }

    public function test_filter_options_pivot(): void
    {
        $product = Product::factory()->create();
        $option = FilterOption::factory()->create();
        $other = FilterOption::factory()->create();

        $product->filterOptions()->attach([$option->id, $other->id]);

        $this->assertEqualsCanonicalizing([$option->id, $other->id], $product->filterOptions->pluck('id')->all());
        $this->assertTrue($option->products->first()->is($product));

        $option->delete();
        $this->assertSame([$other->id], $product->fresh()->filterOptions->pluck('id')->all());
    }

    public function test_compatibility_is_navigable_both_ways(): void
    {
        $battery = Product::factory()->create(['name' => 'Pin lithium 48V 400Ah']);
        $forkliftA = Product::factory()->create(['name' => 'Xe nâng điện 2 tấn']);
        $forkliftB = Product::factory()->create(['name' => 'Xe nâng điện 3 tấn']);

        $battery->compatibleProducts()->attach([$forkliftA->id, $forkliftB->id]);

        $this->assertEqualsCanonicalizing([$forkliftA->id, $forkliftB->id], $battery->compatibleProducts->pluck('id')->all());
        $this->assertSame([$battery->id], $forkliftA->compatibleWith->pluck('id')->all());
        $this->assertCount(0, $forkliftA->compatibleProducts);

        // Usable inside whereHas on the self-referencing pivot together with scopes.
        $this->assertSame(
            [$battery->id],
            Product::query()->active()->whereHas('compatibleProducts', fn ($query) => $query->active()->whereKey($forkliftB->id))->pluck('id')->all(),
        );

        $forkliftA->delete();
        $this->assertSame([$forkliftB->id], $battery->fresh()->compatibleProducts->pluck('id')->all());
    }

    public function test_active_flash_sale_item_only_counts_running_sales_with_stock(): void
    {
        $product = Product::factory()->create(['price' => 10_000_000]);

        $ended = FlashSaleItem::factory()->for($product)->for(FlashSale::factory()->ended())->create(['sale_price' => 5_000_000]);
        $upcoming = FlashSaleItem::factory()->for($product)->for(FlashSale::factory()->upcoming())->create(['sale_price' => 5_500_000]);
        $switchedOff = FlashSaleItem::factory()->for($product)->for(FlashSale::factory()->inactive())->create(['sale_price' => 6_000_000]);
        $soldOut = FlashSaleItem::factory()->for($product)->soldOut()->create(['sale_price' => 6_500_000]);

        $this->assertCount(4, $product->flashSaleItems);
        $this->assertNull($product->activeFlashSaleItem);

        $running = FlashSaleItem::factory()->for($product)->create(['sale_price' => 8_000_000]);
        $cheaper = FlashSaleItem::factory()->for($product)->create(['sale_price' => 7_500_000, 'quantity_limit' => 10, 'sold_count' => 9]);

        $fresh = $product->fresh();
        $this->assertTrue($fresh->activeFlashSaleItem->is($cheaper), 'With overlapping running sales the lowest price wins.');
        $this->assertTrue($cheaper->flashSale->isRunning());
        $this->assertFalse($ended->flashSale->isRunning());
        $this->assertFalse($upcoming->flashSale->isRunning());
        $this->assertFalse($switchedOff->flashSale->isRunning());
        $this->assertTrue($soldOut->isSoldOut());
        $this->assertSame(1, $cheaper->remainingQuantity());
        $this->assertNull($running->remainingQuantity());

        $this->assertEqualsCanonicalizing(
            [$running->flash_sale_id, $cheaper->flash_sale_id, $soldOut->flash_sale_id],
            FlashSale::query()->running()->pluck('id')->all(),
        );
        $this->assertSame([$upcoming->flash_sale_id], FlashSale::query()->upcoming()->pluck('id')->all());
        $this->assertTrue($running->flashSale->products->first()->is($product));
    }

    public function test_order_items_leads_and_quote_requests(): void
    {
        $product = Product::factory()->create();
        $item = OrderItem::factory()->for($product)->create();
        $lead = Lead::factory()->forProduct($product)->create();
        $quote = QuoteRequest::factory()->forProduct($product)->create();

        $this->assertTrue($product->orderItems->first()->is($item));
        $this->assertTrue($product->leads->first()->is($lead));
        $this->assertTrue($product->quoteRequests->first()->is($quote));
        $this->assertTrue($lead->product->is($product));
        $this->assertTrue($quote->product->is($product));
    }

    // -----------------------------------------------------------------
    // Accessors
    // -----------------------------------------------------------------

    public function test_url_uses_the_root_of_the_products_own_category(): void
    {
        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        $child = Category::factory()->childOf($root)->create(['slug' => 'ghe-massage-cao-cap']);
        $otherRoot = Category::factory()->create(['slug' => 'may-chay-bo']);

        $inRoot = Product::factory()->for($root)->create(['slug' => 'ghe-massage-toshiko-t90']);
        $inChild = Product::factory()->for($child)->create(['slug' => 'ghe-massage-toshiko-t98']);

        $this->assertSame('/ghe-massage/ghe-massage-toshiko-t90', $inRoot->url);
        $this->assertSame('/ghe-massage/ghe-massage-toshiko-t98', $inChild->url, 'A product of a child category keeps a two-segment URL.');
        $this->assertSame('/ghe-massage/ghe-massage-toshiko-t98', $inChild->fresh()->url);
        $this->assertTrue($inChild->rootCategory()->is($root));
        $this->assertTrue($inRoot->rootCategory()->is($root));

        // Extra listing categories never change the canonical URL.
        $inChild->extraCategories()->attach($otherRoot);
        $this->assertSame('/ghe-massage/ghe-massage-toshiko-t98', $inChild->fresh()->url);
    }

    public function test_rental_url_needs_a_rental_slug_and_a_rentable_product(): void
    {
        $rentalCategory = Category::factory()->create(['slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);
        $rentalChild = Category::factory()->childOf($rentalCategory)->create(['slug' => 'xe-nang-dien-dung-lai']);
        $plainCategory = Category::factory()->create(['slug' => 'ghe-massage']);

        $rentable = Product::factory()->for($rentalCategory)->rentable()->create(['slug' => 'xe-nang-dien-2-tan']);
        $rentableInChild = Product::factory()->for($rentalChild)->rentable()->create(['slug' => 'xe-nang-dung-lai-1-5-tan']);
        $saleOnly = Product::factory()->for($rentalCategory)->create(['slug' => 'xe-nang-tay']);
        $noLanding = Product::factory()->for($plainCategory)->rentable()->create(['slug' => 'ghe-cho-thue']);
        $noActivePlan = Product::factory()->for($rentalCategory)->create(['slug' => 'xe-nang-cu', 'allows_rental' => true]);
        RentalPlan::factory()->for($noActivePlan)->inactive()->create();

        $this->assertSame('/thue-xe-nang-dien/xe-nang-dien-2-tan', $rentable->rental_url);
        $this->assertSame('/xe-nang-dien/xe-nang-dien-2-tan', $rentable->url);
        $this->assertTrue($rentable->is_rentable);

        // The rental landing belongs to the root, also for a product of a child category.
        $this->assertSame('/thue-xe-nang-dien/xe-nang-dung-lai-1-5-tan', $rentableInChild->rental_url);
        $this->assertSame('/xe-nang-dien/xe-nang-dung-lai-1-5-tan', $rentableInChild->url);

        $this->assertNull($saleOnly->rental_url);
        $this->assertFalse($saleOnly->is_rentable);

        $this->assertNull($noLanding->rental_url);
        $this->assertTrue($noLanding->is_rentable);

        $this->assertNull($noActivePlan->rental_url);
        $this->assertFalse($noActivePlan->is_rentable);
    }

    public function test_is_rentable_uses_whichever_plan_relation_is_loaded(): void
    {
        $product = Product::factory()->rentable()->create();

        foreach (['minRentalPlan', 'activeRentalPlans', 'rentalPlans'] as $relation) {
            $loaded = Product::query()->with($relation)->findOrFail($product->id);

            $queries = $this->countQueries(function () use ($loaded): void {
                $this->assertTrue($loaded->is_rentable);
            });

            $this->assertSame(0, $queries, "is_rentable queried although [{$relation}] was loaded.");
        }
    }

    public function test_primary_image_url(): void
    {
        $product = Product::factory()->create();
        $this->assertNull($product->primaryImagePath());

        ProductImage::factory()->for($product)->create(['path' => 'products/t90/side.webp', 'sort_order' => 2]);
        ProductImage::factory()->for($product)->primary()->create(['path' => 'products/t90/front.webp', 'sort_order' => 5]);

        $fresh = $product->fresh();
        $this->assertSame('products/t90/front.webp', $fresh->primaryImagePath());
        $this->assertIsString($fresh->primary_image_url);
        $this->assertStringContainsString('products/t90/front.webp', $fresh->primary_image_url);
        $this->assertStringContainsString('products/t90/front.webp', (string) $fresh->imageUrl(320));

        // Falls back to the loaded gallery instead of querying again.
        $withGallery = Product::query()->with('images')->findOrFail($product->id);
        $queries = $this->countQueries(function () use ($withGallery): void {
            $this->assertSame('products/t90/front.webp', $withGallery->primaryImagePath());
        });
        $this->assertSame(0, $queries);

        $external = Product::factory()->create();
        ProductImage::factory()->for($external)->create(['path' => 'https://cdn.example.com/t90.jpg']);
        $this->assertStringContainsString('cdn.example.com/t90.jpg', (string) $external->fresh()->primary_image_url);
        $this->assertStringContainsString('cdn.example.com/t90.jpg', (string) $external->images->first()->url);
    }

    public function test_with_card_data_makes_cards_render_without_any_further_query(): void
    {
        $category = Category::factory()->create(['slug' => 'may-lam-da', 'rental_slug' => 'thue-may-lam-da']);
        $child = Category::factory()->childOf($category)->create(['slug' => 'may-lam-da-vien']);
        Product::factory()->count(2)->for($category)->withImages(2)->rentable()->create();
        Product::factory()->for($child)->withImages(2)->rentable()->create();
        $onSale = Product::factory()->for($child)->withImages(1)->create();
        FlashSaleItem::factory()->for($onSale)->create();
        Product::factory()->count(2)->create();

        $products = null;
        $loadQueries = $this->countQueries(function () use (&$products): void {
            $products = Product::query()->active()->withCardData()->orderBy('id')->get();
        });

        $this->assertCount(6, $products);
        $this->assertLessThanOrEqual(7, $loadQueries, 'Products + 4 relations + the category parents + the flash sale of the items: constant, not per product.');

        $renderQueries = $this->countQueries(function () use ($products): void {
            foreach ($products as $product) {
                $this->assertStringStartsWith('/', $product->url);
                $this->assertNotSame('', $product->category->name);
                $this->assertStringStartsWith('/', $product->category->url);
                $product->rootCategory()->name;
                $product->rental_url;
                $product->is_rentable;
                $product->primary_image_url;
                $product->minRentalPlan?->price_per_unit;
                $product->activeFlashSaleItem?->flashSale->ends_at;
            }
        });

        $this->assertSame(0, $renderQueries, 'Accessors must not query when the card relations are loaded.');
        $this->assertSame(3, $products->filter->rental_url->count());
        $this->assertSame(1, $products->filter->activeFlashSaleItem->count());
        $this->assertSame(4, $products->filter(fn (Product $product): bool => str_starts_with($product->url, '/may-lam-da/'))->count(), 'Products of the child category are addressed through the root.');
        $this->assertSame(
            1,
            $products->where('category_id', $child->id)->filter(fn (Product $product): bool => str_starts_with((string) $product->rental_url, '/thue-may-lam-da/'))->count(),
            'The rental URL of a product in a child category uses the rental slug of the root.',
        );
    }

    public function test_url_loads_a_missing_category_explicitly_instead_of_lazy_loading(): void
    {
        $child = Category::factory()->childOf(Category::factory()->create(['slug' => 'xe-dap-tap']))->create();
        Product::factory()->count(2)->for($child)->create();

        $products = Product::query()->get();

        // Plain lazy loading is forbidden for models hydrated as a collection…
        try {
            $products->first()->brand;
            $this->fail('Strict mode should have rejected the lazy load.');
        } catch (LazyLoadingViolationException) {
            // expected
        }

        // …but the URL accessor loads what it needs on purpose: the category and its parent.
        $this->assertStringStartsWith('/xe-dap-tap/', $products->first()->url);
        $this->assertTrue($products->first()->relationLoaded('category'));
        $this->assertTrue($products->first()->category->relationLoaded('parent'));
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public function test_active_scope_checks_the_flag_and_the_publication_date(): void
    {
        $visible = Product::factory()->create();
        $publishedEarlier = Product::factory()->create(['published_at' => now()->subDay()]);
        $inactive = Product::factory()->inactive()->create();
        $scheduled = Product::factory()->scheduled()->create();

        $ids = Product::query()->active()->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$visible->id, $publishedEarlier->id], $ids);
        $this->assertNotContains($inactive->id, $ids);
        $this->assertNotContains($scheduled->id, $ids);

        $this->assertContains($scheduled->id, Product::query()->active(now()->addMonth())->pluck('id')->all());
    }

    public function test_for_sale_rentable_featured_and_hot_sale_scopes(): void
    {
        $sale = Product::factory()->featured()->create();
        $rentOnly = Product::factory()->rentable()->hotSale()->create(['allows_sale' => false]);
        $both = Product::factory()->rentable()->create();
        $flagWithoutPlan = Product::factory()->create(['allows_rental' => true]);
        $planWithoutFlag = Product::factory()->create(['allows_rental' => false]);
        RentalPlan::factory()->for($planWithoutFlag)->create();
        $inactivePlanOnly = Product::factory()->create(['allows_rental' => true]);
        RentalPlan::factory()->for($inactivePlanOnly)->inactive()->create();

        $this->assertEqualsCanonicalizing(
            [$sale->id, $both->id, $flagWithoutPlan->id, $planWithoutFlag->id, $inactivePlanOnly->id],
            Product::query()->forSale()->pluck('id')->all(),
        );
        $this->assertEqualsCanonicalizing([$rentOnly->id, $both->id], Product::query()->rentable()->pluck('id')->all());
        $this->assertSame([$sale->id], Product::query()->featured()->pluck('id')->all());
        $this->assertSame([$rentOnly->id], Product::query()->hotSale()->pluck('id')->all());
        $this->assertSame([$both->id], Product::query()->active()->forSale()->rentable()->pluck('id')->all());
    }

    public function test_in_category_scope_lists_own_category_root_and_extra_categories(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $sibling = Category::factory()->childOf($root)->create();
        $otherRoot = Category::factory()->create();
        $otherChild = Category::factory()->childOf($otherRoot)->create();

        $inRoot = Product::factory()->for($root)->create();
        $inChild = Product::factory()->for($child)->create();
        $inSibling = Product::factory()->for($sibling)->create();
        $inOtherRoot = Product::factory()->for($otherRoot)->create();
        $inOtherChild = Product::factory()->for($otherChild)->create();
        $unrelated = Product::factory()->create();

        $ids = fn (Category $category): array => Product::query()->inCategory($category)->orderBy('id')->pluck('id')->all();

        // Own category and, for a root, the products of its children.
        $this->assertSame([$inRoot->id, $inChild->id, $inSibling->id], $ids($root));
        $this->assertSame([$inChild->id], $ids($child), 'A child lists only what is filed under it.');
        $this->assertSame([$inOtherRoot->id, $inOtherChild->id], $ids($otherRoot));

        // Extra categories: listed there too, and only there.
        $inOtherRoot->extraCategories()->attach($child);
        $inOtherChild->extraCategories()->attach($root);
        $unrelated->extraCategories()->attach([$root->id, $otherChild->id]);

        $this->assertSame([$inRoot->id, $inChild->id, $inSibling->id, $inOtherChild->id, $unrelated->id], $ids($root));
        $this->assertSame([$inChild->id, $inOtherRoot->id], $ids($child));
        $this->assertSame([$inSibling->id], $ids($sibling));
        $this->assertSame([$inOtherRoot->id, $inOtherChild->id], $ids($otherRoot), 'An extra link to a child does not list the product in the root of that child.');
        $this->assertSame([$inOtherChild->id, $unrelated->id], $ids($otherChild));

        // A product that is both filed under and attached to a category appears once.
        $inRoot->extraCategories()->attach($root);
        $this->assertSame([$inRoot->id, $inChild->id, $inSibling->id, $inOtherChild->id, $unrelated->id], $ids($root));

        $inOtherChild->extraCategories()->detach($root);
        $this->assertSame([$inRoot->id, $inChild->id, $inSibling->id, $unrelated->id], $ids($root));
    }

    public function test_in_category_scope_runs_one_query_and_composes_with_other_scopes(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $visible = Product::factory()->for($child)->create(['name' => 'Ghế massage Toshiko T90']);
        $hidden = Product::factory()->for($child)->inactive()->create(['name' => 'Ghế massage Toshiko T80']);
        $extra = Product::factory()->create(['name' => 'Gối massage hồng ngoại']);
        $extra->extraCategories()->attach($root);
        Product::factory()->create(['name' => 'Ghế massage khác danh mục']);

        $ids = [];
        $queries = $this->countQueries(function () use ($root, &$ids): void {
            $ids = Product::query()->active()->inCategory($root)->orderBy('id')->pluck('id')->all();
        });

        $this->assertSame(1, $queries, 'Children and extra categories are resolved by sub-selects.');
        $this->assertSame([$visible->id, $extra->id], $ids);
        $this->assertNotContains($hidden->id, $ids);

        // The or-conditions are grouped, so further constraints still apply to all branches.
        $this->assertSame([$visible->id], Product::query()->active()->inCategory($root)->search('ghe massage')->pluck('id')->all());
        $this->assertSame(2, Product::query()->inCategory($root)->where('is_active', true)->count());
        $this->assertSame(1, Product::query()->inCategory($root)->where('is_active', false)->count());

        // Usable through a relation and inside whereHas as well.
        $this->assertSame([$visible->id, $hidden->id], $child->products()->inCategory($root)->orderBy('id')->pluck('id')->all());
    }

    public function test_attaching_and_detaching_extra_categories_bumps_the_page_cache(): void
    {
        $extra = Category::factory()->create();
        $other = Category::factory()->create();
        $product = Product::factory()->create();

        $bumps = function (callable $callback): bool {
            $before = PageCacheVersion::current();
            $callback();

            return PageCacheVersion::current() !== $before;
        };

        $this->assertTrue($bumps(fn () => $product->extraCategories()->attach($extra)));
        $this->assertFalse($bumps(fn () => $product->extraCategories()->sync([$extra->id])), 'Nothing changed.');
        $this->assertTrue($bumps(fn () => $product->extraCategories()->sync([$other->id])));
        $this->assertSame([$other->id], $product->extraCategories()->pluck('categories.id')->all());
        $this->assertTrue($bumps(fn () => $other->extraProducts()->detach($product)));
        $this->assertSame(0, $product->extraCategories()->count());
    }

    public function test_extra_categories_pivot_follows_deletes(): void
    {
        $category = Category::factory()->create();
        $extra = Category::factory()->create();
        $product = Product::factory()->for($category)->create();
        $product->extraCategories()->attach($extra);

        $this->assertDatabaseHas('category_product', ['category_id' => $extra->id, 'product_id' => $product->id]);

        $product->delete();

        $this->assertDatabaseMissing('category_product', ['product_id' => $product->id]);
        $this->assertNotNull($extra->fresh());
    }

    public function test_in_category_tree_scope(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $hiddenChild = Category::factory()->childOf($root)->inactive()->create();

        $inRoot = Product::factory()->for($root)->create();
        $inChild = Product::factory()->for($child)->create();
        $inHidden = Product::factory()->for($hiddenChild)->create();
        Product::factory()->create();

        $this->assertEqualsCanonicalizing([$inRoot->id, $inChild->id, $inHidden->id], Product::query()->inCategoryTree($root)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$inRoot->id, $inChild->id], Product::query()->inCategoryTree($root, activeCategoriesOnly: true)->pluck('id')->all());
        $this->assertSame([$inChild->id], Product::query()->inCategoryTree($child)->pluck('id')->all());
    }

    public function test_search_ignores_diacritics_and_case(): void
    {
        $treadmill = Product::factory()->create(['name' => 'Máy chạy bộ Toshiko MC55 Pro', 'sku' => 'TSK-MC55P', 'model' => 'MC55 Pro']);
        $chair = Product::factory()->create(['name' => 'Ghế massage trị liệu 4D Toshiko T90', 'sku' => 'TSK-T90', 'model' => 'T90']);
        $forklift = Product::factory()->create(['name' => 'Xe nâng điện đứng lái 2 tấn', 'sku' => 'FL_2000', 'model' => 'FB20']);

        $search = fn (string $term): array => Product::query()->search($term)->orderBy('id')->pluck('id')->all();

        // The example from the brief: unaccented query finds the accented name…
        $this->assertSame([$treadmill->id], $search('may chay bo'));
        // …and so does the properly accented one, in any case.
        $this->assertSame([$treadmill->id], $search('Máy chạy bộ'));
        $this->assertSame([$treadmill->id], $search('MÁY CHẠY BỘ'));
        $this->assertSame([$chair->id], $search('ghe massage'));
        $this->assertSame([$chair->id], $search('ghế   massage  tri lieu'));
        $this->assertSame([$forklift->id], $search('xe nang dien dung lai'));
        $this->assertSame([$forklift->id], $search('đứng lái'));
    }

    public function test_search_matches_every_word_in_any_order_including_sku_and_model(): void
    {
        $treadmill = Product::factory()->create(['name' => 'Máy chạy bộ Toshiko MC55 Pro', 'sku' => 'TSK-MC55P', 'model' => 'MC55 Pro']);
        $basic = Product::factory()->create(['name' => 'Máy chạy bộ Toshiko MC22', 'sku' => 'TSK-MC22', 'model' => 'MC22']);
        $chair = Product::factory()->create(['name' => 'Ghế massage Toshiko T90', 'sku' => 'TSK-T90', 'model' => 'T90']);
        $forklift = Product::factory()->create(['name' => 'Xe nâng điện 2 tấn', 'sku' => 'FL_2000', 'model' => 'FB20']);

        $search = fn (string $term): array => Product::query()->search($term)->orderBy('id')->pluck('id')->all();

        $this->assertSame([$treadmill->id, $basic->id], $search('may chay bo'));
        $this->assertSame([$treadmill->id], $search('pro toshiko chay'));
        $this->assertSame([$treadmill->id, $basic->id, $chair->id], $search('toshiko'));
        $this->assertSame([$chair->id], $search('tsk-t90'));
        $this->assertSame([$basic->id], $search('mc22'));
        $this->assertSame([$forklift->id], $search('fb20'));
        $this->assertSame([], $search('may chay bo t90'));
        $this->assertSame([], $search('khong ton tai'));
    }

    public function test_search_treats_like_wildcards_as_literal_characters(): void
    {
        $forklift = Product::factory()->create(['name' => 'Xe nâng điện 2 tấn', 'sku' => 'FL_2000', 'model' => 'FB20']);
        $chair = Product::factory()->create(['name' => 'Ghế massage Toshiko T90', 'sku' => 'TSK-T90', 'model' => 'T90']);
        $iceMachine = Product::factory()->create(['name' => 'Máy làm đá 100% inox!', 'sku' => 'ICE-100', 'model' => 'I100']);

        $search = fn (string $term): array => Product::query()->search($term)->orderBy('id')->pluck('id')->all();

        // "_" is a real underscore, not "any single character".
        $this->assertSame([$forklift->id], $search('FL_2000'));
        $this->assertSame([], $search('F_2000'));
        $this->assertSame([], $search('T_0'));

        // "%" is a real percent sign, not "anything".
        $this->assertSame([$iceMachine->id], $search('100%'));
        $this->assertSame([$iceMachine->id], $search('100% inox'));
        $this->assertSame([], $search('1%0'));
        $this->assertSame([$iceMachine->id], $search('%'), 'Only the name that really contains a percent sign.');

        // The escape character itself is searchable too.
        $this->assertSame([$iceMachine->id], $search('inox!'));
        $this->assertSame([], $search('!%'));

        $this->assertSame(['fl_2000'], Product::searchWords('FL_2000'));
        $this->assertSame(['may', 'chay', 'bo'], Product::searchWords('  Máy  chạy bộ MÁY '));
        $this->assertSame([], Product::searchWords('   '));

        // No word at all: the scope adds no constraint.
        $this->assertSame([$forklift->id, $chair->id, $iceMachine->id], $search('   '));
    }

    public function test_search_composes_with_other_scopes(): void
    {
        $active = Product::factory()->create(['name' => 'Máy làm đá viên 200kg']);
        Product::factory()->inactive()->create(['name' => 'Máy làm đá vảy 500kg']);

        $this->assertSame([$active->id], Product::query()->active()->search('may lam da')->pluck('id')->all());
    }

    // -----------------------------------------------------------------
    // Saving behaviour
    // -----------------------------------------------------------------

    public function test_slug_is_generated_from_the_name_when_empty(): void
    {
        $category = Category::factory()->create();

        $first = Product::create(['category_id' => $category->id, 'name' => 'Ghế massage Toshiko T90', 'price' => 27_990_000]);
        $second = Product::create(['category_id' => $category->id, 'name' => 'Ghế massage Toshiko T90', 'price' => 27_990_000]);
        $third = Product::create(['category_id' => $category->id, 'name' => 'Ghế massage Toshiko T90', 'price' => 27_990_000, 'slug' => '']);
        $accented = Product::create(['category_id' => $category->id, 'name' => 'Đệm massage Đà Nẵng – Bản đặc biệt', 'price' => 990_000]);
        $explicit = Product::create(['category_id' => $category->id, 'name' => 'Xe đạp tập X9', 'price' => 2_950_000, 'slug' => 'x9']);

        $this->assertSame('ghe-massage-toshiko-t90', $first->slug);
        $this->assertSame('ghe-massage-toshiko-t90-2', $second->slug);
        $this->assertSame('ghe-massage-toshiko-t90-3', $third->slug);
        $this->assertSame('dem-massage-da-nang-ban-dac-biet', $accented->slug);
        $this->assertSame('x9', $explicit->slug);

        // Renaming keeps the published URL.
        $first->update(['name' => 'Ghế massage trị liệu Toshiko T90']);
        $this->assertSame('ghe-massage-toshiko-t90', $first->fresh()->slug);
    }

    public function test_search_text_is_rebuilt_whenever_name_sku_or_model_change(): void
    {
        $product = Product::factory()->create(['name' => 'Máy chạy bộ Toshiko MC55', 'sku' => 'TSK-MC55', 'model' => 'MC55']);
        $this->assertSame('may chay bo toshiko mc55 tsk-mc55 mc55', $product->search_text);

        $product->update(['name' => 'Máy chạy bộ đa năng Toshiko Ever Run']);
        $this->assertSame('may chay bo da nang toshiko ever run tsk-mc55 mc55', $product->fresh()->search_text);

        $product->update(['sku' => null, 'model' => 'Ever Run']);
        $this->assertSame('may chay bo da nang toshiko ever run ever run', $product->fresh()->search_text);

        // Unrelated saves leave it alone; an emptied value is repaired.
        $product->forceFill(['search_text' => 'custom'])->save();
        $product->update(['price' => 1]);
        $this->assertSame('custom', $product->fresh()->search_text);

        $product->forceFill(['search_text' => ''])->save();
        $this->assertSame('may chay bo da nang toshiko ever run ever run', $product->fresh()->search_text);
    }

    public function test_search_text_cannot_be_mass_assigned(): void
    {
        $this->assertNotContains('search_text', (new Product)->getFillable());

        $this->expectException(MassAssignmentException::class);

        Product::factory()->create()->update(['search_text' => 'hack']);
    }

    public function test_defaults_and_casts(): void
    {
        $product = Product::create([
            'category_id' => Category::factory()->create()->id,
            'name' => 'Phòng xông hơi Sauna Box S1',
            'highlights' => ['Gỗ thông Canada', 'Hồng ngoại'],
            'weight_kg' => '120.50',
            'published_at' => '2026-01-15 08:00:00',
        ]);

        // Defaults are available on the instance straight after create()…
        $this->assertSame(0, $product->price);
        $this->assertTrue($product->allows_sale);
        $this->assertFalse($product->allows_rental);
        $this->assertSame(StockStatus::InStock, $product->stock_status);

        // …and identical after a round trip through the database.
        $fresh = $product->fresh();
        $this->assertSame(0, $fresh->price);
        $this->assertNull($fresh->list_price);
        $this->assertFalse($fresh->price_on_request);
        $this->assertTrue($fresh->allows_sale);
        $this->assertFalse($fresh->installment_available);
        $this->assertSame(StockStatus::InStock, $fresh->stock_status);
        $this->assertSame(0, $fresh->sold_count);
        $this->assertSame(0.0, $fresh->rating_avg);
        $this->assertSame(0, $fresh->rating_count);
        $this->assertTrue($fresh->is_active);
        $this->assertFalse($fresh->is_demo);
        $this->assertSame(['Gỗ thông Canada', 'Hồng ngoại'], $fresh->highlights);
        $this->assertNull($fresh->promotions);
        $this->assertSame(120.5, $fresh->weight_kg);
        $this->assertTrue($fresh->published_at->equalTo('2026-01-15 08:00:00'));
    }

    // -----------------------------------------------------------------
    // Ratings
    // -----------------------------------------------------------------

    public function test_refresh_rating_uses_approved_reviews_only(): void
    {
        $product = Product::factory()->create();

        Review::factory()->for($product)->approved()->rating(5)->create();
        Review::factory()->for($product)->approved()->rating(4)->create();
        Review::factory()->for($product)->approved()->rating(4)->create();
        Review::factory()->for($product)->rating(1)->create();
        Review::factory()->approved()->rating(1)->create();

        // Wipe the stored aggregate to prove refreshRating() recomputes it.
        Product::query()->whereKey($product->id)->update(['rating_avg' => 0, 'rating_count' => 0]);
        $product->refresh();

        $returned = $product->refreshRating();

        $this->assertSame($product, $returned);
        $this->assertSame(3, $product->rating_count);
        $this->assertSame(4.3, $product->rating_avg);
        $this->assertSame(3, $product->fresh()->rating_count);
        $this->assertSame(4.3, $product->fresh()->rating_avg);
    }

    public function test_refresh_rating_resets_to_zero_without_approved_reviews(): void
    {
        $product = Product::factory()->create(['rating_avg' => 4.8, 'rating_count' => 12]);
        Review::factory()->for($product)->rating(5)->create();

        $product->refreshRating();

        $this->assertSame(0, $product->fresh()->rating_count);
        $this->assertSame(0.0, $product->fresh()->rating_avg);
    }

    public function test_rating_follows_review_approval_edit_and_deletion(): void
    {
        $product = Product::factory()->create();

        $review = Review::factory()->for($product)->rating(5)->create();
        $this->assertSame(0, $product->fresh()->rating_count, 'A pending review does not count.');

        $review->update(['is_approved' => true]);
        $this->assertSame(1, $product->fresh()->rating_count);
        $this->assertSame(5.0, $product->fresh()->rating_avg);

        $second = Review::factory()->for($product)->approved()->rating(2)->create();
        $this->assertSame(2, $product->fresh()->rating_count);
        $this->assertSame(3.5, $product->fresh()->rating_avg);

        $second->update(['rating' => 4]);
        $this->assertSame(4.5, $product->fresh()->rating_avg);

        $second->update(['is_approved' => false]);
        $this->assertSame(1, $product->fresh()->rating_count);
        $this->assertSame(5.0, $product->fresh()->rating_avg);

        $review->delete();
        $this->assertSame(0, $product->fresh()->rating_count);
        $this->assertSame(0.0, $product->fresh()->rating_avg);
    }

    public function test_review_rating_is_clamped_and_phone_normalised(): void
    {
        $review = Review::factory()->create(['rating' => 9, 'phone' => '+84 981.580.000']);

        $this->assertSame(5, $review->rating);
        $this->assertSame('0981580000', $review->phone);
        $this->assertSame(1, Review::factory()->create(['rating' => 0])->rating);
    }

    public function test_deleting_a_product_removes_its_dependants(): void
    {
        $product = Product::factory()->withImages(2)->rentable()->create();
        ProductVariant::factory()->for($product)->create();
        ProductSpec::factory()->for($product)->create();
        ProductFaq::factory()->for($product)->create();
        Review::factory()->for($product)->create();
        ProductQuestion::factory()->for($product)->create();
        FlashSaleItem::factory()->for($product)->create();
        $item = OrderItem::factory()->for($product)->create();

        $product->delete();

        foreach (['product_images', 'rental_plans', 'product_variants', 'product_specs', 'product_faqs', 'reviews', 'product_questions', 'flash_sale_items'] as $table) {
            $this->assertDatabaseMissing($table, ['product_id' => $product->id]);
        }

        // Order history survives with its snapshot.
        $this->assertNull($item->fresh()->product_id);
        $this->assertNotSame('', $item->fresh()->product_name);
    }
}
