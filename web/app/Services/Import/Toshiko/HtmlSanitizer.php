<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;
use DOMElement;
use DOMNode;

/**
 * Whitelist sanitiser for every HTML field stored in the snapshot.
 *
 * The output is re-serialised from scratch, so nothing that is not listed here can survive:
 * no scripts, styles, iframes, forms, event handlers, class/id/style attributes or tracking parameters.
 * Unknown wrappers (div, span, picture, section...) are unwrapped and their content is kept.
 */
final class HtmlSanitizer
{
    private const BLOCK_TAGS = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'blockquote'];

    private const INLINE_TAGS = ['strong', 'b', 'em', 'i', 'a'];

    /**
     * Removed together with everything inside them.
     *
     * <source> and <track> are deliberately absent: libxml's HTML4 parser does not know they are void, so in
     * <picture><source><img></picture> the <img> becomes a child of <source>. They are unwrapped instead
     * (they have no text and no whitelisted attribute, so nothing of them survives).
     */
    private const DROPPED_TAGS = [
        'script', 'style', 'iframe', 'form', 'noscript', 'svg', 'math', 'object', 'embed', 'applet', 'video', 'audio',
        'canvas', 'button', 'input', 'select', 'textarea', 'option', 'template', 'link', 'meta', 'head', 'title',
        'base', 'map', 'area', 'dialog', 'caption', 'colgroup', 'col', 'frame', 'frameset',
    ];

    /** Unknown containers that behave like blocks: loose inline content inside them becomes a paragraph. */
    private const BLOCK_WRAPPERS = [
        'div', 'section', 'article', 'aside', 'header', 'footer', 'main', 'nav', 'center', 'address', 'pre', 'dl',
        'dt', 'dd', 'details', 'summary', 'fieldset', 'hgroup', 'tfoot',
    ];

    private const TAG_ALIASES = ['h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'];

    /** Elements that are pointless when they hold neither text nor an image. */
    private const PRUNE_WHEN_EMPTY = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tr', 'blockquote', 'strong', 'b', 'em', 'i', 'a'];

    /** Sanitises an HTML string. Relative URLs are resolved against $baseUrl. */
    public function clean(?string $html, string $baseUrl = Url::BASE): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return $this->cleanNode(Dom::fragment($html), $baseUrl);
    }

    /** Sanitises the children of a DOM node (the node itself is not rendered). */
    public function cleanNode(DOMNode $node, string $baseUrl = Url::BASE): string
    {
        $chunks = $this->renderChildren($node, $baseUrl);
        $blocks = [];
        $inline = '';

        foreach ($chunks as [$isBlock, $html]) {
            if (! $isBlock) {
                $inline .= $html;

                continue;
            }

            $this->flushInline($inline, $blocks);
            $blocks[] = $html;
        }

        $this->flushInline($inline, $blocks);

        return implode("\n", $blocks);
    }

    /** Plain text of an HTML string / node, with block boundaries turned into spaces. */
    public function plainText(string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/li|\/h[2-4]|\/td|\/th|\/tr|\/figcaption|\/blockquote)\b[^>]*>/i', ' ', $html) ?? $html;

        return Text::clean(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param  list<string>  $blocks
     */
    private function flushInline(string &$inline, array &$blocks): void
    {
        $trimmed = $this->trimInline($inline);
        $inline = '';

        if ($this->hasContent($trimmed)) {
            $blocks[] = '<p>'.$trimmed.'</p>';
        }
    }

    /**
     * @return list<array{0: bool, 1: string}> list of [isBlock, html] chunks
     */
    private function renderChildren(DOMNode $node, string $baseUrl): array
    {
        $chunks = [];

        foreach ($node->childNodes as $child) {
            foreach ($this->renderNode($child, $baseUrl) as $chunk) {
                $chunks[] = $chunk;
            }
        }

        return $chunks;
    }

    /**
     * @return list<array{0: bool, 1: string}>
     */
    private function renderNode(DOMNode $node, string $baseUrl): array
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            $text = preg_replace('/[\s\x{00A0}]+/u', ' ', str_replace(["\u{200B}", "\u{FEFF}"], '', (string) $node->nodeValue));

            return $text === '' || $text === null ? [] : [[false, $this->escape($text)]];
        }

        if (! $node instanceof DOMElement) {
            return [];
        }

        $tag = strtolower($node->nodeName);
        $tag = self::TAG_ALIASES[$tag] ?? $tag;

        if (in_array($tag, self::DROPPED_TAGS, true)) {
            return [];
        }

        if ($tag === 'br') {
            return [[false, '<br>']];
        }

        if ($tag === 'img') {
            $img = $this->renderImage($node, $baseUrl);

            return $img === null ? [] : [[false, $img]];
        }

        $children = $this->renderChildren($node, $baseUrl);

        if (in_array($tag, self::INLINE_TAGS, true)) {
            return $this->renderInlineElement($tag, $node, $children, $baseUrl);
        }

        if (in_array($tag, self::BLOCK_TAGS, true)) {
            return $this->renderBlockElement($tag, $node, $children);
        }

        if (in_array($tag, self::BLOCK_WRAPPERS, true)) {
            return $this->unwrapBlock($children);
        }

        return $children;
    }

    /**
     * @param  list<array{0: bool, 1: string}>  $children
     * @return list<array{0: bool, 1: string}>
     */
    private function renderInlineElement(string $tag, DOMElement $node, array $children, string $baseUrl): array
    {
        // An inline element that wraps block content (e.g. <a><figure>…</figure></a>) is unwrapped.
        foreach ($children as [$isBlock]) {
            if ($isBlock) {
                return $children;
            }
        }

        $inner = implode('', array_column($children, 1));

        if (! $this->hasContent($inner)) {
            return $inner === '' ? [] : [[false, ' ']];
        }

        if ($tag === 'a') {
            $href = $this->cleanHref($node->getAttribute('href'), $baseUrl);

            return [[false, $href === null ? $inner : '<a href="'.$this->escapeAttribute($href).'">'.$inner.'</a>']];
        }

        return [[false, '<'.$tag.'>'.$inner.'</'.$tag.'>']];
    }

    /**
     * @param  list<array{0: bool, 1: string}>  $children
     * @return list<array{0: bool, 1: string}>
     */
    private function renderBlockElement(string $tag, DOMElement $node, array $children): array
    {
        $inner = $this->joinChildren($tag, $children);

        if (in_array($tag, self::PRUNE_WHEN_EMPTY, true) && ! $this->hasContent($inner)) {
            return [];
        }

        // A paragraph or heading cannot hold blocks: hoist them instead of emitting invalid nesting.
        if (in_array($tag, ['p', 'h2', 'h3', 'h4'], true) && preg_match('/<(p|h[2-4]|ul|ol|table|figure|blockquote)\b/', $inner)) {
            return $this->unwrapBlock($children);
        }

        $attributes = '';

        if ($tag === 'td' || $tag === 'th') {
            foreach (['colspan', 'rowspan'] as $name) {
                $value = (int) $node->getAttribute($name);

                if ($value > 1 && $value < 100) {
                    $attributes .= ' '.$name.'="'.$value.'"';
                }
            }
        }

        return [[true, '<'.$tag.$attributes.'>'.$inner.'</'.$tag.'>']];
    }

    /**
     * @param  list<array{0: bool, 1: string}>  $children
     */
    private function joinChildren(string $tag, array $children): string
    {
        $structural = in_array($tag, ['ul', 'ol', 'table', 'thead', 'tbody', 'tr'], true);
        $inner = '';

        foreach ($children as [$isBlock, $html]) {
            // Lists and tables only keep their structural children; loose whitespace/text is dropped.
            if ($structural && ! $isBlock) {
                continue;
            }

            $inner .= $html;
        }

        return $this->trimInline($inner);
    }

    /**
     * Unwraps a block-level wrapper: its block children pass through, loose inline runs become paragraphs.
     *
     * @param  list<array{0: bool, 1: string}>  $children
     * @return list<array{0: bool, 1: string}>
     */
    private function unwrapBlock(array $children): array
    {
        $out = [];
        $inline = '';

        $flush = function () use (&$inline, &$out): void {
            $trimmed = $this->trimInline($inline);
            $inline = '';

            if ($this->hasContent($trimmed)) {
                $out[] = [true, '<p>'.$trimmed.'</p>'];
            }
        };

        foreach ($children as [$isBlock, $html]) {
            if ($isBlock) {
                $flush();
                $out[] = [true, $html];
            } else {
                $inline .= $html;
            }
        }

        $flush();

        return $out;
    }

    private function renderImage(DOMElement $node, string $baseUrl): ?string
    {
        $src = null;

        foreach (['data-src', 'data-original', 'data-lazy-src', 'data-lazy', 'data-echo', 'src'] as $attribute) {
            $candidate = trim($node->getAttribute($attribute));

            if ($candidate !== '' && ! str_starts_with(strtolower($candidate), 'data:')) {
                $src = $candidate;

                break;
            }
        }

        if ($src === null) {
            $srcset = trim($node->getAttribute('data-srcset') ?: $node->getAttribute('srcset'));
            $src = $srcset === '' ? null : (preg_split('/\s+/', trim(explode(',', $srcset)[0]))[0] ?? null);
        }

        $url = Url::asset($src, $baseUrl);

        if ($url === null) {
            return null;
        }

        $width = $this->dimension($node->getAttribute('width'));
        $height = $this->dimension($node->getAttribute('height'));

        // 1×1 tracking pixels.
        if ($width !== null && $height !== null && $width <= 2 && $height <= 2) {
            return null;
        }

        return '<img src="'.$this->escapeAttribute($url).'" alt="'.$this->escapeAttribute(Text::clean($node->getAttribute('alt'))).'"'
            .($width !== null ? ' width="'.$width.'"' : '')
            .($height !== null ? ' height="'.$height.'"' : '')
            .'>';
    }

    private function dimension(string $value): ?int
    {
        $value = trim($value);

        return preg_match('/^\d{1,5}$/', $value) && (int) $value > 0 ? (int) $value : null;
    }

    private function cleanHref(string $href, string $baseUrl): ?string
    {
        $url = Url::link($href, $baseUrl);

        if ($url === null || ! preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
            return null;
        }

        return $url;
    }

    private function hasContent(string $html): bool
    {
        if (str_contains($html, '<img')) {
            return true;
        }

        return Text::clean(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }

    private function trimInline(string $html): string
    {
        $html = preg_replace('/^(?:\s|<br>)+|(?:\s|<br>)+$/', '', $html) ?? $html;

        return preg_replace('/ {2,}/', ' ', $html) ?? $html;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private function escapeAttribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
