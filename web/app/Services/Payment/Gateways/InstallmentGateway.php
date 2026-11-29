<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Support\Payment\PaymentInitResult;

/**
 * Instalment ("trả góp 0%"): the order is a consultation request. Staff call the
 * customer, complete the application with the card issuer or finance company and
 * settle the payment row by hand. The chosen plan is kept in `orders.installment`
 * (see App\Services\Payment\Installment\InstallmentCalculator::snapshot()).
 */
final class InstallmentGateway extends AbstractGateway
{
    public const CODE = 'installment';

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'Trả góp 0%';
    }

    public function description(): string
    {
        return 'Trả góp qua thẻ tín dụng hoặc công ty tài chính. Nhân viên Toshiko sẽ gọi lại để hoàn tất hồ sơ.';
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        return PaymentInitResult::none();
    }
}
