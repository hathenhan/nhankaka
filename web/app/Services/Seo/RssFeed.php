<?php

namespace App\Services\Seo;

use App\Models\Post;
use App\Support\Cache\PageCacheVersion;
use App\Support\Html\Sanitizer;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use XMLWriter;

/**
 * RSS 2.0 feed of the {@see self::LIMIT} latest published posts, with the
 * sanitised article body in `content:encoded` (root-relative links made absolute).
 * Cached per {@see PageCacheVersion} for an hour.
 */
class RssFeed
{
    public const LIMIT = 30;

    public const TTL = 3600;

    public function render(): string
    {
        return Cache::remember('seo:feed:rss:'.PageCacheVersion::current(), self::TTL, fn (): string => $this->build());
    }

    private function build(): string
    {
        $site = (string) Settings::get('site.name', config('app.name'));

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:content', 'http://purl.org/rss/1.0/modules/content/');
        $xml->writeAttribute('xmlns:dc', 'http://purl.org/dc/elements/1.1/');
        $xml->writeAttribute('xmlns:atom', 'http://www.w3.org/2005/Atom');
        $xml->startElement('channel');
        $xml->writeElement('title', XmlText::clean($site.' – Tin tức'));
        $xml->writeElement('link', Schema::url('/tin-tuc'));
        $xml->writeElement('description', XmlText::clean((string) (SeoData::excerpt((string) Settings::get('seo.default_description'), 300) ?? $site)));
        $xml->writeElement('language', 'vi-VN');
        $xml->startElement('atom:link');
        $xml->writeAttribute('href', Schema::url('/feed/rss.xml'));
        $xml->writeAttribute('rel', 'self');
        $xml->writeAttribute('type', 'application/rss+xml');
        $xml->endElement();

        $posts = Post::query()->published()->latestPublished()->with('category')->limit(self::LIMIT)->get();

        foreach ($posts as $post) {
            $this->writeItem($xml, $post);
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function writeItem(XMLWriter $xml, Post $post): void
    {
        $url = Schema::url($post->url);
        $date = $post->published_at ?? $post->created_at;

        $xml->startElement('item');
        $xml->writeElement('title', XmlText::clean($post->title));
        $xml->writeElement('link', $url);
        $xml->startElement('guid');
        $xml->writeAttribute('isPermaLink', 'true');
        $xml->text($url);
        $xml->endElement();

        if ($date !== null) {
            $xml->writeElement('pubDate', $date->toRfc2822String());
        }

        if (filled($post->author_name)) {
            $xml->writeElement('dc:creator', XmlText::clean($post->author_name));
        }

        if ($post->category !== null) {
            $xml->writeElement('category', XmlText::clean($post->category->name));
        }

        $summary = SeoData::excerpt($post->excerpt ?: $post->content, 300);

        if ($summary !== null) {
            $xml->writeElement('description', XmlText::clean($summary));
        }

        $body = Sanitizer::clean($post->content);

        if ($body !== null) {
            $xml->startElement('content:encoded');
            $xml->writeCdata(XmlText::cdata($this->absolutize($body)));
            $xml->endElement();
        }

        $xml->endElement();
    }

    /**
     * `href="/x"` and `src="/x"` become absolute; protocol-relative and absolute URLs stay.
     */
    private function absolutize(string $html): string
    {
        $base = Schema::url('/');

        return preg_replace_callback(
            '/\b(href|src)=(["\'])\/(?!\/)([^"\']*)\2/i',
            static fn (array $m): string => $m[1].'='.$m[2].$base.$m[3].$m[2],
            $html,
        ) ?? $html;
    }
}
