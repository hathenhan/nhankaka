<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreQuestionRequest;
use App\Models\Product;
use App\Models\ProductQuestion;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product question submission (`questions.store`, throttle:forms): stored
 * unapproved; staff answer it from the admin panel.
 */
class QuestionController extends Controller
{
    public const MESSAGE = 'Cảm ơn bạn đã đặt câu hỏi! Toshiko sẽ trả lời sớm nhất, câu hỏi hiển thị sau khi được duyệt.';

    public function store(StoreQuestionRequest $request, Product $product): Response
    {
        abort_unless(Product::query()->active()->whereKey($product->getKey())->exists(), 404);

        if (! $request->isSpam()) {
            ProductQuestion::query()->create([
                'product_id' => $product->getKey(),
                'parent_id' => $request->validated('parent_id'),
                'customer_id' => Auth::guard('customer')->id(),
                'author_name' => strip_tags((string) $request->validated('author_name')),
                'phone' => (string) $request->validated('phone'),
                'email' => $request->validated('email'),
                'content' => strip_tags((string) $request->validated('content')),
                'is_approved' => false,
                'is_staff' => false,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => self::MESSAGE]);
        }

        return redirect()->to($product->url.'#hoi-dap')->with('status', self::MESSAGE);
    }
}
