<?php

namespace App\Filament\Resources\Sales\Orders\Tables;

use App\Enums\PaymentStatus;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Support\Columns;
use App\Models\Order;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class OrdersTable
{
    /** Payment methods an order can carry (gateway codes of the payment module). */
    public const METHODS = [
        'cod' => 'Thanh toán khi nhận hàng',
        'bank_transfer' => 'Chuyển khoản',
        'payos' => 'PayOS (QR)',
        'vnpay' => 'VNPAY',
        'momo' => 'MoMo',
        'zalopay' => 'ZaloPay',
        'installment' => 'Trả góp',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('items:id,order_id,product_name,quantity,line_type'))
            ->defaultSort('placed_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Mã đơn')->searchable()->sortable()->copyable()->weight('bold')->fontFamily('mono'),
                TextColumn::make('customer_name')
                    ->label('Khách hàng')
                    ->searchable(['customer_name', 'customer_phone'])
                    ->description(static fn (Order $record): string => $record->customer_phone),
                TextColumn::make('items_summary')
                    ->label('Sản phẩm')
                    ->state(static function (Order $record): string {
                        $first = $record->items->first();

                        if ($first === null) {
                            return '—';
                        }

                        $more = $record->items->count() - 1;

                        return Str::limit($first->product_name, 38).' ×'.$first->quantity.($more > 0 ? ' (+'.$more.' dòng)' : '');
                    })
                    ->wrap()
                    ->toggleable(),
                Columns::money('grand_total', 'Tổng tiền'),
                TextColumn::make('payment_status')->label('Thanh toán')->badge(),
                TextColumn::make('payment_method')
                    ->label('Phương thức')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(static fn (?string $state): string => $state === null ? '—' : OrderOperations::methodLabel($state))
                    ->toggleable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                IconColumn::make('crm_synced_at')
                    ->label('CRM')
                    ->icon(static fn (Order $record): Heroicon => match (true) {
                        $record->crm_synced_at !== null => Heroicon::OutlinedCheckCircle,
                        $record->crm_sync_error !== null => Heroicon::OutlinedExclamationCircle,
                        default => Heroicon::OutlinedClock,
                    })
                    ->color(static fn (Order $record): string => match (true) {
                        $record->crm_synced_at !== null => 'success',
                        $record->crm_sync_error !== null => 'danger',
                        default => 'gray',
                    })
                    ->tooltip(static fn (Order $record): string => match (true) {
                        $record->crm_synced_at !== null => 'Đã đồng bộ CRM '.$record->crm_synced_at->format('d/m/Y H:i'),
                        $record->crm_sync_error !== null => 'Lỗi CRM: '.Str::limit($record->crm_sync_error, 120),
                        default => 'Chưa đồng bộ CRM',
                    }),
                TextColumn::make('utm_source')->label('Nguồn')->placeholder('Trực tiếp')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('placed_at')->label('Ngày đặt')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                Filter::make('placed')
                    ->label('Ngày đặt')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label('Đến ngày')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    ->query(static fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, static fn (Builder $q, string $from) => $q->where('placed_at', '>=', $from.' 00:00:00'))
                        ->when($data['until'] ?? null, static fn (Builder $q, string $until) => $q->where('placed_at', '<=', $until.' 23:59:59')))
                    ->indicateUsing(static function (array $data): array {
                        return array_values(array_filter([
                            ($data['from'] ?? null) ? 'Từ '.date('d/m/Y', strtotime($data['from'])) : null,
                            ($data['until'] ?? null) ? 'Đến '.date('d/m/Y', strtotime($data['until'])) : null,
                        ]));
                    }),
                SelectFilter::make('payment_method')->label('Phương thức thanh toán')->options(self::METHODS),
                SelectFilter::make('payment_status')->label('Tình trạng thanh toán')->options(PaymentStatus::class),
                Filter::make('has_rental')
                    ->label('Có dòng thuê')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->whereExists(
                        static fn ($sub) => $sub->selectRaw('1')->from('order_items')
                            ->whereColumn('order_items.order_id', 'orders.id')
                            ->where('order_items.line_type', 'rental'),
                    )),
                SelectFilter::make('source')
                    ->label('Kênh đặt')
                    ->options(static fn (): array => Order::query()->whereNotNull('source')->distinct()->orderBy('source')->pluck('source', 'source')->all()),
                Filter::make('utm_source')
                    ->label('utm_source')
                    ->schema([TextInput::make('utm_source')->label('utm_source chứa')->maxLength(100)])
                    ->query(static fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['utm_source'] ?? null),
                        static fn (Builder $q) => $q->where('utm_source', 'like', '%'.addcslashes((string) $data['utm_source'], '%_\\').'%'),
                    ))
                    ->indicateUsing(static fn (array $data): ?string => filled($data['utm_source'] ?? null) ? 'utm_source: '.$data['utm_source'] : null),
            ])
            ->recordActions([
                ViewAction::make()->label('Xem'),
            ])
            ->striped();
    }
}
