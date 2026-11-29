<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Http\FetchException;
use App\Services\Import\Toshiko\Http\PoliteFetcher;
use App\Services\Import\Toshiko\Http\RobotsPolicy;
use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;
use Closure;
use Illuminate\Support\Str;
use Throwable;

/**
 * Walks the public catalog of toshiko.vn (through the sitemaps) and returns plain arrays ready to be
 * written as JSON seed data. All HTTP goes through PoliteFetcher; all HTML parsing through the *Parser classes.
 */
final class SnapshotCrawler
{
    public const SITEMAP_INDEX = Url::BASE.'/sitemap.xml';

    public const ROBOTS_URL = Url::BASE.'/robots.txt';

    /** Policy, guide and about pages cloned into the new store (they are only partly listed in the sitemap). */
    public const PAGE_SLUGS = [
        'chinh-sach-van-chuyen',
        'chinh-sach-bao-hanh',
        'chinh-sach-doi-tra',
        'chinh-sach-bao-mat',
        'huong-dan-dat-hang',
        'huong-dan-thanh-toan',
        'huong-dan-tra-gop',
        'gioi-thieu-toshiko-viet-nam',
    ];

    private const MAX_LISTING_PAGES = 30;

    /** @var list<array{section: string, url: string, error: string}> */
    private array $failures = [];

    /** @var list<array{section: string, url: string, reason: string}> */
    private array $skipped = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, list<string>> section → URLs that were read */
    private array $sourceUrls = [];

    /** @var array{index: list<array<string, mixed>>, sets: array<string, list<array<string, mixed>>>}|null */
    private ?array $sitemaps = null;

    /** @var list<array<string, mixed>>|null categories of the current run, with their private "_cards" */
    private ?array $categories = null;

    /**
     * @param  Closure(string): void|null  $log
     */
    public function __construct(
        private readonly PoliteFetcher $fetcher,
        private readonly bool $refresh = false,
        private readonly ?Closure $log = null,
        private readonly SitemapParser $sitemapParser = new SitemapParser,
        private readonly CategoryPageParser $categoryParser = new CategoryPageParser,
        private readonly ProductPageParser $productParser = new ProductPageParser,
        private readonly StoreListParser $storeListParser = new StoreListParser,
        private readonly StorePageParser $storeParser = new StorePageParser,
        private readonly ContentPageParser $pageParser = new ContentPageParser,
        private readonly PostListParser $postListParser = new PostListParser,
        private readonly PostPageParser $postParser = new PostPageParser,
    ) {}

    /** Loads robots.txt first so that every later request honours it. */
    public function loadRobots(): RobotsPolicy
    {
        $robots = RobotsPolicy::fromRobotsTxt(
            $this->fetcher->get(self::ROBOTS_URL, $this->refresh),
            PoliteFetcher::USER_AGENT,
        );

        $this->fetcher->useRobots($robots);

        return $robots;
    }

    /**
     * The sitemap index and every child sitemap, keyed by file name ("sitemap-product-0").
     *
     * @return array{index: list<array<string, mixed>>, sets: array<string, list<array<string, mixed>>>}
     */
    public function sitemaps(): array
    {
        if ($this->sitemaps !== null) {
            return $this->sitemaps;
        }

        $index = $this->sitemapParser->parseIndex($this->fetcher->get(self::SITEMAP_INDEX, $this->refresh));
        $sets = [];

        foreach ($index as $position => $entry) {
            $name = pathinfo(Url::path($entry['loc']), PATHINFO_FILENAME);
            $this->say('Sitemap '.$name);
            $sets[$name] = $this->sitemapParser->parseUrlSet($this->fetcher->get($entry['loc'], $this->refresh));
            $index[$position]['urls'] = count($sets[$name]);
        }

        if ($index === []) {
            throw new \RuntimeException('The sitemap index '.self::SITEMAP_INDEX.' lists no sitemap.');
        }

        return $this->sitemaps = ['index' => $index, 'sets' => $sets];
    }

    /**
     * Number of URLs the sitemaps list per section.
     *
     * @return array{categories: int, products: int, stores: int, post_categories: int, posts: int}
     */
    public function sitemapCounts(): array
    {
        return [
            'categories' => count($this->sitemapEntries('/^sitemap-category-product/')),
            'products' => count($this->sitemapEntries('/^sitemap-product-\d+/')),
            'stores' => count($this->sitemapEntries('/^sitemap-stores/')),
            'post_categories' => count($this->sitemapEntries('/^sitemap-category-blog/')),
            'posts' => count($this->sitemapEntries('/^sitemap-blog-\d+/')),
        ];
    }

    /**
     * Product categories: the sitemap plus the main menu (a menu category may be missing from the sitemap).
     * Each entry carries a private "_cards" key (listing cards) that must not be written to disk.
     *
     * @return list<array<string, mixed>>
     */
    public function crawlCategories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }

        $targets = [];

        foreach ($this->sitemapEntries('/^sitemap-category-product/') as $entry) {
            $targets[Url::path($entry['loc'])] = [
                'url' => Url::BASE.Url::path($entry['loc']),
                'lastmod' => $entry['lastmod'],
                'image' => $entry['images'][0] ?? null,
                'in_sitemap' => true,
                'menu_label' => null,
                'menu_order' => null,
            ];
        }

        foreach ($this->menuCategories() as $position => $item) {
            $path = Url::path($item['url']);
            $targets[$path] ??= ['url' => $item['url'], 'lastmod' => null, 'image' => null, 'in_sitemap' => false];
            $targets[$path]['menu_label'] = $item['label'];
            $targets[$path]['menu_order'] = $position + 1;
        }

        $categories = [];

        foreach ($targets as $target) {
            $this->say('Category '.Url::path($target['url']));

            try {
                $category = $this->crawlCategory($target);
            } catch (Throwable $exception) {
                $this->failOrSkip('categories', $target['url'], $exception);

                continue;
            }

            if ($category !== null) {
                $categories[] = $category;
            }
        }

        // Roots first (menu order, then sitemap order), children after their parent.
        $order = array_flip(array_column($categories, 'slug'));
        usort($categories, static function (array $a, array $b) use ($order): int {
            return [$a['parent_slug'] !== null, $a['menu_order'] ?? 999, $order[$a['slug']]]
                <=> [$b['parent_slug'] !== null, $b['menu_order'] ?? 999, $order[$b['slug']]];
        });

        $slugs = array_column($categories, 'slug');

        foreach ($categories as $position => $category) {
            $categories[$position]['sort_order'] = $position + 1;

            if ($category['parent_slug'] !== null && ! in_array($category['parent_slug'], $slugs, true)) {
                $this->warn('Category '.$category['slug'].' has an unknown parent '.$category['parent_slug'].'.');
            }
        }

        return $this->categories = $categories;
    }

    /**
     * Every product of sitemap-product-*.xml, enriched with what only listings show
     * (perk badges, card thumbnail, sub-categories, filter options).
     *
     * @return list<array<string, mixed>>
     */
    public function crawlProducts(): array
    {
        $categories = $this->crawlCategories();
        $listing = $this->listingIndex($categories);
        $entries = $this->sitemapEntries('/^sitemap-product-\d+/');
        $products = [];

        foreach ($entries as $position => $entry) {
            $url = Url::BASE.Url::path($entry['loc']);
            $this->say(sprintf('Product %d/%d %s', $position + 1, count($entries), Url::path($url)));
            $this->sourceUrls['products'][] = $url;

            try {
                $product = $this->productParser->parse($this->fetcher->get($url, $this->refresh), $url);
            } catch (Throwable $exception) {
                $this->fail('products', $url, $exception);

                continue;
            }

            if (($product['name'] ?? null) === null || $product['slug'] === '' || $product['category_slug'] === null) {
                $this->fail('products', $url, 'No product name / slug / category found on the page');

                continue;
            }

            $extra = $listing[$product['slug']] ?? null;

            if ($extra === null) {
                $this->warn('Product '.$product['slug'].' is in the sitemap but in no category listing.');
            }

            $filterBrand = null;

            foreach ($extra['filter_options'] ?? [] as $option) {
                if ($option['kind'] === 'brand') {
                    $filterBrand = $option['label'];
                }
            }

            $product['badges'] = $extra['badges'] ?? [];
            $product['brand'] = $filterBrand ?? $product['brand'];
            $product['thumbnail'] = $extra['thumbnail'] ?? ($product['images'][0]['url'] ?? null);
            $product['subcategory_slugs'] = $extra['subcategory_slugs'] ?? [];
            $product['listed_in'] = $extra['listed_in'] ?? [];
            $product['filter_options'] = $extra['filter_options'] ?? [];
            $product['is_hot_sale'] = ($extra['is_hot_sale'] ?? false) || in_array('Hot Sale', $product['badges'], true);
            $product['sort_order'] = $extra['sort_order'] ?? (900 + $position);
            $product['lastmod'] = PostPageParser::isoDate($entry['lastmod']);

            if ($product['sold_count'] === 0 && ($extra['sold_count'] ?? 0) > 0) {
                $product['sold_count'] = $extra['sold_count'];
            }

            $products[$product['slug']] = $this->orderProductKeys($product);
        }

        $known = array_flip(array_keys($products));

        foreach (array_keys($listing) as $slug) {
            if (! isset($known[$slug])) {
                $this->warn('Product '.$slug.' is shown in a category listing but missing from the product sitemap (not imported).');
            }
        }

        return array_values($products);
    }

    /**
     * Every store of sitemap-stores.xml; the region comes from the /cua-hang locator.
     *
     * @return list<array<string, mixed>>
     */
    public function crawlStores(): array
    {
        $listUrl = Url::BASE.'/cua-hang';
        $this->say('Store locator /cua-hang');
        $this->sourceUrls['stores'][] = $listUrl;
        $list = ['regions' => [], 'stores' => []];

        try {
            $list = $this->storeListParser->parse($this->fetcher->get($listUrl, $this->refresh), $listUrl);
        } catch (Throwable $exception) {
            $this->fail('stores', $listUrl, $exception);
        }

        $listed = array_column($list['stores'], null, 'slug');
        $entries = $this->sitemapEntries('/^sitemap-stores/');
        $stores = [];

        foreach ($entries as $position => $entry) {
            $url = Url::BASE.Url::path($entry['loc']);
            $this->say(sprintf('Store %d/%d %s', $position + 1, count($entries), Url::path($url)));
            $this->sourceUrls['stores'][] = $url;

            try {
                $store = $this->storeParser->parse($this->fetcher->get($url, $this->refresh), $url);
            } catch (Throwable $exception) {
                $this->fail('stores', $url, $exception);

                continue;
            }

            if ($store['name'] === null || $store['slug'] === '') {
                $this->fail('stores', $url, 'No store name found on the page');

                continue;
            }

            $card = $listed[$store['slug']] ?? null;
            $store['province'] ??= $card['province'] ?? null;
            $store['region'] = $card['region'] ?? ($store['province'] === null ? null : ($list['regions'][$store['province']] ?? null));
            $store['address'] ??= $card['address'] ?? null;
            $store['phone'] ??= $card['phone'] ?? null;
            $store['image'] ??= $card['image'] ?? ($entry['images'][0] ?? null);
            $store['map_embed_url'] ??= $card['map_embed_url'] ?? null;
            $store['directions_url'] ??= $card['directions_url'] ?? null;
            $store['source_id'] = $card['source_id'] ?? null;
            $store['sort_order'] = $card['sort_order'] ?? (900 + $position);

            if ($store['images'] === [] && $store['image'] !== null) {
                $store['images'] = [$store['image']];
            }

            if ($store['region'] === null) {
                $this->warn('Store '.$store['slug'].' has no region (not found in the /cua-hang grouping).');
            }

            $stores[$store['slug']] = $store;
        }

        foreach (array_keys($listed) as $slug) {
            if (! isset($stores[$slug])) {
                $this->warn('Store '.$slug.' is on /cua-hang but missing from the store sitemap (not imported).');
            }
        }

        $stores = array_values($stores);
        usort($stores, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

        return $stores;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function crawlPages(): array
    {
        $pages = [];

        foreach (self::PAGE_SLUGS as $position => $slug) {
            $url = Url::BASE.'/'.$slug;
            $this->say('Page /'.$slug);
            $this->sourceUrls['pages'][] = $url;

            try {
                $page = $this->pageParser->parse($this->fetcher->get($url, $this->refresh), $url);
            } catch (Throwable $exception) {
                $this->fail('pages', $url, $exception);

                continue;
            }

            if ($page['title'] === null || $page['content_html'] === '') {
                $this->fail('pages', $url, 'No title / content found on the page');

                continue;
            }

            $page['sort_order'] = $position + 1;
            $pages[] = $page;
        }

        return $pages;
    }

    /**
     * Blog categories (sitemap-category-blog.xml) and the latest $limit posts of /tin-tuc, newest first.
     *
     * @return array{categories: list<array<string, mixed>>, posts: list<array<string, mixed>>}
     */
    public function crawlPosts(int $limit): array
    {
        $limit = max(0, $limit);
        $cards = [];
        $menu = [];
        $next = Url::BASE.'/tin-tuc';
        $maxPages = (int) ceil($limit / 10) + 3;

        for ($page = 1; $next !== null && $page <= $maxPages; $page++) {
            $this->say('Blog listing '.Url::path($next).(str_contains($next, '?') ? '?'.parse_url($next, PHP_URL_QUERY) : ''));
            $this->sourceUrls['posts'][] = $next;

            try {
                $listing = $this->postListParser->parse($this->fetcher->get($next, $this->refresh), $next);
            } catch (Throwable $exception) {
                $this->fail('posts', $next, $exception);

                break;
            }

            if ($page === 1) {
                $menu = $listing['categories'];
            }

            foreach ($listing['posts'] as $card) {
                $cards[$card['slug']] ??= $card;
            }

            if (count($cards) >= $limit) {
                break;
            }

            $next = $listing['next_page_url'];
        }

        $categories = $this->crawlPostCategories($menu);
        $categoryByName = array_column($categories, 'slug', 'name');

        $cards = array_values($cards);
        usort($cards, static fn (array $a, array $b): int => strcmp((string) $b['published_at'], (string) $a['published_at']));
        $cards = array_slice($cards, 0, $limit);
        $posts = [];

        foreach ($cards as $position => $card) {
            $this->say(sprintf('Post %d/%d %s', $position + 1, count($cards), Url::path($card['url'])));
            $this->sourceUrls['posts'][] = $card['url'];

            try {
                $post = $this->postParser->parse($this->fetcher->get($card['url'], $this->refresh), $card['url']);
            } catch (Throwable $exception) {
                $this->fail('posts', $card['url'], $exception);

                continue;
            }

            if ($post['title'] === null || $post['content_html'] === '') {
                $this->fail('posts', $card['url'], 'No title / content found on the page');

                continue;
            }

            $post['category_slug'] ??= $categoryByName[$post['category_name'] ?? $card['category_name'] ?? ''] ?? null;
            $post['excerpt'] ??= $card['excerpt'];
            $post['cover_image'] ??= $card['image'];
            $post['cover_image_alt'] ??= $card['image_alt'];
            $post['author'] ??= $card['author'];
            $post['published_at'] ??= $card['published_at'];
            unset($post['category_name']);

            if ($post['category_slug'] !== null && ! in_array($post['category_slug'], array_column($categories, 'slug'), true)) {
                $this->warn('Post '.$post['slug'].' points to the unknown category '.$post['category_slug'].'.');
            }

            $posts[] = $post;
        }

        return ['categories' => $categories, 'posts' => $posts];
    }

    /** @return list<array{section: string, url: string, error: string}> */
    public function failures(): array
    {
        return $this->failures;
    }

    /**
     * Index pages (categories) the sitemap still lists although the live site answers 404 / 410.
     *
     * @return list<array{section: string, url: string, reason: string}>
     */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return array_values(array_unique($this->warnings));
    }

    /** @return list<string> */
    public function sourceUrls(string $section): array
    {
        return array_values(array_unique($this->sourceUrls[$section] ?? []));
    }

    /**
     * Removes the private keys ("_cards") before the categories are written to disk.
     *
     * @param  list<array<string, mixed>>  $categories
     * @return list<array<string, mixed>>
     */
    public static function publicCategories(array $categories): array
    {
        return array_map(static function (array $category): array {
            unset($category['_cards']);

            return $category;
        }, $categories);
    }

    /**
     * @param  array<string, mixed>  $target
     * @return array<string, mixed>|null
     */
    private function crawlCategory(array $target): ?array
    {
        $url = $target['url'];
        $this->sourceUrls['categories'][] = $url;
        $first = $this->categoryParser->parse($this->fetcher->get($url, $this->refresh), $url);

        if (! $first['is_listing'] || $first['name'] === null) {
            $this->fail('categories', $url, 'The page is not a product listing');

            return null;
        }

        $cards = $this->collectListing($url, $first, 'categories');
        $isRoot = $first['parent_slug'] === null;
        $filters = [];

        foreach ($first['filters'] as $group) {
            $group = ['name' => $group['name'], 'code' => Str::slug($group['name'])] + $group;

            foreach ($group['options'] as $position => $option) {
                // Only root categories are crawled per option; price ranges are derived from the price.
                if (! $isRoot || $group['derived_from_price']) {
                    continue;
                }

                $filterUrl = Url::withQuery($url, [[$group['key'], $option['value']]]);
                $this->say('  filter '.$group['name'].' = '.$option['label']);
                $this->sourceUrls['categories'][] = $filterUrl;

                try {
                    $page = $this->categoryParser->parse($this->fetcher->get($filterUrl, $this->refresh), $url);
                    $matches = array_column($this->collectListing($filterUrl, $page, 'categories'), 'slug');
                } catch (Throwable $exception) {
                    $this->fail('categories', $filterUrl, $exception);

                    continue;
                }

                if ($page['product_count'] !== null && $page['product_count'] !== count($matches)) {
                    $this->warn(sprintf('Filter %s on /%s announces %d products but %d were collected.', $option['label'], $first['slug'], $page['product_count'], count($matches)));
                }

                $group['options'][$position]['product_count'] = count($matches);
                $group['options'][$position]['product_slugs'] = $matches;
            }

            $filters[] = $group;
        }

        if ($first['product_count'] !== null && $first['product_count'] !== count($cards)) {
            $this->warn(sprintf('Category /%s announces %d products but %d were collected.', $first['slug'], $first['product_count'], count($cards)));
        }

        return [
            'name' => $first['name'],
            'slug' => $first['slug'],
            'parent_slug' => $first['parent_slug'],
            'menu_label' => $target['menu_label'] ?? null,
            'menu_order' => $target['menu_order'] ?? null,
            'in_sitemap' => $target['in_sitemap'],
            'sort_order' => 0,
            'intro' => $first['intro'],
            'content_html' => $first['content_html'],
            'faqs' => $first['faqs'],
            'image' => $first['image'] ?? $target['image'],
            'meta_title' => $first['meta_title'],
            'meta_description' => $first['meta_description'],
            'product_count' => count($cards),
            'product_slugs' => array_column($cards, 'slug'),
            'hot_sale' => $first['hot_sale'],
            'filters' => $filters,
            'lastmod' => PostPageParser::isoDate($target['lastmod']),
            'source_url' => $first['source_url'],
            '_cards' => $cards,
        ];
    }

    /**
     * Follows ?page=N until the listing ends and returns every card, in listing order.
     *
     * @param  array<string, mixed>  $firstPage  parsed first page
     * @return list<array<string, mixed>>
     */
    private function collectListing(string $url, array $firstPage, string $section): array
    {
        $cards = [];
        $page = $firstPage;
        $visited = [$url => true];

        for ($number = 1; $number <= self::MAX_LISTING_PAGES; $number++) {
            foreach ($page['products'] as $card) {
                $cards[$card['slug']] ??= $card;
            }

            $next = $page['next_page_url'];

            if ($next === null || isset($visited[$next])) {
                break;
            }

            $visited[$next] = true;
            $this->sourceUrls[$section][] = $next;
            $page = $this->categoryParser->parse($this->fetcher->get($next, $this->refresh), $url);
        }

        return array_values($cards);
    }

    /**
     * The category links of the main menu, read from the home page.
     *
     * @return list<array{url: string, label: string}>
     */
    private function menuCategories(): array
    {
        $home = Url::BASE.'/';
        $items = [];

        try {
            $dom = Dom::load($this->fetcher->get($home, $this->refresh));
        } catch (Throwable $exception) {
            $this->fail('categories', $home, $exception);

            return [];
        }

        foreach ($dom->all('nav.site-nav .site-nav__list a') as $link) {
            $url = Url::link($link->getAttribute('href'));
            $label = Text::clean($link->textContent);

            if ($url === null || $label === '' || ! Url::isInternal($url) || count(Url::segments($url)) !== 1) {
                continue;
            }

            $items[Url::path($url)] = ['url' => Url::BASE.Url::path($url), 'label' => $label];
        }

        return array_values($items);
    }

    /**
     * Blog category pages: name and meta. $menu gives the display order of the pills on /tin-tuc.
     *
     * @param  list<array{name: string, slug: string, source_url: string}>  $menu
     * @return list<array<string, mixed>>
     */
    private function crawlPostCategories(array $menu): array
    {
        $targets = [];

        foreach ($menu as $item) {
            $targets[$item['slug']] = ['url' => $item['source_url'], 'name' => $item['name'], 'lastmod' => null, 'in_sitemap' => false];
        }

        foreach ($this->sitemapEntries('/^sitemap-category-blog/') as $entry) {
            $slug = Url::slug($entry['loc']);
            $targets[$slug] ??= ['url' => Url::BASE.Url::path($entry['loc']), 'name' => null];
            $targets[$slug]['lastmod'] = $entry['lastmod'];
            $targets[$slug]['in_sitemap'] = true;
        }

        $categories = [];

        foreach ($targets as $slug => $target) {
            $this->say('Blog category /tin-tuc/'.$slug);
            $this->sourceUrls['post_categories'][] = $target['url'];

            try {
                $page = $this->postListParser->parse($this->fetcher->get($target['url'], $this->refresh), $target['url']);
            } catch (Throwable $exception) {
                $this->failOrSkip('post_categories', $target['url'], $exception);

                continue;
            }

            // The pill label on /tin-tuc is the category name; the page <h1> is the fallback.
            $name = $target['name'] ?? $page['name'];

            if ($name === null) {
                $this->fail('post_categories', $target['url'], 'No category name found on the page');

                continue;
            }

            $categories[] = [
                'name' => $name,
                'slug' => $slug,
                'description' => null,
                'meta_title' => $page['meta_title'],
                'meta_description' => $page['meta_description'],
                'in_sitemap' => $target['in_sitemap'],
                'sort_order' => count($categories) + 1,
                'lastmod' => PostPageParser::isoDate($target['lastmod']),
                'source_url' => $target['url'],
            ];
        }

        return $categories;
    }

    /**
     * What the listings say about each product slug.
     *
     * @param  list<array<string, mixed>>  $categories
     * @return array<string, array<string, mixed>>
     */
    private function listingIndex(array $categories): array
    {
        $index = [];

        foreach ($categories as $category) {
            $isRoot = $category['parent_slug'] === null;

            foreach ($category['_cards'] ?? [] as $position => $card) {
                $slug = $card['slug'];
                $index[$slug] ??= [
                    'badges' => [], 'thumbnail' => null, 'subcategory_slugs' => [], 'listed_in' => [],
                    'filter_options' => [], 'is_hot_sale' => false, 'sort_order' => null, 'sold_count' => 0,
                ];

                foreach ($card['badges'] as $badge) {
                    if (! in_array($badge, $index[$slug]['badges'], true)) {
                        $index[$slug]['badges'][] = $badge;
                    }
                }

                $index[$slug]['thumbnail'] ??= $card['image'];
                $index[$slug]['listed_in'][] = $category['slug'];
                $index[$slug]['sold_count'] = max($index[$slug]['sold_count'], (int) ($card['sold_count'] ?? 0));

                if (! $isRoot) {
                    $index[$slug]['subcategory_slugs'][] = $category['slug'];
                } elseif ($category['slug'] === $card['category_slug']) {
                    $index[$slug]['sort_order'] = $position + 1;
                }
            }

            foreach ($category['hot_sale']['product_slugs'] ?? [] as $slug) {
                if (isset($index[$slug])) {
                    $index[$slug]['is_hot_sale'] = true;
                }
            }
        }

        // Filter options are attached once the cards of every category are known.
        foreach ($categories as $category) {
            foreach ($category['filters'] as $group) {
                foreach ($group['options'] as $option) {
                    foreach ($option['product_slugs'] ?? [] as $slug) {
                        if (! isset($index[$slug])) {
                            continue;
                        }

                        $index[$slug]['filter_options'][] = [
                            'category_slug' => $category['slug'],
                            'group' => $group['name'],
                            'code' => $group['code'],
                            'key' => $group['key'],
                            'kind' => $group['kind'],
                            'value' => $option['value'],
                            'label' => $option['label'],
                        ];
                    }
                }
            }
        }

        return $index;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function orderProductKeys(array $product): array
    {
        $order = [
            'name', 'slug', 'category_slug', 'subcategory_slugs', 'listed_in', 'source_id', 'sku', 'model', 'brand',
            'price', 'list_price', 'discount_percent', 'price_on_request', 'stock_status', 'installment_available',
            'is_hot_sale', 'badges', 'options', 'highlights', 'promotions', 'benefits', 'warranty_text', 'sold_count', 'sort_order',
            'short_description', 'description_html', 'features', 'specs', 'faqs', 'filter_options', 'thumbnail',
            'images', 'video_url', 'meta_title', 'meta_description', 'lastmod', 'source_url',
        ];

        $ordered = [];

        foreach ($order as $key) {
            if (array_key_exists($key, $product)) {
                $ordered[$key] = $product[$key];
            }
        }

        return $ordered + $product;
    }

    /**
     * @return list<array{loc: string, lastmod: ?string, images: list<string>}>
     */
    private function sitemapEntries(string $pattern): array
    {
        $entries = [];

        foreach ($this->sitemaps()['sets'] as $name => $set) {
            if (preg_match($pattern, $name)) {
                foreach ($set as $entry) {
                    $entries[$entry['loc']] = $entry;
                }
            }
        }

        return array_values($entries);
    }

    private function say(string $message): void
    {
        if ($this->log !== null) {
            ($this->log)($message);
        }
    }

    private function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    /**
     * A category page that is gone on the live site (stale sitemap entry) is skipped with a warning:
     * there is nothing to parse. Anything else is a real failure.
     */
    private function failOrSkip(string $section, string $url, Throwable $error): void
    {
        if ($error instanceof FetchException && in_array($error->status, [404, 410], true)) {
            $reason = 'HTTP '.$error->status.' on the live site (stale sitemap / menu entry)';
            $this->skipped[] = ['section' => $section, 'url' => $url, 'reason' => $reason];
            $this->warn($url.' is skipped: '.$reason.'.');
            $this->say('  skipped '.$url.': '.$reason);

            return;
        }

        $this->fail($section, $url, $error);
    }

    private function fail(string $section, string $url, Throwable|string $error): void
    {
        $message = $error instanceof Throwable ? class_basename($error).': '.$error->getMessage() : $error;
        $this->failures[] = ['section' => $section, 'url' => $url, 'error' => $message];
        $this->say('  FAILED '.$url.': '.$message);
    }
}
