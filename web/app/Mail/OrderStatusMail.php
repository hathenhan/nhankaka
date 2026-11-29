<?php

namespace App\Mail;

use App\Enums\OrderStatus;
use App\Models\Order;

/**
 * Status update for the customer: confirmed, shipping, completed or cancelled.
 */
class OrderStatusMail extends OrderMail
{
    /**
     * Statuses worth an e-mail.
     */
    public const NOTIFIED = [
        OrderStatus::Confirmed,
        OrderStatus::Shipping,
        OrderStatus::Completed,
        OrderStatus::Cancelled,
    ];

    public function __construct(Order $order, public OrderStatus $status)
    {
        parent::__construct($order);
    }

    public static function notifies(OrderStatus $status): bool
    {
        return in_array($status, self::NOTIFIED, true);
    }

    protected function subjectLine(): string
    {
        $what = match ($this->status) {
            OrderStatus::Confirmed => 'đã được xác nhận',
            OrderStatus::Shipping => 'đang được giao',
            OrderStatus::Completed => 'đã hoàn thành',
            OrderStatus::Cancelled => 'đã huỷ',
            default => 'được cập nhật: '.$this->status->label(),
        };

        return "[{$this->siteName()}] Đơn hàng {$this->order->code} {$what}";
    }

    protected function template(): string
    {
        return 'status';
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        [$headline, $message] = match ($this->status) {
            OrderStatus::Confirmed => ['Đơn hàng đã được xác nhận', 'Toshiko đã xác nhận đơn hàng của bạn và đang chuẩn bị hàng. Chúng tôi sẽ liên hệ trước khi giao.'],
            OrderStatus::Shipping => ['Đơn hàng đang được giao', 'Đơn hàng đã rời kho và đang trên đường đến bạn. Nhân viên giao hàng sẽ gọi trước khi đến; vui lòng giữ điện thoại.'],
            OrderStatus::Completed => ['Đơn hàng đã hoàn thành', 'Cảm ơn bạn đã tin chọn Toshiko. Nếu cần hỗ trợ sử dụng hoặc bảo hành, hãy gọi hotline của chúng tôi bất cứ lúc nào.'],
            OrderStatus::Cancelled => ['Đơn hàng đã huỷ', 'Đơn hàng của bạn đã được huỷ. Nếu bạn đã thanh toán, Toshiko sẽ liên hệ để hoàn tiền. Nếu đây là nhầm lẫn, vui lòng gọi hotline để được hỗ trợ đặt lại.'],
            default => ['Cập nhật đơn hàng', 'Trạng thái đơn hàng của bạn: '.$this->status->label().'.'],
        };

        return [
            'status' => $this->status,
            'headline' => $headline,
            'statusMessage' => $message,
        ];
    }
}
