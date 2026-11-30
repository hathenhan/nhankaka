<?php

namespace Tests\Feature\Content;

use App\Enums\Region;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_renders_cards_with_data_attributes_and_counts(): void
    {
        Store::factory()->inRegion(Region::North)->create(['name' => 'Showroom Hà Nội', 'slug' => 'ha-noi', 'province_code' => 'ha-noi', 'latitude' => 21.0285, 'longitude' => 105.8542]);
        Store::factory()->inRegion(Region::South)->dealer()->create(['name' => 'Đại lý Cần Thơ', 'slug' => 'can-tho', 'province_code' => 'can-tho', 'latitude' => null, 'longitude' => null]);
        Store::factory()->inactive()->create(['name' => 'Cửa hàng đã đóng']);

        $response = $this->get('/cua-hang')->assertOk();
        $html = $response->getContent();

        $response->assertSee('Hệ thống cửa hàng Toshiko')
            ->assertSee('2 điểm bán')
            ->assertSee('Miền Bắc (1)')
            ->assertSee('Miền Nam (1)')
            ->assertSee('Miền Trung (0)')
            ->assertSee('Showroom gần bạn')
            ->assertSee('id="gan-toi"', false)
            ->assertDontSee('Cửa hàng đã đóng');
        $this->assertSame(2, preg_match_all('/<li\s+data-store\b/', $html));
        $this->assertStringContainsString('data-region="north"', $html);
        $this->assertStringContainsString('data-province="ha-noi"', $html);
        $this->assertStringContainsString('data-lat="21.0285" data-lng="105.8542"', $html);
        $this->assertStringContainsString('data-type="dealer"', $html);
        $this->assertStringContainsString('Chỉ đường', $html);
        $this->assertStringContainsString('tel:', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_directions_link_uses_map_url_or_builds_a_search_url(): void
    {
        Store::factory()->create(['slug' => 'co-map', 'map_url' => 'https://maps.app.goo.gl/abc']);
        Store::factory()->create(['slug' => 'khong-map', 'map_url' => null, 'latitude' => null, 'longitude' => null, 'name' => 'Toshiko X', 'address' => '1 Phố Y, Hà Nội']);

        $this->get('/cua-hang/co-map')->assertSee('href="https://maps.app.goo.gl/abc"', false);
        $this->get('/cua-hang/khong-map')->assertSee('https://www.google.com/maps/search/?api=1&amp;query='.rawurlencode('Toshiko X, 1 Phố Y, Hà Nội'), false);
    }

    public function test_store_page_has_local_business_schema_nearby_stores_and_lazy_map(): void
    {
        $store = Store::factory()->create(['name' => 'Toshiko Vũng Tàu', 'slug' => 'vung-tau', 'province_code' => 'ho-chi-minh', 'address' => '227 Thống Nhất', 'phone' => '0981580000']);
        Store::factory()->create(['name' => 'Toshiko Quận 7', 'slug' => 'quan-7', 'province_code' => 'ho-chi-minh']);
        Store::factory()->create(['name' => 'Toshiko Hải Phòng', 'slug' => 'hai-phong', 'province_code' => 'hai-phong']);
        Product::factory()->featured()->create(['name' => 'Ghế nổi bật trưng bày']);

        $response = $this->get($store->url)->assertOk();
        $html = $response->getContent();

        $response->assertSee('Toshiko Vũng Tàu')
            ->assertSee('227 Thống Nhất')
            ->assertSee('Toshiko Quận 7')
            ->assertDontSee('Toshiko Hải Phòng')
            ->assertSee('Ghế nổi bật trưng bày')
            ->assertSee('Xem bản đồ')
            ->assertSee('0981 580 000')
            ->assertSee('href="tel:0981580000"', false);
        $this->assertStringNotContainsString(' src="https://www.google.com/maps', $html);
        $this->assertStringContainsString('x-data="mapFacade(', $html);

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
        $graph = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $types = array_column($graph, '@type');
        $this->assertContains('Store', $types);
        $this->assertContains('BreadcrumbList', $types);
    }

    public function test_inactive_or_unknown_store_is_404(): void
    {
        Store::factory()->inactive()->create(['slug' => 'dong-cua']);

        $this->get('/cua-hang/dong-cua')->assertNotFound();
        $this->get('/cua-hang/khong-co')->assertNotFound();
    }
}
