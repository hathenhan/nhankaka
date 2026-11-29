<?php

namespace App\Filament\Resources\FilterGroups\Tables;

use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Columns;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class FilterGroupsTable
{
    public static function configure(Table $table, bool $withCategory = true): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Nhóm lọc')->searchable()->sortable(),
                TextColumn::make('code')->label('Mã trên URL')->searchable()->fontFamily('mono'),
                ...($withCategory ? [
                    TextColumn::make('category.name')->label('Danh mục')->placeholder('Dùng chung')->sortable(),
                ] : []),
                TextColumn::make('options.name')->label('Giá trị')->badge()->limitList(6)->wrap(),
                Columns::toggle('is_active', 'Đang dùng'),
                TextColumn::make('sort_order')->label('Thứ tự')->sortable()->alignEnd(),
            ])
            ->filters([
                ...($withCategory ? [
                    SelectFilter::make('category_id')->label('Danh mục')->options(static fn (): array => CategoryOptions::tree())->searchable(),
                ] : []),
                TernaryFilter::make('is_active')->label('Đang dùng'),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('3xl'),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
