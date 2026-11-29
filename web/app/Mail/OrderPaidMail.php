<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\Payment;

/**
 * "We received your payment" for the customer, sent on OrderPaid.
 */
class OrderPaidMail extends OrderMail
{
    public function __construct(Order $order, public Payment $payment)
    {
        parent::__construct($order);
    }

    protected function subjectLine(): string
    {
        return "[{$this->siteName()}] Đã nhận thanh toán đơn hàng {$this->order->code}";
    }

    protected function template(): string
    {
        return 'paid';
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        return [
            'payment' => $this->payment,
            'outstanding' => $this->order->amountOutstanding(),
        ];
    }
}
