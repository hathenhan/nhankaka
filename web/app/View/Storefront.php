<?php

namespace App\View;

use App\Support\Media\ImageUrl;
use App\Support\Navigation;
use App\Support\Settings;
use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * What the storefront layouts need besides the page itself: shop contact data,
 * navigation, font preloads, tracking ids and safe icon rendering.
 *
 * `static: true` is for pages that must render without the database (500 / 503):
 * values then come from `config/site.php` only and the menu is the static fallback.
 */
final class Storefront
{
    /**
     * The two font files worth preloading: body text and headings (latin subsets).
     *
     * @var list<string>
     */
    public const PRELOAD_FONTS = [
        'node_modules/@fontsource/be-vietnam-pro/files/be-vietnam-pro-latin-400-normal.woff2',
        'node_modules/@fontsource-variable/bricolage-grotesque/files/bricolage-grotesque-latin-wght-normal.woff2',
    ];

    private const SITE_KEYS = [
        'name', 'tagline', 'legal_name', 'tax_code', 'address', 'hotline_sales', 'hotline_warranty', 'email',
        'opening_hours', 'zalo_url', 'facebook_url', 'youtube_url', 'tiktok_url', 'messenger_url', 'logo_path',
        'founding_year', 'promo_bar_text', 'promo_bar_url',
    ];

    /**
     * Shop data of the header and footer, keyed without the `site.` prefix.
     * Empty strings become null, so views can test with `@if`.
     *
     * @return array<string, mixed>
     */
    public static function site(bool $static = false): array
    {
        $site = [];

        foreach (self::SITE_KEYS as $key) {
            $value = $static ? config('site.defaults.site.'.$key) : Settings::get('site.'.$key);

            $site[$key] = is_string($value) && trim($value) === '' ? null : $value;
        }

        $site['name'] ??= (string) config('app.name', 'Toshiko');
        $site['logo_url'] = filled($site['logo_path']) ? ImageUrl::original((string) $site['logo_path']) : null;

        return $site;
    }

    /**
     * Navigation of the layout ({@see Navigation::get()}), or the static fallback.
     *
     * @return array{groups: list<array<string, mixed>>, footer: array<string, mixed>}
     */
    public static function navigation(bool $static = false): array
    {
        return $static ? Navigation::fallback() : Navigation::get();
    }

    /**
     * "0981 580 000" → "tel:0981580000". Null without digits.
     */
    public static function tel(?string $phone): ?string
    {
        $digits = preg_replace('/[^0-9+]/', '', (string) $phone) ?? '';

        return $digits === '' ? null : 'tel:'.$digits;
    }

    /**
     * URLs of the fonts to preload, from the Vite manifest. Empty when there is no
     * build (tests, first checkout): the page then simply does not preload.
     *
     * @return list<string>
     */
    public static function fontPreloads(): array
    {
        $urls = [];

        foreach (self::PRELOAD_FONTS as $font) {
            try {
                $url = (string) Vite::asset($font);
            } catch (Throwable) {
                $url = '';
            }

            if ($url !== '') {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    /**
     * Ids of the tracking scripts that are configured and well-formed, plus the
     * raw head / body snippets an admin may have stored.
     *
     * @return array{gtm: string|null, ga4: string|null, meta: string|null, tiktok: string|null, head_html: string|null, body_html: string|null}
     */
    public static function tracking(bool $static = false): array
    {
        $empty = ['gtm' => null, 'ga4' => null, 'meta' => null, 'tiktok' => null, 'head_html' => null, 'body_html' => null];

        if ($static) {
            return $empty;
        }

        $id = static function (string $key, string $pattern): ?string {
            $value = Settings::get($key);
            $value = is_scalar($value) ? trim((string) $value) : '';

            return preg_match($pattern, $value) === 1 ? $value : null;
        };
        $html = static function (string $key): ?string {
            $value = Settings::get($key);

            return is_string($value) && trim($value) !== '' ? $value : null;
        };

        return [
            'gtm' => $id('tracking.gtm_id', '/^GTM-[A-Z0-9]{4,12}$/'),
            'ga4' => $id('tracking.ga4_id', '/^G-[A-Z0-9]{4,16}$/'),
            'meta' => $id('tracking.meta_pixel_id', '/^[0-9]{8,20}$/'),
            'tiktok' => $id('tracking.tiktok_pixel_id', '/^[A-Z0-9]{12,32}$/'),
            'head_html' => $html('tracking.head_html'),
            'body_html' => $html('tracking.body_html'),
        ];
    }

    /**
     * CSP nonce of the request when the application set one (Vite::useCspNonce()).
     */
    public static function nonce(): ?string
    {
        try {
            $nonce = Vite::cspNonce();
        } catch (Throwable) {
            return null;
        }

        return is_string($nonce) && $nonce !== '' ? $nonce : null;
    }

    /**
     * A blade-icons SVG by name ("heroicon-o-heart"), e.g. a category icon stored in
     * the database. An unknown name renders the fallback icon instead of failing the page.
     */
    public static function icon(?string $name, string $class = 'size-5', string $fallback = 'heroicon-o-squares-2x2'): HtmlString
    {
        $factory = app(IconFactory::class);

        foreach (array_unique([trim((string) $name), $fallback]) as $candidate) {
            if ($candidate === '') {
                continue;
            }

            try {
                // Heroicons ship with aria-hidden="true": the icon is decorative, the text next to it speaks.
                return new HtmlString($factory->svg($candidate, $class)->toHtml());
            } catch (Throwable) {
                // Unknown icon name: try the fallback.
            }
        }

        return new HtmlString('');
    }
}
