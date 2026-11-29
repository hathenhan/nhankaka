<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Support\Columns;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;

class LatestOrders extends TableWidget
{
    protected static ?int $sort = 30;

    protected static ?string $heading = 'Đơn hàng mới nhất';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Order::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Order::query()->latest('placed_at')->latest('id'))
            ->paginated([8])
            ->defaultPaginationPageOption(8)
            ->columns([
                TextColumn::make('code')->label('Mã đơn')->weight('bold')->fontFamily('mono'),
                TextColumn::make('customer_name')->label('Khách hàng')->description(static fn (Order $record): string => $record->customer_phone)->limit(24),
                Columns::money('grand_total', 'Tổng tiền')->sortable(false),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('placed_at')->label('Đặt lúc')->since()->tooltip(static fn (Order $record): string => $record->placed_at->format('d/m/Y H:i')),
            ])
            ->recordUrl(static fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Chưa có đơn hàng')
            ->emptyStateDescription('Đơn đặt trên website sẽ hiện ở đây.');
    }
}
