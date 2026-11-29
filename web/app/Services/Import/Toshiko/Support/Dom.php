<?php

namespace App\Services\Import\Toshiko\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Thin, UTF-8 safe wrapper around DOMDocument + DOMXPath with a tiny CSS-like selector syntax.
 *
 * Supported selector grammar (enough for the toshiko.vn markup):
 *   tag, .class, #id, [attr], [attr="value"], compound (a.b.c[data-x]),
 *   descendant combinator (space) and child combinator (>).
 */
final class Dom
{
    private function __construct(
        public readonly DOMDocument $document,
        public readonly DOMXPath $xpath,
    ) {}

    public static function load(string $html): self
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        // The XML declaration forces libxml to read the bytes as UTF-8 whatever <meta> says.
        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$html,
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET | LIBXML_COMPACT,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $document->removeChild($node);
            }
        }

        return new self($document, new DOMXPath($document));
    }

    /** Parses an HTML fragment; the returned element is the wrapper that holds the fragment nodes. */
    public static function fragment(string $html): DOMElement
    {
        $dom = self::load('<!DOCTYPE html><html><body><div id="__fragment__">'.$html.'</div></body></html>');

        return $dom->first('#__fragment__') ?? $dom->document->createElement('div');
    }

    /** @return list<DOMElement> */
    public function all(string $selector, ?DOMNode $context = null): array
    {
        $nodes = $this->xpath->query(self::toXPath($selector, $context !== null), $context);
        $out = [];

        if ($nodes !== false) {
            foreach ($nodes as $node) {
                if ($node instanceof DOMElement) {
                    $out[] = $node;
                }
            }
        }

        return $out;
    }

    public function first(string $selector, ?DOMNode $context = null): ?DOMElement
    {
        return $this->all($selector, $context)[0] ?? null;
    }

    /** Whitespace-normalised text of the first match, or null when there is no match / no text. */
    public function text(string $selector, ?DOMNode $context = null): ?string
    {
        $node = $this->first($selector, $context);

        if ($node === null) {
            return null;
        }

        $text = Text::clean($node->textContent);

        return $text === '' ? null : $text;
    }

    public function attr(string $selector, string $attribute, ?DOMNode $context = null): ?string
    {
        $node = $this->first($selector, $context);

        if ($node === null || ! $node->hasAttribute($attribute)) {
            return null;
        }

        $value = trim($node->getAttribute($attribute));

        return $value === '' ? null : $value;
    }

    public function metaContent(string $name): ?string
    {
        foreach (['name', 'property'] as $key) {
            $value = $this->attr('meta['.$key.'="'.$name.'"]', 'content');

            if ($value !== null) {
                return Text::clean($value);
            }
        }

        return null;
    }

    public static function hasClass(DOMElement $element, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [], true);
    }

    /** Text of the node's own direct text children only (ignores nested elements). */
    public static function ownText(DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $text .= $child->nodeValue;
            }
        }

        return Text::clean($text);
    }

    public static function toXPath(string $selector, bool $relative = false): string
    {
        $selector = trim(preg_replace('/\s*>\s*/', ' > ', $selector) ?? $selector);
        $tokens = preg_split('/\s+/', $selector) ?: [];
        $xpath = '';
        $axis = $relative ? './/' : '//';

        foreach ($tokens as $token) {
            if ($token === '>') {
                $axis = '/';

                continue;
            }

            $xpath .= $axis.self::compoundToXPath($token);
            $axis = '//';
        }

        return $xpath;
    }

    private static function compoundToXPath(string $compound): string
    {
        preg_match('/^[a-zA-Z][a-zA-Z0-9]*|^\*/', $compound, $tagMatch);
        $tag = $tagMatch[0] ?? '*';
        $rest = substr($compound, isset($tagMatch[0]) ? strlen($tagMatch[0]) : 0);
        $predicates = '';

        preg_match_all('/\.([\w-]+)|#([\w-]+)|\[([\w:-]+)(?:=(?:"([^"]*)"|\'([^\']*)\'|([^\]]*)))?\]/', $rest, $parts, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($parts as $part) {
            if (($part[1] ?? null) !== null) {
                $predicates .= '[contains(concat(" ", normalize-space(@class), " "), " '.$part[1].' ")]';
            } elseif (($part[2] ?? null) !== null) {
                $predicates .= '[@id="'.$part[2].'"]';
            } elseif (($part[3] ?? null) !== null) {
                $value = $part[4] ?? $part[5] ?? $part[6] ?? null;
                $predicates .= $value === null
                    ? '[@'.$part[3].']'
                    : '[@'.$part[3].'="'.str_replace('"', '', $value).'"]';
            }
        }

        return $tag.$predicates;
    }
}
