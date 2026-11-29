<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Allow-list sanitiser for rich text typed in the admin panel (product and category
 * descriptions, rental terms, posts, pages). It keeps what the storefront class
 * `.prose-content` styles — headings h2–h4, paragraphs, lists, links, images,
 * figures, tables, quotes, code, and video embeds from a few trusted hosts — and
 * drops everything else: scripts, styles, event handlers, forms, `javascript:` URLs.
 *
 * Use it on save: `Sanitizer::clean($html)`; null and blank input give null.
 */
final class Sanitizer
{
    /**
     * Hosts an <iframe> may point to.
     */
    public const EMBED_HOSTS = [
        'www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com',
        'www.google.com', 'maps.google.com', 'www.facebook.com', 'www.tiktok.com',
    ];

    private const MAX_INPUT_LENGTH = 1_000_000;

    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $clean = trim(self::sanitizer()->sanitize($html));

        // An editor that was emptied still sends "<p></p>".
        return trim(strip_tags($clean, '<img><iframe><video><table><hr>')) === '' ? null : $clean;
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(self::config());
    }

    private static function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(self::MAX_INPUT_LENGTH)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            ->withAttributeSanitizer(self::embedHostSanitizer());

        $plain = [
            'p', 'br', 'hr', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins',
            'sub', 'sup', 'small', 'mark', 'span', 'div', 'ul', 'li', 'blockquote', 'figure', 'figcaption',
            'pre', 'code', 'kbd', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'caption',
            'details', 'summary',
        ];

        foreach ($plain as $element) {
            $config = $config->allowElement($element, ['class', 'id']);
        }

        return $config
            // The page has exactly one <h1>; an editor heading 1 would add a second.
            ->blockElement('h1')
            ->allowElement('ol', ['class', 'id', 'start', 'reversed', 'type'])
            ->allowElement('a', ['href', 'title', 'target', 'rel', 'class', 'id'])
            ->allowElement('img', ['src', 'srcset', 'sizes', 'alt', 'title', 'width', 'height', 'loading', 'class'])
            ->allowElement('th', ['class', 'colspan', 'rowspan', 'scope'])
            ->allowElement('td', ['class', 'colspan', 'rowspan'])
            ->allowElement('col', ['span'])
            ->allowElement('colgroup', ['span'])
            ->allowElement('video', ['src', 'poster', 'controls', 'width', 'height', 'preload', 'muted', 'loop', 'playsinline'])
            ->allowElement('source', ['src', 'type'])
            ->allowElement('iframe', ['src', 'width', 'height', 'title', 'allow', 'allowfullscreen', 'loading'])
            ->forceAttribute('iframe', 'loading', 'lazy')
            ->forceAttribute('iframe', 'referrerpolicy', 'strict-origin-when-cross-origin')
            ->dropElement('script')
            ->dropElement('style');
    }

    private static function embedHostSanitizer(): AttributeSanitizerInterface
    {
        return new class implements AttributeSanitizerInterface
        {
            public function getSupportedElements(): ?array
            {
                return ['iframe'];
            }

            public function getSupportedAttributes(): ?array
            {
                return ['src'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                $parts = parse_url(trim($value));
                $host = strtolower((string) ($parts['host'] ?? ''));

                if (($parts['scheme'] ?? '') !== 'https' || ! in_array($host, Sanitizer::EMBED_HOSTS, true)) {
                    return null;
                }

                return $value;
            }
        };
    }
}
