<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;

/**
 * Parses the /cua-hang locator: every store card plus the province → region grouping
 * (Miền Bắc / Miền Trung / Miền Nam) taken from the province <select>.
 */
final class StoreListParser
{
    private const REGIONS = [
        'miền bắc' => 'north',
        'miền trung' => 'central',
        'miền nam' => 'south',
    ];

    /**
     * @return array{regions: array<string, string>, stores: list<array<string, mixed>>}
     */
    public function parse(string $html, string $url = Url::BASE.'/cua-hang'): array
    {
        $dom = Dom::load($html);
        $regions = $this->provinceRegions($dom);
        $stores = [];

        foreach ($dom->all('article.scard') as $position => $card) {
            $link = $dom->first('.scard__name a', $card);
            $storeUrl = Url::link($link?->getAttribute('href'), $url);

            if ($link === null || $storeUrl === null) {
                continue;
            }

            $province = $dom->text('.eyebrow', $card);
            $image = $dom->first('.scard__thumb img', $card);
            $embed = $dom->attr('[data-store-map]', 'data-store-map', $card);
            $facts = [];

            foreach ($dom->all('.scard__fact', $card) as $fact) {
                $text = Text::clean($fact->textContent);

                if ($text !== '') {
                    $facts[] = $text;
                }
            }

            $slug = Url::slug($storeUrl);

            $stores[$slug] = [
                'slug' => $slug,
                'name' => Text::clean($link->textContent),
                'province' => $province,
                'region' => $province === null ? null : ($regions[$province] ?? null),
                'address' => $dom->text('address', $card),
                'phone' => StorePageParser::phone($dom->attr('a.scard__phone', 'href', $card) ?? $dom->text('a.scard__phone', $card)),
                'image' => Url::asset($image?->getAttribute('src'), $url),
                'directions_url' => Url::link($dom->attr('.scard__actions a[target="_blank"]', 'href', $card), $url),
                'map_embed_url' => $embed === null ? null : Url::absolute($embed, $url),
                'facts' => $facts,
                'source_id' => ctype_digit($card->getAttribute('data-store')) ? (int) $card->getAttribute('data-store') : null,
                'sort_order' => $position + 1,
                'source_url' => Url::BASE.Url::path($storeUrl),
            ];
        }

        return ['regions' => $regions, 'stores' => array_values($stores)];
    }

    /**
     * @return array<string, string> province name → north|central|south
     */
    private function provinceRegions(Dom $dom): array
    {
        $regions = [];

        foreach ($dom->all('select[name="tinh"] optgroup') as $group) {
            $region = self::REGIONS[mb_strtolower(Text::clean($group->getAttribute('label')))] ?? null;

            if ($region === null) {
                continue;
            }

            foreach ($dom->all('option', $group) as $option) {
                // "Hà Nội (13)" → "Hà Nội"
                $province = Text::clean(preg_replace('/\s*\(\d+\)\s*$/u', '', $option->textContent) ?? '');

                if ($province !== '') {
                    $regions[$province] = $region;
                }
            }
        }

        return $regions;
    }
}
