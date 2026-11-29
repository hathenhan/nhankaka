<?php

namespace App\Http\Controllers\Sales;

use App\Contracts\Payment\PaymentGateway;
use App\Enums\PaymentOption;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\CheckoutRequest;
use App\Models\Customer;
use App\Services\Payment\OrderAccess;
use App\Services\Payment\PaymentManager;
use App\Services\Sales\Cart;
use App\Services\Sales\CartTotals;
use App\Services\Sales\CheckoutException;
use App\Services\Sales\OrderService;
use App\Support\Provinces;
use App\Support\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET|POST /thanh-toan: the one-page checkout.
 *
 * The form carries a one-time token (session key {@see self::TOKEN_KEY}). An
 * order is created by App\Services\Sales\OrderService from the cart and the
 * validated choices; the same token posted again leads to the order it already
 * produced. After placement the chosen gateway is started through the payment
 * module: the customer goes to the gateway or to the order page.
 */
class CheckoutController extends Controller
{
    public const TOKEN_KEY = 'checkout_token';

    /**
     * Flash keys read by the order page.
     */
    public const FLASH_PLACED = 'order_placed';

    public const FLASH_PAYMENT_ERROR = 'payment_error';

    public function show(Request $request, Cart $cart, PaymentManager $payments): Response|RedirectResponse
    {
        if ($cart->isEmpty()) {
            return redirect()->route('cart.show')->with('cart_notices', $cart->notices());
        }

        $option = PaymentOption::tryFrom((string) $request->old('payment_option')) ?? PaymentOption::Full;
        $totals = $cart->totals($option);

        if ($cart->notices() !== []) {
            return redirect()->route('cart.show')->with('cart_notices', $cart->notices());
        }

        /** @var Customer|null $customer */
        $customer = Auth::guard('customer')->user();
        $customer?->loadMissing('addresses');

        $token = $request->session()->get(self::TOKEN_KEY);

        if (! is_string($token) || strlen($token) !== 40) {
            $token = Str::random(40);
            $request->session()->put(self::TOKEN_KEY, $token);
        }

        return response()
            ->view('sales.checkout.show', [
                'seo' => SeoData::make()->title('Thanh toán')->canonical('/thanh-toan')->noindex(),
                'lines' => $cart->lines(),
                'totals' => $totals,
                'coupon' => $cart->coupon(),
                'token' => $token,
                'customer' => $customer,
                'addresses' => $customer?->addresses ?? collect(),
                'provinces' => Provinces::groupedOptions(),
                'gateways' => self::gatewaysFor($payments, $totals->payNowFull),
                'depositGateways' => array_keys(self::gatewaysFor($payments, $totals->payNowDeposit, PaymentOption::Deposit)),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function place(CheckoutRequest $request, Cart $cart, OrderService $orders, PaymentManager $payments, OrderAccess $access): RedirectResponse
    {
        if ($request->isSpam()) {
            return $this->back(['checkout' => 'Không gửi được đơn hàng. Vui lòng tải lại trang và thử lại.']);
        }

        $token = (string) $request->validated('checkout_token');
        $order = $orders->findByToken($token);

        if ($order !== null && ! $access->allows($request, $order)) {
            $order = null;
        }

        if ($order === null) {
            if (! hash_equals((string) $request->session()->get(self::TOKEN_KEY), $token)) {
                return $this->back(['checkout' => 'Phiên đặt hàng đã hết hạn. Vui lòng kiểm tra lại thông tin và bấm Đặt hàng lần nữa.']);
            }

            if ($cart->isEmpty()) {
                return redirect()->route('cart.show')->with('cart_notices', $cart->notices());
            }

            $option = $request->paymentOption();
            $totals = $cart->totals($option);

            if ($cart->notices() !== []) {
                return redirect()->route('cart.show')->with('cart_notices', $cart->notices());
            }

            if ($error = $this->paymentError($payments, $totals, $option, (string) $request->validated('payment_method'))) {
                return $this->back($error);
            }

            try {
                $order = $orders->place($request->toData(), $cart);
            } catch (CheckoutException $e) {
                return $e->cartChanged
                    ? redirect()->route('cart.show')->with('cart_error', $e->getMessage())
                    : $this->back(['checkout' => $e->getMessage()]);
            }
        }

        $request->session()->forget(self::TOKEN_KEY);
        $access->remember($request, $order);

        // A repeated token (double click, browser retry) only leads to the order: payment was started once.
        if (! $order->wasRecentlyCreated) {
            return redirect($order->url);
        }

        $result = $payments->start($order, $order->payment_method);

        if ($result->isRedirect()) {
            return redirect()->away($result->redirectUrl);
        }

        $redirect = redirect($order->url)->with(self::FLASH_PLACED, $order->code);

        if ($result->isView() && $result->view === PaymentManager::FAILED_VIEW) {
            $redirect->with(self::FLASH_PAYMENT_ERROR, (string) ($result->viewData['message'] ?? 'Chưa khởi tạo được giao dịch thanh toán.'));
        }

        return $redirect;
    }

    /**
     * Gateways that can be offered for an amount due now: online gateways need
     * something to collect, a deposit cannot be paid on delivery, and gateways
     * with a flow of their own (instalment) are never listed.
     *
     * @return array<string, PaymentGateway>
     */
    public static function gatewaysFor(PaymentManager $payments, int $amountDueNow, PaymentOption $option = PaymentOption::Full): array
    {
        $gateways = $amountDueNow > 0
            ? $payments->enabledFor($amountDueNow)
            : array_filter($payments->enabled(), static fn (PaymentGateway $gateway): bool => ! $gateway->isOnline());

        $gateways = array_diff_key($gateways, array_flip(CheckoutRequest::EXCLUDED_GATEWAYS));

        if ($option === PaymentOption::Deposit) {
            unset($gateways['cod']);
        }

        return $gateways;
    }

    /**
     * @return array<string, string>|null
     */
    private function paymentError(PaymentManager $payments, CartTotals $totals, PaymentOption $option, string $method): ?array
    {
        if ($option === PaymentOption::Deposit && ! $totals->depositAvailable) {
            return ['payment_option' => 'Đơn hàng này không áp dụng hình thức đặt cọc. Vui lòng chọn thanh toán toàn bộ.'];
        }

        if ($option === PaymentOption::Deposit && $method === 'cod') {
            return ['payment_method' => 'Đặt cọc cần thanh toán bằng chuyển khoản hoặc cổng thanh toán trực tuyến. Vui lòng chọn phương thức khác.'];
        }

        if (! isset(self::gatewaysFor($payments, $totals->amountDueNow, $option)[$method])) {
            return ['payment_method' => 'Phương thức thanh toán này không áp dụng cho số tiền của đơn hàng. Vui lòng chọn phương thức khác.'];
        }

        return null;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function back(array $errors): RedirectResponse
    {
        return redirect()->route('checkout.show')->withErrors($errors)->withInput();
    }
}
