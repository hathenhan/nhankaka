<?php

namespace App\Filament\Exports;

use App\Models\Order;
use App\Services\Payment\PaymentManager;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV of orders, one row per order (money in whole VND).
 */
final class OrderCsv
{
    private const HEADINGS = [
        'Mã đơn', 'Ngày đặt', 'Trạng thái', 'Thanh toán', 'Phương thức', 'Khách hàng', 'Điện thoại', 'Email',
        'Tỉnh/thành', 'Địa chỉ', 'Tạm tính', 'Tiền thuê', 'Giảm giá', 'Phí giao hàng', 'Tiền cọc', 'Tổng cộng',
        'Đã thanh toán', 'Mã giảm giá', 'Nguồn', 'utm_source', 'utm_medium', 'utm_campaign', 'Đồng bộ CRM', 'Ghi chú của khách',
    ];

    /**
     * @param  Builder<Order>  $query
     */
    public static function download(Builder $query, string $filename): StreamedResponse
    {
        return CsvExport::download($filename, self::HEADINGS, static function () use ($query) {
            foreach ($query->clone()->lazyById(500) as $order) {
                yield [
                    $order->code,
                    $order->placed_at?->format('d/m/Y H:i'),
                    $order->status->label(),
                    $order->payment_status->label(),
                    app(PaymentManager::class)->label((string) $order->payment_method),
                    $order->customer_name,
                    CsvExport::phone($order->customer_phone),
                    $order->customer_email,
                    $order->province_name,
                    $order->address_line,
                    $order->subtotal,
                    $order->rental_total,
                    $order->discount_total,
                    $order->shipping_fee,
                    $order->deposit_total,
                    $order->grand_total,
                    $order->paid_total,
                    $order->coupon_code,
                    $order->source,
                    $order->utm_source,
                    $order->utm_medium,
                    $order->utm_campaign,
                    $order->crm_synced_at === null ? 'Chưa' : 'Đã đồng bộ',
                    $order->note,
                ];
            }
        });
    }
}
