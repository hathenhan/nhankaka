<?php

namespace App\Services\Import\Toshiko;

/**
 * Lists every remote image URL referenced by the snapshot JSON files.
 *
 * Images are returned in priority order so that a small --limit still gives a useful sample:
 * tier 0 = the main image of each entity, tier 1 = the rest of the galleries, tier 2 = feature icons and
 * images embedded in HTML content.
 */
final class ImageCollector
{
    /** --only value → snapshot file */
    public const TYPES = [
        'products' => 'products',
        'categories' => 'categories',
        'stores' => 'stores',
        'posts' => 'posts',
        'pages' => 'pages',
    ];

    public function __construct(private readonly SnapshotStore $store) {}

    /**
     * @param  list<string>|null  $types  subset of self::TYPES keys, null for all
     * @return list<array{url: string, type: string, tier: int}>
     */
    public function collect(?array $types = null): array
    {
        $found = [];

        foreach (self::TYPES as $type => $file) {
            if ($types !== null && ! in_array($type, $types, true)) {
                continue;
            }

            foreach ($this->store->read($file) ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }

                foreach ($this->imagesOf($type, $row) as [$url, $tier]) {
                    if (is_string($url) && preg_match('#^https?://#i', $url) && ! isset($found[$url])) {
                        $found[$url] = ['url' => $url, 'type' => $type, 'tier' => $tier, 'order' => count($found)];
                    }
                }
            }
        }

        $images = array_values($found);
        usort($images, static fn (array $a, array $b): int => [$a['tier'], $a['order']] <=> [$b['tier'], $b['order']]);

        return array_map(static fn (array $image): array => [
            'url' => $image['url'],
            'type' => $image['type'],
            'tier' => $image['tier'],
        ], $images);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{0: mixed, 1: int}> [url, tier] pairs
     */
    private function imagesOf(string $type, array $row): array
    {
        $images = [];

        // Main image first.
        foreach (['thumbnail', 'cover_image', 'image'] as $key) {
            if (isset($row[$key])) {
                $images[] = [$row[$key], 0];
            }
        }

        foreach ($row['images'] ?? [] as $position => $image) {
            $url = is_array($image) ? ($image['url'] ?? null) : $image;
            $images[] = [$url, $position === 0 && $images === [] ? 0 : 1];
        }

        foreach ($row['features'] ?? [] as $feature) {
            if (is_array($feature) && isset($feature['icon'])) {
                $images[] = [$feature['icon'], 2];
            }
        }

        foreach ($this->htmlStrings($row) as $html) {
            if (preg_match_all('/<img\b[^>]*\ssrc="([^"]+)"/i', $html, $matches)) {
                foreach ($matches[1] as $src) {
                    $images[] = [html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 2];
                }
            }
        }

        return $images;
    }

    /**
     * Every string stored under a *_html key, at any depth.
     *
     * @param  array<int|string, mixed>  $data
     * @return list<string>
     */
    private function htmlStrings(array $data): array
    {
        $strings = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                array_push($strings, ...$this->htmlStrings($value));
            } elseif (is_string($value) && is_string($key) && str_ends_with($key, '_html') && str_contains($value, '<img')) {
                $strings[] = $value;
            }
        }

        return $strings;
    }
}
