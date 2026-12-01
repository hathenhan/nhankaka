<?php

namespace App\Support\Seo;

use App\Support\Media\ImageUrl;
use App\Support\Settings;
use Illuminate\Contracts\Support\Arrayable;

/**
 * Metadata of one storefront page. Controllers build it fluently and pass it to
 * the view as `$seo`; the layout's head renders the getters:
 *
 *     SeoData::make()
 *         ->title('Ghế massage Toshiko T90')
 *         ->description($product->short_description)
 *         ->canonical($product->url)
 *         ->image($product->imageUrl(1320))
 *         ->type('product')
 *         ->schema(Schema::breadcrumb($crumbs), Schema::product($product, $quote));
 *
 * Every getter returns a final value: absolute URLs, the title with its suffix,
 * a title of at most {@see self::TITLE_LIMIT} characters and a description of at most
 * {@see self::DESCRIPTION_LIMIT} characters. Only `<title>` is shortened: og:title
 * ({@see self::getSocialTitle()}) keeps the full name, and the page's h1 is the view's.
 *
 * @implements Arrayable<string, mixed>
 */
final class SeoData implements Arrayable
{
    public const ROBOTS_INDEX = 'index, follow, max-image-preview:large, max-snippet:-1';

    public const ROBOTS_NOINDEX = 'noindex, follow';

    /** Share image used when neither the page nor setting `site.og_image_path` gives one (1200×630 JPEG). */
    public const DEFAULT_IMAGE = '/images/og-default.jpg';

    /** Longest title that search results show without cutting it (characters). */
    public const TITLE_LIMIT = 60;

    public const DESCRIPTION_LIMIT = 155;

    /**
     * Query parameters that never belong in a canonical URL (exact names).
     *
     * @var list<string>
     */
    private const TRACKING_PARAMS = [
        'gclid', 'gbraid', 'wbraid', 'gad_source', 'gad_campaignid', 'dclid', 'fbclid', 'msclkid', 'ttclid',
        'twclid', 'yclid', 'zarsrc', 'srsltid', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl', '_hsenc', '_hsmi',
        'ref',
    ];

    private ?string $title = null;

    private bool $rawTitle = false;

    private ?string $description = null;

    private ?string $canonical = null;

    private ?string $image = null;

    private string $type = 'website';

    private bool $noindex = false;

    private ?string $prev = null;

    private ?string $next = null;

    /** @var list<array<string, mixed>> */
    private array $schema = [];

    public static function make(?string $title = null, ?string $description = null): self
    {
        return (new self)->title($title)->description($description);
    }

    // -----------------------------------------------------------------
    // Fluent setters
    // -----------------------------------------------------------------

    /**
     * Page title; " | {suffix}" is appended (suffix: setting `seo.title_suffix`, else `site.name`)
     * when the whole fits in TITLE_LIMIT, else the suffix is dropped and, if needed, the title is
     * shortened ({@see self::getTitle()}). A rental title ("Thuê Xe nâng…") gets its generic word
     * lower-cased ({@see TitleText::normalizeRental()}).
     */
    public function title(?string $title): self
    {
        $title = self::clean($title);
        // "Cho thuê Xe nâng điện" → "Cho thuê xe nâng điện" (generic words only, never a brand).
        $this->title = $title === null ? null : TitleText::normalizeRental($title);
        $this->rawTitle = false;

        return $this;
    }

    /**
     * Use a title exactly as given, without the suffix. Without an argument the
     * title set before is kept and only the suffix is dropped.
     */
    public function rawTitle(?string $title = null): self
    {
        if ($title !== null) {
            $this->title = self::clean($title);
        }

        $this->rawTitle = true;

        return $this;
    }

    /**
     * Meta description: tags stripped, whitespace collapsed, cut near 160 characters at a word boundary.
     */
    public function description(?string $description): self
    {
        $this->description = self::excerpt($description, self::DESCRIPTION_LIMIT);

        return $this;
    }

    /**
     * Canonical URL as a path ("/ghe-massage") or an absolute URL. Tracking
     * parameters and the fragment are removed; other query parameters are kept.
     * Default: the current URL without its query string.
     */
    public function canonical(?string $url): self
    {
        $this->canonical = self::clean($url);

        return $this;
    }

    /**
     * Social image: absolute URL, "/path" under public/, or a path on the public disk.
     */
    public function image(?string $image): self
    {
        $this->image = self::clean($image);

        return $this;
    }

    /**
     * Open Graph type: "website" (default), "product", "article"…
     */
    public function type(string $type): self
    {
        $this->type = trim($type) === '' ? 'website' : trim($type);

        return $this;
    }

    public function noindex(bool $noindex = true): self
    {
        $this->noindex = $noindex;

        return $this;
    }

    public function prev(?string $url): self
    {
        $this->prev = self::clean($url);

        return $this;
    }

    public function next(?string $url): self
    {
        $this->next = self::clean($url);

        return $this;
    }

    /**
     * Append JSON-LD nodes (results of the {@see Schema} builders). Empty nodes
     * are skipped, so `->schema(Schema::faq($maybeEmpty))` is safe; a list of
     * nodes may be passed as one argument.
     *
     * @param  array<int|string, mixed>|null  ...$nodes
     */
    public function schema(?array ...$nodes): self
    {
        foreach ($nodes as $node) {
            if ($node === null || $node === []) {
                continue;
            }

            if (array_is_list($node)) {
                $this->schema(...array_filter($node, 'is_array'));

                continue;
            }

            $this->schema[] = $node;
        }

        return $this;
    }

    // -----------------------------------------------------------------
    // Getters
    // -----------------------------------------------------------------

    public function getTitle(): string
    {
        $suffix = self::titleSuffix();

        if ($this->title === null) {
            return $suffix;
        }

        if ($this->rawTitle || $suffix === '' || str_ends_with(mb_strtolower($this->title), mb_strtolower($suffix))) {
            return self::fitTitle($this->title);
        }

        $full = $this->title.' | '.$suffix;

        // The suffix is dropped rather than letting search results cut the page's own words.
        return mb_strlen($full) <= self::TITLE_LIMIT ? $full : self::fitTitle($this->title);
    }

    /**
     * A title of at most TITLE_LIMIT characters ({@see TitleText::fit()}): trailing " | …" / " – …"
     * parts are dropped first, then a trailing ", …" clause, then the text is cut at a word
     * boundary (no ellipsis, no split model code, no number without its unit, no dangling
     * connector such as "và", "cho", "của", "-", ":").
     */
    public static function fitTitle(string $title): string
    {
        return TitleText::fit($title, self::TITLE_LIMIT);
    }

    /**
     * Title for og:title / twitter:title: the same as {@see self::getTitle()} while that is the full
     * title (with or without the suffix); when the `<title>` had to be shortened, the full title
     * as set, so a shared link shows the whole product or post name.
     */
    public function getSocialTitle(): string
    {
        $title = $this->getTitle();

        if ($this->title === null || $title === $this->title || str_starts_with($title, $this->title.' | ')) {
            return $title;
        }

        return $this->title;
    }

    /**
     * The title as set, without the site suffix (null when none was set).
     */
    public function getBaseTitle(): ?string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description ?? self::excerpt(self::setting('seo.default_description'), self::DESCRIPTION_LIMIT);
    }

    public function getCanonical(): string
    {
        return self::canonicalize($this->canonical ?? self::currentPath());
    }

    /**
     * Absolute URL of the social image; falls back to setting `site.og_image_path`, then to the
     * bundled {@see self::DEFAULT_IMAGE} (1200×630), so every page has a share image.
     */
    public function getImage(): ?string
    {
        $image = $this->image ?? self::clean(self::setting('site.og_image_path')) ?? self::DEFAULT_IMAGE;

        return Schema::url(ImageUrl::for($image, 1320));
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * True when the page asked for it or the whole site is closed to robots (setting `seo.index_site` = false).
     */
    public function isNoindex(): bool
    {
        return $this->noindex || ! Settings::bool('seo.index_site', true);
    }

    public function getRobots(): string
    {
        return $this->isNoindex() ? self::ROBOTS_NOINDEX : self::ROBOTS_INDEX;
    }

    public function getPrev(): ?string
    {
        return $this->prev === null ? null : Schema::url($this->prev);
    }

    public function getNext(): ?string
    {
        return $this->next === null ? null : Schema::url($this->next);
    }

    public function getSiteName(): string
    {
        return (string) self::setting('site.name', config('app.name'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getSchema(): array
    {
        return $this->schema;
    }

    /**
     * The collected nodes as one JSON-LD document, safe to print inside
     * <script type="application/ld+json">. Null without nodes.
     */
    public function toJsonLd(): ?string
    {
        if ($this->schema === []) {
            return null;
        }

        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => $this->schema],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array{title: string, description: string|null, canonical: string, robots: string, noindex: bool, image: string|null, type: string, site_name: string, prev: string|null, next: string|null, schema: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->getTitle(),
            'description' => $this->getDescription(),
            'canonical' => $this->getCanonical(),
            'robots' => $this->getRobots(),
            'noindex' => $this->isNoindex(),
            'image' => $this->getImage(),
            'type' => $this->getType(),
            'site_name' => $this->getSiteName(),
            'prev' => $this->getPrev(),
            'next' => $this->getNext(),
            'schema' => $this->getSchema(),
        ];
    }

    // -----------------------------------------------------------------
    // Helpers (also used by Schema)
    // -----------------------------------------------------------------

    /**
     * Plain-text excerpt: HTML removed, entities decoded, whitespace collapsed,
     * cut at a word boundary with "…" when longer than $limit characters.
     */
    public static function excerpt(?string $text, int $limit = self::DESCRIPTION_LIMIT): ?string
    {
        if ($text === null) {
            return null;
        }

        // A space before every tag keeps "…</p><p>…" from gluing two words together.
        $text = strip_tags(str_replace('<', ' <', $text));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
        $text = preg_replace('/ ([,.;:!?])/u', '$1', $text) ?? $text;

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $cut = mb_substr($text, 0, $limit - 1);
        $lastSpace = mb_strrpos($cut, ' ');

        // Keep a hard cut for text without spaces in the second half (URLs, codes).
        if ($lastSpace !== false && $lastSpace >= intdiv($limit, 2)) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, " \t,.;:!?–—-").'…';
    }

    /**
     * Absolute URL without tracking parameters or fragment.
     */
    public static function canonicalize(string $url): string
    {
        $url = Schema::url($url);

        $fragmentAt = strpos($url, '#');

        if ($fragmentAt !== false) {
            $url = substr($url, 0, $fragmentAt);
        }

        $queryAt = strpos($url, '?');

        if ($queryAt === false) {
            return $url;
        }

        $base = substr($url, 0, $queryAt);
        $kept = [];

        foreach (explode('&', substr($url, $queryAt + 1)) as $pair) {
            if ($pair === '') {
                continue;
            }

            $name = strtolower(rawurldecode(explode('=', $pair, 2)[0]));

            if (str_starts_with($name, 'utm_') || in_array($name, self::TRACKING_PARAMS, true)) {
                continue;
            }

            $kept[] = $pair;
        }

        return $kept === [] ? $base : $base.'?'.implode('&', $kept);
    }

    private static function titleSuffix(): string
    {
        return trim((string) (self::setting('seo.title_suffix') ?? self::setting('site.name', config('app.name'))));
    }

    private static function currentPath(): string
    {
        if (! app()->bound('request')) {
            return '/';
        }

        return request()->getPathInfo() ?: '/';
    }

    private static function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }

    private static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);

        return $value === '' ? null : $value;
    }
}
