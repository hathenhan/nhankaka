<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\FilterGroup;
use App\Models\FlashSale;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    /** Every catalogue list page of part 1. */
    private const CATALOG_PAGES = [
        '/backend/products',
        '/backend/categories',
        '/backend/brands',
        '/backend/filter-groups',
        '/backend/flash-sales',
        '/backend/coupons',
        '/backend/reviews',
        '/backend/product-questions',
    ];

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/backend')->assertRedirect('/backend/login');
        $this->get('/backend/products')->assertRedirect('/backend/login');

        $this->get('/backend/login')->assertOk()->assertSee('Đăng nhập');
    }

    public function test_an_active_user_logs_in(): void
    {
        $user = User::factory()->admin()->create(['email' => 'admin@toshiko.test']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'admin@toshiko.test', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_an_inactive_user_cannot_log_in(): void
    {
        User::factory()->admin()->inactive()->create(['email' => 'old@toshiko.test']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'old@toshiko.test', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest('web');
    }

    public function test_an_inactive_user_with_a_session_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create());

        $this->get('/backend/products')->assertForbidden();
    }

    public function test_a_customer_cannot_log_in_or_enter(): void
    {
        Customer::factory()->create(['email' => 'khach@example.com']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'khach@example.com', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest('web');

        // A customer session (guard customer) is no back-office session.
        $this->actingAsCustomer();
        $this->get('/backend/products')->assertRedirect('/backend/login');
    }

    public function test_panel_settings(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertSame('backend', $panel->getPath());
        $this->assertSame('web', $panel->getAuthGuard());
        $this->assertFalse($panel->hasSpaMode());

        $groups = array_map(static fn ($group): string => $group->getLabel(), $panel->getNavigationGroups());
        $this->assertSame(['Bán hàng', 'Sản phẩm', 'Nội dung', 'Cấu hình'], $groups);
    }

    public function test_brand_name_comes_from_settings(): void
    {
        Setting::query()->create(['key' => 'site.name', 'value' => 'Toshiko Việt Nam']);
        Settings::flush();
        $this->actingAsAdmin();

        $this->get('/backend')->assertOk()->assertSee('Toshiko Việt Nam Admin');
    }

    public function test_page_titles_are_sentence_case_not_title_case(): void
    {
        $this->actingAsAdmin();

        $this->get('/backend/products')->assertOk()->assertSee('Sản phẩm')->assertDontSee('Sản Phẩm')->assertDontSee('>sản phẩm<', false);
        $this->get('/backend/categories/create')->assertOk()->assertSee('Tạo danh mục')->assertDontSee('Tạo Danh Mục');
        $this->get('/backend/leads')->assertOk()->assertDontSee('Khách Tiềm Năng');
    }

    public function test_every_resource_uses_sentence_case_titles(): void
    {
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $this->assertContains(SentenceCaseTitles::class, class_uses($resource), $resource.' must use SentenceCaseTitles');
            $this->assertSame(
                Str::ucfirst($resource::getPluralModelLabel()),
                $resource::getTitleCasePluralModelLabel(),
            );
        }
    }

    public function test_every_catalog_list_page_renders_for_admin(): void
    {
        $this->actingAsAdmin();

        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);
        Brand::factory()->create();
        FilterGroup::factory()->create(['category_id' => $category->id]);
        FlashSale::factory()->create();
        Coupon::factory()->create();
        Review::factory()->create();
        ProductQuestion::factory()->create();

        foreach (self::CATALOG_PAGES as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/backend')->assertOk()->assertSee('Sản phẩm')->assertSee('Đánh giá');
    }

    public function test_content_role_edits_products_but_cannot_delete_them(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['name' => 'Ghế massage T90']);

        $this->get("/backend/products/{$product->id}/edit")->assertOk();

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertActionHidden('delete')
            ->fillForm(['short_description' => 'Ghế massage toàn thân 4D.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Ghế massage toàn thân 4D.', $product->refresh()->short_description);

        Livewire::test(ListProducts::class)
            ->assertActionHidden(TestAction::make('delete')->table($product));

        $this->get('/backend/products/create')->assertForbidden();
        $this->get('/backend/coupons')->assertForbidden();
        $this->assertModelExists($product);
    }

    public function test_sales_role_reads_products_but_cannot_edit_them(): void
    {
        $this->actingAs(User::factory()->sales()->create());
        $product = Product::factory()->create(['name' => 'Máy chạy bộ Toshiko S9']);

        $this->get('/backend/products')->assertOk()->assertSee('Máy chạy bộ Toshiko S9');
        $this->get("/backend/products/{$product->id}")->assertOk();
        $this->get("/backend/products/{$product->id}/edit")->assertForbidden();
        $this->get('/backend/products/create')->assertForbidden();

        Livewire::test(ListProducts::class)
            ->assertActionHidden(TestAction::make('edit')->table($product))
            ->assertActionVisible(TestAction::make('view')->table($product));
    }

    public function test_manager_manages_products(): void
    {
        $this->actingAs(User::factory()->manager()->create());
        $product = Product::factory()->create();

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertActionVisible('delete')
            ->callAction('delete');

        $this->assertModelMissing($product);
    }
}
