<?php

namespace Tests\Feature\Seo;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shared helpers: a fixed site URL and strict XML parsing.
 */
abstract class SeoTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://shop.test']);
    }

    /**
     * Parse as XML; any warning or error fails the test.
     */
    protected function xml(string $content): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $document = new DOMDocument;
        $loaded = $document->loadXML($content, LIBXML_NONET);
        $errors = array_map(static fn ($error): string => trim($error->message), libxml_get_errors());

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertTrue($loaded, 'XML is not well-formed: '.implode('; ', $errors));
        $this->assertSame([], $errors);
        $this->assertSame('UTF-8', $document->encoding);

        return $document;
    }

    /**
     * @param  array<string, string>  $namespaces
     */
    protected function xpath(DOMDocument $document, array $namespaces = []): DOMXPath
    {
        $xpath = new DOMXPath($document);

        foreach ($namespaces as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }

    /**
     * Text of every node matching the query.
     *
     * @param  array<string, string>  $namespaces
     * @return list<string>
     */
    protected function values(DOMDocument $document, string $query, array $namespaces = []): array
    {
        $values = [];

        foreach ($this->xpath($document, $namespaces)->query($query) as $node) {
            $values[] = $node->textContent;
        }

        return $values;
    }
}
