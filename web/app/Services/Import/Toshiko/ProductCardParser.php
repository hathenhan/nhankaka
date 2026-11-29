<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;
use DOMElement;

/**
 * Reads one product card (<article class="pcard">) of a listing: the data that only exists on listings
 * (perk badges, card thumbnail) plus enough to cross-check the product page.
 * Star ratings and review counts on the card are deliberately ignored.
 */
final class ProductCardParser
{
    /**
     * @return array{slug: string, category_slug: ?string, url: string, name: string, badges: list<string>, discount_percent: ?int, highlights: list<string>, price: ?int, list_price: ?int, image: ?string, image_alt: ?string, sold_count: ?int, source_id: ?int}|null
     */
    public function parse(Dom $dom, DOMElement $card, string $baseUrl = Url::BASE): ?array
    {
        $link = $dom->first('a.pcard__link', $card) ?? $dom->first('.pcard__name a', $card);
        $url = Url::link($link?->getAttribute('href'), $baseUrl);

        if ($link === null || $url === null || ! Url::isInternal($url)) {
            return null;
        }

        $segments = Url::segments($url);

        if (count($segments) < 2) {
            return null;
        }

        $badges = [];

        foreach ($dom->all('.pcard__badges .badge--perk', $card) as $badge) {
            $label = Text::clean($badge->textContent);

            if ($label !== '' && ! in_array($label, $badges, true)) {
                $badges[] = $label;
            }
        }

        $highlights = [];

        foreach ($dom->all('.pcard__chips .chip', $card) as $chip) {
            $label = Text::clean($chip->textContent);

            if ($label !== '') {
                $highlights[] = $label;
            }
        }

        $image = $dom->first('.pcard__media img', $card);
        $sourceId = $dom->attr('[data-compare]', 'data-compare', $card);

        return [
            'slug' => $segments[count($segments) - 1],
            'category_slug' => $segments[0],
            'url' => Url::BASE.Url::path($url),
            'name' => Text::clean($link->textContent),
            'badges' => $badges,
            'discount_percent' => Text::percent($dom->text('.pcard__badges .badge--sale', $card)),
            'highlights' => $highlights,
            'price' => Text::money($dom->text('.price__now', $card)),
            'list_price' => Text::money($dom->text('.price__old', $card)),
            'image' => Url::asset($image?->getAttribute('src'), $baseUrl),
            'image_alt' => Text::nullable($image?->getAttribute('alt')),
            'sold_count' => Text::soldCount($dom->text('.pcard__sold', $card)),
            'source_id' => $sourceId !== null && ctype_digit($sourceId) ? (int) $sourceId : null,
        ];
    }

    /**
     * Every card below $context, in document order, de-duplicated by slug.
     *
     * @return list<array<string, mixed>>
     */
    public function parseAll(Dom $dom, ?DOMElement $context, string $baseUrl = Url::BASE): array
    {
        if ($context === null) {
            return [];
        }

        $cards = [];

        foreach ($dom->all('article.pcard', $context) as $element) {
            $card = $this->parse($dom, $element, $baseUrl);

            if ($card !== null && ! isset($cards[$card['slug']])) {
                $cards[$card['slug']] = $card;
            }
        }

        return array_values($cards);
    }
}
