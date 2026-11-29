<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CMS page (policy, guide, about), called by Catalog\SlugController for "/{page}"
 * (no route of its own).
 *
 * Kernel stub: the **content** module implements this controller.
 */
class PageController extends Controller
{
    public function show(Request $request, Page $page): Response
    {
        abort(501, 'Not implemented yet');
    }
}
