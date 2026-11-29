<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\ProductFeed;
use App\Services\Seo\RssFeed;
use Illuminate\Http\Response;

/**
 * Machine-readable feeds under `/feed/`. They are for crawlers of ad and shopping
 * platforms, not for the search index, hence `X-Robots-Tag: noindex`.
 */
class FeedController extends Controller
{
    public function googleMerchant(ProductFeed $feed): Response
    {
        return $this->xml($feed->render(ProductFeed::GOOGLE));
    }

    public function facebookCatalog(ProductFeed $feed): Response
    {
        return $this->xml($feed->render(ProductFeed::FACEBOOK));
    }

    public function rss(RssFeed $feed): Response
    {
        return $this->xml($feed->render());
    }

    private function xml(string $xml): Response
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
