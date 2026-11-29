<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;

/**
 * Parses a static CMS page (policies, guides, "about us").
 */
final class ContentPageParser
{
    public function __construct(private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer) {}

    /**
     * @return array<string, mixed>
     */
    public function parse(string $html, string $url): array
    {
        $dom = Dom::load($html);
        $meta = PageMeta::extract($dom);
        $sourceUrl = Url::BASE.Url::path($url);
        $slug = Url::slug($sourceUrl);
        $body = $dom->first('.spage__body .prose') ?? $dom->first('main article .prose') ?? $dom->first('main .prose');

        return [
            'title' => $dom->text('.page-head h1') ?? $dom->text('main h1'),
            'slug' => $slug,
            'footer_group' => self::footerGroup($slug),
            'content_html' => $body === null ? '' : $this->sanitizer->cleanNode($body, $sourceUrl),
            'updated_at' => Text::vnDate($dom->text('.page-head .muted')),
            'meta_title' => $meta['meta_title'],
            'meta_description' => $meta['meta_description'],
            'source_url' => $sourceUrl,
        ];
    }

    /** Footer column of the page in the new store: policy | guide | about. */
    public static function footerGroup(string $slug): string
    {
        return match (true) {
            str_starts_with($slug, 'chinh-sach') => 'policy',
            str_starts_with($slug, 'huong-dan') => 'guide',
            default => 'about',
        };
    }
}
