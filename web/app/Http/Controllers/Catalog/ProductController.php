<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalog\ProductPage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product detail page, called by SlugController (no route of its own).
 * `$mode` is "sale" or "rental" (rental-first buy box, self-canonical).
 *
 * The dispatcher has already 301-redirected a product requested under another
 * root category and a non-rentable product requested under a rental landing.
 *
 * `?reviews_page=N` asked as JSON answers the next page of reviews as an HTML
 * fragment (the "Xem thêm đánh giá" button); JSON requests bypass the page cache.
 */
class ProductController extends Controller
{
    public function show(Request $request, Product $product, string $mode, ProductPage $page): Response
    {
        if ($request->has('reviews_page') && $request->expectsJson()) {
            return $this->reviews($request, $product, $page);
        }

        $data = $page->build($product, $mode);

        return response()->view('catalog.product.show', [
            'page' => $data,
            'product' => $data->product,
            'seo' => $data->seo,
        ]);
    }

    private function reviews(Request $request, Product $product, ProductPage $page): Response
    {
        $number = max(1, min(500, (int) $request->query('reviews_page', 1)));
        $reviews = $page->reviewsPage($product, $number);
        $total = $product->rating_count;

        return response()->json([
            'html' => view('catalog.product.partials.review-items', ['reviews' => $reviews])->render(),
            'count' => $reviews->count(),
            'next_page' => $number * ProductPage::REVIEWS_PER_PAGE < $total && $reviews->count() === ProductPage::REVIEWS_PER_PAGE ? $number + 1 : null,
        ])->header('Cache-Control', 'no-store');
    }
}
