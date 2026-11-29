<?php

namespace App\Services\Import\Toshiko;

/**
 * Quality gate for the JSON snapshot. Works on the files only (no network), so it can run in tests and CI.
 */
final class SnapshotValidator
{
    public const MIN_COVERAGE = 0.9;

    private const REGIONS = ['north', 'central', 'south'];

    private const STORE_TYPES = ['showroom', 'dealer'];

    /** Keys that would mean personal data (reviews, Q&A threads, ratings) slipped into the catalog. */
    private const FORBIDDEN_KEYS = [
        'reviews', 'review', 'rating', 'ratings', 'rating_avg', 'rating_count', 'aggregate_rating', 'aggregateRating',
        'questions', 'qa', 'comments', 'reviewer', 'reviewer_name', 'author_name', 'customer_phone',
    ];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, mixed> */
    private array $stats = [];

    public function __construct(private readonly SnapshotStore $store) {}

    /**
     * @param  list<string>|null  $sections  limit the "file is missing" errors to these sections (null = all)
     * @return array{errors: list<string>, warnings: list<string>, stats: array<string, mixed>}
     */
    public function validate(?array $sections = null): array
    {
        $this->errors = $this->warnings = $this->stats = [];
        $meta = $this->store->read('meta') ?? [];
        $expected = is_array($meta['sitemap_counts'] ?? null) ? $meta['sitemap_counts'] : [];

        $categories = $this->load('categories', $sections);
        $products = $this->load('products', $sections);
        $stores = $this->load('stores', $sections);
        $pages = $this->load('pages', $sections);
        $postCategories = $this->load('post_categories', $sections, 'posts');
        $posts = $this->load('posts', $sections);

        if ($categories !== null) {
            $this->validateCategories($categories);
        }

        if ($products !== null) {
            $this->validateProducts($products, $categories, $expected['products'] ?? null);
        }

        if ($stores !== null) {
            $this->validateStores($stores, $expected['stores'] ?? null);
        }

        if ($pages !== null) {
            $this->validatePages($pages);
        }

        if ($posts !== null) {
            $this->validatePosts($posts, $postCategories);
        }

        foreach (['categories' => $categories, 'products' => $products, 'stores' => $stores, 'pages' => $pages, 'post_categories' => $postCategories, 'posts' => $posts] as $name => $rows) {
            if ($rows !== null) {
                $this->scan($name, $rows);
            }
        }

        if ($meta === []) {
            $this->warnings[] = 'meta.json is missing: counts cannot be compared with the sitemaps.';
        }

        return ['errors' => $this->errors, 'warnings' => $this->warnings, 'stats' => $this->stats];
    }

    /**
     * @param  list<string>|null  $sections
     * @return list<array<string, mixed>>|null
     */
    private function load(string $name, ?array $sections, ?string $section = null): ?array
    {
        $rows = $this->store->read($name);

        if ($rows === null) {
            $message = SnapshotStore::FILES[$name].' is missing.';

            if ($sections === null || in_array($section ?? $name, $sections, true)) {
                $this->errors[] = $message;
            } else {
                $this->warnings[] = $message;
            }

            return null;
        }

        if (! array_is_list($rows)) {
            $this->errors[] = SnapshotStore::FILES[$name].' must hold a JSON list.';

            return null;
        }

        $this->stats[$name] = ['count' => count($rows)];

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $categories
     */
    private function validateCategories(array $categories): void
    {
        $slugs = array_column($categories, 'slug');
        $this->unique('categories', $slugs);

        foreach ($categories as $category) {
            $label = 'Category '.($category['slug'] ?? '?');

            if ($this->blank($category['name'] ?? null) || $this->blank($category['slug'] ?? null)) {
                $this->errors[] = $label.' has no name or slug.';
            }

            if (($category['parent_slug'] ?? null) !== null && ! in_array($category['parent_slug'], $slugs, true)) {
                $this->errors[] = $label.' points to the missing parent '.$category['parent_slug'].'.';
            }

            if (($category['product_slugs'] ?? []) === []) {
                $this->warnings[] = $label.' lists no product.';
            }
        }

        $crawledOptions = 0;

        foreach ($categories as $category) {
            foreach ($category['filters'] ?? [] as $group) {
                foreach ($group['options'] ?? [] as $option) {
                    $crawledOptions += array_key_exists('product_slugs', $option) ? 1 : 0;
                }
            }
        }

        $this->stats['categories']['roots'] = count(array_filter($categories, static fn (array $c): bool => ($c['parent_slug'] ?? null) === null));
        $this->stats['categories']['crawled_filter_options'] = $crawledOptions;
    }

    /**
     * @param  list<array<string, mixed>>  $products
     * @param  list<array<string, mixed>>|null  $categories
     */
    private function validateProducts(array $products, ?array $categories, mixed $expectedCount): void
    {
        $this->unique('products', array_column($products, 'slug'));
        $categorySlugs = $categories === null ? null : array_column($categories, 'slug');
        $withSpecs = $withImages = $onRequest = $withDescription = $withFaqs = 0;

        foreach ($products as $product) {
            $label = 'Product '.($product['slug'] ?? '?');

            foreach (['name', 'slug', 'category_slug', 'source_url'] as $field) {
                if ($this->blank($product[$field] ?? null)) {
                    $this->errors[] = $label.' has no '.$field.'.';
                }
            }

            $price = $product['price'] ?? null;
            $priceOnRequest = ($product['price_on_request'] ?? null) === true;

            if (! is_int($price) || $price < 0) {
                $this->errors[] = $label.' has a non-integer or negative price.';
            } elseif ($price === 0 && ! $priceOnRequest) {
                $this->errors[] = $label.' has neither a positive price nor the price_on_request flag.';
            }

            if (($product['list_price'] ?? null) !== null && (! is_int($product['list_price']) || $product['list_price'] <= (int) $price)) {
                $this->errors[] = $label.' has a list price that is not above the selling price.';
            }

            if ($categorySlugs !== null && ! in_array($product['category_slug'] ?? null, $categorySlugs, true)) {
                $this->errors[] = $label.' points to the unknown category '.($product['category_slug'] ?? 'null').'.';
            }

            foreach ($product['images'] ?? [] as $image) {
                if (! is_string($image['url'] ?? null) || ! preg_match('#^https://#', $image['url'])) {
                    $this->errors[] = $label.' has an image without an absolute https URL.';
                }
            }

            $withSpecs += ($product['specs'] ?? []) !== [] ? 1 : 0;
            $withImages += ($product['images'] ?? []) !== [] ? 1 : 0;
            $withDescription += ! $this->blank($product['description_html'] ?? null) ? 1 : 0;
            $withFaqs += ($product['faqs'] ?? []) !== [] ? 1 : 0;
            $onRequest += $priceOnRequest ? 1 : 0;
        }

        $total = count($products);
        $this->stats['products'] += [
            'sitemap_count' => $expectedCount,
            'with_specs' => $withSpecs,
            'with_images' => $withImages,
            'with_description' => $withDescription,
            'with_faqs' => $withFaqs,
            'price_on_request' => $onRequest,
        ];

        if (is_int($expectedCount) && $expectedCount !== $total) {
            $this->errors[] = sprintf('products.json holds %d products but the product sitemap lists %d.', $total, $expectedCount);
        }

        if ($total === 0) {
            $this->errors[] = 'products.json is empty.';

            return;
        }

        foreach (['specs' => $withSpecs, 'images' => $withImages] as $what => $count) {
            if ($count / $total < self::MIN_COVERAGE) {
                $this->errors[] = sprintf('Only %d of %d products have %s (minimum %d%%).', $count, $total, $what, self::MIN_COVERAGE * 100);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $stores
     */
    private function validateStores(array $stores, mixed $expectedCount): void
    {
        $this->unique('stores', array_column($stores, 'slug'));
        $withCoordinates = 0;

        foreach ($stores as $store) {
            $label = 'Store '.($store['slug'] ?? '?');

            foreach (['name', 'slug', 'address'] as $field) {
                if ($this->blank($store[$field] ?? null)) {
                    $this->errors[] = $label.' has no '.$field.'.';
                }
            }

            if (! in_array($store['type'] ?? null, self::STORE_TYPES, true)) {
                $this->errors[] = $label.' has an invalid type.';
            }

            if (! in_array($store['region'] ?? null, self::REGIONS, true)) {
                $this->errors[] = $label.' has an invalid region.';
            }

            $withCoordinates += isset($store['latitude'], $store['longitude']) ? 1 : 0;
        }

        $this->stats['stores'] += [
            'sitemap_count' => $expectedCount,
            'showrooms' => count(array_filter($stores, static fn (array $s): bool => ($s['type'] ?? null) === 'showroom')),
            'dealers' => count(array_filter($stores, static fn (array $s): bool => ($s['type'] ?? null) === 'dealer')),
            'with_coordinates' => $withCoordinates,
        ];

        if (is_int($expectedCount) && $expectedCount !== count($stores)) {
            $this->errors[] = sprintf('stores.json holds %d stores but the store sitemap lists %d.', count($stores), $expectedCount);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     */
    private function validatePages(array $pages): void
    {
        $this->unique('pages', array_column($pages, 'slug'));

        foreach ($pages as $page) {
            if ($this->blank($page['title'] ?? null) || $this->blank($page['slug'] ?? null) || $this->blank($page['content_html'] ?? null)) {
                $this->errors[] = 'Page '.($page['slug'] ?? '?').' has no title, slug or content.';
            }
        }

        $missing = array_diff(SnapshotCrawler::PAGE_SLUGS, array_column($pages, 'slug'));

        if ($missing !== []) {
            $this->errors[] = 'pages.json is missing: '.implode(', ', $missing).'.';
        }
    }

    /**
     * @param  list<array<string, mixed>>  $posts
     * @param  list<array<string, mixed>>|null  $categories
     */
    private function validatePosts(array $posts, ?array $categories): void
    {
        $this->unique('posts', array_column($posts, 'slug'));
        $categorySlugs = $categories === null ? null : array_column($categories, 'slug');

        foreach ($posts as $post) {
            $label = 'Post '.($post['slug'] ?? '?');

            foreach (['title', 'slug', 'content_html', 'source_url'] as $field) {
                if ($this->blank($post[$field] ?? null)) {
                    $this->errors[] = $label.' has no '.$field.'.';
                }
            }

            if (! is_string($post['published_at'] ?? null) || strtotime($post['published_at']) === false) {
                $this->errors[] = $label.' has no valid published_at date.';
            }

            if ($categorySlugs !== null && ($post['category_slug'] ?? null) !== null && ! in_array($post['category_slug'], $categorySlugs, true)) {
                $this->errors[] = $label.' points to the unknown category '.$post['category_slug'].'.';
            }
        }
    }

    /**
     * Walks every value of a file: HTML fields must be clean, forbidden keys must not exist.
     *
     * @param  array<int|string, mixed>  $data
     */
    private function scan(string $file, array $data, string $path = ''): void
    {
        foreach ($data as $key => $value) {
            $current = $path === '' ? (string) $key : $path.'.'.$key;

            if (is_string($key) && in_array($key, self::FORBIDDEN_KEYS, true)) {
                $this->errors[] = sprintf('%s: key "%s" must not be exported (personal data / ratings).', $file, $current);
            }

            if (is_array($value)) {
                $this->scan($file, $value, $current);

                continue;
            }

            if (! is_string($value) || $value === '') {
                continue;
            }

            $problem = self::htmlProblem($value, is_string($key) && str_ends_with($key, '_html'));

            if ($problem !== null) {
                $this->errors[] = sprintf('%s: %s holds %s.', $file, $current, $problem);
            }
        }
    }

    /**
     * Returns what is wrong with a stored string, or null when it is clean.
     * Plain-text fields are only checked for the dangerous constructs; *_html fields also for leftovers
     * the sanitiser must have removed.
     */
    public static function htmlProblem(string $value, bool $isHtmlField): ?string
    {
        $checks = [
            'a <script> tag' => '/<\s*script\b/i',
            'an inline event handler' => '/<[^>]+\son[a-z]+\s*=/i',
            'a javascript: URL' => '/(href|src)\s*=\s*["\']?\s*javascript:/i',
        ];

        if ($isHtmlField) {
            $checks += [
                'a <style> tag' => '/<\s*style\b/i',
                'an <iframe>' => '/<\s*iframe\b/i',
                'a <form> or form control' => '/<\s*(form|input|button|select|textarea)\b/i',
                'a style/class/id attribute' => '/<[^>]+\s(style|class|id)\s*=/i',
                'a relative URL' => '/<(a|img)\b[^>]*\s(href|src)="(?!https?:\/\/|mailto:|tel:)/i',
                'a tracking parameter' => '/<(a|img)\b[^>]*[?&](utm_[a-z]+|fbclid|gclid)=/i',
            ];
        }

        // Attribute names are checked with the quoted values blanked out, so that text inside an alt="…"
        // (e.g. alt="Mua online = giá tốt") is never mistaken for an attribute.
        $attributesOnly = preg_replace('/="[^"]*"/', '=""', $value) ?? $value;

        foreach ($checks as $problem => $pattern) {
            $subject = in_array($problem, ['an inline event handler', 'a style/class/id attribute'], true) ? $attributesOnly : $value;

            if (preg_match($pattern, $subject)) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $slugs
     */
    private function unique(string $file, array $slugs): void
    {
        $duplicates = array_keys(array_filter(array_count_values(array_map('strval', $slugs)), static fn (int $count): bool => $count > 1));

        if ($duplicates !== []) {
            $this->errors[] = $file.': duplicated slugs '.implode(', ', $duplicates).'.';
        }
    }

    private function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
