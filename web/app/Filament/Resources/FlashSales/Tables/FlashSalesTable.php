<?php

namespace App\Filament\Resources\FlashSales\Tables;

use App\Filament\Support\Columns;
use App\Models\FlashSale;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FlashSalesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Chương trình')->searchable()->sortable()->wrap(),
                TextColumn::make('starts_at')->label('Bắt đầu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('ends_at')->label('Kết thúc')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(static fn (FlashSale $record): string => match (true) {
                        ! $record->is_active => 'Đã tắt',
                        $record->isRunning() => 'Đang chạy',
                        $record->starts_at->isFuture() => 'Sắp diễn ra',
                        default => 'Đã kết thúc',
                    })
                    ->color(static fn (string $state): string => match ($state) {
                        'Đang chạy' => 'success',
                        'Sắp diễn ra' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('items_count')->label('Sản phẩm')->counts('items')->sortable()->alignEnd(),
                Columns::toggle('is_active', 'Bật'),
                Columns::updatedAt(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Đang bật'),
                Filter::make('running')
                    ->label('Đang chạy')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->running()),
                Filter::make('upcoming')
                    ->label('Sắp diễn ra')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->upcoming()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
