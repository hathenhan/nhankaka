<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Support\Payment\PaymentInitResult;

/**
 * Cash on delivery: nothing to do online. The pending payment row is settled
 * by staff (PaymentManager::markSucceeded) once the money has been collected.
 */
final class CodGateway extends AbstractGateway
{
    public const CODE = 'cod';

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'Thanh toán khi nhận hàng (COD)';
    }

    public function description(): string
    {
        return 'Kiểm tra hàng rồi thanh toán bằng tiền mặt hoặc chuyển khoản cho nhân viên giao hàng.';
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        return PaymentInitResult::none();
    }
}
