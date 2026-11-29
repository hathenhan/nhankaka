<?php

namespace Tests\Feature\Models;

use App\Enums\BannerPlacement;
use App\Enums\FooterGroup;
use App\Enums\Region;
use App\Enums\StoreType;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Redirect;
use App\Models\Store;

class ContentModelsTest extends ModelTestCase
{
    public function test_post_url_category_and_slug(): void
    {
        $category = PostCategory::factory()->create(['slug' => 'tu-van-chon-mua']);
        $post = Post::factory()->published()->inCategory($category)->create(['slug' => 'kinh-nghiem-chon-ghe-massage']);

        $this->assertSame('/tin-tuc/kinh-nghiem-chon-ghe-massage', $post->url);
        $this->assertSame('/tin-tuc/tu-van-chon-mua', $category->url);
        $this->assertTrue($post->category->is($category));
        $this->assertTrue($category->posts->first()->is($post));

        $generated = Post::create(['title' => 'Nên thuê hay mua xe nâng điện?', 'content' => '<p>…</p>']);
        $duplicate = Post::create(['title' => 'Nên thuê hay mua xe nâng điện?', 'content' => '<p>…</p>']);
        $this->assertSame('nen-thue-hay-mua-xe-nang-dien', $generated->slug);
        $this->assertSame('nen-thue-hay-mua-xe-nang-dien-2', $duplicate->slug);

        $category->delete();
        $this->assertNull($post->fresh()->post_category_id, 'Posts survive their category.');
    }

    public function test_post_published_scope(): void
    {
        $published = Post::factory()->published()->create(['published_at' => now()->subDays(2)]);
        $undated = Post::factory()->create(['is_published' => true, 'published_at' => null]);
        $newest = Post::factory()->published()->create(['published_at' => now()->subHour()]);
        $draft = Post::factory()->create();
        $scheduled = Post::factory()->scheduled()->create();
        $unpublishedButDated = Post::factory()->create(['is_published' => false, 'published_at' => now()->subDay()]);

        $ids = Post::query()->published()->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$published->id, $undated->id, $newest->id], $ids);
        $this->assertNotContains($draft->id, $ids);
        $this->assertNotContains($scheduled->id, $ids);
        $this->assertNotContains($unpublishedButDated->id, $ids);

        $this->assertSame(
            [$newest->id, $published->id, $undated->id],
            Post::query()->published()->latestPublished()->pluck('id')->all(),
        );
        $this->assertContains($scheduled->id, Post::query()->published(now()->addMonth())->pluck('id')->all());

        $this->assertTrue($published->isPublished());
        $this->assertTrue($undated->isPublished());
        $this->assertFalse($scheduled->isPublished());
        $this->assertFalse($draft->isPublished());
    }

    public function test_post_casts_and_defaults(): void
    {
        $post = Post::create([
            'title' => 'Cách bảo dưỡng pin lithium',
            'content' => '<p>Nội dung</p>',
            'faqs' => [['q' => 'Bao lâu sạc một lần?', 'a' => 'Khi pin còn 20%.']],
        ])->fresh();

        $this->assertFalse($post->is_published);
        $this->assertSame(0, $post->view_count);
        $this->assertNull($post->published_at);
        $this->assertSame([['q' => 'Bao lâu sạc một lần?', 'a' => 'Khi pin còn 20%.']], $post->faqs);
    }

    public function test_post_category_scopes(): void
    {
        $b = PostCategory::factory()->create(['name' => 'B', 'sort_order' => 2]);
        $a = PostCategory::factory()->create(['name' => 'A', 'sort_order' => 1]);
        PostCategory::factory()->inactive()->create(['sort_order' => 0]);

        $this->assertSame([$a->id, $b->id], PostCategory::query()->active()->ordered()->pluck('id')->all());
        $this->assertSame('suc-khoe-doi-song', PostCategory::create(['name' => 'Sức khoẻ & đời sống'])->slug);
    }

    public function test_page_url_scopes_and_casts(): void
    {
        $policy = Page::factory()->create(['slug' => 'chinh-sach-bao-hanh', 'sort_order' => 2, 'title' => 'Chính sách bảo hành']);
        $guide = Page::factory()->inGroup(FooterGroup::Guide)->create(['slug' => 'huong-dan-dat-hang']);
        $first = Page::factory()->create(['sort_order' => 1, 'title' => 'Chính sách đổi trả']);
        $hidden = Page::factory()->inactive()->create();
        $loose = Page::factory()->inGroup(null)->create();

        $this->assertSame('/chinh-sach-bao-hanh', $policy->url);
        $this->assertSame(FooterGroup::Guide, $guide->fresh()->footer_group);
        $this->assertNull($loose->fresh()->footer_group);

        $this->assertSame(
            [$first->id, $policy->id],
            Page::query()->active()->inFooterGroup(FooterGroup::Policy)->ordered()->pluck('id')->all(),
        );
        $this->assertSame([$guide->id], Page::query()->active()->inFooterGroup(FooterGroup::Guide)->pluck('id')->all());
        $this->assertNotContains($hidden->id, Page::query()->active()->pluck('id')->all());

        $this->assertSame('gioi-thieu-toshiko', Page::create(['title' => 'Giới thiệu Toshiko', 'content' => '<p>…</p>'])->slug);
    }

    public function test_store_url_scopes_and_casts(): void
    {
        $north = Store::factory()->inRegion(Region::North)->create(['slug' => 'showroom-nguyen-trai', 'sort_order' => 2, 'latitude' => 20.9951234, 'longitude' => 105.8087654]);
        $south = Store::factory()->inRegion(Region::South)->dealer()->create(['sort_order' => 1]);
        $closed = Store::factory()->inRegion(Region::North)->inactive()->create();
        $noMap = Store::factory()->create(['latitude' => null, 'longitude' => null]);

        $this->assertSame('/cua-hang/showroom-nguyen-trai', $north->url);

        $fresh = $north->fresh();
        $this->assertSame(Region::North, $fresh->region);
        $this->assertSame(StoreType::Showroom, $fresh->type);
        $this->assertSame(20.9951234, $fresh->latitude);
        $this->assertSame(105.8087654, $fresh->longitude);
        $this->assertTrue($fresh->hasCoordinates());
        $this->assertFalse($noMap->fresh()->hasCoordinates());
        $this->assertSame(StoreType::Dealer, $south->fresh()->type);
        $this->assertStringStartsWith('Đại lý Toshiko', $south->name);

        $activeIds = Store::query()->active()->pluck('id')->all();
        $this->assertContains($north->id, $activeIds);
        $this->assertNotContains($closed->id, $activeIds);
        $this->assertSame([$north->id], Store::query()->active()->inRegion(Region::North)->whereKeyNot($noMap->id)->pluck('id')->all());
        $this->assertSame($south->id, Store::query()->active()->whereIn('id', [$north->id, $south->id])->ordered()->first()->id);
    }

    public function test_banner_active_scope_filters_by_placement_and_time_window(): void
    {
        $now = now()->startOfSecond();

        $second = Banner::factory()->create(['sort_order' => 2]);
        $first = Banner::factory()->create(['sort_order' => 1]);
        $windowed = Banner::factory()->create(['sort_order' => 3, 'starts_at' => $now->copy()->subDay(), 'ends_at' => $now->copy()->addDay()]);
        $inactive = Banner::factory()->inactive()->create();
        $scheduled = Banner::factory()->scheduled()->create();
        $expired = Banner::factory()->expired()->create();
        $endsNow = Banner::factory()->create(['ends_at' => $now]);
        $popup = Banner::factory()->placement(BannerPlacement::Popup)->create();
        $category = Category::factory()->create();
        $categoryTop = Banner::factory()->forCategory($category)->create();

        $this->assertSame(
            [$first->id, $second->id, $windowed->id],
            Banner::query()->active(BannerPlacement::HomeHero, $now)->pluck('id')->all(),
            'Home hero banners running now, in display order.',
        );
        $this->assertSame([$popup->id], Banner::query()->active(BannerPlacement::Popup, $now)->pluck('id')->all());
        $this->assertSame([$popup->id], Banner::query()->active('popup', $now)->pluck('id')->all());
        $this->assertSame([$categoryTop->id], Banner::query()->active(BannerPlacement::CategoryTop, $now)->where('category_id', $category->id)->pluck('id')->all());

        $all = Banner::query()->active(null, $now)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$first->id, $second->id, $windowed->id, $popup->id, $categoryTop->id], $all);
        $this->assertNotContains($inactive->id, $all);
        $this->assertNotContains($scheduled->id, $all);
        $this->assertNotContains($expired->id, $all);
        $this->assertNotContains($endsNow->id, $all, 'ends_at is exclusive.');

        $this->assertContains($scheduled->id, Banner::query()->active(BannerPlacement::HomeHero, $now->copy()->addDays(2))->pluck('id')->all());

        $this->assertTrue($windowed->isActiveAt($now));
        $this->assertFalse($scheduled->isActiveAt($now));
        $this->assertFalse($expired->isActiveAt($now));
        $this->assertFalse($inactive->isActiveAt($now));
        $this->assertSame(BannerPlacement::CategoryTop, $categoryTop->fresh()->placement);

        $category->delete();
        $this->assertNull($categoryTop->fresh()->category_id);
    }

    public function test_redirect_normalises_the_source_path(): void
    {
        $this->assertSame('/ghe-massage-cu', Redirect::normalizePath('ghe-massage-cu/'));
        $this->assertSame('/ghe-massage-cu', Redirect::normalizePath('/ghe-massage-cu?utm_source=zalo#top'));
        $this->assertSame('/a/b', Redirect::normalizePath('https://toshiko.vn/a/b/'));
        $this->assertSame('/', Redirect::normalizePath('/'));
        $this->assertSame('/', Redirect::normalizePath(''));
        $this->assertSame('/', Redirect::normalizePath('https://toshiko.vn'));

        $redirect = Redirect::factory()->create(['from_path' => 'san-pham/ghe-massage-t90/?ref=old', 'to_url' => '/ghe-massage/ghe-massage-toshiko-t90']);

        $this->assertSame('/san-pham/ghe-massage-t90', $redirect->from_path);
        $this->assertSame(301, $redirect->fresh()->status_code);
        $this->assertSame(0, $redirect->fresh()->hits);
        $this->assertSame(302, Redirect::factory()->temporary()->create()->status_code);
    }

    public function test_redirect_lookup_only_returns_active_rows(): void
    {
        $active = Redirect::factory()->create(['from_path' => '/cu']);
        Redirect::factory()->inactive()->create(['from_path' => '/tat']);

        $this->assertTrue(Redirect::findForPath('/cu/')->is($active));
        $this->assertTrue(Redirect::findForPath('cu?x=1')->is($active));
        $this->assertNull(Redirect::findForPath('/tat'));
        $this->assertNull(Redirect::findForPath('/khong-co'));
        $this->assertSame([$active->id], Redirect::query()->active()->pluck('id')->all());
    }

    public function test_brand_scopes_and_slug(): void
    {
        $b = Brand::factory()->create(['name' => 'Toshiko Power', 'sort_order' => 2]);
        $a = Brand::factory()->create(['name' => 'Toshiko Care', 'sort_order' => 1]);
        Brand::factory()->inactive()->create();

        $this->assertSame([$a->id, $b->id], Brand::query()->active()->ordered()->pluck('id')->all());
        $this->assertSame('toshiko-ice', Brand::create(['name' => 'Toshiko Ice'])->slug);
        $this->assertTrue(Brand::create(['name' => 'Toshiko Ice 2'])->fresh()->is_active);
    }
}
