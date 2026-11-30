<?php

namespace App\Http\Controllers\Payment;

use App\Enums\PaymentTxnStatus;
use App\Http\Controllers\Controller;
use App\Services\Payment\OrderAccess;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * GET /payment/{gateway}/return (`payment.return`): the customer's browser
 * coming back from a gateway.
 *
 * The driver verifies the request and, when it is authentic, the payment state
 * is updated. The visitor is then sent to the order page with the outcome in the
 * query string: `payment=success|failed|cancelled|pending`. The target is always
 * built here from our own order; nothing in the request can redirect elsewhere.
 * A request that cannot be authenticated changes nothing and ends on the order
 * lookup page with `payment=invalid`. An authentic return of a payment started more
 * than a day ago (a URL replayed from a history or a log) is settled like any other
 * but ends on the lookup page too: it no longer opens the order.
 */
class GatewayReturnController extends Controller
{
    /**
     * Query-string flag and flashed session key (`status`, `message`) read by the order page.
     */
    public const FLAG = 'payment';

    public const FLASH_KEY = 'payment_result';

    public const LOOKUP_PATH = '/tra-cuu-don-hang';

    /**
     * How long after a payment was started its return URL still opens the order page.
     */
    public const ACCESS_WINDOW_HOURS = 24;

    public function __invoke(Request $request, string $gateway, PaymentManager $payments, OrderAccess $access): RedirectResponse
    {
        $driver = $payments->find($gateway);

        abort_if($driver === null || ! $driver->isOnline(), 404);

        try {
            $result = $driver->handleReturn($request);
        } catch (Throwable $e) {
            report($e);

            return $this->unverified('Chưa cập nhật được kết quả thanh toán. Vui lòng tra cứu đơn hàng sau ít phút.');
        }

        if (! $result->signatureValid || $result->payment === null) {
            return $this->unverified('Không xác thực được kết quả thanh toán. Vui lòng tra cứu đơn hàng hoặc gọi hotline để được hỗ trợ.');
        }

        $order = $result->payment->order;

        $flag = match ($result->payment->status) {
            PaymentTxnStatus::Succeeded => 'success',
            PaymentTxnStatus::Failed => 'failed',
            PaymentTxnStatus::Cancelled => 'cancelled',
            default => 'pending',
        };

        // A signed return URL stays valid for ever and ends up in browser histories and access
        // logs. It opens the order only while the payment is recent; replayed later it still
        // reports the outcome, but through the lookup page (order code + phone number).
        $created = $result->payment->created_at;

        if ($created === null || $created->lt(now()->subHours(self::ACCESS_WINDOW_HOURS))) {
            return redirect(self::LOOKUP_PATH.'?'.self::FLAG.'='.$flag)
                ->with(self::FLASH_KEY, ['status' => $flag, 'message' => $result->message]);
        }

        // Only the payer's browser gets here with an authentic, recent return.
        $access->remember($request, $order);

        return redirect($order->signedUrl().'&'.self::FLAG.'='.$flag)
            ->with(self::FLASH_KEY, ['status' => $flag, 'message' => $result->message]);
    }

    private function unverified(string $message): RedirectResponse
    {
        return redirect(self::LOOKUP_PATH.'?'.self::FLAG.'=invalid')
            ->with(self::FLASH_KEY, ['status' => 'invalid', 'message' => $message]);
    }
}
