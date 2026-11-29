<?php

namespace App\Filament\Resources\Coupons\Tables;

use App\Enums\CouponType;
use App\Filament\Resources\Coupons\Schemas\CouponForm;
use App\Filament\Support\Columns;
use App\Models\Coupon;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CouponsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Mã')->searchable()->sortable()->copyable()->fontFamily('mono')->weight('bold')
                    ->description(static fn (Coupon $record): ?string => $record->description),
                TextColumn::make('value')
                    ->label('Mức giảm')
                    ->formatStateUsing(static fn (Coupon $record): string => $record->type === CouponType::Percent
                        ? $record->value.'%'.($record->max_discount !== null ? ' (tối đa '.Money::format($record->max_discount).')' : '')
                        : Money::format($record->value))
                    ->sortable()
                    ->alignEnd(),
                Columns::money('min_order_amount', 'Đơn tối thiểu')->toggleable(),
                TextColumn::make('scope')->label('Áp dụng')->badge()->toggleable(),
                TextColumn::make('used_count')
                    ->label('Đã dùng')
                    ->formatStateUsing(static fn (Coupon $record): string => $record->used_count.($record->usage_limit !== null ? ' / '.$record->usage_limit : ''))
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('ends_at')->label('Hết hạn')->dateTime('d/m/Y H:i')->placeholder('Không thời hạn')->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(static fn (Coupon $record): string => match (true) {
                        ! $record->is_active => 'Đã tắt',
                        $record->hasExpired() => 'Hết hạn',
                        $record->isUsedUp() => 'Hết lượt',
                        ! $record->hasStarted() => 'Chưa bắt đầu',
                        default => 'Đang dùng được',
                    })
                    ->color(static fn (string $state): string => $state === 'Đang dùng được' ? 'success' : 'gray'),
                Columns::toggle('is_active', 'Bật'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Loại')->options(CouponType::class),
                TernaryFilter::make('is_active')->label('Đang bật'),
                Filter::make('usable')
                    ->label('Còn dùng được')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->usable()),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(CouponForm::normalize(...)),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
