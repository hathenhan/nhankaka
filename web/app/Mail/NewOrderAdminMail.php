<?php

namespace App\Mail;

use App\Support\Money;

/**
 * New-order notification for the shop (setting `checkout.order_notify_email`).
 */
class NewOrderAdminMail extends OrderMail
{
    protected function subjectLine(): string
    {
        return sprintf('Đơn hàng mới %s – %s – %s', $this->order->code, $this->order->customer_name, Money::format($this->order->grand_total));
    }

    protected function template(): string
    {
        return 'admin-new';
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        return [
            'adminUrl' => url('/'.trim((string) config('site.admin.path', 'backend'), '/')),
        ];
    }
}
