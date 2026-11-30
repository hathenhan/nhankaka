<?php

namespace App\Support\Routing;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Root-level slugs are shared by root categories ("/ghe-massage"), rental landings
 * ("/thue-xe-nang-dien") and CMS pages ("/chinh-sach-bao-hanh"); see
 * docs/ARCHITECTURE.md §3. This class answers "what is /{slug}?" for the catch-all
 * route and "is this slug free?" for the admin forms.
 *
 * Resolution reads a small cached map (slug => id of every active root category,
 * rental landing and page) keyed by the page-cache version: an unknown slug costs
 * one cache read and no query, a known one a single primary-key lookup. Every model
 * in the map uses BustsPageCache, so a change is visible at once. A bulk
 * query-builder write (or a save while all model events are faked) does not bump
 * the version; call PageCacheVersion::bump() or {@see self::flush()} after one.
 */
class SlugResolver
{
    public const CACHE_PREFIX = 'kernel:root-slugs:v';

    /**
     * First path segments owned by fixed routes (§3) or by the framework. They are
     * always reserved, also when config/site.php does not list them.
     */
    public const BUILT_IN_RESERVED = [
        'search', 'so-sanh', 'san-pham', 'gio-hang', 'thanh-toan', 'don-hang', 'tra-cuu-don-hang',
        'payment', 'webhooks', 'tra-gop', 'bao-gia', 'chon-pin-xe-nang', 'tin-tuc', 'cua-hang',
        'lien-he', 'yeu-cau-goi-lai', 'tai-khoan', 'sitemap', 'feed', 'img', 'backend', 'admin',
        'api', 'up', 'livewire', 'filament', 'storage', 'build', 'vendor', 'css', 'js', 'fonts',
        'images', 'index', 'robots', 'llms', 'favicon',
    ];

    /**
     * What "/{slug}" stands for: an active root category, the rental landing of an
     * active root category, or an active page (in that order). Null for anything else.
     */
    public function resolveRoot(string $slug): ?ResolvedSlug
    {
        $slug = $this->normalize($slug);

        if ($slug === '' || $this->isReserved($slug)) {
            return null;
        }

        $map = $this->map();

        if (isset($map['categories'][$slug])) {
            $category = $this->findRootCategory($map['categories'][$slug], 'slug', $slug);

            return $category === null ? null : new ResolvedSlug(ResolvedSlug::CATEGORY, $category);
        }

        if (isset($map['rentals'][$slug])) {
            $category = $this->findRootCategory($map['rentals'][$slug], 'rental_slug', $slug);

            return $category === null ? null : new ResolvedSlug(ResolvedSlug::RENTAL, $category);
        }

        if (isset($map['pages'][$slug])) {
            $page = Page::query()->active()->whereKey($map['pages'][$slug])->where('slug', $slug)->first();

            return $page === null ? null : new ResolvedSlug(ResolvedSlug::PAGE, $page);
        }

        return null;
    }

    /**
     * True when a root-level entity (root category, rental landing, page) cannot use
     * this slug: it is reserved, or another root-level entity already has it —
     * active or not. Pass the model being edited as $ignore.
     */
    public function isRootSlugTaken(string $slug, ?Model $ignore = null): bool
    {
        $slug = $this->normalize($slug);

        if ($slug === '') {
            return false;
        }

        if ($this->isReserved($slug)) {
            return true;
        }

        $ignoredCategoryId = $ignore instanceof Category ? $ignore->getKey() : null;
        $ignoredPageId = $ignore instanceof Page ? $ignore->getKey() : null;

        $categoryTaken = Category::query()
            ->when($ignoredCategoryId !== null, static fn ($query) => $query->whereKeyNot($ignoredCategoryId))
            ->where(static function ($query) use ($slug): void {
                $query->where(static function ($query) use ($slug): void {
                    $query->whereNull('parent_id')->where('slug', $slug);
                })->orWhere('rental_slug', $slug);
            })
            ->exists();

        if ($categoryTaken) {
            return true;
        }

        return Page::query()
            ->when($ignoredPageId !== null, static fn ($query) => $query->whereKeyNot($ignoredPageId))
            ->where('slug', $slug)
            ->exists();
    }

    /**
     * Below a root, child-category slugs and product slugs share one namespace
     * ("/{root}/{child}" is a child category or a product). True when another child
     * category of $root, or another product filed under $root or one of its children,
     * already has this slug — active or not. Pass the model being edited as $ignore.
     */
    public function isChildSlugTaken(Category $root, string $slug, ?Model $ignore = null): bool
    {
        $slug = $this->normalize($slug);
        $root = $root->root();

        if ($slug === '' || $root->getKey() === null) {
            return false;
        }

        $ignoredCategoryId = $ignore instanceof Category ? $ignore->getKey() : null;
        $ignoredProductId = $ignore instanceof Product ? $ignore->getKey() : null;

        $categoryTaken = Category::query()
            ->where('parent_id', $root->getKey())
            ->where('slug', $slug)
            ->when($ignoredCategoryId !== null, static fn ($query) => $query->whereKeyNot($ignoredCategoryId))
            ->exists();

        if ($categoryTaken) {
            return true;
        }

        return Product::query()
            ->whereIn('category_id', $root->descendantIds())
            ->where('slug', $slug)
            ->when($ignoredProductId !== null, static fn ($query) => $query->whereKeyNot($ignoredProductId))
            ->exists();
    }

    /**
     * First segments that are reserved whatever follows the prefix: Livewire 4 serves its endpoints
     * under `/livewire-{hash}` and a private Vite build lives in `/build-{name}` (VITE_BUILD_DIRECTORY).
     *
     * @var list<string>
     */
    public const RESERVED_PREFIXES = ['livewire-', 'build-'];

    /**
     * Reserved first segments: the built-in list plus config('site.reserved_slugs'), and anything
     * that starts with one of RESERVED_PREFIXES.
     */
    public function isReserved(string $slug): bool
    {
        $slug = $this->normalize($slug);

        if (in_array($slug, $this->reservedSlugs(), true)) {
            return true;
        }

        foreach (self::RESERVED_PREFIXES as $prefix) {
            if (str_starts_with($slug, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function reservedSlugs(): array
    {
        $configured = config('site.reserved_slugs', []);
        $slugs = self::BUILT_IN_RESERVED;

        foreach (is_array($configured) ? $configured : [] as $slug) {
            if (is_string($slug) && trim($slug) !== '') {
                $slugs[] = $this->normalize($slug);
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Drop the cached map of the current page-cache version.
     */
    public function flush(): void
    {
        try {
            Cache::forget(self::CACHE_PREFIX.PageCacheVersion::current());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array{categories: array<string, int>, rentals: array<string, int>, pages: array<string, int>}
     */
    protected function map(): array
    {
        try {
            $map = Cache::remember(
                self::CACHE_PREFIX.PageCacheVersion::current(),
                max(60, (int) config('kernel.map_ttl', 3600)),
                fn (): array => $this->loadMap(),
            );
        } catch (Throwable $e) {
            // Cache store down: resolve straight from the database.
            report($e);
            $map = $this->loadMap();
        }

        return [
            'categories' => is_array($map['categories'] ?? null) ? $map['categories'] : [],
            'rentals' => is_array($map['rentals'] ?? null) ? $map['rentals'] : [],
            'pages' => is_array($map['pages'] ?? null) ? $map['pages'] : [],
        ];
    }

    /**
     * @return array{categories: array<string, int>, rentals: array<string, int>, pages: array<string, int>}
     */
    protected function loadMap(): array
    {
        $map = ['categories' => [], 'rentals' => [], 'pages' => []];

        $roots = Category::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'slug', 'rental_slug']);

        foreach ($roots as $root) {
            $map['categories'][(string) $root->slug] = (int) $root->id;

            if (is_string($root->rental_slug) && $root->rental_slug !== '') {
                $map['rentals'][$root->rental_slug] = (int) $root->id;
            }
        }

        $pages = Page::query()->where('is_active', true)->orderBy('id')->toBase()->get(['id', 'slug']);

        foreach ($pages as $page) {
            $map['pages'][(string) $page->slug] = (int) $page->id;
        }

        return $map;
    }

    private function findRootCategory(int $id, string $column, string $slug): ?Category
    {
        return Category::query()
            ->active()
            ->roots()
            ->whereKey($id)
            ->where($column, $slug)
            ->first();
    }

    private function normalize(string $slug): string
    {
        return strtolower(trim($slug, " \t\n\r\0\x0B/"));
    }
}
