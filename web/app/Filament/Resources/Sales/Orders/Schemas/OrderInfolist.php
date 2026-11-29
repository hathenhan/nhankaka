<?php

namespace App\Filament\Resources\Sales\Orders\Schemas;

use App\Enums\LineType;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Read-only order page: customer, lines, amounts (§6), payments, timeline, attribution, CRM.
 */
class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                self::summary(),
                self::customer(),
                self::invoice(),
            ]),
            self::items(),
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                self::amounts()->columnSpan(['lg' => 1]),
                self::payments()->columnSpan(['lg' => 2]),
            ]),
            self::timeline(),
            self::attribution(),
        ]);
    }

    private static function summary(): Section
    {
        return Section::make('Đơn hàng')->columns(2)->schema([
            TextEntry::make('code')->label('Mã đơn')->copyable()->weight('bold'),
            TextEntry::make('placed_at')->label('Ngày đặt')->dateTime('d/m/Y H:i'),
            TextEntry::make('status')->label('Trạng thái')->badge(),
            TextEntry::make('payment_status')->label('Thanh toán')->badge(),
            TextEntry::make('payment_method')
                ->label('Phương thức')
                ->formatStateUsing(static fn (?string $state): string => $state === null ? '—' : OrderOperations::methodLabel($state)),
            TextEntry::make('payment_option')->label('Hình thức')->badge()->color('gray'),
            TextEntry::make('cancel_reason')->label('Lý do huỷ')->visible(static fn (Order $record): bool => filled($record->cancel_reason))->columnSpanFull()->color('danger'),
        ]);
    }

    private static function customer(): Section
    {
        return Section::make('Khách hàng & giao nhận')->columns(1)->schema([
            TextEntry::make('customer_name')
                ->label('Họ tên')
                ->weight('bold')
                ->url(static fn (Order $record): ?string => $record->customer_id !== null && CustomerResource::canViewAny()
                    ? CustomerResource::getUrl('view', ['record' => $record->customer_id])
                    : null),
            TextEntry::make('customer_phone')->label('Điện thoại')->copyable()->url(static fn (Order $record): string => 'tel:'.$record->customer_phone),
            TextEntry::make('customer_email')->label('Email')->placeholder('—')->copyable(),
            TextEntry::make('full_address')
                ->label('Địa chỉ giao hàng')
                ->state(static fn (Order $record): string => collect([$record->address_line, $record->ward, $record->province_name])->filter()->implode(', '))
                ->placeholder('Chưa có địa chỉ'),
            TextEntry::make('note')->label('Ghi chú của khách')->placeholder('—'),
        ]);
    }

    private static function invoice(): Section
    {
        return Section::make('Hoá đơn VAT')->columns(1)->schema([
            TextEntry::make('wants_vat_invoice')->label('Xuất hoá đơn')->formatStateUsing(static fn (bool $state): string => $state ? 'Có' : 'Không')->badge()->color(static fn (bool $state): string => $state ? 'info' : 'gray'),
            TextEntry::make('company_name')->label('Tên công ty')->placeholder('—'),
            TextEntry::make('company_tax_code')->label('Mã số thuế')->placeholder('—')->copyable(),
            TextEntry::make('company_address')->label('Địa chỉ công ty')->placeholder('—'),
        ]);
    }

    private static function items(): Section
    {
        return Section::make('Sản phẩm')->schema([
            RepeatableEntry::make('items')
                ->hiddenLabel()
                ->table([
                    TableColumn::make('Sản phẩm'),
                    TableColumn::make('Loại'),
                    TableColumn::make('Đơn giá')->alignEnd(),
                    TableColumn::make('SL')->alignEnd(),
                    TableColumn::make('Thành tiền')->alignEnd(),
                    TableColumn::make('Thời gian thuê'),
                    TableColumn::make('Tiền cọc')->alignEnd(),
                ])
                ->schema([
                    TextEntry::make('product_name')
                        ->label('Sản phẩm')
                        ->formatStateUsing(static fn (OrderItem $record): string => $record->product_name.($record->variant_name ? ' — '.$record->variant_name : '').($record->sku ? ' ('.$record->sku.')' : '')),
                    TextEntry::make('line_type')->label('Loại')->badge(),
                    TextEntry::make('unit_price')->label('Đơn giá')->formatStateUsing(static fn (OrderItem $record): string => Money::format($record->unit_price).($record->line_type === LineType::Rental ? ' / '.$record->rental_unit?->label() : '')),
                    TextEntry::make('quantity')->label('SL'),
                    TextEntry::make('line_total')->label('Thành tiền')->formatStateUsing(static fn (int $state): string => Money::format($state)),
                    TextEntry::make('rental_period')
                        ->label('Thời gian thuê')
                        ->state(static fn (OrderItem $record): string => $record->line_type === LineType::Rental
                            ? $record->rental_duration.' '.$record->rental_unit?->label().': '.$record->rental_start_date?->format('d/m/Y').' – '.$record->rental_end_date?->format('d/m/Y')
                            : '—'),
                    TextEntry::make('rental_deposit')->label('Tiền cọc')->formatStateUsing(static fn (int $state): string => $state > 0 ? Money::format($state) : '—'),
                ]),
        ]);
    }

    private static function amounts(): Section
    {
        $line = static fn (string $name, string $label, string $column, bool $negative = false): TextEntry => TextEntry::make($name)
            ->label($label)
            ->inlineLabel()
            ->state(static fn (Order $record): string => ($negative && $record->{$column} > 0 ? '− ' : '').Money::format((int) $record->{$column}));

        return Section::make('Số tiền')->columns(1)->schema([
            $line('subtotal', 'Tạm tính (hàng bán)', 'subtotal'),
            $line('rental_total', 'Tiền thuê', 'rental_total'),
            $line('discount_total', 'Giảm giá', 'discount_total', true)
                ->suffix(static fn (Order $record): ?string => $record->coupon_code ? '('.$record->coupon_code.')' : null),
            $line('shipping_fee', 'Phí giao hàng', 'shipping_fee'),
            $line('grand_total', 'Tổng cộng', 'grand_total')->weight('bold')->size('lg'),
            $line('deposit_total', 'Tiền cọc thiết bị thuê (hoàn lại)', 'deposit_total'),
            $line('amount_due_now', 'Cần thanh toán để xác nhận', 'amount_due_now'),
            $line('paid_total', 'Đã thanh toán', 'paid_total')->color('success'),
            TextEntry::make('outstanding')
                ->label('Còn phải thu')
                ->inlineLabel()
                ->state(static fn (Order $record): string => Money::format($record->amountOutstanding()))
                ->weight('bold'),
        ]);
    }

    private static function payments(): Section
    {
        return Section::make('Giao dịch thanh toán')->schema([
            RepeatableEntry::make('payments')
                ->hiddenLabel()
                ->placeholder('Chưa có giao dịch nào.')
                ->table([
                    TableColumn::make('Cổng'),
                    TableColumn::make('Số tiền')->alignEnd(),
                    TableColumn::make('Trạng thái'),
                    TableColumn::make('Thời điểm'),
                ])
                ->schema([
                    TextEntry::make('gateway')->label('Cổng')->formatStateUsing(static fn (string $state): string => OrderOperations::methodLabel($state)),
                    TextEntry::make('amount')->label('Số tiền')->formatStateUsing(static fn (int $state): string => Money::format($state)),
                    TextEntry::make('status')->label('Trạng thái')->badge(),
                    TextEntry::make('paid_at')
                        ->label('Thời điểm')
                        ->state(static fn (Payment $record) => ($record->paid_at ?? $record->created_at)?->format('d/m/Y H:i')),
                ]),
        ]);
    }

    private static function timeline(): Section
    {
        return Section::make('Lịch sử đơn hàng')->collapsible()->schema([
            RepeatableEntry::make('statusHistories')
                ->hiddenLabel()
                ->placeholder('Chưa có thay đổi nào.')
                ->table([
                    TableColumn::make('Thời điểm'),
                    TableColumn::make('Thay đổi'),
                    TableColumn::make('Ghi chú'),
                    TableColumn::make('Người thực hiện'),
                ])
                ->schema([
                    TextEntry::make('created_at')->label('Thời điểm')->dateTime('d/m/Y H:i'),
                    TextEntry::make('change')
                        ->label('Thay đổi')
                        ->state(static fn (OrderStatusHistory $record): string => $record->from_status === $record->to_status
                            ? 'Ghi chú'
                            : ($record->from_status?->label() ?? 'Mới').' → '.$record->to_status->label()),
                    TextEntry::make('note')->label('Ghi chú')->placeholder('—')->wrap(),
                    TextEntry::make('user_name')
                        ->label('Người thực hiện')
                        ->state(static fn (OrderStatusHistory $record): ?string => $record->loadMissing('user')->user?->name)
                        ->placeholder('Hệ thống / khách'),
                ]),
        ]);
    }

    private static function attribution(): Section
    {
        $text = static fn (string $name, string $label): TextEntry => TextEntry::make($name)->label($label)->placeholder('—')->copyable();

        return Section::make('Nguồn đơn hàng & CRM')->collapsible()->collapsed()->columns(['default' => 1, 'md' => 3])->schema([
            $text('source', 'Kênh'),
            $text('utm_source', 'utm_source'),
            $text('utm_medium', 'utm_medium'),
            $text('utm_campaign', 'utm_campaign'),
            $text('utm_content', 'utm_content'),
            $text('utm_term', 'utm_term'),
            $text('gclid', 'gclid'),
            $text('fbclid', 'fbclid'),
            $text('ip', 'Địa chỉ IP'),
            $text('referrer', 'Trang giới thiệu (referrer)')->columnSpan(['md' => 3]),
            $text('landing_page', 'Trang đích')->columnSpan(['md' => 3]),
            TextEntry::make('user_agent')->label('Trình duyệt')->placeholder('—')->columnSpan(['md' => 3])->limit(160),
            TextEntry::make('crm_status')
                ->label('Đồng bộ CRM')
                ->state(static fn (Order $record): string => match (true) {
                    $record->crm_synced_at !== null => 'Đã đồng bộ lúc '.$record->crm_synced_at->format('d/m/Y H:i').($record->crm_order_id ? ' (mã CRM '.$record->crm_order_id.')' : ''),
                    $record->crm_sync_error !== null => 'Lỗi sau '.$record->crm_sync_attempts.' lần: '.$record->crm_sync_error,
                    default => 'Chưa đồng bộ',
                })
                ->columnSpan(['md' => 3]),
        ]);
    }
}
