<?php

namespace App\Http\Controllers\Payment;

use App\Enums\PaymentPurpose;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payment\OrderAccess;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /don-hang/{order:code}/thanh-toan (`payment.start`): start or restart a
 * payment of an order.
 *
 * Input: `gateway` (code of an enabled gateway), `purpose?` (only "remaining"
 * changes anything), `bank_code?` (VNPay channel), `t?` (order access token).
 * The amount is never read from the request. Depending on the gateway the
 * visitor is redirected to it, sees an instruction page (bank transfer) or is
 * sent back to the order page (cash on delivery, instalment).
 */
class StartPaymentController extends Controller
{
    public function __invoke(Request $request, Order $order, PaymentManager $payments, OrderAccess $access): Response
    {
        abort_unless($access->allows($request, $order), 403, 'Bạn không có quyền thanh toán đơn hàng này.');

        $data = $request->validate([
            'gateway' => ['required', 'string', Rule::in(array_keys($payments->enabled()))],
            'purpose' => ['nullable', Rule::enum(PaymentPurpose::class)],
            'bank_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_]{2,30}$/'],
        ], [
            'gateway.required' => 'Vui lòng chọn phương thức thanh toán.',
            'gateway.in' => 'Phương thức thanh toán không hợp lệ hoặc đang tạm ngưng.',
            'purpose.*' => 'Loại thanh toán không hợp lệ.',
            'bank_code.*' => 'Mã ngân hàng không hợp lệ.',
        ]);

        $purpose = isset($data['purpose']) ? PaymentPurpose::from($data['purpose']) : null;

        $result = $payments->start($order, $data['gateway'], $purpose, ['bank_code' => $data['bank_code'] ?? null]);

        $access->remember($request, $order);

        if ($result->isRedirect()) {
            return $request->expectsJson()
                ? response()->json(['ok' => true, 'redirect_url' => $result->redirectUrl])
                : redirect()->away($result->redirectUrl);
        }

        if ($result->isView()) {
            if ($request->expectsJson() && $result->view === PaymentManager::FAILED_VIEW) {
                return response()->json(['ok' => false, 'message' => $result->viewData['message'] ?? 'Chưa khởi tạo được thanh toán.'], 422);
            }

            return response()
                ->view($result->view, $result->viewData)
                ->header('Cache-Control', 'no-store, private');
        }

        $message = 'Đã ghi nhận phương thức thanh toán: '.$payments->label($data['gateway']).'.';

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message, 'redirect_url' => url($order->signedUrl())])
            : redirect($order->signedUrl())->with('status', $message);
    }
}
