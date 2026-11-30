<?php

namespace App\Services\Seo\Audit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use JsonException;

/**
 * Reads one rendered HTML page and fills a {@see PageReport}: title, meta
 * description, h1, canonical, robots, JSON-LD, images. Pure: no HTTP, no database.
 */
class HtmlInspector
{
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MIN = 50;

    public const DESCRIPTION_MAX = 155;

    public const HTML_WARN_BYTES = 307_200;

    /** Page kinds that should carry a BreadcrumbList. */
    private const BREADCRUMB_KINDS = ['category', 'rental-category', 'product', 'rental-product', 'post'];

    private DOMXPath $xpath;

    /**
     * @return list<string> internal link targets found in the page (hrefs, in document order, not deduplicated)
     */
    public function inspect(PageReport $report, string $html, string $siteUrl): array
    {
        $report->bytes = strlen($html);

        if ($report->bytes > self::HTML_WARN_BYTES) {
            $report->warn('HTML nặng '.round($report->bytes / 1024).' KB (khuyến nghị dưới 300 KB)');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->xpath = new DOMXPath($document);

        $this->head($report, $siteUrl);
        $this->headings($report);
        $this->jsonLd($report, $siteUrl);
        $this->images($report);

        return $this->links($siteUrl);
    }

    private function head(PageReport $report, string $siteUrl): void
    {
        $title = $this->text('//head/title');
        $report->title = $title === '' ? null : $title;

        if ($report->title === null) {
            $report->error('Thiếu thẻ title');
        } elseif (mb_strlen($report->title) > self::TITLE_MAX) {
            $report->warn('Title dài '.mb_strlen($report->title).' ký tự (tối đa '.self::TITLE_MAX.')');
        }

        $description = $this->meta('description');
        $report->description = $description === '' ? null : $description;

        if ($report->description === null) {
            $report->error('Thiếu meta description');
        } elseif (mb_strlen($report->description) > self::DESCRIPTION_MAX) {
            $report->warn('Meta description dài '.mb_strlen($report->description).' ký tự (tối đa '.self::DESCRIPTION_MAX.')');
        } elseif (mb_strlen($report->description) < self::DESCRIPTION_MIN) {
            $report->warn('Meta description chỉ '.mb_strlen($report->description).' ký tự (nên từ '.self::DESCRIPTION_MIN.')');
        }

        $robots = $this->meta('robots');
        $report->robots = $robots === '' ? null : $robots;

        $canonicals = $this->xpath->query('//head/link[@rel="canonical"]');
        $count = $canonicals === false ? 0 : $canonicals->length;
        $report->canonical = $count > 0 ? trim((string) $canonicals->item(0)?->getAttribute('href')) : null;

        if ($count === 0 || $report->canonical === '') {
            $report->canonical = null;
            $report->error('Thiếu canonical');

            return;
        }

        if ($count > 1) {
            $report->error("Có {$count} thẻ canonical");
        }

        $this->checkCanonical($report, $siteUrl);
    }

    /**
     * Absolute, on the site's host, and (for an indexable page) pointing at the page itself.
     */
    private function checkCanonical(PageReport $report, string $siteUrl): void
    {
        $canonical = (string) $report->canonical;
        $host = parse_url($siteUrl, PHP_URL_HOST);

        if (parse_url($canonical, PHP_URL_HOST) !== $host) {
            $report->error("Canonical không tuyệt đối hoặc sai tên miền: {$canonical}");

            return;
        }

        $noindex = str_contains(strtolower((string) $report->robots), 'noindex');
        $own = $this->path($report->url);
        $target = $this->path($canonical);

        if (! $noindex && $own !== $target) {
            $report->warn("Canonical trỏ sang {$target} thay vì chính trang {$own}");
        }
    }

    private function headings(PageReport $report): void
    {
        $h1 = $this->xpath->query('//h1');
        $report->h1Count = $h1 === false ? 0 : $h1->length;

        if ($report->h1Count !== 1) {
            $report->error('Cần đúng một thẻ h1, đang có '.$report->h1Count);
        }
    }

    private function jsonLd(PageReport $report, string $siteUrl): void
    {
        $blocks = $this->xpath->query('//script[@type="application/ld+json"]');
        $nodes = [];

        foreach ($blocks === false ? [] : $blocks as $block) {
            $report->jsonLdBlocks++;

            try {
                $data = json_decode((string) $block->textContent, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $report->error('JSON-LD không hợp lệ: '.$e->getMessage());

                continue;
            }

            foreach (is_array($data) ? $this->flatten($data) : [] as $node) {
                $nodes[] = $node;
            }
        }

        foreach ($nodes as $node) {
            foreach ((array) ($node['@type'] ?? []) as $type) {
                $report->schemaTypes[] = (string) $type;
            }
        }

        $report->schemaTypes = array_values(array_unique($report->schemaTypes));

        foreach ($nodes as $node) {
            $types = (array) ($node['@type'] ?? []);

            if (in_array('Product', $types, true)) {
                $this->checkProduct($report, $node);
            }

            if (in_array('BreadcrumbList', $types, true)) {
                $this->checkBreadcrumb($report, $node);
            }
        }

        if (in_array($report->kind, self::BREADCRUMB_KINDS, true) && ! in_array('BreadcrumbList', $report->schemaTypes, true)) {
            $report->warn('Thiếu JSON-LD BreadcrumbList');
        }
    }

    /**
     * Product: name and image always; an offer needs price, priceCurrency and availability.
     * No offer at all is legitimate for price-on-request products (reported as a warning).
     *
     * @param  array<string, mixed>  $node
     */
    private function checkProduct(PageReport $report, array $node): void
    {
        foreach (['name', 'image'] as $property) {
            if (empty($node[$property])) {
                $report->error("JSON-LD Product thiếu {$property}");
            }
        }

        $offers = $node['offers'] ?? null;

        if (empty($offers)) {
            $report->warn('JSON-LD Product không có offers (chỉ đúng với sản phẩm báo giá)');

            return;
        }

        $offers = is_array($offers) && array_is_list($offers) ? $offers : [$offers];

        foreach ($offers as $offer) {
            foreach (['price', 'priceCurrency', 'availability'] as $property) {
                if (! is_array($offer) || ! isset($offer[$property]) || $offer[$property] === '') {
                    $report->error("JSON-LD Product.offers thiếu {$property}");
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function checkBreadcrumb(PageReport $report, array $node): void
    {
        $items = $node['itemListElement'] ?? [];

        if (! is_array($items) || $items === []) {
            $report->error('JSON-LD BreadcrumbList rỗng');

            return;
        }

        foreach (array_values($items) as $index => $item) {
            $last = $index === count($items) - 1;

            if (! is_array($item) || ! isset($item['position'], $item['name'])) {
                $report->error('JSON-LD BreadcrumbList: mục '.($index + 1).' thiếu position hoặc name');

                continue;
            }

            $url = $item['item'] ?? null;

            if (($url === null && ! $last) || ($url !== null && preg_match('#^https?://#i', (string) $url) !== 1)) {
                $report->error('JSON-LD BreadcrumbList: mục '.($index + 1).' thiếu URL tuyệt đối');
            }
        }
    }

    private function images(PageReport $report): void
    {
        // The content of a <template> (Alpine x-for / x-if) is not in the page until the script renders it.
        $images = $this->xpath->query('//img[not(ancestor::template)]');

        foreach ($images === false ? [] : $images as $image) {
            /** @var DOMElement $image */
            if (! $image->hasAttribute('alt') && ! $image->hasAttribute(':alt') && ! $image->hasAttribute('x-bind:alt')) {
                $report->imagesWithoutAlt++;
            }

            if (! $image->hasAttribute('width') || ! $image->hasAttribute('height')) {
                $report->imagesWithoutSize++;
            }
        }

        if ($report->imagesWithoutAlt > 0) {
            $report->error($report->imagesWithoutAlt.' ảnh thiếu thuộc tính alt');
        }

        if ($report->imagesWithoutSize > 0) {
            $report->warn($report->imagesWithoutSize.' ảnh thiếu width/height');
        }
    }

    /**
     * Paths of the internal links of the page body.
     *
     * @return list<string>
     */
    private function links(string $siteUrl): array
    {
        $host = parse_url($siteUrl, PHP_URL_HOST);
        $paths = [];
        $anchors = $this->xpath->query('//a[@href]');

        foreach ($anchors === false ? [] : $anchors as $anchor) {
            /** @var DOMElement $anchor */
            $href = trim($anchor->getAttribute('href'));

            if ($href === '' || preg_match('/^(#|mailto:|tel:|javascript:|sms:)/i', $href) === 1) {
                continue;
            }

            $linkHost = parse_url($href, PHP_URL_HOST);

            if ($linkHost !== null && $linkHost !== false && $linkHost !== $host) {
                continue;
            }

            if ($linkHost === null && ! str_starts_with($href, '/')) {
                continue;
            }

            $path = (string) parse_url($href, PHP_URL_PATH);
            $query = parse_url($href, PHP_URL_QUERY);

            if ($path === '' || str_starts_with($path, '//')) {
                continue;
            }

            $paths[] = $path.($query ? '?'.$query : '');
        }

        return $paths;
    }

    private function text(string $query): string
    {
        $node = $this->xpath->query($query)?->item(0);

        return $node === null ? '' : trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
    }

    private function meta(string $name): string
    {
        $node = $this->xpath->query('//head/meta[@name="'.$name.'"]')?->item(0);

        return $node instanceof DOMElement ? trim($node->getAttribute('content')) : '';
    }

    private function path(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return $path === '' ? '/' : (strlen($path) > 1 ? rtrim($path, '/') : $path);
    }

    /**
     * Nodes of a JSON-LD document: the "@graph" members, or the document itself.
     *
     * @param  array<int|string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function flatten(array $data): array
    {
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            return array_values(array_filter($data['@graph'], 'is_array'));
        }

        return array_is_list($data) ? array_values(array_filter($data, 'is_array')) : [$data];
    }
}
