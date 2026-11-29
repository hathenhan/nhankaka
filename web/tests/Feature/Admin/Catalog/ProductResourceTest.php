<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\RentalUnit;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use App\Models\ProductImage;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_product_with_image_spec_and_rental_plan(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();

        $root = Category::factory()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);
        $child = Category::factory()->create(['parent_id' => $root->id, 'name' => 'Xe nâng ngồi lái', 'slug' => 'xe-nang-ngoi-lai']);
        $brand = Brand::factory()->create();
        $group = FilterGroup::factory()->create(['category_id' => $root->id, 'name' => 'Tải trọng', 'code' => 'tai-trong']);
        $option = FilterOption::factory()->create(['filter_group_id' => $group->id, 'name' => '2 tấn', 'slug' => '2-tan']);
        $forklift = Product::factory()->create(['category_id' => $root->id]);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Xe nâng điện Toshiko FB20',
                'slug' => 'xe-nang-dien-toshiko-fb20',
                'category_id' => $child->id,
                'extraCategories' => [$root->id],
                'brand_id' => $brand->id,
                'sku' => 'FB20',
                'short_description' => 'Xe nâng điện 2 tấn.',
                'description' => '<h2>Ưu điểm</h2><p onclick="alert(1)">Bền bỉ</p><script>alert(1)</script>',
                'highlights' => ['Tải trọng 2 tấn', 'Pin lithium'],
                'promotions' => [['text' => 'Tặng bộ sạc nhanh']],
                'price' => '350.000.000',
                'list_price' => '380.000.000',
                'stock_status' => 'in_stock',
                'allows_rental' => true,
                'meta_title' => 'Xe nâng điện FB20 chính hãng',
                'images' => [
                    [
                        'path' => [UploadedFile::fake()->image('fb20.jpg', 800, 600)],
                        'alt' => 'Xe nâng điện FB20',
                        'is_primary' => true,
                    ],
                ],
                'specs' => [
                    ['group_name' => 'Vận hành', 'label' => 'Tải trọng nâng', 'value' => '2.000 kg'],
                ],
                'rentalPlans' => [
                    [
                        'name' => 'Thuê theo tháng',
                        'unit' => RentalUnit::Month->value,
                        'price_per_unit' => '12.000.000',
                        'min_duration' => 3,
                        'max_duration' => 36,
                        'deposit_amount' => '24.000.000',
                        'includes' => 'Bảo trì định kỳ',
                        'is_active' => true,
                    ],
                ],
                'filterOptions' => [$option->id],
                'compatibleProducts' => [$forklift->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('slug', 'xe-nang-dien-toshiko-fb20')->firstOrFail();

        $this->assertSame($child->id, $product->category_id);
        $this->assertSame(350_000_000, $product->price);
        $this->assertSame(380_000_000, $product->list_price);
        $this->assertSame(['Tải trọng 2 tấn', 'Pin lithium'], $product->highlights);
        $this->assertSame(['Tặng bộ sạc nhanh'], $product->promotions);
        $this->assertTrue($product->allows_rental);
        $this->assertSame('/xe-nang-dien/xe-nang-dien-toshiko-fb20', $product->load('category.parent')->url);

        $this->assertStringContainsString('<h2>Ưu điểm</h2>', $product->description);
        $this->assertStringContainsString('Bền bỉ', $product->description);
        $this->assertStringNotContainsString('onclick', $product->description);
        $this->assertStringNotContainsString('script', $product->description);

        $image = $product->images()->sole();
        $this->assertStringStartsWith('products/', $image->path);
        $this->assertTrue($image->is_primary);
        Storage::disk('public')->assertExists($image->path);

        $spec = $product->specs()->sole();
        $this->assertSame(['Vận hành', 'Tải trọng nâng', '2.000 kg'], [$spec->group_name, $spec->label, $spec->value]);

        $plan = $product->rentalPlans()->sole();
        $this->assertSame(RentalUnit::Month, $plan->unit);
        $this->assertSame(12_000_000, $plan->price_per_unit);
        $this->assertSame(24_000_000, $plan->deposit_amount);
        $this->assertNull($plan->delivery_fee);

        $this->assertSame([$root->id], $product->extraCategories()->allRelatedIds()->all());
        $this->assertSame([$option->id], $product->filterOptions()->allRelatedIds()->all());
        $this->assertSame([$forklift->id], $product->compatibleProducts()->allRelatedIds()->all());
    }

    public function test_list_page_renders_searches_and_filters(): void
    {
        $this->actingAsAdmin();

        $root = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $root->id]);
        $other = Category::factory()->create();
        $inChild = Product::factory()->create(['category_id' => $child->id, 'name' => 'Ghế massage T90', 'sku' => 'T90']);
        $elsewhere = Product::factory()->create(['category_id' => $other->id, 'name' => 'Máy làm đá 500kg', 'allows_rental' => true]);

        Livewire::test(ListProducts::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$inChild, $elsewhere])
            ->searchTable('T90')
            ->assertCanSeeTableRecords([$inChild])
            ->assertCanNotSeeTableRecords([$elsewhere])
            ->searchTable()
            ->filterTable('category', $root->id)
            ->assertCanSeeTableRecords([$inChild])
            ->assertCanNotSeeTableRecords([$elsewhere])
            ->resetTableFilters()
            ->filterTable('allows_rental')
            ->assertCanSeeTableRecords([$elsewhere])
            ->assertCanNotSeeTableRecords([$inChild]);

        $this->get('/backend/products')->assertOk()->assertSee('Ghế massage T90');
    }

    public function test_admin_edits_a_product_and_keeps_an_external_image_path(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();

        $product = Product::factory()->create(['name' => 'Ghế massage T90', 'price' => 27_990_000, 'list_price' => null]);
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => '/images/demo/t90.webp', 'alt' => 'T90']);

        $this->get("/backend/products/{$product->id}/edit")->assertOk()->assertSee('Xem trước trên Google');

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertFormSet(['name' => 'Ghế massage T90', 'price' => 27_990_000])
            ->fillForm([
                'name' => 'Ghế massage Toshiko T90 Pro',
                'price' => '25.990.000',
                'list_price' => '29.990.000',
                'meta_description' => 'Ghế massage T90 Pro chính hãng.',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Ghế massage Toshiko T90 Pro', $product->name);
        $this->assertSame(25_990_000, $product->price);
        $this->assertSame(29_990_000, $product->list_price);
        $this->assertSame('Ghế massage T90 Pro chính hãng.', $product->meta_description);
        $this->assertSame('/images/demo/t90.webp', $image->refresh()->path);
    }

    public function test_list_price_below_price_and_bad_slug_are_rejected(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create();

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['price' => '10.000.000', 'list_price' => '9.000.000', 'slug' => 'Ghế Massage'])
            ->call('save')
            ->assertHasFormErrors(['list_price', 'slug']);
    }

    public function test_slug_collisions_are_rejected(): void
    {
        $this->actingAsAdmin();

        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        Category::factory()->create(['parent_id' => $root->id, 'slug' => 'ghe-massage-4d']);
        $taken = Product::factory()->create(['category_id' => $root->id, 'slug' => 'toshiko-t90']);
        $product = Product::factory()->create(['category_id' => $root->id, 'slug' => 'toshiko-t80']);

        // Same slug as a child category below the same root: "/ghe-massage/ghe-massage-4d" is the category.
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['slug' => 'ghe-massage-4d'])
            ->call('save')
            ->assertHasFormErrors(['slug']);

        // Same slug as another product.
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['slug' => $taken->slug])
            ->call('save')
            ->assertHasFormErrors(['slug']);

        // Its own slug stays valid.
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['slug' => 'toshiko-t80', 'name' => 'Đổi tên'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('toshiko-t80', $product->refresh()->slug);
    }

    public function test_replicate_copies_children_and_hides_the_copy(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create(['name' => 'Ghế massage T90', 'sku' => 'T90', 'is_active' => true, 'sold_count' => 12]);
        ProductImage::factory()->create(['product_id' => $product->id]);

        Livewire::test(ListProducts::class)
            ->callAction(TestAction::make('replicate')->table($product))
            ->assertHasNoFormErrors();

        $copy = Product::query()->whereKeyNot($product->id)->sole();

        $this->assertSame('Ghế massage T90 (bản sao)', $copy->name);
        $this->assertNotSame($product->slug, $copy->slug);
        $this->assertNull($copy->sku);
        $this->assertFalse($copy->is_active);
        $this->assertSame(0, $copy->sold_count);
        $this->assertSame(1, $copy->images()->count());
    }
}
