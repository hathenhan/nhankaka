<?php

namespace Database\Seeders\Support;

use App\Models\Product;
use App\Support\Html\Sanitizer;
use App\Support\Vn;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;

/**
 * Read access to the toshiko.vn snapshot under database/seeders/data/toshiko (see its
 * README) plus the helpers every importing seeder shares: image resolution, link
 * rewriting and short-description clean-up. Pure data, no database writes.
 *
 * The new store must not repeat the old site's text: rewritten copy lives in JSON overlay
 * files, one per item, under config('site.seed.rewrite_path') (default
 * database/seeders/data/rewrite/{products,posts,pages,post_categories}/<slug>.json). rewrite() reads one;
 * seeders take the prose fields from it and everything else (slugs, prices, specs, images,
 * categories) from the snapshot.
 */
final class Snapshot
{
    /** @var array<string, array<int|string, mixed>> */
    private static array $files = [];

    /** @var array<string, string>|null */
    private static ?array $imageMap = null;

    /** @var array<string, string>|null old category slug => new path */
    private static ?array $pathMap = null;

    /** @var array<string, array<string, mixed>|false> overlay file => data (false: no file) */
    private static array $rewrites = [];

    /** Kinds of overlay files and the snapshot file their slugs come from. */
    public const REWRITE_KINDS = ['products', 'posts', 'pages', 'post_categories'];

    public static function path(string $file = ''): string
    {
        return database_path('seeders/data/toshiko'.($file === '' ? '' : '/'.$file));
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function read(string $name): array
    {
        if (isset(self::$files[$name])) {
            return self::$files[$name];
        }

        $file = self::path($name.'.json');

        if (! is_file($file)) {
            throw new RuntimeException("Snapshot file missing: {$file}");
        }

        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return self::$files[$name] = $data;
    }

    /**
     * image-map.json is machine-specific and git-ignored: optional.
     *
     * @return array<string, string>
     */
    private static function imageMap(): array
    {
        if (self::$imageMap !== null) {
            return self::$imageMap;
        }

        $file = self::path('image-map.json');
        $map = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return self::$imageMap = is_array($map) ? $map : [];
    }

    /**
     * Stored image path for a remote URL: the downloaded file on the public disk when it
     * really exists, otherwise the remote URL itself (form 1 of docs/ARCHITECTURE.md §4).
     */
    public static function image(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $local = self::imageMap()[$url] ?? null;

        if (is_string($local) && $local !== '' && Storage::disk('public')->exists($local)) {
            return $local;
        }

        return $url;
    }

    public static function flush(): void
    {
        self::$files = [];
        self::$imageMap = null;
        self::$pathMap = null;
        self::$rewrites = [];
    }

    /**
     * Directory of the rewrite overlays (config site.seed.rewrite_path), or of one kind.
     */
    public static function rewritePath(string $kind = ''): string
    {
        $base = rtrim((string) (config('site.seed.rewrite_path') ?: database_path('seeders/data/rewrite')), '/');

        return $kind === '' ? $base : $base.'/'.$kind;
    }

    /**
     * The rewritten copy of one item, or null when it has none yet.
     *
     * @param  string  $kind  products|posts|pages|post_categories
     * @return array<string, mixed>|null
     */
    public static function rewrite(string $kind, string $slug): ?array
    {
        if (! in_array($kind, self::REWRITE_KINDS, true)) {
            throw new RuntimeException("Unknown rewrite kind: {$kind}");
        }

        $file = self::rewritePath($kind).'/'.$slug.'.json';

        if (array_key_exists($file, self::$rewrites)) {
            return self::$rewrites[$file] ?: null;
        }

        if (! is_file($file)) {
            self::$rewrites[$file] = false;

            return null;
        }

        try {
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("Rewrite file is not valid JSON: {$file} ({$e->getMessage()})", 0, $e);
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new RuntimeException("Rewrite file must hold a JSON object: {$file}");
        }

        if (isset($data['slug']) && $data['slug'] !== $slug) {
            throw new RuntimeException("Rewrite file {$file} carries slug \"{$data['slug']}\", expected \"{$slug}\"");
        }

        return self::$rewrites[$file] = $data;
    }

    /**
     * Slugs among $slugs that have no rewrite yet. Reads (and so validates) every overlay
     * before anything is written; throws when config site.seed.require_rewrite is on and
     * an item has none, so production can insist on rewritten copy.
     *
     * @param  list<string>  $slugs
     * @return list<string>
     */
    public static function missingRewrites(string $kind, array $slugs): array
    {
        $missing = array_values(array_filter($slugs, static fn (string $slug): bool => self::rewrite($kind, $slug) === null));

        if ($missing !== [] && config('site.seed.require_rewrite')) {
            throw new RuntimeException(sprintf(
                'SEED_REQUIRE_REWRITE đang bật nhưng %d/%d %s chưa có bản viết lại trong %s: %s',
                count($missing),
                count($slugs),
                $kind,
                self::rewritePath($kind),
                implode(', ', array_slice($missing, 0, 10)).(count($missing) > 10 ? ', …' : '')
            ));
        }

        return $missing;
    }

    /**
     * Console warning for items that still use the old site's text.
     *
     * @param  list<string>  $missing
     */
    public static function warnMissingRewrites(?Command $command, string $kind, array $missing, int $total): void
    {
        if ($missing === []) {
            return;
        }

        $command?->warn(sprintf(
            '%d/%d %s chưa có bản viết lại (%s) nên vẫn dùng văn bản của toshiko.vn: %s',
            count($missing),
            $total,
            $kind,
            self::rewritePath($kind),
            implode(', ', array_slice($missing, 0, 5)).(count($missing) > 5 ? ', …' : '')
        ));
    }

    /**
     * A prose field of an overlay: the overlay value when the key is present (null and
     * blank give null), else the fallback from the snapshot.
     *
     * @param  array<string, mixed>|null  $rewrite
     */
    public static function rewriteText(?array $rewrite, string $key, ?string $fallback): ?string
    {
        if ($rewrite === null || ! array_key_exists($key, $rewrite)) {
            return $fallback;
        }

        $value = is_string($rewrite[$key]) ? trim($rewrite[$key]) : null;

        return $value === '' ? null : $value;
    }

    /**
     * A list field of an overlay (list of strings, or of objects such as FAQs).
     *
     * @param  array<string, mixed>|null  $rewrite
     * @param  array<int, mixed>  $fallback
     * @return array<int, mixed>
     */
    public static function rewriteList(?array $rewrite, string $key, array $fallback): array
    {
        if ($rewrite === null || ! array_key_exists($key, $rewrite)) {
            return $fallback;
        }

        $items = is_array($rewrite[$key]) ? $rewrite[$key] : [];

        return array_values(array_filter(
            array_map(static fn (mixed $item): mixed => is_string($item) ? trim($item) : $item, $items),
            static fn (mixed $item): bool => $item !== '' && $item !== null
        ));
    }

    /**
     * Rewritten HTML: allow-list sanitised like admin input (the overlays are hand-written),
     * then the same link and image rewriting as snapshot HTML.
     */
    public static function rewriteHtml(?string $html): ?string
    {
        return self::html(Sanitizer::clean($html));
    }

    /**
     * Clean a short description: a keyword list (no sentence punctuation, more than six
     * commas) is replaced by the meta description or the first paragraph of the HTML.
     */
    public static function shortDescription(?string $short, ?string $meta, ?string $html): ?string
    {
        $short = trim((string) $short);

        $isKeywordList = $short !== ''
            && ! preg_match('/[.!?](\s|$)/u', $short)
            && substr_count($short, ',') > 6;

        if ($short !== '' && ! $isKeywordList) {
            return self::withoutKeywordTail($short);
        }

        $meta = trim((string) $meta);

        if ($meta !== '') {
            return $meta;
        }

        if (preg_match('/<p[^>]*>(.*?)<\/p>/su', (string) $html, $m)) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]))) ?? '');

            if ($text !== '') {
                return mb_strimwidth($text, 0, 300, '…');
            }
        }

        return $short !== '' ? $short : null;
    }

    /**
     * Some descriptions end with an SEO keyword list after the last sentence ("… tiện lợi. Xe đạp
     * thể dục, xe đạp trong nhà, …"): cut it off.
     */
    private static function withoutKeywordTail(string $text): string
    {
        $cut = mb_strrpos($text, '. ');

        if ($cut === false) {
            return $text;
        }

        $tail = mb_substr($text, $cut + 2);

        if (substr_count($tail, ',') >= 4 && ! preg_match('/[.!?]/u', $tail)) {
            return mb_substr($text, 0, $cut + 1);
        }

        return $text;
    }

    /**
     * Rewrite absolute toshiko.vn links to relative store paths when the target exists in
     * the new store, and image sources to the downloaded copy when there is one. Other
     * URLs stay untouched.
     */
    public static function html(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        $html = preg_replace_callback(
            '/\bhref="(https?:\/\/(?:www\.)?toshiko\.vn(?:\/[^"#?]*)?)((?:[?#][^"]*)?)"/u',
            function (array $m): string {
                $path = self::pathFor($m[1]);

                return $path === null ? $m[0] : 'href="'.$path.'"';
            },
            $html
        ) ?? $html;

        return preg_replace_callback(
            '/\bsrc="(https?:\/\/[^"]+)"/u',
            static function (array $m): string {
                $image = self::image(html_entity_decode($m[1]));

                if ($image === null || $image === html_entity_decode($m[1])) {
                    return $m[0];
                }

                // Site-root relative ("/storage/import/…"): the stored HTML must not carry the APP_URL of
                // the machine that ran the seeder.
                $path = parse_url(Storage::disk('public')->url($image), PHP_URL_PATH);

                return 'src="'.e(is_string($path) && $path !== '' ? $path : '/storage/'.ltrim($image, '/')).'"';
            },
            $html
        ) ?? $html;
    }

    /**
     * New-store path of a toshiko.vn URL, or null when the target does not exist here.
     */
    public static function pathFor(string $url): ?string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        if ($path === '') {
            return '/';
        }

        $map = self::pathMap();

        return $map[$path] ?? null;
    }

    /**
     * @return array<string, string> old path (no slashes at the ends) => new path
     */
    private static function pathMap(): array
    {
        if (self::$pathMap !== null) {
            return self::$pathMap;
        }

        $map = [];

        foreach (self::read('categories') as $category) {
            $old = (string) ($category['slug'] ?? '');
            $new = ToshikoMapping::categoryPath($old);

            if ($old !== '' && $new !== null) {
                $map[$old] = $new;
            }
        }

        foreach (self::read('products') as $product) {
            $new = ToshikoMapping::productPath($product);
            $slug = $product['slug'];

            foreach (array_unique([$product['category_slug'], ...($product['listed_in'] ?? [])]) as $oldRoot) {
                $map[$oldRoot.'/'.$slug] = $new;
            }
        }

        foreach (self::read('pages') as $page) {
            $map[$page['slug']] = '/'.$page['slug'];
        }

        foreach (self::read('post_categories') as $category) {
            $map['tin-tuc/'.$category['slug']] = '/tin-tuc/'.$category['slug'];
        }

        foreach (self::read('posts') as $post) {
            $map['tin-tuc/'.$post['slug']] = '/tin-tuc/'.$post['slug'];
        }

        foreach (self::read('stores') as $store) {
            $map['cua-hang/'.$store['slug']] = '/cua-hang/'.$store['slug'];
        }

        $map['tin-tuc'] = '/tin-tuc';
        $map['cua-hang'] = '/cua-hang';

        // Pages that exist only in the new store (written by ContentSeeder).
        foreach (['chinh-sach-cho-thue', 'dieu-khoan-su-dung'] as $slug) {
            $map[$slug] = '/'.$slug;
        }

        return self::$pathMap = $map;
    }

    public static function slug(string $value): string
    {
        return Vn::slug($value);
    }

    /**
     * Whether the product row already exists under another record (sku is unique).
     */
    public static function skuTaken(?string $sku, ?int $exceptProductId): bool
    {
        if ($sku === null || $sku === '') {
            return false;
        }

        return Product::query()
            ->where('sku', $sku)
            ->when($exceptProductId !== null, static fn ($q) => $q->whereKeyNot($exceptProductId))
            ->exists();
    }
}
