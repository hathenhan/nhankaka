<?php

namespace App\Http\Controllers\Sales;

use App\Enums\OrderStatus;
use App\Enums\PaymentTxnStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Payment\GatewayReturnController;
use App\Http\Requests\Sales\OrderLookupRequest;
use App\Models\Order;
use App\Services\Payment\OrderAccess;
use App\Services\Payment\PaymentManager;
use App\Support\Seo\SeoData;
use App\Support\Vn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Order page (/don-hang/{code}) and order lookup (/tra-cuu-don-hang).
 *
 * The order page opens with the order's access token (`?t=`), for the logged-in
 * owner, or in the browser session that placed it (App\Services\Payment\OrderAccess).
 * Anyone else, and anyone asking for a code that does not exist, gets the very
 * same lookup form: the response says nothing about whether an order exists.
 */
class OrderController extends Controller
{
    public const LOOKUP_ERROR = 'Không tìm thấy đơn hàng khớp với mã đơn và số điện thoại này. Vui lòng kiểm tra lại.';

    /**
     * Only an order placed this recently reports a purchase to analytics.
     */
    private const TRACK_WITHIN_DAYS = 7;

    public function show(Request $request, string $order, OrderAccess $access, PaymentManager $payments): Response
    {
        $model = Order::query()->where('code', $order)->first();

        if ($model === null || ! $access->allows($request, $model)) {
            return $this->lookupForm('Vui lòng nhập mã đơn hàng và số điện thoại đặt hàng để xem đơn hàng.');
        }

        // From now on this browser may act on the order without the token in every form.
        $access->remember($request, $model);

        $model->load(['items', 'statusHistories', 'payments']);

        $justPlaced = $request->session()->get(CheckoutController::FLASH_PLACED) === $model->code;
        $trackPurchase = $this->claimPurchaseTracking($model);

        $dueNow = $model->amountDueNowOutstanding();
        $closed = in_array($model->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true);

        return response()
            ->view('sales.orders.show', [
                'seo' => SeoData::make()->title('Đơn hàng '.$model->code)->canonical($model->url)->noindex(),
                'order' => $model,
                'thankYou' => $justPlaced || $trackPurchase,
                'trackPurchase' => $trackPurchase,
                'closed' => $closed,
                'dueNow' => $dueNow,
                'outstanding' => $model->amountOutstanding(),
                'gateways' => $closed || $dueNow <= 0 ? [] : CheckoutController::gatewaysFor($payments, $dueNow, $model->payment_option),
                'methodLabel' => $payments->label((string) $model->payment_method),
                'methodIsOnline' => (bool) $payments->find((string) $model->payment_method)?->isOnline(),
                'banner' => $this->paymentBanner($request, $model),
                'paymentError' => $request->session()->get(CheckoutController::FLASH_PAYMENT_ERROR),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function lookup(): Response
    {
        return $this->lookupForm();
    }

    public function find(OrderLookupRequest $request, OrderAccess $access): RedirectResponse
    {
        $order = $request->isSpam() ? null : Order::query()
            ->where('code', (string) $request->validated('code'))
            ->first();

        $phone = Vn::normalizePhone((string) $request->validated('phone'));

        // One message whatever is wrong: the code, the phone number or both.
        if ($order === null || $phone === null || ! hash_equals((string) $order->customer_phone, $phone)) {
            return redirect()
                ->route('orders.lookup')
                ->withErrors(['lookup' => self::LOOKUP_ERROR])
                ->withInput($request->only('code', 'phone'));
        }

        $access->remember($request, $order);

        return redirect($order->signedUrl());
    }

    private function lookupForm(?string $intro = null): Response
    {
        return response()
            ->view('sales.orders.lookup', [
                'seo' => SeoData::make()
                    ->title('Tra cứu đơn hàng')
                    ->description('Tra cứu tình trạng đơn hàng Toshiko bằng mã đơn hàng và số điện thoại đặt hàng.')
                    ->canonical('/tra-cuu-don-hang')
                    ->noindex(),
                'intro' => $intro,
                'paymentResult' => session(GatewayReturnController::FLASH_KEY),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * True exactly once per order: the first render of the page of a freshly
     * placed order reports the purchase to analytics. The flag lives on the
     * server, so reloading, opening the e-mail link or another device never
     * reports it again.
     */
    private function claimPurchaseTracking(Order $order): bool
    {
        if ($order->status === OrderStatus::Cancelled || $order->status === OrderStatus::Refunded) {
            return false;
        }

        if ($order->placed_at === null || $order->placed_at->lt(now()->subDays(self::TRACK_WITHIN_DAYS))) {
            return false;
        }

        return Cache::add('order-purchase-tracked:'.$order->getKey(), 1, now()->addDays(self::TRACK_WITHIN_DAYS + 1));
    }

    /**
     * Result banner after coming back from a gateway. The query-string flag only
     * says that the customer just returned; what is shown follows the database.
     *
     * @return array{type: string, title: string, message: string}|null
     */
    private function paymentBanner(Request $request, Order $order): ?array
    {
        $flag = $request->query(GatewayReturnController::FLAG);

        if (! is_string($flag) || ! in_array($flag, ['success', 'failed', 'cancelled', 'pending'], true)) {
            return null;
        }

        $latest = $order->payments->last();

        if ($order->paid_total > 0 && $order->amountDueNowOutstanding() === 0) {
            return [
                'type' => 'success',
                'title' => 'Thanh toán thành công',
                'message' => 'Toshiko đã nhận được thanh toán của bạn. Cảm ơn bạn đã mua hàng.',
            ];
        }

        if ($latest !== null && $latest->status === PaymentTxnStatus::Failed) {
            return [
                'type' => 'error',
                'title' => 'Thanh toán chưa thành công',
                'message' => 'Giao dịch không thành công và bạn chưa bị trừ tiền cho đơn hàng này. Bạn có thể thanh toán lại hoặc chọn phương thức khác bên dưới.',
            ];
        }

        if ($latest !== null && $latest->status === PaymentTxnStatus::Cancelled) {
            return [
                'type' => 'warning',
                'title' => 'Bạn đã huỷ giao dịch thanh toán',
                'message' => 'Đơn hàng vẫn được giữ. Bạn có thể thanh toán lại hoặc chọn phương thức khác bên dưới.',
            ];
        }

        return [
            'type' => 'info',
            'title' => 'Đang chờ xác nhận thanh toán',
            'message' => 'Toshiko chưa nhận được kết quả từ cổng thanh toán. Trang này sẽ cập nhật ngay khi giao dịch được xác nhận; bạn có thể tải lại sau ít phút.',
        ];
    }
}
