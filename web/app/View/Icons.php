<?php

namespace App\View;

use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;
use Throwable;

/**
 * Heroicons through one cached SVG sprite instead of inline paths.
 *
 * `public/images/icons.svg` holds one `<symbol id="o-scale">` per icon the storefront uses
 * (outline `o-`, solid `s-`, mini `m-`, micro `c-`). A page then prints only
 *
 *     <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
 *          aria-hidden="true"><use href="/images/icons.svg?v=1a2b3c4d#o-scale"/></svg>
 *
 * The presentation attributes stay on the outer `<svg>` (not on the symbol), so a utility class
 * such as `fill-current` or `stroke-2` on the icon keeps working exactly as with the inline SVG.
 * `?v=` is a hash of the sprite file, so a changed sprite is fetched again while an unchanged one
 * stays in the browser and CDN cache. An icon that is not in the sprite (an unusual icon name an
 * admin typed for a category) is rendered inline by blade-icons, so nothing ever breaks.
 *
 * The sprite is generated from the blade-heroicons sources: `php artisan tinker --execute
 * "App\View\Icons::writeSprite()"`. It contains every name found by {@see self::usedNames()}
 * (`<x-ui.icon name="…">`, `heroicon-*-…` and quoted `'o-…'` strings in the views, the navigation and the
 * seed data);
 * a test fails when the committed file is out of date.
 */
final class Icons
{
    public const SPRITE = 'images/icons.svg';

    private const SOURCE = 'vendor/blade-ui-kit/blade-heroicons/resources/svg';

    /** Attributes of the source `<svg>` that go onto the referencing `<svg>`. */
    private const PRESENTATION = ['viewBox', 'fill', 'stroke', 'stroke-width'];

    /**
     * Where names are collected from (relative to the project root).
     *
     * @var list<string>
     */
    private const SCAN = ['resources/views', 'app/View', 'app/Support/Navigation.php', 'database/seeders'];

    /** @var array{version: string, ids: array<string, true>}|null */
    private static ?array $sprite = null;

    /** @var array<string, array<string, string>> presentation attributes per icon */
    private static array $attributes = [];

    /**
     * An icon as HTML. `$name` is "o-scale", "s-bolt" or the blade-icons name "heroicon-o-scale".
     * Decorative by default (`aria-hidden="true"`); pass `title` for an icon that carries meaning
     * on its own (it then gets `role="img"` and a `<title>`).
     *
     * @param  array<string, mixed>|ComponentAttributeBag  $attributes  class, title, x-bind:class…
     */
    public static function svg(?string $name, array|ComponentAttributeBag $attributes = []): HtmlString
    {
        $id = self::id($name);
        $attributes = $attributes instanceof ComponentAttributeBag ? $attributes->getAttributes() : $attributes;

        if ($id === '') {
            return new HtmlString('');
        }

        $sprite = self::sprite();

        if (! isset($sprite['ids'][$id])) {
            return self::inline($id, $attributes);
        }

        $title = isset($attributes['title']) && is_string($attributes['title']) && trim($attributes['title']) !== ''
            ? trim($attributes['title'])
            : null;
        unset($attributes['title']);

        $attributes = array_filter($attributes, static fn ($value): bool => $value !== null && $value !== false && $value !== '');
        $attributes += self::presentation($id);
        $attributes += $title === null ? ['aria-hidden' => 'true'] : ['role' => 'img'];

        $html = '<svg';

        foreach ($attributes as $key => $value) {
            $html .= $value === true ? ' '.$key : ' '.$key.'="'.e((string) $value).'"';
        }

        $html .= '>';

        if ($title !== null) {
            $html .= '<title>'.e($title).'</title>';
        }

        return new HtmlString($html.'<use href="'.self::url($id).'"/></svg>');
    }

    /**
     * URL of one symbol: "/images/icons.svg?v=1a2b3c4d#o-scale".
     */
    public static function url(string $id): string
    {
        return '/'.self::SPRITE.'?v='.self::sprite()['version'].'#'.$id;
    }

    /**
     * True when the sprite holds the icon (else {@see self::svg()} renders it inline).
     */
    public static function inSprite(?string $name): bool
    {
        return isset(self::sprite()['ids'][self::id($name)]);
    }

    public static function version(): string
    {
        return self::sprite()['version'];
    }

    /**
     * "heroicon-o-scale" / "o-scale" → "o-scale"; anything else → ''.
     */
    public static function id(?string $name): string
    {
        $name = trim((string) $name);

        if (str_starts_with($name, 'heroicon-')) {
            $name = substr($name, strlen('heroicon-'));
        }

        return preg_match('/^[osmc]-[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) === 1 ? $name : '';
    }

    // -----------------------------------------------------------------
    // Sprite generation
    // -----------------------------------------------------------------

    /**
     * Icon ids the storefront refers to by a literal name, sorted, only those that exist.
     *
     * @return list<string>
     */
    public static function usedNames(): array
    {
        $ids = [];

        foreach (self::SCAN as $path) {
            $path = base_path($path);
            $files = is_dir($path) ? File::allFiles($path) : (is_file($path) ? [new \SplFileInfo($path)] : []);

            foreach ($files as $file) {
                if (! in_array($file->getExtension(), ['php', 'json'], true)) {
                    continue;
                }

                $text = (string) file_get_contents($file->getPathname());

                preg_match_all('/heroicon-([osmc]-[a-z0-9]+(?:-[a-z0-9]+)*)/', $text, $long);
                preg_match_all('/<x-ui\.icon\s[^>]*?\bname="([osmc]-[a-z0-9]+(?:-[a-z0-9]+)*)"/', $text, $short);
                // Quoted ids handed to <x-ui.icon :name="…"> from an array ('o-phone').
                preg_match_all('/[\'"]([osmc]-[a-z0-9]+(?:-[a-z0-9]+)*)[\'"]/', $text, $quoted);

                foreach ([...$long[1], ...$short[1], ...$quoted[1]] as $id) {
                    $ids[$id] = true;
                }
            }
        }

        $ids = array_values(array_filter(array_keys($ids), static fn (string $id): bool => is_file(self::sourcePath($id))));
        sort($ids);

        return $ids;
    }

    /**
     * The sprite document for the given ids (default: {@see self::usedNames()}).
     *
     * @param  list<string>|null  $ids
     */
    public static function buildSprite(?array $ids = null): string
    {
        $symbols = [];

        foreach ($ids ?? self::usedNames() as $id) {
            $source = (string) file_get_contents(self::sourcePath($id));

            if (preg_match('/<svg\b([^>]*)>(.*)<\/svg>/s', $source, $match) !== 1) {
                continue;
            }

            preg_match('/\sviewBox="([^"]+)"/', $match[1], $viewBox);
            $body = trim((string) preg_replace('/>\s+</', '><', trim($match[2])));
            $symbols[] = '<symbol id="'.$id.'" viewBox="'.($viewBox[1] ?? '0 0 24 24').'">'.$body.'</symbol>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg">'."\n".implode("\n", $symbols)."\n</svg>\n";
    }

    /**
     * Write public/images/icons.svg; returns the number of symbols.
     */
    public static function writeSprite(): int
    {
        $ids = self::usedNames();
        File::put(public_path(self::SPRITE), self::buildSprite($ids));
        self::flush();

        return count($ids);
    }

    public static function flush(): void
    {
        self::$sprite = null;
        self::$attributes = [];
    }

    // -----------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------

    /**
     * @return array{version: string, ids: array<string, true>}
     */
    private static function sprite(): array
    {
        if (self::$sprite !== null) {
            return self::$sprite;
        }

        $contents = @file_get_contents(public_path(self::SPRITE));

        if (! is_string($contents) || $contents === '') {
            return self::$sprite = ['version' => '', 'ids' => []];
        }

        preg_match_all('/<symbol id="([^"]+)"/', $contents, $match);

        return self::$sprite = [
            'version' => substr(md5($contents), 0, 8),
            'ids' => array_fill_keys($match[1], true),
        ];
    }

    /**
     * viewBox, fill, stroke and stroke-width of the source icon.
     *
     * @return array<string, string>
     */
    private static function presentation(string $id): array
    {
        if (isset(self::$attributes[$id])) {
            return self::$attributes[$id];
        }

        $source = @file_get_contents(self::sourcePath($id));
        $attributes = [];

        if (is_string($source) && preg_match('/<svg\b([^>]*)>/', $source, $match) === 1) {
            foreach (self::PRESENTATION as $name) {
                if (preg_match('/\s'.preg_quote($name, '/').'="([^"]*)"/', $match[1], $value) === 1) {
                    $attributes[$name] = $value[1];
                }
            }
        }

        return self::$attributes[$id] = $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function inline(string $id, array $attributes): HtmlString
    {
        $class = (string) ($attributes['class'] ?? '');
        unset($attributes['class']);

        try {
            return new HtmlString(app(IconFactory::class)->svg('heroicon-'.$id, $class, $attributes)->toHtml());
        } catch (Throwable) {
            return new HtmlString('');
        }
    }

    private static function sourcePath(string $id): string
    {
        return base_path(self::SOURCE.'/'.$id.'.svg');
    }
}
