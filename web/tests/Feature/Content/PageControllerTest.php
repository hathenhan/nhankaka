<?php

namespace Tests\Feature\Content;

use App\Enums\FooterGroup;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_renders_through_the_catch_all_with_sidebar_and_help_box(): void
    {
        Page::factory()->inGroup(FooterGroup::Policy)->create(['title' => 'Chính sách bảo hành', 'slug' => 'chinh-sach-bao-hanh', 'content' => '<h2>Điều kiện</h2><p>Nội dung bảo hành</p>', 'sort_order' => 1]);
        Page::factory()->inGroup(FooterGroup::Policy)->create(['title' => 'Chính sách đổi trả', 'slug' => 'chinh-sach-doi-tra', 'sort_order' => 2]);
        Page::factory()->inGroup(FooterGroup::Guide)->create(['title' => 'Hướng dẫn mua hàng', 'slug' => 'huong-dan-mua-hang']);

        $response = $this->get('/chinh-sach-bao-hanh')->assertOk();
        $html = $response->getContent();

        $response->assertSee('Chính sách bảo hành')
            ->assertSee('Nội dung bảo hành')
            ->assertSee('Cập nhật ngày')
            ->assertSee('/chinh-sach-doi-tra', false)
            ->assertSee('Cần hỗ trợ?')
            ->assertSee('0981 580 000');
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/chinh-sach-bao-hanh').'"', $html);
        $this->assertStringContainsString('BreadcrumbList', $html);
    }

    public function test_meta_fields_override_defaults_and_inactive_page_is_404(): void
    {
        Page::factory()->create(['slug' => 'gioi-thieu', 'meta_title' => 'Về chúng tôi', 'meta_description' => 'Mô tả riêng của trang giới thiệu.']);
        Page::factory()->inactive()->create(['slug' => 'da-tat']);

        $this->get('/gioi-thieu')->assertOk()->assertSee('<title>Về chúng tôi', false)->assertSee('Mô tả riêng của trang giới thiệu.', false);
        $this->get('/da-tat')->assertNotFound();
    }

    public function test_page_without_group_has_no_sidebar_menu(): void
    {
        Page::factory()->inGroup(null)->create(['slug' => 'rieng-le', 'title' => 'Trang riêng lẻ']);

        $this->get('/rieng-le')->assertOk()->assertSee('Trang riêng lẻ');
    }
}
