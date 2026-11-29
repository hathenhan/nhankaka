<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreReviewRequest;
use App\Models\Product;
use App\Services\Catalog\ReviewSubmission;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Review submission (`reviews.store`, throttle:forms): the review is stored
 * unapproved and only shows once an admin approves it.
 */
class ReviewController extends Controller
{
    public const MESSAGE = 'Cảm ơn bạn! Đánh giá của bạn đang chờ duyệt và sẽ hiển thị sau khi được kiểm duyệt.';

    public function store(StoreReviewRequest $request, Product $product, ReviewSubmission $submission): Response
    {
        abort_unless(Product::query()->active()->whereKey($product->getKey())->exists(), 404);

        // Honeypot filled: answer like a success, store nothing.
        if (! $request->isSpam()) {
            $files = $request->file('images', []);

            $submission->submit(
                $product,
                $request->safe()->only(['rating', 'author_name', 'phone', 'email', 'content']),
                is_array($files) ? array_values($files) : [],
                Auth::guard('customer')->id(),
            );
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => self::MESSAGE]);
        }

        return redirect()->to($product->url.'#danh-gia')->with('status', self::MESSAGE);
    }
}
