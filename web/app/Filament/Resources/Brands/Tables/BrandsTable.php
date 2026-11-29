<?php

namespace App\Filament\Resources\Brands\Tables;

use App\Filament\Support\Columns;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BrandsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Columns::image('logo_path', 'Logo'),
                TextColumn::make('name')->label('Tên')->searchable()->sortable(),
                TextColumn::make('slug')->label('Đường dẫn')->searchable()->toggleable(),
                TextColumn::make('products_count')->label('Sản phẩm')->counts('products')->sortable()->alignEnd(),
                Columns::toggle('is_active', 'Hiển thị'),
                TextColumn::make('sort_order')->label('Thứ tự')->sortable()->alignEnd(),
                Columns::updatedAt(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Hiển thị'),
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
