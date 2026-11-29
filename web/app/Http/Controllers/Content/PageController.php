<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\Seo\MetaDefaults;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CMS page (policy, guide, about), called by Catalog\SlugController for "/{page}"
 * (no route of its own).
 */
class PageController extends Controller
{
    public function show(Request $request, Page $page): Response
    {
        abort_unless($page->is_active, 404);

        $siblings = $page->footer_group === null
            ? collect()
            : Page::query()->active()->inFooterGroup($page->footer_group)->ordered()->get(['id', 'title', 'slug', 'footer_group']);

        $meta = MetaDefaults::forPage($page);
        $breadcrumb = [['Trang chủ', '/'], [$page->title, $page->url]];

        $seo = SeoData::make()
            ->title(filled($page->meta_title) ? $page->meta_title : $meta->title)
            ->description(filled($page->meta_description) ? $page->meta_description : $meta->description)
            ->canonical($page->url)
            ->schema(Schema::breadcrumb($breadcrumb));

        return response()->view('content.pages.show', [
            'seo' => $seo,
            'page' => $page,
            'siblings' => $siblings,
            'groupLabel' => $page->footer_group?->label(),
            'breadcrumb' => $breadcrumb,
            'hotline' => [
                'sales' => Settings::get('site.hotline_sales'),
                'warranty' => Settings::get('site.hotline_warranty'),
                'hours' => Settings::get('site.opening_hours'),
            ],
        ]);
    }
}
