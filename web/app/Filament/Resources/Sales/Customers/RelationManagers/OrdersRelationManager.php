<?php

namespace App\Filament\Resources\Sales\Customers\RelationManagers;

use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Support\Columns;
use App\Models\Order;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $title = 'Đơn hàng';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('placed_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Mã đơn')->weight('bold')->fontFamily('mono')
                    ->url(static fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('payment_status')->label('Thanh toán')->badge(),
                Columns::money('grand_total', 'Tổng tiền'),
                TextColumn::make('placed_at')->label('Ngày đặt')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->recordActions([
                ViewAction::make()->url(static fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
