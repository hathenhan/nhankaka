<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Support\Url;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Parses sitemap XML: both the <sitemapindex> and the <urlset> flavour.
 */
final class SitemapParser
{
    /**
     * @return list<array{loc: string, lastmod: ?string}>
     */
    public function parseIndex(string $xml): array
    {
        $entries = [];

        foreach ($this->load($xml)->getElementsByTagName('sitemap') as $sitemap) {
            $loc = $this->childText($sitemap, 'loc');
            $url = Url::absolute($loc);

            if ($url !== null) {
                $entries[] = ['loc' => $url, 'lastmod' => $this->childText($sitemap, 'lastmod')];
            }
        }

        return $entries;
    }

    /**
     * @return list<array{loc: string, lastmod: ?string, images: list<string>}>
     */
    public function parseUrlSet(string $xml): array
    {
        $entries = [];

        foreach ($this->load($xml)->getElementsByTagName('url') as $node) {
            $url = Url::absolute($this->childText($node, 'loc'));

            if ($url === null) {
                continue;
            }

            $images = [];

            foreach ($node->getElementsByTagNameNS('*', 'loc') as $loc) {
                if ($loc->parentNode instanceof DOMElement && $loc->parentNode->localName === 'image') {
                    $image = Url::asset(trim($loc->textContent));

                    if ($image !== null) {
                        $images[] = $image;
                    }
                }
            }

            $entries[$url] = ['loc' => $url, 'lastmod' => $this->childText($node, 'lastmod'), 'images' => $images];
        }

        return array_values($entries);
    }

    public function isIndex(string $xml): bool
    {
        return str_contains($xml, '<sitemapindex');
    }

    private function load(string $xml): DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new InvalidArgumentException('The sitemap is not valid XML.');
        }

        return $document;
    }

    private function childText(DOMElement $parent, string $name): ?string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name && $child->prefix === '') {
                $text = trim($child->textContent);

                return $text === '' ? null : $text;
            }
        }

        return null;
    }
}
