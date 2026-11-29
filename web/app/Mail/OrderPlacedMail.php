<?php

namespace App\Mail;

use App\Services\Payment\BankTransfer\BankTransferInstructions;
use App\Services\Payment\PaymentManager;
use Throwable;

/**
 * Order confirmation for the customer: items, totals, how to pay and the link
 * to the order page (with the access token).
 */
class OrderPlacedMail extends OrderMail
{
    protected function subjectLine(): string
    {
        return "[{$this->siteName()}] Xác nhận đơn hàng {$this->order->code}";
    }

    protected function template(): string
    {
        return 'placed';
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        $method = (string) $this->order->payment_method;
        $dueNow = $this->order->amountDueNowOutstanding();
        $transfer = null;

        if ($method === 'bank_transfer' && $dueNow > 0) {
            try {
                $transfer = app(BankTransferInstructions::class)->forOrder($this->order, $dueNow);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return [
            'dueNow' => $dueNow,
            'transfer' => $transfer,
            'methodIsOnline' => (bool) app(PaymentManager::class)->find($method)?->isOnline(),
        ];
    }
}
