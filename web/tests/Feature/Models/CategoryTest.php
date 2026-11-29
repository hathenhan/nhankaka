<?php

namespace Tests\Feature\Models;

use App\Enums\NavGroup;
use App\Models\Banner;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use Illuminate\Database\QueryException;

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

        $this->assertSame('/xe-nang-dien', $category->url);
        $this->assertNull($category->rental_url);
        $this->assertFalse($category->has_rental);

        $this->assertSame('/may-lam-da', $rental->url);
        $this->assertSame('/thue-may-lam-da', $rental->rental_url);
        $this->assertTrue($rental->has_rental);
    }

    public function test_root_returns_the_top_ancestor(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $grandchild = Category::factory()->childOf($child)->create();

        $this->assertTrue($root->root()->is($root));
        $this->assertTrue($child->root()->is($root));
        $this->assertTrue($grandchild->root()->is($root));
        $this->assertSame([$grandchild->id, $child->id, $root->id], $grandchild->ancestorIds());
        $this->assertSame([$root->id], $root->ancestorIds());
    }

    public function test_root_does_not_query_when_parents_are_eager_loaded(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        Category::factory()->count(2)->childOf($child)->create();

        $grandchildren = Category::query()->where('parent_id', $child->id)->with('parent.parent')->get();

        $queries = $this->countQueries(function () use ($grandchildren, $root): void {
            foreach ($grandchildren as $grandchild) {
                $this->assertTrue($grandchild->root()->is($root));
            }
        });

        $this->assertSame(0, $queries);
    }

    public function test_root_loads_missing_parents_without_a_lazy_loading_violation(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        Category::factory()->count(2)->childOf($child)->create();

        // Hydrated as a collection of several models, so lazy loading would throw in strict mode.
        $grandchildren = Category::query()->where('parent_id', $child->id)->get();

        $this->assertTrue($grandchildren->first()->root()->is($root));
    }

    public function test_descendant_ids_cover_three_levels_with_one_query(): void
    {
        $root = Category::factory()->create();
        $childA = Category::factory()->childOf($root)->create();
        $childB = Category::factory()->childOf($root)->create();
        $grandchild = Category::factory()->childOf($childA)->create();
        $unrelated = Category::factory()->create();
        Category::factory()->childOf($unrelated)->create();

        $ids = [];
        $queries = $this->countQueries(function () use ($root, &$ids): void {
            $ids = $root->descendantIds();
        });

        $this->assertSame(1, $queries);
        $this->assertSame($root->id, $ids[0], 'The category itself comes first.');
        $this->assertEqualsCanonicalizing([$root->id, $childA->id, $childB->id, $grandchild->id], $ids);
        $this->assertEqualsCanonicalizing([$childA->id, $grandchild->id], $childA->descendantIds());
        $this->assertSame([$grandchild->id], $grandchild->descendantIds());
        $this->assertSame([], (new Category)->descendantIds());
    }

    public function test_descendant_ids_can_skip_inactive_branches(): void
    {
        $root = Category::factory()->create();
        $active = Category::factory()->childOf($root)->create();
        $inactive = Category::factory()->childOf($root)->inactive()->create();
        $underInactive = Category::factory()->childOf($inactive)->create();
        $inactiveLeaf = Category::factory()->childOf($active)->inactive()->create();

        $this->assertEqualsCanonicalizing(
            [$root->id, $active->id, $inactive->id, $underInactive->id, $inactiveLeaf->id],
            $root->descendantIds(),
        );
        $this->assertEqualsCanonicalizing([$root->id, $active->id], $root->descendantIds(activeOnly: true));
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
        $this->assertSame([$industrial->id], Category::query()->rentable()->pluck('id')->all());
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
