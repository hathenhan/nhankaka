<?php

namespace Tests\Feature\Admin\Catalog;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\RelationManagers\FilterGroupsRelationManager;
use App\Filament\Resources\FilterGroups\Pages\ManageFilterGroups;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\Page;
use App\Models\Product;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_shows_the_tree(): void
    {
        $this->actingAsAdmin();

        $root = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        $child = Category::factory()->create(['parent_id' => $root->id, 'name' => 'Ghế massage 4D', 'slug' => 'ghe-massage-4d']);

        Livewire::test(ListCategories::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$root, $child], inOrder: true)
            ->assertSee('— Ghế massage 4D')
            ->assertSee('/ghe-massage/ghe-massage-4d');

        $this->get('/backend/categories')->assertOk();
    }

    public function test_admin_creates_a_root_category_with_rental_landing_and_faqs(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Xe nâng điện',
                'slug' => 'xe-nang-dien',
                'nav_group' => 'industrial',
                'content' => '<h2>Giới thiệu</h2><p>Xe nâng <a href="javascript:alert(1)">điện</a></p>',
                'faqs' => [['q' => 'Có cho thuê không?', 'a' => 'Có, theo tháng.']],
                'rental_slug' => 'thue-xe-nang-dien',
                'rental_name' => 'Thuê xe nâng điện',
                'meta_title' => 'Xe nâng điện chính hãng',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::query()->where('slug', 'xe-nang-dien')->firstOrFail();

        $this->assertNull($category->parent_id);
        $this->assertSame('thue-xe-nang-dien', $category->rental_slug);
        $this->assertSame([['q' => 'Có cho thuê không?', 'a' => 'Có, theo tháng.']], $category->faqs);
        $this->assertStringContainsString('<h2>Giới thiệu</h2>', $category->content);
        $this->assertStringNotContainsString('javascript', $category->content);
    }

    public function test_root_slug_must_be_free_and_not_reserved(): void
    {
        $this->actingAsAdmin();

        Category::factory()->create(['slug' => 'ghe-massage', 'rental_slug' => 'thue-ghe-massage']);
        Page::factory()->create(['slug' => 'chinh-sach-bao-hanh']);

        foreach (['gio-hang', 'backend', 'thue-ghe-massage', 'chinh-sach-bao-hanh', 'ghe-massage'] as $slug) {
            Livewire::test(CreateCategory::class)
                ->fillForm(['name' => 'Danh mục mới', 'slug' => $slug, 'nav_group' => 'health'])
                ->call('create')
                ->assertHasFormErrors(['slug']);
        }

        // A rental slug shares the same root namespace.
        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Máy làm đá', 'slug' => 'may-lam-da', 'nav_group' => 'industrial', 'rental_slug' => 'ghe-massage', 'rental_name' => 'Thuê'])
            ->call('create')
            ->assertHasFormErrors(['rental_slug']);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Máy làm đá', 'slug' => 'may-lam-da', 'nav_group' => 'industrial', 'rental_slug' => 'may-lam-da', 'rental_name' => 'Thuê'])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        $this->assertSame(1, Category::query()->count());
    }

    public function test_child_slug_collides_with_a_product_below_the_same_root_only(): void
    {
        $this->actingAsAdmin();

        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        $otherRoot = Category::factory()->create(['slug' => 'may-chay-bo']);
        Product::factory()->create(['category_id' => $root->id, 'slug' => 'toshiko-t90']);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'T90', 'slug' => 'toshiko-t90', 'parent_id' => $root->id, 'nav_group' => 'health'])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'T90', 'slug' => 'toshiko-t90', 'parent_id' => $otherRoot->id, 'nav_group' => 'health'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', ['slug' => 'toshiko-t90', 'parent_id' => $otherRoot->id]);
    }

    public function test_tree_rules_are_validated_instead_of_throwing(): void
    {
        $this->actingAsAdmin();

        $root = Category::factory()->create(['rental_slug' => 'thue-xe-nang']);
        $child = Category::factory()->create(['parent_id' => $root->id]);
        $otherRoot = Category::factory()->create();

        // A category with children cannot become a child.
        Livewire::test(EditCategory::class, ['record' => $root->getRouteKey()])
            ->fillForm(['parent_id' => $otherRoot->id])
            ->call('save')
            ->assertHasFormErrors(['parent_id']);

        // A child cannot be chosen as parent.
        Livewire::test(EditCategory::class, ['record' => $otherRoot->getRouteKey()])
            ->fillForm(['parent_id' => $child->id])
            ->call('save')
            ->assertHasFormErrors(['parent_id']);

        // A root with a rental landing that becomes a child loses the rental slug.
        $rentalRoot = Category::factory()->create(['rental_slug' => 'thue-may-lam-da', 'rental_name' => 'Thuê máy làm đá']);

        Livewire::test(EditCategory::class, ['record' => $rentalRoot->getRouteKey()])
            ->fillForm(['parent_id' => $otherRoot->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $rentalRoot->refresh();
        $this->assertSame($otherRoot->id, $rentalRoot->parent_id);
        $this->assertNull($rentalRoot->rental_slug);
    }

    public function test_a_category_in_use_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();

        $used = Category::factory()->create();
        Product::factory()->create(['category_id' => $used->id]);
        $empty = Category::factory()->create();

        Livewire::test(ListCategories::class)
            ->assertActionDisabled(TestAction::make('delete')->table($used))
            ->assertActionEnabled(TestAction::make('delete')->table($empty))
            ->callAction(TestAction::make('delete')->table($empty));

        $this->assertModelMissing($empty);
        $this->assertModelExists($used);
    }

    public function test_filter_groups_are_managed_from_the_category_and_as_a_resource(): void
    {
        $this->actingAsAdmin();

        $category = Category::factory()->create();
        $existing = FilterGroup::factory()->create(['category_id' => $category->id, 'code' => 'con-lan']);

        $this->get("/backend/categories/{$category->id}/edit")->assertOk();

        $manager = fn () => Livewire::test(FilterGroupsRelationManager::class, ['ownerRecord' => $category, 'pageClass' => EditCategory::class]);

        $manager()->assertOk()->assertCanSeeTableRecords([$existing]);

        // The code is unique per category.
        $manager()
            ->callAction(TestAction::make('create')->table(), ['name' => 'Con lăn', 'code' => 'con-lan', 'sort_order' => 1])
            ->assertHasFormErrors(['code']);

        $manager()
            ->callAction(TestAction::make('create')->table(), [
                'name' => 'Công nghệ',
                'code' => 'cong-nghe',
                'sort_order' => 1,
                'options' => [['name' => 'Con lăn 4D', 'slug' => ''], ['name' => 'AI', 'slug' => 'ai']],
            ])
            ->assertHasNoFormErrors();

        $group = FilterGroup::query()->where('code', 'cong-nghe')->firstOrFail();
        $this->assertSame($category->id, $group->category_id);
        $this->assertSame(['con-lan-4d', 'ai'], $group->options()->pluck('slug')->all());

        Livewire::test(ManageFilterGroups::class)->assertOk()->assertCanSeeTableRecords([$existing, $group]);

        // Two options of one group may not share a slug.
        Livewire::test(ManageFilterGroups::class)
            ->callAction(TestAction::make('create'), [
                'name' => 'Khoảng giá',
                'code' => 'khoang-gia',
                'sort_order' => 0,
                'options' => [['name' => 'Dưới 20 triệu', 'slug' => 'a'], ['name' => 'Trên 20 triệu', 'slug' => 'a']],
            ])
            ->assertHasFormErrors(['options']);

        // The same code is fine for a global group (another scope).
        Livewire::test(ManageFilterGroups::class)
            ->callAction(TestAction::make('create'), ['name' => 'Khoảng giá', 'code' => 'con-lan', 'sort_order' => 0])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('filter_groups', ['code' => 'con-lan', 'category_id' => null]);
    }
}
