<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;

/**
 * Parses a product listing page (root category, sub-category or a filtered / paginated variant of it).
 */
final class CategoryPageParser
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer,
        private readonly ProductCardParser $cards = new ProductCardParser,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function parse(string $html, string $url): array
    {
        $dom = Dom::load($html);
        $meta = PageMeta::extract($dom);
        $sourceUrl = Url::BASE.Url::path($url);
        $segments = Url::segments($sourceUrl);
        $grid = $dom->first('#san-pham .grid--products') ?? $dom->first('.grid--products');
        $flash = $dom->first('.flash');
        $content = $dom->first('main .readmore .prose') ?? $dom->first('main .readmore__body');

        return [
            'name' => $dom->text('.page-head h1') ?? $dom->text('main h1'),
            'slug' => $segments === [] ? '' : $segments[count($segments) - 1],
            'parent_slug' => count($segments) >= 2 ? $segments[0] : null,
            'source_url' => $sourceUrl,
            'intro' => $dom->text('.page-head__intro'),
            'content_html' => $content === null ? '' : $this->sanitizer->cleanNode($content, $sourceUrl),
            'faqs' => (new FaqExtractor($this->sanitizer))->extract($dom, $sourceUrl),
            'image' => $meta['og_image'],
            'meta_title' => $meta['meta_title'],
            'meta_description' => $meta['meta_description'],
            'is_listing' => $grid !== null || $dom->first('form.filters') !== null,
            'product_count' => Text::firstInt($dom->text('.toolbar__count')),
            'products' => $this->cards->parseAll($dom, $grid, $sourceUrl),
            'hot_sale' => [
                'title' => $flash === null ? null : $dom->text('.flash__title', $flash),
                'subtitle' => $flash === null ? null : $dom->text('.flash__sub', $flash),
                'product_slugs' => array_column($this->cards->parseAll($dom, $flash, $sourceUrl), 'slug'),
            ],
            'filters' => $this->filters($dom),
            'next_page_url' => $this->nextPageUrl($dom, $sourceUrl),
        ];
    }

    /**
     * The filter sidebar: one entry per <details class="fgroup">.
     *
     * @return list<array<string, mixed>>
     */
    private function filters(Dom $dom): array
    {
        $groups = [];

        foreach ($dom->all('form.filters details.fgroup') as $group) {
            $name = $dom->text('summary', $group);
            $options = [];
            $key = null;
            $type = null;

            foreach ($dom->all('label', $group) as $label) {
                $input = $dom->first('input', $label);

                if ($input === null || $input->getAttribute('name') === '') {
                    continue;
                }

                $key ??= $input->getAttribute('name');
                $type ??= strtolower($input->getAttribute('type')) ?: 'checkbox';

                if ($input->getAttribute('name') !== $key) {
                    continue;
                }

                $value = trim($input->getAttribute('value'));
                $text = Text::clean($label->textContent);

                if ($value === '' || $text === '') {
                    continue;
                }

                $option = ['label' => $text, 'value' => $value];

                if ($key === 'price_range' && preg_match('/^(\d+)-(\d+)$/', $value, $range)) {
                    $option['min'] = (int) $range[1];
                    $option['max'] = (int) $range[2];
                }

                $options[] = $option;
            }

            if ($name === null || $key === null || $options === []) {
                continue;
            }

            $kind = preg_replace('/\[\]$/', '', $key) ?? $key;

            $groups[] = [
                'name' => $name,
                'key' => $key,
                'kind' => $kind,
                'type' => $type,
                // Price ranges are derived from the product price by the seeder, so they are never crawled.
                'derived_from_price' => $kind === 'price_range',
                'options' => $options,
            ];
        }

        return $groups;
    }

    private function nextPageUrl(Dom $dom, string $baseUrl): ?string
    {
        $href = $dom->attr('nav.pagination a[rel="next"]', 'href');

        return $href === null ? null : Url::absolute($href, $baseUrl);
    }
}
