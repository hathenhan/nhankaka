<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;
use DOMElement;

/**
 * Parses a toshiko.vn product detail page into a plain array.
 *
 * Personal data is never read: the review list, reviewer names, the Q&A thread, phone numbers and the
 * rating numbers (aggregateRating / "5/5 · 54 đánh giá") are ignored on purpose.
 */
final class ProductPageParser
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer,
        private readonly ?FaqExtractor $faqs = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function parse(string $html, string $url): array
    {
        $dom = Dom::load($html);
        $meta = PageMeta::extract($dom);
        $jsonLd = PageMeta::nodeOfType(PageMeta::jsonLd($html), 'Product') ?? [];
        $sourceUrl = Url::BASE.Url::path($url);
        $segments = Url::segments($sourceUrl);
        $buybox = $dom->first('[data-buybox]') ?? $dom->first('.buybox');

        $name = $dom->text('h1.buybox__title')
            ?? $dom->text('main h1')
            ?? Text::nullable(is_string($jsonLd['name'] ?? null) ? $jsonLd['name'] : null);

        $specs = $this->specs($dom, $jsonLd);
        $benefits = $this->texts($dom, 'ul.policies li');
        [$price, $listPrice, $discount] = $this->prices($dom, $buybox, $jsonLd);
        $priceOnRequest = $price <= 0;

        return [
            'name' => $name,
            'slug' => $segments === [] ? '' : $segments[count($segments) - 1],
            'category_slug' => count($segments) >= 2 ? $segments[0] : null,
            'source_id' => $this->intAttribute($buybox, 'data-product'),
            'sku' => Text::nullable($buybox?->getAttribute('data-sku')) ?? Text::nullable(is_string($jsonLd['sku'] ?? null) ? $jsonLd['sku'] : null),
            'model' => $this->specValue($specs, 'Model'),
            'brand' => Text::nullable(is_string($jsonLd['brand']['name'] ?? null) ? $jsonLd['brand']['name'] : null),
            'price' => $price,
            'list_price' => $listPrice,
            'discount_percent' => $discount,
            'price_on_request' => $priceOnRequest,
            'stock_status' => $this->stockStatus($dom, $jsonLd, $priceOnRequest),
            'installment_available' => $dom->first('[data-buy="installment"]', $buybox) !== null,
            'badges' => [],
            'options' => $this->options($dom, $buybox),
            'highlights' => $this->texts($dom, 'ul.chips li.chip', $buybox),
            'promotions' => $this->texts($dom, '.promo-box__list li', $buybox),
            'benefits' => $benefits,
            'warranty_text' => $this->warranty($specs, $benefits),
            'short_description' => $dom->text('.gmodal__lead') ?? $this->jsonLdDescription($jsonLd),
            'description_html' => $this->description($dom, $sourceUrl),
            'features' => $this->features($dom, $sourceUrl),
            'specs' => $specs,
            'faqs' => ($this->faqs ?? new FaqExtractor($this->sanitizer))->extract($dom, $sourceUrl),
            'images' => $this->images($dom, $jsonLd, $meta['og_image'], $name, $sourceUrl),
            'video_url' => $this->videoUrl($dom),
            'sold_count' => $this->soldCount($dom, $buybox),
            'meta_title' => $meta['meta_title'],
            'meta_description' => $meta['meta_description'],
            'source_url' => $sourceUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $jsonLd
     * @return array{0: int, 1: ?int, 2: ?int} [price, list price, discount percent]
     */
    private function prices(Dom $dom, ?DOMElement $buybox, array $jsonLd): array
    {
        $price = 0;

        $candidates = [
            $this->intAttribute($buybox, 'data-price'),
            Text::money($dom->text('.price__now', $buybox)),
            Text::money($dom->metaContent('product:price:amount')),
            is_numeric($jsonLd['offers']['price'] ?? null) ? (int) $jsonLd['offers']['price'] : null,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate > 0) {
                $price = $candidate;

                break;
            }
        }

        $listPrice = Text::money($dom->text('.price__old', $buybox));

        if ($listPrice !== null && $listPrice <= $price) {
            $listPrice = null;
        }

        $discount = null;

        if ($listPrice !== null && $price > 0) {
            $discount = Text::percent($dom->text('[data-price-off]', $buybox))
                ?? (int) round(($listPrice - $price) / $listPrice * 100);
        }

        return [$price, $listPrice, $discount];
    }

    /**
     * Option pickers of the buy box (e.g. "Lựa chọn Màu sắc": Màu be / Màu đen), to be seeded as variants.
     * price_delta is the raw data-value of the option (0 on every product seen so far).
     *
     * @return list<array{name: string, values: list<array{label: string, value: string, price_delta: int}>}>
     */
    private function options(Dom $dom, ?DOMElement $buybox): array
    {
        $groups = [];

        foreach ($dom->all('[data-option-group]', $buybox) as $group) {
            $name = Text::clean(preg_replace('/^lựa chọn\s+/iu', '', (string) $dom->text('legend', $group)) ?? '');
            $values = [];

            foreach ($dom->all('label', $group) as $label) {
                $input = $dom->first('[data-option]', $label);
                $text = Text::clean($label->textContent);

                if ($input === null || $text === '') {
                    continue;
                }

                $values[] = [
                    'label' => $text,
                    'value' => trim($input->getAttribute('value')),
                    'price_delta' => (int) (Text::money($input->getAttribute('data-value')) ?? 0),
                ];
            }

            if ($name !== '' && $values !== []) {
                $groups[] = ['name' => $name, 'values' => $values];
            }
        }

        return $groups;
    }

    /**
     * The complete specification table. The page shows ten rows and hides the rest behind
     * "Xem đầy đủ N thông số", but the gallery dialog holds every row.
     *
     * @param  array<string, mixed>  $jsonLd
     * @return list<array{label: string, value: string}>
     */
    private function specs(Dom $dom, array $jsonLd): array
    {
        $specs = [];

        foreach (['[data-gpanel="specs"] dl.spec', '#thong-so dl.spec', 'dl.spec'] as $selector) {
            $list = $dom->first($selector);

            if ($list === null) {
                continue;
            }

            foreach ($dom->all('dt', $list) as $term) {
                $definition = $dom->xpath->query('following-sibling::dd[1]', $term)?->item(0);
                $label = Text::clean($term->textContent);
                $value = $definition instanceof DOMElement ? $this->multilineText($definition) : '';

                if ($label !== '' && $value !== '') {
                    $specs[$label.'|'.$value] = ['label' => $label, 'value' => $value];
                }
            }

            if ($specs !== []) {
                return array_values($specs);
            }
        }

        foreach ((array) ($jsonLd['additionalProperty'] ?? []) as $property) {
            $label = Text::clean(is_array($property) && is_scalar($property['name'] ?? null) ? (string) $property['name'] : '');
            $value = Text::clean(is_array($property) && is_scalar($property['value'] ?? null) ? (string) $property['value'] : '');

            if ($label !== '' && $value !== '') {
                $specs[$label.'|'.$value] = ['label' => $label, 'value' => $value];
            }
        }

        return array_values($specs);
    }

    /** Text of a node where <br>, paragraphs and list items become line breaks. */
    private function multilineText(DOMElement $node): string
    {
        $html = $this->sanitizer->cleanNode($node);
        $html = preg_replace('#<br>|</p>|</li>|</tr>|</h[2-4]>#', "\n", $html) ?? $html;
        $lines = array_map(
            static fn (string $line): string => Text::clean(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            explode("\n", $html),
        );

        return implode("\n", array_values(array_filter($lines, static fn (string $line): bool => $line !== '')));
    }

    private function description(Dom $dom, string $baseUrl): string
    {
        foreach (['#thong-tin .prose', '[data-gpanel="info"] .prose', '.pinfo__main .prose'] as $selector) {
            $node = $dom->first($selector);

            if ($node !== null) {
                $html = $this->sanitizer->cleanNode($node, $baseUrl);

                if ($html !== '') {
                    return $html;
                }
            }
        }

        return '';
    }

    /**
     * @return list<array{name: string, icon: ?string}>
     */
    private function features(Dom $dom, string $baseUrl): array
    {
        $features = [];

        foreach ($dom->all('.pfeat__item') as $item) {
            $name = $dom->text('.pfeat__name', $item) ?? Text::nullable($item->getAttribute('title'));

            if ($name === null || isset($features[$name])) {
                continue;
            }

            $features[$name] = [
                'name' => $name,
                'icon' => Url::asset($dom->first('img', $item)?->getAttribute('src'), $baseUrl),
            ];
        }

        return array_values($features);
    }

    /**
     * Gallery images in display order: original files (the largest version), absolute URLs, no duplicates.
     *
     * @param  array<string, mixed>  $jsonLd
     * @return list<array{url: string, alt: ?string}>
     */
    private function images(Dom $dom, array $jsonLd, ?string $ogImage, ?string $name, string $baseUrl): array
    {
        $images = [];

        $add = static function (?string $src, ?string $alt) use (&$images, $baseUrl, $name): void {
            $url = Url::asset($src, $baseUrl);

            if ($url !== null && ! isset($images[$url])) {
                $images[$url] = ['url' => $url, 'alt' => Text::nullable($alt) ?? $name];
            }
        };

        foreach ($dom->all('[data-gthumbs] [data-src]') as $thumb) {
            $add($thumb->getAttribute('data-src'), $thumb->getAttribute('data-alt'));
        }

        if ($images === []) {
            foreach ($dom->all('.pmedia__slide') as $slide) {
                if (Dom::hasClass($slide, 'pmedia__slide--video')) {
                    continue;
                }

                $image = $dom->first('img', $slide);
                $add($image?->getAttribute('src'), $image?->getAttribute('alt'));
            }
        }

        if ($images === []) {
            foreach ((array) ($jsonLd['image'] ?? []) as $src) {
                $add(is_string($src) ? $src : null, null);
            }
        }

        if ($images === []) {
            $add($ogImage, null);
        }

        return array_values($images);
    }

    private function videoUrl(Dom $dom): ?string
    {
        $raw = $dom->attr('[data-pgallery]', 'data-video')
            ?? $dom->attr('.pmedia__video', 'data-video')
            ?? $dom->attr('.pmedia__video', 'href');

        $url = Url::link($raw);

        return $url !== null && preg_match('#^https?://#', $url) ? $url : null;
    }

    private function soldCount(Dom $dom, ?DOMElement $buybox): int
    {
        foreach ($dom->all('.buybox__meta span', $buybox) as $span) {
            $text = Text::clean($span->textContent);

            if (preg_match('/đã bán/iu', $text)) {
                return Text::soldCount($text) ?? 0;
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $jsonLd
     */
    private function stockStatus(Dom $dom, array $jsonLd, bool $priceOnRequest): string
    {
        if ($priceOnRequest) {
            return 'contact';
        }

        $availability = strtolower((string) (is_string($jsonLd['offers']['availability'] ?? null) ? $jsonLd['offers']['availability'] : ''));

        if (str_contains($availability, 'outofstock') || str_contains($availability, 'soldout') || $dom->first('.buybox__cta--out') !== null) {
            return 'out_of_stock';
        }

        if (str_contains($availability, 'preorder')) {
            return 'preorder';
        }

        return 'in_stock';
    }

    /**
     * @param  array<string, mixed>  $jsonLd
     */
    private function jsonLdDescription(array $jsonLd): ?string
    {
        $description = Text::nullable(is_string($jsonLd['description'] ?? null) ? $jsonLd['description'] : null);

        return $description === null ? null : Text::nullable(rtrim($description, '…'));
    }

    /**
     * @return list<string>
     */
    private function texts(Dom $dom, string $selector, ?DOMElement $context = null): array
    {
        $texts = [];

        foreach ($dom->all($selector, $context) as $node) {
            $text = Text::clean($node->textContent);

            if ($text !== '' && ! in_array($text, $texts, true)) {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /**
     * @param  list<array{label: string, value: string}>  $specs
     */
    private function specValue(array $specs, string $label): ?string
    {
        foreach ($specs as $spec) {
            if (mb_strtolower($spec['label']) === mb_strtolower($label)) {
                return $spec['value'];
            }
        }

        return null;
    }

    /**
     * The warranty line of the benefit list ("Bảo hành 24 tháng, ván thảm 12 tháng") is the most complete
     * wording; the "Bảo hành" specification row ("2 năm") is the fallback.
     *
     * @param  list<array{label: string, value: string}>  $specs
     * @param  list<string>  $benefits
     */
    private function warranty(array $specs, array $benefits): ?string
    {
        $line = $this->firstMatching($benefits, '/bảo hành/iu');

        if ($line !== null) {
            return $line;
        }

        $value = $this->specValue($specs, 'Bảo hành');

        if ($value === null) {
            return null;
        }

        $value = Text::clean(str_replace("\n", ', ', $value));

        return preg_match('/bảo hành/iu', $value) ? $value : 'Bảo hành '.$value;
    }

    /**
     * @param  list<string>  $values
     */
    private function firstMatching(array $values, string $pattern): ?string
    {
        foreach ($values as $value) {
            if (preg_match($pattern, $value)) {
                return $value;
            }
        }

        return null;
    }

    private function intAttribute(?DOMElement $element, string $attribute): ?int
    {
        $value = trim((string) $element?->getAttribute($attribute));

        return $value !== '' && ctype_digit($value) ? (int) $value : null;
    }
}
