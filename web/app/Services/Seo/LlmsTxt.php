<?php

namespace App\Services\Seo;

use App\Enums\StoreType;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Store;
use App\Support\Cache\PageCacheVersion;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * Body of /llms.txt: a short Markdown guide to the site for AI agents (llmstxt.org
 * layout): who we are, product categories with URLs, rental services, policies,
 * recent articles, showrooms and contact details. Built from the database and
 * the settings, cached per {@see PageCacheVersion} for at most an hour.
 */
class LlmsTxt
{
    public const TTL = 3600;

    private const POSTS = 8;

    private const SHOWROOMS = 10;

    public function render(): string
    {
        return Cache::remember('seo:llms:'.PageCacheVersion::current(), self::TTL, fn (): string => $this->build());
    }

    private function build(): string
    {
        $name = (string) Settings::get('site.name', config('app.name'));
        $lines = ["# {$name}", ''];

        $lines[] = '> '.($this->one(Settings::get('seo.default_description')) ?? (string) Settings::get('site.tagline'));
        $lines[] = '';

        $about = array_filter([
            $this->one(Settings::get('site.legal_name')),
            ($address = $this->one(Settings::get('site.address'))) ? "Địa chỉ: {$address}" : null,
            ($tax = $this->one(Settings::get('site.tax_code'))) ? "Mã số thuế: {$tax}" : null,
        ]);
        $lines[] = 'Website tiếng Việt, nội dung và giá tính bằng đồng (VND). '.implode('. ', $about).'.';
        $lines[] = '';

        $this->categories($lines);
        $this->rentals($lines);
        $this->policies($lines);
        $this->posts($lines);
        $this->stores($lines);
        $this->contact($lines);

        $lines[] = '## Sitemap và dữ liệu';
        $lines[] = '';
        $lines[] = '- [Sitemap XML]('.Schema::url('/sitemap.xml').')';
        $lines[] = '- [Bản hướng dẫn này]('.Schema::url('/llms.txt').')';

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<string>  $lines
     */
    private function categories(array &$lines): void
    {
        $roots = Category::query()->active()->roots()->ordered()
            ->with(['children' => static fn ($query) => $query->active()->ordered()])
            ->get();

        if ($roots->isEmpty()) {
            return;
        }

        $lines[] = '## Danh mục sản phẩm';
        $lines[] = '';

        foreach ($roots as $root) {
            $lines[] = $this->link($root->name, $root->url, $root->short_description);

            foreach ($root->children as $child) {
                $lines[] = '  '.$this->link($child->name, $child->url, null);
            }
        }

        $lines[] = '';
    }

    /**
     * @param  list<string>  $lines
     */
    private function rentals(array &$lines): void
    {
        $roots = Category::query()->active()->rentable()->ordered()->get();

        if ($roots->isEmpty()) {
            return;
        }

        $lines[] = '## Dịch vụ cho thuê';
        $lines[] = '';

        foreach ($roots as $root) {
            $lines[] = $this->link($root->rental_name ?: 'Thuê '.mb_strtolower($root->name), (string) $root->rental_url, $root->rental_short_description);
        }

        $lines[] = '';
    }

    /**
     * @param  list<string>  $lines
     */
    private function policies(array &$lines): void
    {
        $days = (int) Settings::get('policy.return_days', 15);

        $lines[] = '## Chính sách chính';
        $lines[] = '';
        $lines[] = "- Đổi trả: lỗi 1 đổi 1 trong vòng {$days} ngày.";

        if (($shipping = $this->one(Settings::get('shipping.note'))) !== null) {
            $lines[] = "- Giao hàng: {$shipping}";
        }

        $lines[] = '- Thanh toán: COD, chuyển khoản, cổng thanh toán trực tuyến, trả góp.';

        $pages = Page::query()->active()->whereNotNull('footer_group')->ordered()->get(['id', 'title', 'slug', 'meta_description']);

        foreach ($pages as $page) {
            $lines[] = $this->link($page->title, $page->url, $page->meta_description);
        }

        $lines[] = '';
    }

    /**
     * @param  list<string>  $lines
     */
    private function posts(array &$lines): void
    {
        $posts = Post::query()->published()->latestPublished()->limit(self::POSTS)->get(['id', 'title', 'slug', 'excerpt', 'published_at']);

        if ($posts->isEmpty()) {
            return;
        }

        $lines[] = '## Bài viết mới';
        $lines[] = '';

        foreach ($posts as $post) {
            $lines[] = $this->link($post->title, $post->url, $post->excerpt);
        }

        $lines[] = '';
    }

    /**
     * @param  list<string>  $lines
     */
    private function stores(array &$lines): void
    {
        $total = Store::query()->active()->count();

        if ($total === 0) {
            return;
        }

        $lines[] = '## Showroom và đại lý';
        $lines[] = '';
        $lines[] = "- Hệ thống {$total} điểm bán toàn quốc: [Danh sách showroom và đại lý](".Schema::url('/cua-hang').')';

        $showrooms = Store::query()->active()->where('type', StoreType::Showroom->value)->ordered()
            ->limit(self::SHOWROOMS)->get(['id', 'name', 'slug', 'address', 'sort_order']);

        foreach ($showrooms as $store) {
            $lines[] = $this->link($store->name, $store->url, $store->address);
        }

        $lines[] = '';
    }

    /**
     * @param  list<string>  $lines
     */
    private function contact(array &$lines): void
    {
        $lines[] = '## Liên hệ';
        $lines[] = '';

        $items = [
            'Hotline bán hàng' => Settings::get('site.hotline_sales'),
            'Hotline bảo hành' => Settings::get('site.hotline_warranty'),
            'Email' => Settings::get('site.email'),
            'Giờ làm việc' => Settings::get('site.opening_hours'),
            'Zalo' => Settings::get('site.zalo_url'),
            'Facebook' => Settings::get('site.facebook_url'),
        ];

        foreach ($items as $label => $value) {
            if (($value = $this->one($value)) !== null) {
                $lines[] = "- {$label}: {$value}";
            }
        }

        $lines[] = '';
    }

    private function link(string $title, string $path, mixed $description): string
    {
        $line = '- ['.str_replace(['[', ']'], '', $title).']('.Schema::url($path).')';
        $description = $this->one($description, 140);

        return $description === null ? $line : $line.': '.$description;
    }

    private function one(mixed $value, int $limit = 300): ?string
    {
        return is_string($value) ? SeoData::excerpt($value, $limit) : null;
    }
}
