<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Services\Payment\BankTransfer\BankTransferInstructions;
use App\Support\Payment\PaymentInitResult;

/**
 * Bank transfer with a VietQR code. The customer pays from a banking app; the
 * transfer is matched to the order by POST /webhooks/bank-transfer
 * (App\Services\Payment\BankTransfer\BankTransferReconciler) or by staff.
 */
final class BankTransferGateway extends AbstractGateway
{
    public const CODE = 'bank_transfer';

    public const VIEW = 'payment.bank-transfer';

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'Chuyển khoản ngân hàng (VietQR)';
    }

    public function description(): string
    {
        return 'Quét mã VietQR bằng ứng dụng ngân hàng bất kỳ. Đơn hàng được xác nhận ngay khi Toshiko nhận được tiền.';
    }

    public function isEnabled(): bool
    {
        if (! parent::isEnabled()) {
            return false;
        }

        $account = $this->config->bankAccount();

        return strlen($account['bin']) === 6
            && $account['account_number'] !== ''
            && $account['account_name'] !== '';
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        $instructions = new BankTransferInstructions($this->config, $this->manager);

        return PaymentInitResult::view(self::VIEW, [
            'order' => $payment->order,
            'payment' => $payment,
            'transfer' => $instructions->forPayment($payment),
        ]);
    }
}
