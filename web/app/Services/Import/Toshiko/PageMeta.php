<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;

/**
 * Head metadata shared by every page type: title, description, canonical, og:image and JSON-LD nodes.
 */
final class PageMeta
{
    private const SITE_SUFFIX = '/\s*\|\s*Toshiko\s*$/u';

    /**
     * @return array{meta_title: ?string, meta_description: ?string, canonical: ?string, og_image: ?string}
     */
    public static function extract(Dom $dom): array
    {
        $title = Text::nullable($dom->first('head title')?->textContent) ?? $dom->metaContent('og:title');

        if ($title !== null) {
            // The live layout appends " | Toshiko"; the new store adds its own suffix again.
            $title = Text::nullable(preg_replace(self::SITE_SUFFIX, '', $title)) ?? $title;
        }

        $ogImage = Url::asset($dom->metaContent('og:image'));

        return [
            'meta_title' => $title,
            'meta_description' => $dom->metaContent('description') ?? $dom->metaContent('og:description'),
            'canonical' => Url::link($dom->attr('link[rel="canonical"]', 'href')),
            // The layout falls back to a generic site image under /Logoweb/: that is not page-specific.
            'og_image' => $ogImage !== null && ! str_contains($ogImage, '/Logoweb/') ? $ogImage : null,
        ];
    }

    /**
     * Every JSON-LD node of the page, with @graph containers flattened.
     *
     * @return list<array<string, mixed>>
     */
    public static function jsonLd(string $html): array
    {
        if (! preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $matches)) {
            return [];
        }

        $nodes = [];

        foreach ($matches[1] as $block) {
            $decoded = json_decode(trim($block), true);

            if (! is_array($decoded)) {
                continue;
            }

            $candidates = array_is_list($decoded) ? $decoded : [$decoded];

            foreach ($candidates as $candidate) {
                if (! is_array($candidate)) {
                    continue;
                }

                if (isset($candidate['@graph']) && is_array($candidate['@graph'])) {
                    foreach ($candidate['@graph'] as $node) {
                        if (is_array($node)) {
                            $nodes[] = $node;
                        }
                    }

                    continue;
                }

                $nodes[] = $candidate;
            }
        }

        return $nodes;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return array<string, mixed>|null
     */
    public static function nodeOfType(array $nodes, string ...$types): ?array
    {
        foreach ($nodes as $node) {
            $nodeTypes = (array) ($node['@type'] ?? []);

            if (array_intersect($types, $nodeTypes) !== []) {
                return $node;
            }
        }

        return null;
    }
}
