<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\SitemapBuilder;
use Illuminate\Http\Response;

/**
 * `/sitemap.xml` (index) and `/sitemap/{name}.xml`; see {@see SitemapBuilder}.
 */
class SitemapController extends Controller
{
    public function __construct(private readonly SitemapBuilder $sitemaps) {}

    public function index(): Response
    {
        return $this->xml($this->sitemaps->index());
    }

    public function show(string $name): Response
    {
        $xml = $this->sitemaps->render($name);

        abort_if($xml === null, 404);

        return $this->xml($xml);
    }

    private function xml(string $xml): Response
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
