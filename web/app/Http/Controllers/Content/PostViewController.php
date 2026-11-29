<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * View counter beacon of a post (`posts.view`, throttled). The page is cached, so JavaScript
 * reports one view per page view; the counter is a query-builder increment (no page-cache bump).
 */
class PostViewController extends Controller
{
    public function __invoke(Request $request, Post $post): Response
    {
        Post::query()->published()->whereKey($post->getKey())->toBase()->increment('view_count');

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
