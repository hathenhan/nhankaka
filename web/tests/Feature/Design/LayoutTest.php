<?php

namespace Tests\Feature\Design;

use App\Enums\FooterGroup;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Page;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    private function seedMenu(): void
    {
        $chairs = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        Category::factory()->childOf($chairs)->create(['name' => 'Ghế massage cao cấp', 'slug' => 'ghe-massage-cao-cap']);
        Category::factory()->industrial()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien', 'rental_name' => 'Thuê xe nâng điện']);
        Page::factory()->inGroup(FooterGroup::Policy)->create(['title' => 'Chính sách bảo hành', 'slug' => 'chinh-sach-bao-hanh']);
        Page::factory()->inGroup(FooterGroup::Guide)->create(['title' => 'Hướng dẫn trả góp', 'slug' => 'huong-dan-tra-gop']);
    }

    private function page(string $slot = '<h1>Trang thử</h1>', string $attributes = ''): string
    {
        return Blade::render('<x-layouts.app :seo="$seo" '.$attributes.'>'.$slot.'</x-layouts.app>', [
            'seo' => SeoData::make('Trang thử'),
        ]);
    }

    public function test_the_app_layout_has_the_document_skeleton_and_landmarks(): void
    {
        $this->seedMenu();

        $html = $this->page();

        $this->assertStringStartsWith('<!doctype html>', ltrim($html));
        $this->assertStringContainsString('<html lang="vi">', $html);
        $this->assertStringContainsString('<meta charset="utf-8">', $html);
        $this->assertStringContainsString('<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">', $html);
        $this->assertStringContainsString('<title>Trang thử | Toshiko</title>', $html);

        // Skip link is the first focusable element and targets <main>.
        $this->assertLessThan(strpos($html, '<header'), strpos($html, 'href="#main"'));
        $this->assertStringContainsString('Chuyển đến nội dung chính', $html);
        $this->assertSame(1, substr_count($html, '<main id="main"'));
        $this->assertSame(1, substr_count($html, '<header'));
        $this->assertSame(1, substr_count($html, '<footer'));
        $this->assertSame(1, substr_count($html, '<h1'));

        // Header: search, call pill, warranty hotline, cart, mega menu.
        $this->assertStringContainsString('role="search"', $html);
        $this->assertStringContainsString('action="/search"', $html);
        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('Gọi mua hàng', $html);
        $this->assertStringContainsString('href="tel:0981580000"', $html);
        $this->assertStringContainsString('0981 580 000', $html);
        $this->assertStringContainsString('href="tel:0916150000"', $html);
        $this->assertStringContainsString('id="mega-menu"', $html);
        $this->assertStringContainsString('aria-controls="mega-menu"', $html);
        $this->assertStringContainsString('Chăm sóc sức khỏe', $html);
        $this->assertStringContainsString('Thiết bị công nghiệp', $html);
        $this->assertStringContainsString('Dịch vụ cho thuê', $html);
        $this->assertStringContainsString('href="/ghe-massage/ghe-massage-cao-cap"', $html);
        $this->assertStringContainsString('href="/thue-xe-nang-dien"', $html);

        foreach (['/cua-hang' => 'Showroom', '/tin-tuc' => 'Tin tức', '/bao-gia' => 'Báo giá doanh nghiệp', '/tra-cuu-don-hang' => 'Tra cứu đơn hàng'] as $url => $label) {
            $this->assertStringContainsString('href="'.$url.'"', $html);
            $this->assertStringContainsString($label, $html);
        }

        // Mobile: drawer and bottom bar.
        $this->assertStringContainsString('id="mobile-menu"', $html);
        $this->assertStringContainsString('data-drawer-open="menu"', $html);
        $this->assertStringContainsString('aria-label="Truy cập nhanh"', $html);

        foreach (['Trang chủ', 'Danh mục', 'Gọi mua', 'Giỏ hàng', 'Tài khoản'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        // Floating contacts, toasts, modal stack.
        $this->assertStringContainsString('Tư vấn ngay', $html);
        $this->assertStringContainsString('Chat Zalo', $html);
        $this->assertStringContainsString('Chat Messenger', $html);
        $this->assertStringContainsString('id="toast-region"', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString('id="modal-callback-title"', $html);
        $this->assertStringContainsString('name="website"', $html);

        // Footer.
        $this->assertStringContainsString('CÔNG TY TNHH ĐẦU TƯ VÀ THƯƠNG MẠI DỊCH VỤ NHÂN HÒA', $html);
        $this->assertStringContainsString('Mã số thuế: 0111271439', $html);
        $this->assertStringContainsString('745-747 Quang Trung', $html);
        $this->assertStringContainsString('08:00 – 22:00', $html);
        $this->assertStringContainsString('Chính sách bảo hành', $html);
        $this->assertStringContainsString('Hướng dẫn trả góp', $html);
        $this->assertStringContainsString('Về Toshiko', $html);

        foreach (['Tiền mặt', 'Chuyển khoản', 'VNPay', 'MoMo', 'ZaloPay', 'Thẻ quốc tế', 'Trả góp 0%'] as $method) {
            $this->assertStringContainsString($method, $html);
        }

        $this->assertStringContainsString('Được tìm kiếm nhiều nhất', $html);
        $this->assertStringContainsString('© 2014 – '.date('Y').' Toshiko Việt Nam', $html);
    }

    public function test_no_element_carries_a_duplicate_attribute_or_id(): void
    {
        $this->seedMenu();

        $html = $this->page();

        preg_match_all('/<[a-z][^>]*>/i', $html, $tags);

        foreach ($tags[0] as $tag) {
            preg_match_all('/\s([a-zA-Z_:@.][-a-zA-Z0-9_:.@]*)(?==|\s|>)/', preg_replace('/"[^"]*"/', '""', $tag), $names);
            $this->assertSame(array_unique($names[1]), $names[1], 'Duplicate attribute in '.$tag);
        }

        preg_match_all('/\sid="([^"]+)"/', $html, $ids);
        $this->assertSame(array_values(array_unique($ids[1])), $ids[1], 'Duplicate id in the layout.');
    }

    public function test_the_layout_html_is_the_same_for_every_visitor(): void
    {
        $this->seedMenu();

        $anonymous = $this->page();

        // A logged-in customer with a cart, a flash message and old input.
        $this->actingAsCustomer(Customer::factory()->create(['name' => 'Trần Thị Khách Quen', 'phone' => '0912345678']));
        session()->put('cart', ['lines' => [['product_id' => 1, 'quantity' => 7]], 'count' => 7]);
        session()->put('compare', [1, 2, 3]);
        session()->flash('status', 'Đã thêm vào giỏ hàng');
        session()->flashInput(['q' => 'từ khoá bí mật', 'phone' => '0912345678']);

        $customer = $this->page();

        $strip = static fn (string $html): string => preg_replace('/name="_token" value="[^"]*"/', 'name="_token" value=""', $html);

        $this->assertSame($strip($anonymous), $strip($customer));

        $this->assertStringNotContainsString('Trần Thị Khách Quen', $customer);
        $this->assertStringNotContainsString('0912345678', $customer);
        $this->assertStringNotContainsString('từ khoá bí mật', $customer);
        $this->assertStringNotContainsString('Đã thêm vào giỏ hàng', $customer);
        $this->assertStringNotContainsString('csrf-token', $customer);

        // Badges are empty placeholders that JavaScript fills.
        $this->assertSame(2, preg_match_all('/<span data-cart-count hidden class="[^"]*"><\/span>/', $customer));
        $this->assertSame(0, preg_match('/data-cart-count[^>]*>\s*\d/', $customer));
    }

    public function test_the_current_section_is_marked_in_the_menu(): void
    {
        $this->seedMenu();

        $html = $this->get('/__styleguide')->assertOk()->getContent();
        $this->assertStringNotContainsString('aria-current="page" class="relative inline-flex', $html);

        $this->app['request']->server->set('REQUEST_URI', '/ghe-massage/ghe-massage-cao-cap');
        $this->app->instance('request', Request::create('/ghe-massage/ghe-massage-cao-cap'));

        $this->assertMatchesRegularExpression('#href="/ghe-massage"\s+aria-current="page"#', $this->page());
    }

    public function test_the_promo_bar_comes_from_settings_and_hides_when_empty(): void
    {
        $this->assertStringContainsString('Miễn phí giao hàng và lắp đặt toàn quốc', $this->page());

        Settings::set('site.promo_bar_text', 'Black Friday: giảm đến 50% <b>hôm nay</b>');
        Settings::set('site.promo_bar_url', '/khuyen-mai');

        $html = $this->page();

        $this->assertStringContainsString('Black Friday: giảm đến 50% &lt;b&gt;hôm nay&lt;/b&gt;', $html);
        $this->assertStringContainsString('href="/khuyen-mai"', $html);
        $this->assertStringContainsString('Xem ưu đãi', $html);

        Settings::set('site.promo_bar_text', '');

        $this->assertStringNotContainsString('Xem ưu đãi', $this->page());
    }

    public function test_options_switch_off_the_bottom_bar_and_the_floating_contacts(): void
    {
        $html = $this->page(attributes: ':bottom-bar="false" :floating="false"');

        $this->assertStringNotContainsString('aria-label="Truy cập nhanh"', $html);
        $this->assertStringNotContainsString('has-bottom-bar', $html);
        $this->assertStringNotContainsString('Chat Messenger', $html);
        $this->assertStringContainsString('<body', $html);
    }

    public function test_stacks_reach_the_head_and_the_end_of_the_body(): void
    {
        $html = $this->page('@push("head")<link rel="preload" as="image" href="/hero.webp">@endpush @push("modals")<div id="page-modal"></div>@endpush @push("scripts")<script id="page-script"></script>@endpush <h1>Stack</h1>');

        $this->assertLessThan(strpos($html, '</head>'), strpos($html, 'href="/hero.webp"'));
        $this->assertGreaterThan(strpos($html, '</footer>'), strpos($html, 'id="page-modal"'));
        $this->assertGreaterThan(strpos($html, 'id="page-modal"'), strpos($html, 'id="page-script"'));
    }

    // ---------------------------------------------------------------
    // Tracking
    // ---------------------------------------------------------------

    public function test_no_tracking_code_is_printed_without_ids(): void
    {
        $html = $this->page();

        foreach (['googletagmanager', 'fbevents', 'analytics.tiktok', 'dataLayer', 'fbq('] as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }

    public function test_configured_trackers_are_bootstrapped_without_blocking_scripts(): void
    {
        Settings::setMany([
            'tracking.gtm_id' => 'GTM-ABC1234',
            'tracking.ga4_id' => 'G-TEST12345',
            'tracking.meta_pixel_id' => '123456789012345',
            'tracking.tiktok_pixel_id' => 'CABCDEFGHIJKLMNOPQRS',
            'tracking.head_html' => '<meta name="facebook-domain-verification" content="abc">',
            'tracking.body_html' => '<div id="custom-body-snippet"></div>',
        ]);

        $html = $this->page();
        $head = substr($html, 0, strpos($html, '</head>'));
        $body = substr($html, strpos($html, '<body'));

        $this->assertStringContainsString('https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234', $head);
        $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-TEST12345', $head);
        $this->assertStringContainsString("gtag('config', \"G-TEST12345\")", $head);
        $this->assertStringContainsString("fbq('init', \"123456789012345\")", $head);
        $this->assertStringContainsString('sdkid=CABCDEFGHIJKLMNOPQRS', $head);
        $this->assertStringContainsString('"gtm":true', $head);
        $this->assertStringContainsString('<meta name="facebook-domain-verification" content="abc">', $head);

        // Third-party scripts are injected after load: no <script src> to another host in the HTML.
        $this->assertSame(0, preg_match('#<script[^>]+src="https?://#', $html));

        $this->assertStringContainsString('https://www.googletagmanager.com/ns.html?id=GTM-ABC1234', $body);
        $this->assertStringContainsString('https://www.facebook.com/tr?id=123456789012345', $body);
        $this->assertStringContainsString('<div id="custom-body-snippet"></div>', $body);
        $this->assertLessThan(strpos($body, 'href="#main"'), strpos($body, 'ns.html'));
    }

    public function test_malformed_tracking_ids_are_ignored(): void
    {
        Settings::setMany([
            'tracking.gtm_id' => "GTM-X');alert(1);//",
            'tracking.ga4_id' => 'UA-12345-1',
            'tracking.meta_pixel_id' => '12345"><script>',
            'tracking.tiktok_pixel_id' => 'abc',
        ]);

        $html = $this->page();

        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('googletagmanager', $html);
        $this->assertStringNotContainsString('fbevents', $html);
        $this->assertStringNotContainsString('analytics.tiktok', $html);
    }

    // ---------------------------------------------------------------
    // Minimal layout
    // ---------------------------------------------------------------

    public function test_the_minimal_layout_is_slim_and_noindex_by_default(): void
    {
        $this->seedMenu();

        $html = Blade::render('<x-layouts.minimal back-url="/gio-hang" back-label="Quay lại giỏ hàng"><h1>Thanh toán</h1></x-layouts.minimal>');

        $this->assertStringContainsString('<html lang="vi">', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
        $this->assertStringContainsString('href="/gio-hang"', $html);
        $this->assertStringContainsString('Quay lại giỏ hàng', $html);
        $this->assertStringContainsString('href="tel:0981580000"', $html);
        $this->assertStringContainsString('href="#main"', $html);
        $this->assertStringContainsString('<main id="main"', $html);
        $this->assertStringContainsString('id="toast-region"', $html);
        $this->assertStringContainsString('Toshiko Việt Nam', $html);

        $this->assertStringNotContainsString('id="mega-menu"', $html);
        $this->assertStringNotContainsString('id="mobile-menu"', $html);
        $this->assertStringNotContainsString('aria-label="Truy cập nhanh"', $html);
        $this->assertStringNotContainsString('Được tìm kiếm nhiều nhất', $html);

        $indexable = Blade::render('<x-layouts.minimal :seo="$seo"><h1>Tra cứu đơn hàng</h1></x-layouts.minimal>', ['seo' => SeoData::make('Tra cứu đơn hàng')]);

        $this->assertStringContainsString('index, follow, max-image-preview:large', $indexable);
        $this->assertStringContainsString('<title>Tra cứu đơn hàng | Toshiko</title>', $indexable);
    }

    // ---------------------------------------------------------------
    // Error pages
    // ---------------------------------------------------------------

    public function test_an_unknown_url_gets_the_storefront_404_page(): void
    {
        $this->seedMenu();

        $response = $this->get('/khong-co-trang-nay');

        $response->assertNotFound();
        $response->assertSee('Không tìm thấy trang bạn cần');
        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
        $response->assertSee('id="error-search"', false);
        $response->assertSee('Danh mục được xem nhiều');
        $response->assertSee('href="/ghe-massage"', false);
        $response->assertSee('id="mega-menu"', false);
        $response->assertSee('Về trang chủ');

        $this->getJson('/khong-co-trang-nay')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_419_and_429_pages_render_in_the_layout_with_a_retry_button(): void
    {
        foreach ([419 => 'Phiên làm việc đã hết hạn', 429 => 'Bạn thao tác quá nhanh'] as $status => $title) {
            $html = view('errors.'.$status)->render();

            $this->assertStringContainsString($title, $html);
            $this->assertStringContainsString('Tải lại trang', $html);
            $this->assertStringContainsString('noindex, follow', $html);
            $this->assertStringContainsString('<footer', $html);
            $this->assertSame(1, substr_count($html, '<h1'));
        }
    }

    public function test_500_and_503_pages_render_without_database_cache_or_settings(): void
    {
        $this->seedMenu();
        Settings::set('site.name', 'Tên từ cơ sở dữ liệu');
        Settings::set('tracking.gtm_id', 'GTM-ABC1234');

        // With the database cache store every cache read is a query too, so "no query" below
        // also proves that neither the settings map nor the navigation cache was touched.
        config(['cache.default' => 'database']);
        $this->app['cache']->setDefaultDriver('database');
        $this->app->forgetInstance('kernel.settings.memo');
        $this->app->forgetInstance('kernel.navigation.memo');

        foreach ([500 => 'Đã có lỗi xảy ra', 503 => 'Website đang bảo trì'] as $status => $title) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $html = view('errors.'.$status)->render();

            $this->assertSame([], array_column(DB::getQueryLog(), 'query'), "The {$status} page must not query the database or the cache.");

            $this->assertStringContainsString('<html lang="vi">', $html);
            $this->assertStringContainsString($title, $html);
            $this->assertStringContainsString((string) $status, $html);
            $this->assertStringContainsString('noindex, follow', $html);
            $this->assertSame(1, substr_count($html, '<h1'));

            // Static header and footer: defaults from config, the fallback categories, no tracking.
            $this->assertStringContainsString('0981 580 000', $html);
            $this->assertStringContainsString('href="/ghe-massage"', $html);
            $this->assertStringContainsString('href="/may-chay-bo"', $html);
            $this->assertStringContainsString('<footer', $html);
            $this->assertStringContainsString('id="error-search"', $html);
            $this->assertStringNotContainsString('Tên từ cơ sở dữ liệu', $html);
            $this->assertStringNotContainsString('googletagmanager', $html);
            $this->assertStringNotContainsString('ld+json', $html);
            $this->assertStringNotContainsString('data-modal-open="callback"', $html);
            $this->assertStringNotContainsString('action="/yeu-cau-goi-lai"', $html);
        }

        // Control: the normal layout does read settings and navigation through the cache.
        DB::flushQueryLog();
        view('errors.404')->render();
        $this->assertNotSame([], DB::getQueryLog());
    }

    public function test_the_500_page_is_what_a_server_error_shows_in_production(): void
    {
        config(['app.debug' => false]);

        Route::get('/__boom', static fn () => throw new \RuntimeException('Nổ'));

        $response = $this->get('/__boom');

        $response->assertStatus(500);
        $response->assertSee('Đã có lỗi xảy ra');
        $response->assertDontSee('Nổ');
        $response->assertSee('0981 580 000');
    }
}
