<?php

namespace Tests\Feature\Models;

use App\Enums\NavGroup;
use App\Models\Banner;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;

class CategoryTest extends ModelTestCase
{
    public function test_parent_children_and_products_relationships(): void
    {
        $root = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        $second = Category::factory()->childOf($root)->create(['name' => 'Ghế massage cao cấp', 'sort_order' => 2]);
        $first = Category::factory()->childOf($root)->create(['name' => 'Ghế massage phổ thông', 'sort_order' => 1]);
        $product = Product::factory()->for($first)->create();

        $this->assertTrue($first->parent->is($root));
        $this->assertSame([$first->id, $second->id], $root->children->pluck('id')->all(), 'Children are ordered by sort_order.');
        $this->assertTrue($first->products->first()->is($product));
        $this->assertTrue($product->category->is($first));
        $this->assertTrue($root->isRoot());
        $this->assertFalse($first->isRoot());
    }

    public function test_filter_groups_and_banners_relationships(): void
    {
        $category = Category::factory()->create();
        $later = FilterGroup::factory()->for($category)->create(['sort_order' => 5]);
        $earlier = FilterGroup::factory()->for($category)->create(['sort_order' => 1]);
        $global = FilterGroup::factory()->global()->create();
        $option = FilterOption::factory()->for($earlier, 'group')->create();
        $banner = Banner::factory()->forCategory($category)->create();

        $this->assertSame([$earlier->id, $later->id], $category->filterGroups->pluck('id')->all());
        $this->assertTrue($earlier->category->is($category));
        $this->assertTrue($earlier->options->first()->is($option));
        $this->assertTrue($option->group->is($earlier));
        $this->assertNull($global->category);
        $this->assertTrue($category->banners->first()->is($banner));
        $this->assertTrue($banner->category->is($category));

        $this->assertEqualsCanonicalizing(
            [$earlier->id, $later->id, $global->id],
            FilterGroup::query()->active()->forCategories($category->id)->pluck('id')->all(),
        );
    }

    public function test_url_accessors(): void
    {
        $category = Category::factory()->create(['slug' => 'xe-nang-dien']);
        $rental = Category::factory()->create(['slug' => 'may-lam-da', 'rental_slug' => 'thue-may-lam-da']);
        $child = Category::factory()->childOf($rental)->create(['slug' => 'may-lam-da-vien']);

        $this->assertSame('/xe-nang-dien', $category->url);
        $this->assertNull($category->rental_url);
        $this->assertFalse($category->has_rental);

        $this->assertSame('/may-lam-da', $rental->url);
        $this->assertSame('/thue-may-lam-da', $rental->rental_url);
        $this->assertTrue($rental->has_rental);

        // A child lives under its root and never has a rental landing of its own.
        $this->assertSame('/may-lam-da/may-lam-da-vien', $child->url);
        $this->assertSame('/may-lam-da/may-lam-da-vien', $child->fresh()->url);
        $this->assertNull($child->rental_url);
        $this->assertFalse($child->has_rental);
    }

    public function test_child_urls_do_not_query_when_the_parent_is_eager_loaded(): void
    {
        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        Category::factory()->childOf($root)->create(['slug' => 'ghe-massage-cao-cap']);
        Category::factory()->childOf($root)->create(['slug' => 'ghe-massage-pho-thong']);

        $children = Category::query()->where('parent_id', $root->id)->with('parent')->orderBy('slug')->get();
        $roots = Category::query()->roots()->with('parent')->get();

        $urls = [];
        $queries = $this->countQueries(function () use ($children, $roots, &$urls): void {
            foreach ($children as $child) {
                $urls[] = $child->url;
            }

            foreach ($roots as $category) {
                $urls[] = $category->url;
            }
        });

        $this->assertSame(0, $queries);
        $this->assertSame(['/ghe-massage/ghe-massage-cao-cap', '/ghe-massage/ghe-massage-pho-thong', '/ghe-massage'], $urls);
    }

    public function test_child_url_loads_a_missing_parent_without_a_lazy_loading_violation(): void
    {
        $root = Category::factory()->create(['slug' => 'may-chay-bo']);
        Category::factory()->count(2)->childOf($root)->create();

        // Hydrated as a collection of several models, so lazy loading would throw in strict mode.
        $children = Category::query()->where('parent_id', $root->id)->get();

        $this->assertStringStartsWith('/may-chay-bo/', $children->first()->url);
        $this->assertTrue($children->first()->relationLoaded('parent'));
    }

    public function test_root_returns_the_root_category(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();

        $this->assertSame($root, $root->root(), 'A root is its own root.');
        $this->assertTrue($child->root()->is($root));
        $this->assertSame([$child->id, $root->id], $child->ancestorIds());
        $this->assertSame([$root->id], $root->ancestorIds());
        $this->assertSame([], (new Category)->ancestorIds());
    }

    public function test_root_and_ancestor_ids_do_not_query_when_the_parent_is_eager_loaded(): void
    {
        $root = Category::factory()->create();
        Category::factory()->count(2)->childOf($root)->create();

        $children = Category::query()->where('parent_id', $root->id)->with('parent')->get();
        $unloaded = Category::query()->where('parent_id', $root->id)->get();

        $queries = $this->countQueries(function () use ($children, $unloaded, $root): void {
            foreach ($children as $child) {
                $this->assertTrue($child->root()->is($root));
            }

            // The ids of the two levels are on the row itself.
            foreach ($unloaded as $child) {
                $this->assertSame([$child->id, $root->id], $child->ancestorIds());
            }
        });

        $this->assertSame(0, $queries);
    }

    public function test_root_loads_a_missing_parent_without_a_lazy_loading_violation(): void
    {
        $root = Category::factory()->create();
        Category::factory()->count(2)->childOf($root)->create();

        // Hydrated as a collection of several models, so lazy loading would throw in strict mode.
        $children = Category::query()->where('parent_id', $root->id)->get();

        $this->assertTrue($children->first()->root()->is($root));
    }

    public function test_descendant_ids_are_the_category_and_its_children(): void
    {
        $root = Category::factory()->create();
        $childA = Category::factory()->childOf($root)->create();
        $childB = Category::factory()->childOf($root)->create();
        $unrelated = Category::factory()->create();
        Category::factory()->childOf($unrelated)->create();

        $ids = [];
        $queries = $this->countQueries(function () use ($root, &$ids): void {
            $ids = $root->descendantIds();
        });

        $this->assertSame(1, $queries);
        $this->assertSame($root->id, $ids[0], 'The category itself comes first.');
        $this->assertEqualsCanonicalizing([$root->id, $childA->id, $childB->id], $ids);
        $this->assertSame([], (new Category)->descendantIds());

        // A child cannot have children, so nothing needs to be looked up.
        $childIds = [];
        $queries = $this->countQueries(function () use ($childA, &$childIds): void {
            $childIds = $childA->descendantIds();
        });

        $this->assertSame(0, $queries);
        $this->assertSame([$childA->id], $childIds);
    }

    public function test_descendant_ids_can_skip_inactive_children(): void
    {
        $root = Category::factory()->create();
        $active = Category::factory()->childOf($root)->create();
        $inactive = Category::factory()->childOf($root)->inactive()->create();

        $this->assertEqualsCanonicalizing([$root->id, $active->id, $inactive->id], $root->descendantIds());
        $this->assertEqualsCanonicalizing([$root->id, $active->id], $root->descendantIds(activeOnly: true));
    }

    public function test_a_child_category_cannot_have_children(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();

        try {
            Category::factory()->childOf($child)->create();
            $this->fail('A third level must be refused.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('two levels', $e->getMessage());
        }

        // Also refused through a plain create() and when moving an existing category.
        try {
            Category::create(['name' => 'Cấp ba', 'parent_id' => $child->id]);
            $this->fail('A third level must be refused.');
        } catch (DomainException) {
            // expected
        }

        $other = Category::factory()->create();

        try {
            $other->update(['parent_id' => $child->id]);
            $this->fail('Moving a category under a child must be refused.');
        } catch (DomainException) {
            // expected
        }

        $this->assertSame(2, Category::query()->roots()->count());
        $this->assertSame(1, Category::query()->whereNotNull('parent_id')->count());
        $this->assertNull($other->fresh()->parent_id);
    }

    public function test_a_category_with_children_cannot_become_a_child(): void
    {
        $root = Category::factory()->create();
        Category::factory()->childOf($root)->create();
        $otherRoot = Category::factory()->create();

        try {
            $root->update(['parent_id' => $otherRoot->id]);
            $this->fail('A category with children must stay a root.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('cannot become a child', $e->getMessage());
        }

        $this->assertNull($root->fresh()->parent_id);

        // A childless root may move under another root, and back.
        $otherRoot->update(['parent_id' => $root->id]);
        $this->assertSame($root->id, $otherRoot->fresh()->parent_id);

        $otherRoot->update(['parent_id' => null]);
        $this->assertNull($otherRoot->fresh()->parent_id);
    }

    public function test_a_category_cannot_be_its_own_parent(): void
    {
        $category = Category::factory()->create();

        $this->expectException(DomainException::class);

        $category->update(['parent_id' => $category->id]);
    }

    public function test_only_a_root_category_can_have_a_rental_landing(): void
    {
        $root = Category::factory()->withRental()->create();
        $child = Category::factory()->childOf($root)->create();

        try {
            $child->update(['rental_slug' => 'thue-rieng']);
            $this->fail('A child must not get a rental slug.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('rental', $e->getMessage());
        }

        try {
            Category::factory()->childOf($root)->create(['rental_slug' => 'thue-con']);
            $this->fail('A child must not be created with a rental slug.');
        } catch (DomainException) {
            // expected
        }

        // A root with a rental landing cannot be demoted to a child either.
        $rentalRoot = Category::factory()->withRental()->create();

        try {
            $rentalRoot->update(['parent_id' => $root->id]);
            $this->fail('A rental root must not become a child.');
        } catch (DomainException) {
            // expected
        }

        $this->assertNull($child->fresh()->rental_slug);
        $this->assertNull($rentalRoot->fresh()->parent_id);
    }

    public function test_the_tree_guard_also_holds_when_model_events_are_faked(): void
    {
        Event::fake();

        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();

        $this->expectException(DomainException::class);

        Category::factory()->childOf($child)->create();
    }

    public function test_extra_products_pivot(): void
    {
        $own = Category::factory()->create();
        $extra = Category::factory()->create();
        $product = Product::factory()->for($own)->create();

        $extra->extraProducts()->attach($product);

        $this->assertSame([$product->id], $extra->extraProducts->pluck('id')->all());
        $this->assertCount(0, $own->extraProducts);
        $this->assertSame([$extra->id], $product->extraCategories->pluck('id')->all());
        $this->assertCount(0, $extra->products, 'The extra listing does not change the own category.');

        // Deleting the extra category only removes the link.
        $extra->delete();
        $this->assertCount(0, $product->fresh()->extraCategories);
        $this->assertNotNull($product->fresh());
    }

    public function test_scopes(): void
    {
        $root = Category::factory()->featured()->create(['sort_order' => 2, 'name' => 'B']);
        $child = Category::factory()->childOf($root)->create();
        $inactive = Category::factory()->inactive()->create();
        $hidden = Category::factory()->hiddenFromMenu()->create(['sort_order' => 1, 'name' => 'A']);
        $industrial = Category::factory()->industrial()->withRental()->create(['sort_order' => 3]);

        $this->assertEqualsCanonicalizing([$root->id, $child->id, $hidden->id, $industrial->id], Category::query()->active()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$root->id, $inactive->id, $hidden->id, $industrial->id], Category::query()->roots()->pluck('id')->all());
        $this->assertNotContains($hidden->id, Category::query()->inMenu()->pluck('id')->all());
        $this->assertSame([$root->id], Category::query()->featured()->pluck('id')->all());
        $this->assertSame([$industrial->id], Category::query()->rentable()->pluck('id')->all(), 'Rental landings exist on roots only.');
        $this->assertSame([$industrial->id], Category::query()->inGroup(NavGroup::Industrial)->pluck('id')->all());
        $this->assertSame(
            [$hidden->id, $root->id, $industrial->id],
            Category::query()->active()->roots()->ordered()->pluck('id')->all(),
        );
    }

    public function test_slug_is_generated_from_the_name_when_empty_and_kept_unique(): void
    {
        $first = Category::create(['name' => 'Phòng xông hơi']);
        $second = Category::create(['name' => 'Phòng xông hơi']);
        $explicit = Category::create(['name' => 'Phòng xông hơi', 'slug' => 'sauna']);

        $this->assertSame('phong-xong-hoi', $first->slug);
        $this->assertSame('phong-xong-hoi-2', $second->slug);
        $this->assertSame('sauna', $explicit->slug);
    }

    public function test_defaults_and_casts(): void
    {
        $category = Category::create(['name' => 'Máy làm đá', 'faqs' => [['q' => 'Hỏi', 'a' => 'Đáp']]])->fresh();

        $this->assertSame(NavGroup::Health, $category->nav_group);
        $this->assertTrue($category->free_shipping);
        $this->assertTrue($category->show_in_menu);
        $this->assertFalse($category->is_featured);
        $this->assertTrue($category->is_active);
        $this->assertSame(0, $category->sort_order);
        $this->assertSame([['q' => 'Hỏi', 'a' => 'Đáp']], $category->faqs);
        $this->assertNull($category->rental_faqs);
    }

    public function test_a_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::factory()->create();
        Product::factory()->for($category)->create();

        $this->expectException(QueryException::class);

        $category->delete();
    }

    public function test_deleting_a_parent_detaches_its_children(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();

        $root->delete();

        $this->assertNull($child->fresh()->parent_id);
    }
}
