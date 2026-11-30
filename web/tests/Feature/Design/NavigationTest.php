<?php

namespace Tests\Feature\Design;

use App\Enums\FooterGroup;
use App\Models\Category;
use App\Models\Page;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_groups_root_categories_by_industry_with_their_children(): void
    {
        $chairs = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage', 'icon' => 'heroicon-o-sparkles', 'sort_order' => 1]);
        Category::factory()->childOf($chairs)->create(['name' => 'Ghế massage cao cấp', 'slug' => 'ghe-massage-cao-cap', 'sort_order' => 2]);
        Category::factory()->childOf($chairs)->create(['name' => 'Ghế massage phổ thông', 'slug' => 'ghe-massage-pho-thong', 'sort_order' => 1]);
        Category::factory()->create(['name' => 'Máy chạy bộ', 'slug' => 'may-chay-bo', 'sort_order' => 2]);

        $forklifts = Category::factory()->industrial()->create([
            'name' => 'Xe nâng điện',
            'slug' => 'xe-nang-dien',
            'rental_slug' => 'thue-xe-nang-dien',
            'rental_name' => 'Thuê xe nâng điện',
            'sort_order' => 1,
        ]);
        Category::factory()->childOf($forklifts)->create(['name' => 'Xe nâng điện ngồi lái', 'slug' => 'xe-nang-dien-ngoi-lai']);

        $menu = Navigation::menu();

        $this->assertSame(['health', 'industrial', 'rental'], array_column($menu, 'key'));
        $this->assertSame(['Chăm sóc sức khỏe', 'Thiết bị công nghiệp', 'Dịch vụ cho thuê'], array_column($menu, 'label'));

        [$health, $industrial, $rental] = $menu;

        $this->assertSame(['Ghế massage', 'Máy chạy bộ'], array_column($health['items'], 'name'));
        $this->assertSame('/ghe-massage', $health['items'][0]['url']);
        $this->assertSame('heroicon-o-sparkles', $health['items'][0]['icon']);
        $this->assertSame(
            [
                ['name' => 'Ghế massage phổ thông', 'url' => '/ghe-massage/ghe-massage-pho-thong'],
                ['name' => 'Ghế massage cao cấp', 'url' => '/ghe-massage/ghe-massage-cao-cap'],
            ],
            $health['items'][0]['children'],
        );
        $this->assertSame([], $health['items'][1]['children']);

        $this->assertSame(['Xe nâng điện'], array_column($industrial['items'], 'name'));
        $this->assertSame('/xe-nang-dien/xe-nang-dien-ngoi-lai', $industrial['items'][0]['children'][0]['url']);

        $this->assertSame([['name' => 'Thuê xe nâng điện', 'url' => '/thue-xe-nang-dien']], array_map(
            static fn (array $item): array => ['name' => $item['name'], 'url' => $item['url']],
            $rental['items'],
        ));

        $this->assertSame(['Ghế massage', 'Máy chạy bộ', 'Xe nâng điện'], array_column(Navigation::categories(), 'name'));
        $this->assertSame('rental', Navigation::group('rental')['key']);
    }

    public function test_inactive_and_hidden_categories_stay_out_of_the_menu(): void
    {
        Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        Category::factory()->inactive()->create(['name' => 'Ngừng kinh doanh', 'slug' => 'ngung-kinh-doanh']);
        Category::factory()->hiddenFromMenu()->create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);

        $hiddenRoot = Category::factory()->hiddenFromMenu()->create(['name' => 'Kho cũ', 'slug' => 'kho-cu']);
        Category::factory()->childOf($hiddenRoot)->create(['name' => 'Con của nhóm ẩn', 'slug' => 'con-cua-nhom-an']);

        $visible = Category::query()->where('slug', 'ghe-massage')->firstOrFail();
        Category::factory()->childOf($visible)->inactive()->create(['name' => 'Dòng đã ngừng', 'slug' => 'dong-da-ngung']);
        Category::factory()->industrial()->inactive()->create(['name' => 'Máy làm đá', 'slug' => 'may-lam-da', 'rental_slug' => 'thue-may-lam-da']);

        $menu = Navigation::menu();

        $this->assertSame(['health'], array_column($menu, 'key'));
        $this->assertSame(['Ghế massage'], array_column($menu[0]['items'], 'name'));
        $this->assertSame([], $menu[0]['items'][0]['children']);
        $this->assertNull(Navigation::group('rental'));
    }

    public function test_a_rental_landing_without_a_name_gets_one_and_a_bad_icon_falls_back(): void
    {
        Category::factory()->industrial()->create([
            'name' => 'Pin xe nâng',
            'slug' => 'pin-xe-nang',
            'icon' => '<script>',
            'rental_slug' => 'thue-pin-xe-nang',
            'rental_name' => null,
        ]);

        $rental = Navigation::group('rental');

        $this->assertSame('Thuê pin xe nâng', $rental['items'][0]['name']);
        $this->assertSame('heroicon-o-cog-8-tooth', Navigation::group('industrial')['items'][0]['icon']);
    }

    public function test_footer_links_come_from_active_pages_by_group(): void
    {
        Page::factory()->inGroup(FooterGroup::Policy)->create(['title' => 'Chính sách đổi trả', 'slug' => 'chinh-sach-doi-tra', 'sort_order' => 2]);
        Page::factory()->inGroup(FooterGroup::Policy)->create(['title' => 'Chính sách bảo hành', 'slug' => 'chinh-sach-bao-hanh', 'sort_order' => 1]);
        Page::factory()->inGroup(FooterGroup::Guide)->create(['title' => 'Hướng dẫn trả góp', 'slug' => 'huong-dan-tra-gop']);
        Page::factory()->inGroup(FooterGroup::About)->inactive()->create(['title' => 'Trang nháp', 'slug' => 'trang-nhap']);
        Page::factory()->inGroup(null)->create(['title' => 'Trang không ở chân trang', 'slug' => 'trang-le']);

        $footer = Navigation::footer();

        $this->assertSame(['policy', 'guide', 'about'], array_keys($footer));
        $this->assertSame('Chính sách', $footer['policy']['label']);
        $this->assertSame(
            [
                ['name' => 'Chính sách bảo hành', 'url' => '/chinh-sach-bao-hanh'],
                ['name' => 'Chính sách đổi trả', 'url' => '/chinh-sach-doi-tra'],
            ],
            $footer['policy']['links'],
        );
        $this->assertSame([['name' => 'Hướng dẫn trả góp', 'url' => '/huong-dan-tra-gop']], $footer['guide']['links']);
        $this->assertSame([], $footer['about']['links']);
    }

    public function test_a_cache_hit_runs_no_query(): void
    {
        Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        Page::factory()->create(['title' => 'Chính sách bảo hành', 'slug' => 'chinh-sach-bao-hanh']);

        DB::enableQueryLog();
        $first = Navigation::get();
        $this->assertCount(2, DB::getQueryLog(), 'A miss costs one query for categories and one for pages.');

        DB::flushQueryLog();

        // Same request (memo) …
        $this->assertSame($first, Navigation::get());
        $this->assertSame($first['groups'], Navigation::menu());
        $this->assertSame($first['footer'], Navigation::footer());
        Navigation::categories();
        $this->assertCount(0, DB::getQueryLog());

        // … and the next request, which only has the cache.
        $this->app->forgetInstance('kernel.navigation.memo');
        $this->assertSame($first, Navigation::get());
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_a_change_to_a_category_or_page_shows_up_at_once(): void
    {
        $category = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);

        $this->assertSame(['Ghế massage'], array_column(Navigation::categories(), 'name'));

        $category->update(['name' => 'Ghế massage toàn thân']);
        Category::factory()->create(['name' => 'Máy chạy bộ', 'slug' => 'may-chay-bo', 'sort_order' => 5]);
        Page::factory()->inGroup(FooterGroup::Guide)->create(['title' => 'Hướng dẫn đặt hàng', 'slug' => 'huong-dan-dat-hang']);

        $this->assertSame(['Ghế massage toàn thân', 'Máy chạy bộ'], array_column(Navigation::categories(), 'name'));
        $this->assertSame('Hướng dẫn đặt hàng', Navigation::footer()['guide']['links'][0]['name']);
    }

    public function test_empty_tables_give_an_empty_menu(): void
    {
        $this->assertSame([], Navigation::menu());
        $this->assertSame([], Navigation::categories());
        $this->assertNull(Navigation::group('health'));
        $this->assertSame(['policy', 'guide', 'about'], array_keys(Navigation::footer()));
        $this->assertSame([], Navigation::footer()['policy']['links']);
    }

    public function test_missing_tables_do_not_crash_and_are_not_cached(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::rename('categories', 'categories_backup');

        try {
            $this->assertSame([], Navigation::menu());
            $this->assertSame([], Navigation::footer()['policy']['links']);
        } finally {
            Schema::rename('categories_backup', 'categories');
            Schema::enableForeignKeyConstraints();
        }

        // The failed read was not cached: once the table is back the menu is too.
        $this->app->forgetInstance('kernel.navigation.memo');
        Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);

        $this->assertSame(['Ghế massage'], array_column(Navigation::categories(), 'name'));
    }

    public function test_the_static_fallback_needs_no_database(): void
    {
        DB::enableQueryLog();

        $fallback = Navigation::fallback();

        $this->assertCount(0, DB::getQueryLog());
        $this->assertSame(['health'], array_column($fallback['groups'], 'key'));
        $this->assertContains('/ghe-massage', array_column($fallback['groups'][0]['items'], 'url'));
        $this->assertSame(['policy', 'guide', 'about'], array_keys($fallback['footer']));
    }

    public function test_secondary_links_point_to_the_fixed_routes(): void
    {
        $this->assertSame(
            ['/cua-hang', '/tin-tuc', '/bao-gia', '/tra-cuu-don-hang'],
            array_column(Navigation::secondaryLinks(), 'url'),
        );
    }
}
