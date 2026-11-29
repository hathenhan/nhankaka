<?php

namespace Tests\Feature\Admin\Ops;

use App\Enums\BannerPlacement;
use App\Filament\Resources\Content\Banners\Pages\ManageBanners;
use App\Filament\Resources\Content\Pages\Pages\CreatePage;
use App\Filament\Resources\Content\Pages\Pages\EditPage;
use App\Filament\Resources\Content\PostCategories\Pages\ManagePostCategories;
use App\Filament\Resources\Content\Posts\Pages\CreatePost;
use App\Filament\Resources\Content\Posts\Pages\EditPost;
use App\Filament\Resources\Content\Posts\Pages\ListPosts;
use App\Filament\Resources\Content\Redirects\Pages\ManageRedirects;
use App\Filament\Resources\Content\Redirects\RedirectRules;
use App\Filament\Resources\Content\Stores\Pages\ManageStores;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Redirect;
use App\Models\Store;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ContentResourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_content_page_renders_for_admin(): void
    {
        $this->actingAsAdmin();

        $post = Post::factory()->create();
        $page = Page::factory()->create();
        PostCategory::factory()->create();
        Store::factory()->create();
        Banner::factory()->create();
        Redirect::factory()->create();

        foreach (['posts', 'post-categories', 'pages', 'stores', 'banners', 'redirects', 'posts/create', 'pages/create'] as $path) {
            $this->get('/backend/'.$path)->assertOk();
        }

        $this->get('/backend/posts/'.$post->id.'/edit')->assertOk()->assertSee($post->title);
        $this->get('/backend/pages/'.$page->id.'/edit')->assertOk();
    }

    public function test_post_is_created_with_cover_faqs_and_published_now(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();
        $category = PostCategory::factory()->create();

        Livewire::test(CreatePost::class)
            ->fillForm([
                'title' => 'Cách chọn ghế massage',
                'post_category_id' => $category->id,
                'content' => '<p>Nội dung <script>alert(1)</script>bài viết</p>',
                'image_path' => UploadedFile::fake()->image('cover.jpg', 1200, 630),
                'faqs' => [['q' => 'Bảo hành bao lâu?', 'a' => '5 năm']],
                'is_published' => true,
                'meta_title' => 'Chọn ghế massage',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $post = Post::query()->where('title', 'Cách chọn ghế massage')->firstOrFail();
        $this->assertSame('cach-chon-ghe-massage', $post->slug);
        $this->assertTrue($post->isPublished());
        $this->assertStringStartsWith('posts/', $post->image_path);
        Storage::disk('public')->assertExists($post->image_path);
        $this->assertSame([['q' => 'Bảo hành bao lâu?', 'a' => '5 năm']], $post->faqs);
        $this->assertStringNotContainsString('<script', $post->content);
    }

    public function test_post_can_be_scheduled_and_draft_stays_hidden(): void
    {
        $this->actingAsAdmin();
        $later = now()->addDays(3)->startOfMinute();

        Livewire::test(CreatePost::class)
            ->fillForm(['title' => 'Bài hẹn giờ', 'content' => '<p>x</p>', 'is_published' => true, 'published_at' => $later->toDateTimeString()])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreatePost::class)
            ->fillForm(['title' => 'Bài nháp', 'content' => '<p>x</p>', 'is_published' => false])
            ->call('create')
            ->assertHasNoFormErrors();

        $scheduled = Post::query()->where('title', 'Bài hẹn giờ')->firstOrFail();
        $draft = Post::query()->where('title', 'Bài nháp')->firstOrFail();

        $this->assertTrue($scheduled->is_published);
        $this->assertFalse($scheduled->isPublished(), 'a future date keeps the post hidden');
        $this->assertFalse($draft->isPublished());
        $this->assertSame([], Post::query()->published()->whereIn('id', [$scheduled->id, $draft->id])->pluck('id')->all());

        Livewire::test(ListPosts::class)->filterTable('scheduled', true)->assertCanSeeTableRecords([$scheduled])->assertCanNotSeeTableRecords([$draft]);
    }

    public function test_post_slug_cannot_collide_with_a_blog_category_or_another_post(): void
    {
        $this->actingAsAdmin();
        PostCategory::factory()->create(['slug' => 'tu-van']);
        $existing = Post::factory()->create(['slug' => 'bai-mau']);

        Livewire::test(CreatePost::class)
            ->fillForm(['title' => 'A', 'slug' => 'tu-van', 'content' => '<p>x</p>'])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        Livewire::test(CreatePost::class)
            ->fillForm(['title' => 'B', 'slug' => 'bai-mau', 'content' => '<p>x</p>'])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        Livewire::test(EditPost::class, ['record' => $existing->getKey()])
            ->fillForm(['title' => 'Đổi tên'])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_page_slug_rejects_reserved_and_taken_root_slugs(): void
    {
        $this->actingAsAdmin();
        Category::factory()->create(['slug' => 'ghe-massage', 'parent_id' => null]);
        $page = Page::factory()->create(['slug' => 'chinh-sach-bao-hanh']);

        foreach (['ghe-massage', 'backend', 'gio-hang', 'chinh-sach-bao-hanh'] as $slug) {
            Livewire::test(CreatePage::class)
                ->fillForm(['title' => 'Trang mới', 'slug' => $slug, 'content' => '<p>x</p>'])
                ->call('create')
                ->assertHasFormErrors(['slug']);
        }

        Livewire::test(CreatePage::class)
            ->fillForm(['title' => 'Giới thiệu công ty', 'slug' => 'gioi-thieu-cong-ty', 'content' => '<p>x</p>', 'footer_group' => 'about'])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->fillForm(['title' => 'Chính sách bảo hành mới'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Page::query()->where('slug', 'gioi-thieu-cong-ty')->exists());
    }

    public function test_store_region_follows_the_province_and_coordinates_are_checked(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageStores::class)
            ->callAction(TestAction::make('create'), [
                'name' => 'Showroom Hà Nội', 'type' => 'showroom', 'province_code' => 'ha-noi', 'region' => 'north',
                'address' => '745 Quang Trung', 'latitude' => '95', 'longitude' => '105.8',
            ])
            ->assertHasActionErrors(['latitude']);

        Livewire::test(ManageStores::class)
            ->callAction(TestAction::make('create'), [
                'name' => 'Showroom Hà Nội', 'type' => 'showroom', 'province_code' => 'ha-noi', 'region' => 'north',
                'address' => '745 Quang Trung', 'latitude' => '20.9871', 'longitude' => '105.8412', 'opening_hours' => '08:00 – 22:00',
            ])
            ->assertHasNoActionErrors();

        $store = Store::query()->where('name', 'Showroom Hà Nội')->firstOrFail();
        $this->assertSame('showroom-ha-noi', $store->slug);
        $this->assertEqualsWithDelta(20.9871, $store->latitude, 0.0001);
    }

    public function test_banner_needs_a_category_for_category_top_and_stores_both_images(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();
        $category = Category::factory()->create(['parent_id' => null]);

        Livewire::test(ManageBanners::class)
            ->callAction(TestAction::make('create'), [
                'placement' => BannerPlacement::CategoryTop->value, 'title' => 'Giảm giá', 'sort_order' => 0,
                'image_path' => UploadedFile::fake()->image('d.jpg', 1320, 280),
            ])
            ->assertHasActionErrors(['category_id']);

        Livewire::test(ManageBanners::class)
            ->callAction(TestAction::make('create'), [
                'placement' => BannerPlacement::CategoryTop->value, 'title' => 'Giảm giá', 'sort_order' => 0, 'category_id' => $category->id,
                'image_path' => UploadedFile::fake()->image('d.jpg', 1320, 280),
                'mobile_image_path' => UploadedFile::fake()->image('m.jpg', 750, 300),
                'link_url' => '/ghe-massage', 'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $banner = Banner::query()->where('title', 'Giảm giá')->firstOrFail();
        $this->assertStringStartsWith('banners/', $banner->image_path);
        $this->assertStringStartsWith('banners/', $banner->mobile_image_path);

        Livewire::test(ManageBanners::class)
            ->callAction(TestAction::make('create'), [
                'placement' => 'home_hero', 'title' => 'Sai ngày', 'sort_order' => 0, 'link_url' => 'javascript:alert(1)',
                'image_path' => UploadedFile::fake()->image('d.jpg', 1600, 600),
                'starts_at' => now()->addDay()->toDateTimeString(), 'ends_at' => now()->toDateTimeString(),
            ])
            ->assertHasActionErrors(['link_url', 'ends_at']);
    }

    public function test_redirect_normalises_the_path_and_rejects_loops(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageRedirects::class)
            ->callAction(TestAction::make('create'), ['from_path' => 'https://toshiko.vn/ghe-cu/?utm=1', 'to_url' => '/ghe-moi', 'status_code' => 301, 'is_active' => true])
            ->assertHasNoActionErrors();

        $this->assertSame('/ghe-cu', Redirect::query()->firstOrFail()->from_path);

        // Same source and target.
        Livewire::test(ManageRedirects::class)
            ->callAction(TestAction::make('create'), ['from_path' => '/a', 'to_url' => '/a/', 'status_code' => 301])
            ->assertHasActionErrors(['to_url']);

        // /ghe-moi -> /ghe-cu would close the loop through the existing rule.
        Livewire::test(ManageRedirects::class)
            ->callAction(TestAction::make('create'), ['from_path' => '/ghe-moi', 'to_url' => '/ghe-cu', 'status_code' => 301])
            ->assertHasActionErrors(['to_url']);

        // Duplicate source.
        Livewire::test(ManageRedirects::class)
            ->callAction(TestAction::make('create'), ['from_path' => '/ghe-cu', 'to_url' => '/khac', 'status_code' => 301])
            ->assertHasActionErrors(['from_path']);

        // Bad destination.
        Livewire::test(ManageRedirects::class)
            ->callAction(TestAction::make('create'), ['from_path' => '/b', 'to_url' => 'javascript:alert(1)', 'status_code' => 301])
            ->assertHasActionErrors(['to_url']);

        $this->assertSame(1, Redirect::query()->count());
    }

    public function test_redirect_cannot_start_from_technical_prefixes(): void
    {
        $this->actingAsAdmin();

        foreach (['/backend', '/backend/login', '/livewire/update', '/payment/vnpay/return', '/webhooks/bank-transfer', '/img/640/x.jpg', '/build/app.js', '/storage/a.png', '/', '/BACKEND/orders'] as $path) {
            Livewire::test(ManageRedirects::class)
                ->callAction(TestAction::make('create'), ['from_path' => $path, 'to_url' => '/trang-chu', 'status_code' => 301])
                ->assertHasActionErrors(['from_path']);
        }

        $this->assertSame(0, Redirect::query()->count());
    }

    public function test_redirect_respects_a_custom_admin_path(): void
    {
        config(['site.admin.path' => 'quan-tri']);
        $this->actingAsAdmin();

        $this->assertNotNull(RedirectRules::checkFrom('/quan-tri/orders'));
        $this->assertNull(RedirectRules::checkFrom('/trang-cu'));
    }

    public function test_post_category_slug_cannot_equal_a_post_slug(): void
    {
        $this->actingAsAdmin();
        Post::factory()->create(['slug' => 'huong-dan']);

        Livewire::test(ManagePostCategories::class)
            ->callAction(TestAction::make('create'), ['name' => 'Hướng dẫn', 'slug' => 'huong-dan', 'sort_order' => 0, 'is_active' => true])
            ->assertHasActionErrors(['slug']);

        Livewire::test(ManagePostCategories::class)
            ->callAction(TestAction::make('create'), ['name' => 'Mẹo hay', 'sort_order' => 0, 'is_active' => true])
            ->assertHasNoActionErrors();
    }

    public function test_content_role_manages_content_but_cannot_touch_redirects_or_delete(): void
    {
        $this->actingAs(User::factory()->content()->create());

        $this->get('/backend/posts')->assertOk();
        $this->get('/backend/pages')->assertOk();
        $this->get('/backend/banners')->assertOk();
        $this->get('/backend/redirects')->assertForbidden();

        $post = Post::factory()->create();
        Livewire::test(ListPosts::class)->assertTableActionHidden('delete', $post);
        $this->get('/backend/posts/'.$post->id.'/edit')->assertOk();

        $this->actingAs(User::factory()->sales()->create());
        $this->get('/backend/posts')->assertForbidden();

        $this->actingAs(User::factory()->manager()->create());
        $this->get('/backend/redirects')->assertOk();
    }
}
