<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Dom;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;

/**
 * Parses a blog listing: /tin-tuc, /tin-tuc?page=N or a post category page /tin-tuc/{category}.
 */
final class PostListParser
{
    /**
     * @return array<string, mixed>
     */
    public function parse(string $html, string $url): array
    {
        $dom = Dom::load($html);
        $meta = PageMeta::extract($dom);
        $sourceUrl = Url::BASE.Url::path($url);
        $posts = [];

        foreach ($dom->all('article.acard') as $card) {
            $link = $dom->first('.acard__title a', $card) ?? $dom->first('a.acard__media', $card);
            $postUrl = Url::link($link?->getAttribute('href'), $sourceUrl);

            if ($link === null || $postUrl === null || ! Url::isInternal($postUrl)) {
                continue;
            }

            $segments = Url::segments($postUrl);

            if (count($segments) !== 2 || $segments[0] !== 'tin-tuc') {
                continue;
            }

            $slug = $segments[1];

            if (isset($posts[$slug])) {
                continue;
            }

            $image = $dom->first('.acard__media img', $card);
            $author = $dom->text('.acard__meta span', $card);

            $posts[$slug] = [
                'slug' => $slug,
                'url' => Url::BASE.Url::path($postUrl),
                'title' => Text::clean($dom->first('.acard__title', $card)?->textContent),
                'category_name' => $dom->text('.acard__cat', $card),
                'excerpt' => $dom->text('.acard__excerpt', $card),
                'image' => Url::asset($image?->getAttribute('src'), $sourceUrl),
                'image_alt' => Text::nullable($image?->getAttribute('alt')),
                'published_at' => PostPageParser::isoDate($dom->attr('time', 'datetime', $card)),
                'author' => $author === null ? null : Text::nullable(ltrim($author, '· ')),
            ];
        }

        return [
            'name' => $dom->text('.page-head h1') ?? $dom->text('main h1'),
            'slug' => Url::slug($sourceUrl),
            'source_url' => $sourceUrl,
            'meta_title' => $meta['meta_title'],
            'meta_description' => $meta['meta_description'],
            'categories' => $this->categories($dom, $sourceUrl),
            'posts' => array_values($posts),
            'next_page_url' => Url::absolute($dom->attr('nav.pagination a[rel="next"]', 'href'), $sourceUrl),
        ];
    }

    /**
     * The category pills above the listing ("Tất cả" excluded), in menu order.
     *
     * @return list<array{name: string, slug: string, source_url: string}>
     */
    private function categories(Dom $dom, string $baseUrl): array
    {
        $categories = [];

        foreach ($dom->all('.news-head__cats a') as $pill) {
            $url = Url::link($pill->getAttribute('href'), $baseUrl);
            $segments = $url === null ? [] : Url::segments($url);
            $name = Text::clean($pill->textContent);

            if (count($segments) !== 2 || $segments[0] !== 'tin-tuc' || $name === '') {
                continue;
            }

            $categories[$segments[1]] = [
                'name' => $name,
                'slug' => $segments[1],
                'source_url' => Url::BASE.'/tin-tuc/'.$segments[1],
            ];
        }

        return array_values($categories);
    }
}
