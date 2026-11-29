<?php

namespace App\Services\Payment\BankTransfer;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Gateways\AbstractGateway;
use App\Services\Payment\PaymentConfig;
use App\Services\Payment\PaymentManager;
use Throwable;

/**
 * Builds the bank-transfer instructions of an order: account from the settings
 * "bank.*", the amount still to pay, the transfer content and the VietQR code.
 */
final class BankTransferInstructions
{
    public function __construct(
        private readonly PaymentConfig $config,
        private readonly PaymentManager $payments,
    ) {}

    /**
     * Instructions for what the order still has to pay now (or for `$amount`).
     */
    public function forOrder(Order $order, ?int $amount = null): TransferInstructions
    {
        $amount ??= $this->payments->amountFor($order, $this->payments->purposeFor($order));

        return $this->build($order, max(0, $amount));
    }

    /**
     * Instructions for one pending bank-transfer payment.
     */
    public function forPayment(Payment $payment): TransferInstructions
    {
        return $this->build($payment->order, $payment->amount);
    }

    /**
     * The text a customer must put in the transfer so it can be matched: the
     * order code without the dash, which every banking app accepts.
     */
    public static function contentFor(Order $order): string
    {
        return AbstractGateway::compactCode($order);
    }

    private function build(Order $order, int $amount): TransferInstructions
    {
        $account = $this->config->bankAccount();
        $content = self::contentFor($order);

        $payload = null;
        $svg = null;

        try {
            $payload = VietQrPayload::build($account['bin'], $account['account_number'], $amount, $content);
            $svg = VietQrRenderer::svg($payload, 240, 'Mã VietQR chuyển khoản cho đơn hàng '.$order->code);
        } catch (Throwable) {
            // Incomplete bank settings: the page still shows the account as text.
            $payload = null;
            $svg = null;
        }

        return new TransferInstructions(
            bankName: $account['name'],
            bin: $account['bin'],
            accountNumber: $account['account_number'],
            accountName: $account['account_name'],
            amount: $amount,
            content: $content,
            qrPayload: $payload,
            qrSvg: $svg,
        );
    }
}
