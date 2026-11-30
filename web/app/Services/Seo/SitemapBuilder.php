<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Store;
use App\Services\Catalog\ProductListing;
use App\Support\Cache\PageCacheVersion;
use App\Support\Media\ImageUrl;
use App\Support\Routing\SlugResolver;
use App\Support\Seo\Schema;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use XMLWriter;

/**
 * XML sitemaps (sitemaps.org 0.9 + Google image extension).
 *
 *   sitemap.xml                 index of the files below (only non-empty ones)
 *   sitemap/pages.xml           home, static routes that exist, CMS pages
 *   sitemap/categories.xml      root categories, child categories, rental landings
 *   sitemap/products-N.xml      sale URL + rental URL of rentable products, up to 5 images each
 *   sitemap/posts-N.xml         published posts, {@see self::CHUNK} per file
 *   sitemap/post-categories.xml blog categories that have a published post
 *   sitemap/stores.xml          active stores
 *
 * Only entities the storefront really serves are listed: active, already
 * published, under an active root category. Sample products (`is_demo`) are
 * real pages of the store and stay listed; the product feeds drop them.
 * URLs are absolute on `config('app.url')`. The finished XML of every file is
 * cached under the current {@see PageCacheVersion} for at most an hour; rows are
 * read in one chunk of {@see self::CHUNK} with only the needed columns.
 */
class SitemapBuilder
{
    public const CHUNK = 500;

    public const MAX_IMAGES = 5;

    public const TTL = 3600;

    private const MAX_CHUNK_INDEX = 1000;

    private const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private const NS_IMAGE = 'http://www.google.com/schemas/sitemap-image/1.1';

    /**
     * Named routes of the static pages.
     *
     * @var list<string>
     */
    private const STATIC_ROUTES = ['posts.index', 'stores.index', 'contact.show', 'quote.create', 'battery.finder'];

    public function index(): string
    {
        return $this->cached('index', fn (): string => $this->buildIndex());
    }

    /**
     * XML of one sitemap file; null for an unknown or empty name (the caller's 404).
     */
    public function render(string $name): ?string
    {
        if (preg_match('/^(pages|categories|post-categories|stores|products-[1-9]\d{0,3}|posts-[1-9]\d{0,3})$/', $name) !== 1) {
            return null;
        }

        return $this->cached($name, fn (): ?string => $this->build($name));
    }

    /**
     * Entries per products-N / posts-N file.
     */
    protected function chunkSize(): int
    {
        return self::CHUNK;
    }

    // -----------------------------------------------------------------
    // Cache
    // -----------------------------------------------------------------

    private function cached(string $name, callable $build): ?string
    {
        return Cache::remember('seo:sitemap:'.PageCacheVersion::current().':'.$name, self::TTL, $build);
    }

    // -----------------------------------------------------------------
    // Index
    // -----------------------------------------------------------------

    private function buildIndex(): string
    {
        $files = ['pages'];

        if ($this->categoryEntries() !== []) {
            $files[] = 'categories';
        }

        for ($i = 1, $n = $this->chunkCount($this->productQuery()); $i <= $n; $i++) {
            $files[] = 'products-'.$i;
        }

        for ($i = 1, $n = $this->chunkCount($this->postQuery()); $i <= $n; $i++) {
            $files[] = 'posts-'.$i;
        }

        if ($this->postCategoryQuery()->exists()) {
            $files[] = 'post-categories';
        }

        if ($this->storeQuery()->exists()) {
            $files[] = 'stores';
        }

        $xml = $this->open('sitemapindex');

        foreach ($files as $file) {
            $xml->startElement('sitemap');
            $xml->writeElement('loc', Schema::url('/sitemap/'.$file.'.xml'));
            $xml->endElement();
        }

        return $this->close($xml);
    }

    private function chunkCount(Builder $query): int
    {
        return min(self::MAX_CHUNK_INDEX, (int) ceil($query->count() / $this->chunkSize()));
    }

    // -----------------------------------------------------------------
    // Files
    // -----------------------------------------------------------------

    private function build(string $name): ?string
    {
        $entries = match (true) {
            $name === 'pages' => $this->pageEntries(),
            $name === 'categories' => $this->categoryEntries(),
            $name === 'post-categories' => $this->postCategoryEntries(),
            $name === 'stores' => $this->storeEntries(),
            str_starts_with($name, 'products-') => $this->productEntries((int) substr($name, 9)),
            default => $this->postEntries((int) substr($name, 6)),
        };

        if ($entries === []) {
            return null;
        }

        $xml = $this->open('urlset', withImages: true);

        foreach ($entries as $entry) {
            $xml->startElement('url');
            $xml->writeElement('loc', Schema::url($entry['path']));

            if ($entry['lastmod'] !== null) {
                $xml->writeElement('lastmod', $entry['lastmod']);
            }

            foreach ($entry['images'] ?? [] as $image) {
                $xml->startElement('image:image');
                $xml->writeElement('image:loc', $image);
                $xml->endElement();
            }

            $xml->endElement();
        }

        return $this->close($xml);
    }

    /**
     * @return list<array{path: string, lastmod: ?string, images?: list<string>}>
     */
    private function pageEntries(): array
    {
        $entries = [['path' => '/', 'lastmod' => null]];

        foreach (self::STATIC_ROUTES as $route) {
            $entries[] = ['path' => route($route, [], false), 'lastmod' => null];
        }

        $slugs = app(SlugResolver::class);

        foreach ($this->pageQuery()->get(['slug', 'updated_at']) as $page) {
            if (! $slugs->isReserved($page->slug)) {
                $entries[] = ['path' => '/'.$page->slug, 'lastmod' => $this->date($page->updated_at)];
            }
        }

        return $entries;
    }

    /**
     * @return list<array{path: string, lastmod: ?string}>
     */
    private function categoryEntries(): array
    {
        $entries = [];
        $rental = [];
        $rows = $this->categoryRows()->get();
        $models = Category::query()->whereKey($rows->pluck('id')->all())->get()->keyBy('id');
        $listing = app(ProductListing::class);

        foreach ($rows as $row) {
            $lastmod = $this->date($row->updated_at);
            $category = $models->get($row->id);

            // An empty listing is served noindex: it must not be in the sitemap either.
            if ($category === null || ! $listing->forCategory($category)->exists()) {
                continue;
            }

            $entries[] = ['path' => $row->parent_slug === null ? '/'.$row->slug : '/'.$row->parent_slug.'/'.$row->slug, 'lastmod' => $lastmod];

            if ($row->parent_slug === null && filled($row->rental_slug) && $listing->forCategory($category, ProductListing::MODE_RENTAL)->exists()) {
                $rental[] = ['path' => '/'.$row->rental_slug, 'lastmod' => $lastmod];
            }
        }

        return [...$entries, ...$rental];
    }

    /**
     * @return list<array{path: string, lastmod: ?string, images: list<string>}>
     */
    private function productEntries(int $chunk): array
    {
        $rows = $this->productQuery()
            ->selectRaw('p.id, p.slug, p.updated_at, p.allows_rental, coalesce(r.slug, c.slug) as root_slug, coalesce(r.rental_slug, c.rental_slug) as rental_slug')
            ->selectRaw('exists (select 1 from rental_plans rp where rp.product_id = p.id and rp.is_active = 1) as has_plan')
            ->orderBy('p.id')
            ->forPage($chunk, $this->chunkSize())
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $images = $this->productImages($rows->pluck('id')->all());
        $entries = [];

        foreach ($rows as $row) {
            $lastmod = $this->date($row->updated_at);
            $gallery = $images[$row->id] ?? [];

            $entries[] = ['path' => '/'.$row->root_slug.'/'.$row->slug, 'lastmod' => $lastmod, 'images' => $gallery];

            if ($row->allows_rental && $row->has_plan && filled($row->rental_slug)) {
                $entries[] = ['path' => '/'.$row->rental_slug.'/'.$row->slug, 'lastmod' => $lastmod, 'images' => $gallery];
            }
        }

        return $entries;
    }

    /**
     * @return list<array{path: string, lastmod: ?string, images: list<string>}>
     */
    private function postEntries(int $chunk): array
    {
        $posts = Post::query()->published()
            ->select(['id', 'slug', 'image_path', 'published_at', 'updated_at'])
            ->orderBy('id')
            ->forPage($chunk, $this->chunkSize())
            ->get();

        return $posts->map(fn (Post $post): array => [
            'path' => $post->url,
            'lastmod' => $this->date($post->updated_at ?? $post->published_at),
            'images' => array_values(array_filter([$this->imageUrl($post->image_path)])),
        ])->all();
    }

    /**
     * @return list<array{path: string, lastmod: ?string}>
     */
    private function postCategoryEntries(): array
    {
        return $this->postCategoryQuery()->orderBy('id')->get(['slug', 'updated_at'])
            ->map(fn (object $row): array => ['path' => '/tin-tuc/'.$row->slug, 'lastmod' => $this->date($row->updated_at)])
            ->all();
    }

    /**
     * @return list<array{path: string, lastmod: ?string, images: list<string>}>
     */
    private function storeEntries(): array
    {
        return $this->storeQuery()->orderBy('id')->get(['slug', 'image_path', 'updated_at'])
            ->map(fn (object $row): array => [
                'path' => '/cua-hang/'.$row->slug,
                'lastmod' => $this->date($row->updated_at),
                'images' => array_values(array_filter([$this->imageUrl($row->image_path)])),
            ])->all();
    }

    // -----------------------------------------------------------------
    // Queries (query builder: no models, only the columns that are written out)
    // -----------------------------------------------------------------

    private function pageQuery(): Builder
    {
        return DB::table((new Page)->getTable())->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Active categories under an active root: roots first (their rental landing
     * follows), then children. Columns: id, slug, rental_slug, parent_slug, updated_at.
     */
    private function categoryRows(): Builder
    {
        return DB::table('categories as c')
            ->leftJoin('categories as r', 'r.id', '=', 'c.parent_id')
            ->where('c.is_active', true)
            ->where(static function (Builder $query): void {
                $query->whereNull('c.parent_id')->orWhere('r.is_active', true);
            })
            ->orderByRaw('case when c.parent_id is null then 0 else 1 end')
            ->orderBy('c.sort_order')
            ->orderBy('c.id')
            ->select(['c.id', 'c.slug', 'c.rental_slug', 'c.updated_at', 'r.slug as parent_slug']);
    }

    /**
     * Products the storefront serves: active, published, root category active.
     */
    private function productQuery(): Builder
    {
        return DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('categories as r', 'r.id', '=', 'c.parent_id')
            ->where('p.is_active', true)
            ->where(static function (Builder $query): void {
                $query->whereNull('p.published_at')->orWhere('p.published_at', '<=', now());
            })
            ->whereRaw('coalesce(r.is_active, c.is_active) = ?', [true]);
    }

    private function postQuery(): Builder
    {
        return Post::query()->published()->toBase();
    }

    private function postCategoryQuery(): Builder
    {
        return PostCategory::query()->active()
            ->whereHas('posts', static fn ($query) => $query->published())
            ->toBase();
    }

    private function storeQuery(): Builder
    {
        return Store::query()->active()->toBase();
    }

    /**
     * Absolute raster-or-vector image URLs per product id, primary first, at most {@see self::MAX_IMAGES}.
     *
     * @param  list<int|string>  $ids
     * @return array<int, list<string>>
     */
    private function productImages(array $ids): array
    {
        $rows = DB::table('product_images')
            ->whereIn('product_id', $ids)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['product_id', 'path']);

        $images = [];

        foreach ($rows as $row) {
            $url = $this->imageUrl($row->path);
            $list = $images[$row->product_id] ?? [];

            if ($url !== null && count($list) < self::MAX_IMAGES && ! in_array($url, $list, true)) {
                $images[$row->product_id] = [...$list, $url];
            }
        }

        return $images;
    }

    // -----------------------------------------------------------------
    // XML helpers
    // -----------------------------------------------------------------

    /**
     * SVG files (placeholders, logos) are not useful image sitemap entries.
     */
    private function imageUrl(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '' || preg_match('/\.svg(\?|$)/i', $path) === 1) {
            return null;
        }

        return Schema::url(ImageUrl::for($path, 1320));
    }

    private function date(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toAtomString();
    }

    private function open(string $root, bool $withImages = false): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement($root);
        $xml->writeAttribute('xmlns', self::NS);

        if ($withImages) {
            $xml->writeAttribute('xmlns:image', self::NS_IMAGE);
        }

        return $xml;
    }

    private function close(XMLWriter $xml): string
    {
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }
}
