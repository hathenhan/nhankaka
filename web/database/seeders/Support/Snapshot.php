<?php

namespace Database\Seeders\Support;

use App\Models\Product;
use App\Support\Vn;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Read access to the toshiko.vn snapshot under database/seeders/data/toshiko (see its
 * README) plus the helpers every importing seeder shares: image resolution, link
 * rewriting and short-description clean-up. Pure data, no database writes.
 */
final class Snapshot
{
    /** @var array<string, array<int|string, mixed>> */
    private static array $files = [];

    /** @var array<string, string>|null */
    private static ?array $imageMap = null;

    /** @var array<string, string>|null old category slug => new path */
    private static ?array $pathMap = null;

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
