<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;
use DateTimeImmutable;
use Throwable;

/**
 * Parses a blog article (/tin-tuc/{slug}).
 */
final class PostPageParser
{
    public function __construct(private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer) {}

    /**
     * @return array<string, mixed>
     */
    public function parse(string $html, string $url): array
    {
        $dom = Dom::load($html);
        $meta = PageMeta::extract($dom);
        $jsonLd = PageMeta::nodeOfType(PageMeta::jsonLd($html), 'BlogPosting', 'Article', 'NewsArticle') ?? [];
        $sourceUrl = Url::BASE.Url::path($url);
        $body = $dom->first('.article__body .prose') ?? $dom->first('[data-article-body]') ?? $dom->first('main article .prose');
        $content = $body === null ? '' : $this->sanitizer->cleanNode($body, $sourceUrl);

        $categoryLink = $dom->first('.article-head__cat a');
        $categoryUrl = Url::link($categoryLink?->getAttribute('href'), $sourceUrl);
        $categorySegments = $categoryUrl === null ? [] : Url::segments($categoryUrl);

        $cover = Url::asset(is_string(((array) ($jsonLd['image'] ?? []))[0] ?? null) ? ((array) $jsonLd['image'])[0] : null)
            ?? $meta['og_image'];
        $coverAlt = $dom->metaContent('og:image:alt');

        if ($cover === null && preg_match('/<img src="([^"]+)" alt="([^"]*)"/', $content, $match)) {
            $cover = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $coverAlt = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return [
            'title' => $dom->text('h1.article-head__title') ?? $dom->text('main h1') ?? Text::nullable(is_string($jsonLd['headline'] ?? null) ? $jsonLd['headline'] : null),
            'slug' => Url::slug($sourceUrl),
            'category_slug' => count($categorySegments) === 2 && $categorySegments[0] === 'tin-tuc' ? $categorySegments[1] : null,
            'category_name' => Text::nullable($categoryLink?->textContent) ?? Text::nullable(is_string($jsonLd['articleSection'] ?? null) ? $jsonLd['articleSection'] : null),
            'excerpt' => $dom->text('.article-head__lead')
                ?? Text::nullable(is_string($jsonLd['description'] ?? null) ? $jsonLd['description'] : null)
                ?? $meta['meta_description'],
            'content_html' => $content,
            'cover_image' => $cover,
            'cover_image_alt' => Text::nullable($coverAlt),
            'author' => $dom->text('.byline__author strong') ?? Text::nullable(is_string($jsonLd['author']['name'] ?? null) ? $jsonLd['author']['name'] : null),
            'published_at' => self::isoDate($dom->metaContent('article:published_time'))
                ?? self::isoDate($dom->attr('.byline time', 'datetime'))
                ?? self::isoDate(is_string($jsonLd['datePublished'] ?? null) ? $jsonLd['datePublished'] : null),
            'updated_at' => self::isoDate($dom->metaContent('article:modified_time')),
            'meta_title' => $meta['meta_title'],
            'meta_description' => $meta['meta_description'],
            'source_url' => $sourceUrl,
        ];
    }

    /** Normalises any parseable date to ISO 8601 with offset (2026-11-28T17:04:43+07:00). */
    public static function isoDate(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($value))->format(DATE_ATOM);
        } catch (Throwable) {
            return null;
        }
    }
}
