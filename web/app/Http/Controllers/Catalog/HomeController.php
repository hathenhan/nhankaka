<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Services\Catalog\HomePage;
use App\Services\Seo\MetaDefaults;
use App\Support\Media\ImageUrl;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Home page (`catalog.home`), cached by the page cache: nothing visitor-specific
 * is rendered (the countdown runs on the visitor's clock).
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, HomePage $home): Response
    {
        $data = $home->data();
        $defaults = MetaDefaults::home();
        $hero = $data['banners']->first();

        $seo = SeoData::make()
            ->title(Settings::get('seo.home_title') ?: $defaults->title)
            ->description(Settings::get('seo.home_description') ?: $defaults->description)
            ->canonical('/')
            ->type('website');

        if ($hero !== null && ! str_ends_with(strtolower((string) $hero->image_path), '.svg')) {
            $seo->image(ImageUrl::for($hero->image_path, 1320));
        }

        return response()->view('catalog.home.index', [
            'seo' => $seo,
            ...$data,
            'site' => [
                'name' => (string) Settings::get('site.name', config('app.name')),
                'tagline' => Settings::get('site.tagline'),
                'hotline' => Settings::get('site.hotline_sales'),
            ],
            'seoContent' => Settings::get('seo.home_content'),
        ]);
    }
}
