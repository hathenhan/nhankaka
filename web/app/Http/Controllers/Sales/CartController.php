<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\AddToCartRequest;
use App\Http\Requests\Sales\ApplyCouponRequest;
use App\Http\Requests\Sales\UpdateCartLineRequest;
use App\Services\Sales\Cart;
use App\Services\Sales\CartException;
use App\Support\Money;
use App\Support\Seo\SeoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cart page and cart endpoints (docs/ARCHITECTURE.md §12).
 *
 * Every endpoint answers JSON to fetch callers (`{ok, message, cart: {count,
 * total, total_text}}`, plus `totals` and the re-rendered cart `html` for the
 * endpoints the cart page uses) and redirects plain form posts. Nothing here is
 * ever cached.
 */
class CartController extends Controller
{
    public function show(Cart $cart): Response
    {
        $lines = $cart->lines();
        $totals = $cart->totals();

        return response()
            ->view('sales.cart.show', [
                'seo' => SeoData::make()->title('Giỏ hàng')->canonical('/gio-hang')->noindex(),
                'lines' => $lines,
                'totals' => $totals,
                'coupon' => $cart->coupon(),
                'notices' => $cart->notices(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function add(AddToCartRequest $request, Cart $cart): JsonResponse|RedirectResponse
    {
        try {
            $line = $cart->add($request->validated());
        } catch (CartException $e) {
            return $this->failure($request, $e);
        }

        $message = $line->isRental()
            ? 'Đã thêm gói thuê vào giỏ hàng.'
            : 'Đã thêm sản phẩm vào giỏ hàng.';

        if ($request->expectsJson()) {
            return $this->json($cart, $message, ['line' => $line->toArray()]);
        }

        return $request->buyNow()
            ? redirect()->route('checkout.show')
            : redirect()->route('cart.show')->with('cart_status', $message);
    }

    public function update(UpdateCartLineRequest $request, Cart $cart, string $line): JsonResponse|RedirectResponse
    {
        // An id that is not in this session's cart is unknown, whoever it belongs to.
        if (! $cart->has($line)) {
            return $this->missing($request);
        }

        try {
            $updated = $cart->update($line, (int) $request->validated('quantity'), $request->validated('rental_duration') === null ? null : (int) $request->validated('rental_duration'));
        } catch (CartException $e) {
            return $this->failure($request, $e, withCart: true, cart: $cart);
        }

        $message = 'Đã cập nhật giỏ hàng.';

        return $request->expectsJson()
            ? $this->json($cart, $message, ['line' => $updated->toArray()], page: true)
            : redirect()->route('cart.show')->with('cart_status', $message);
    }

    public function remove(Request $request, Cart $cart, string $line): JsonResponse|RedirectResponse
    {
        if (! $cart->remove($line)) {
            return $this->missing($request);
        }

        $message = 'Đã xoá sản phẩm khỏi giỏ hàng.';

        return $request->expectsJson()
            ? $this->json($cart, $message, page: true)
            : redirect()->route('cart.show')->with('cart_status', $message);
    }

    public function applyCoupon(ApplyCouponRequest $request, Cart $cart): JsonResponse|RedirectResponse
    {
        try {
            $coupon = $cart->applyCoupon((string) $request->validated('code'));
        } catch (CartException $e) {
            return $this->returnsToCheckout($request)
                ? $this->backToCheckout($request, error: $e->getMessage())
                : $this->failure($request, $e);
        }

        $message = "Đã áp dụng mã giảm giá {$coupon->code}.";

        if ($this->returnsToCheckout($request)) {
            return $this->backToCheckout($request, status: $message);
        }

        return $request->expectsJson()
            ? $this->json($cart, $message, page: true)
            : redirect()->route('cart.show')->with('cart_status', $message);
    }

    public function removeCoupon(Request $request, Cart $cart): JsonResponse|RedirectResponse
    {
        $cart->forgetCoupon();

        $message = 'Đã gỡ mã giảm giá.';

        if ($this->returnsToCheckout($request)) {
            return $this->backToCheckout($request, status: $message);
        }

        return $request->expectsJson()
            ? $this->json($cart, $message, page: true)
            : redirect()->route('cart.show')->with('cart_status', $message);
    }

    /**
     * The coupon box of the checkout page posts here with `return_to=checkout` (plain form posts only).
     */
    private function returnsToCheckout(Request $request): bool
    {
        return ! $request->expectsJson() && $request->input('return_to') === 'checkout';
    }

    /**
     * Back to /thanh-toan with what the visitor had already typed there. One-time and technical
     * fields are not flashed; a refused code is, so it can be corrected.
     */
    private function backToCheckout(Request $request, ?string $status = null, ?string $error = null): RedirectResponse
    {
        $skip = ['_token', '_method', 'checkout_token', 'return_to', 'website'];

        if ($error === null) {
            $skip[] = 'code';
        }

        $redirect = redirect()->route('checkout.show')->withInput($request->except($skip));

        return $error === null
            ? $redirect->with('cart_status', $status)
            : $redirect->withErrors(['code' => $error]);
    }

    /**
     * GET /gio-hang/tom-tat: what the header badge needs.
     */
    public function summary(Cart $cart): JsonResponse
    {
        return response()
            ->json($this->cartSummary($cart))
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array{count: int, total: int, total_text: string}
     */
    private function cartSummary(Cart $cart): array
    {
        $totals = $cart->totals();

        return [
            'count' => $totals->itemCount,
            'total' => $totals->grandTotal,
            'total_text' => Money::format($totals->grandTotal),
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  bool  $page  also send `totals` and the re-rendered cart (`html`) for the cart page
     */
    private function json(Cart $cart, string $message, array $extra = [], bool $page = false, int $status = 200, bool $ok = true): JsonResponse
    {
        $payload = ['ok' => $ok, 'message' => $message, 'cart' => $this->cartSummary($cart)] + $extra;

        if ($page) {
            $lines = $cart->lines();
            $totals = $cart->totals();

            $payload['totals'] = $totals->toArray();
            $payload['empty'] = $lines === [];
            $payload['html'] = view('sales.cart.partials.content', [
                'lines' => $lines,
                'totals' => $totals,
                'coupon' => $cart->coupon(),
                'notices' => $cart->notices(),
            ])->render();
        }

        return response()->json($payload, $status)->header('Cache-Control', 'no-store, private');
    }

    private function failure(Request $request, CartException $e, bool $withCart = false, ?Cart $cart = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $payload = ['ok' => false, 'message' => $e->getMessage(), 'errors' => [$e->field => [$e->getMessage()]]];

            if ($withCart && $cart !== null) {
                // Lets the page put the quantity back to what the cart really holds.
                $payload['cart'] = $this->cartSummary($cart);
                $payload['lines'] = array_map(static fn ($line): array => $line->toArray(), array_values($cart->lines()));
            }

            return response()->json($payload, 422);
        }

        return redirect()->route('cart.show')->with('cart_error', $e->getMessage());
    }

    private function missing(Request $request): JsonResponse|RedirectResponse
    {
        $message = 'Sản phẩm không còn trong giỏ hàng.';

        return $request->expectsJson()
            ? response()->json(['ok' => false, 'message' => $message], 404)
            : redirect()->route('cart.show')->with('cart_error', $message);
    }
}
