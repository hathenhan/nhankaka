<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Enums\NavGroup;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Columns;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->withCount(['products', 'children']))
            // Tree order: every root followed by its children.
            ->defaultSort(static fn (Builder $query): Builder => $query
                ->orderByRaw('COALESCE(parent_id, id)')
                ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
                ->orderBy('sort_order')
                ->orderBy('name'))
            ->paginated([50, 100])
            ->columns([
                Columns::image('image_path', 'Ảnh'),
                TextColumn::make('name')
                    ->label('Danh mục')
                    ->formatStateUsing(static fn (Category $record): string => ($record->parent_id === null ? '' : CategoryOptions::CHILD_PREFIX).$record->name)
                    ->weight(static fn (Category $record): string => $record->parent_id === null ? 'bold' : 'normal')
                    ->description(static fn (Category $record): string => $record->url)
                    ->searchable(['name', 'slug'])
                    ->sortable(),
                TextColumn::make('parent.name')->label('Danh mục cha')->placeholder('— (gốc)')->sortable()->toggleable(),
                TextColumn::make('nav_group')->label('Ngành hàng')->badge()->sortable()->toggleable(),
                TextColumn::make('rental_slug')->label('Trang thuê')->placeholder('—')->toggleable(),
                TextColumn::make('products_count')->label('Sản phẩm')->sortable()->alignEnd(),
                Columns::toggle('is_active', 'Hiển thị'),
                Columns::toggle('show_in_menu', 'Trên menu'),
                TextColumn::make('sort_order')->label('Thứ tự')->sortable()->alignEnd(),
                Columns::updatedAt()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('nav_group')->label('Ngành hàng')->options(NavGroup::class),
                SelectFilter::make('parent_id')->label('Danh mục cha')->options(static fn (): array => CategoryOptions::roots()),
                TernaryFilter::make('roots')
                    ->label('Cấp danh mục')
                    ->placeholder('Tất cả')
                    ->trueLabel('Chỉ danh mục gốc')
                    ->falseLabel('Chỉ danh mục con')
                    ->queries(
                        true: static fn (Builder $query): Builder => $query->whereNull('parent_id'),
                        false: static fn (Builder $query): Builder => $query->whereNotNull('parent_id'),
                    ),
                TernaryFilter::make('rental')
                    ->label('Có trang thuê')
                    ->queries(
                        true: static fn (Builder $query): Builder => $query->whereNotNull('rental_slug'),
                        false: static fn (Builder $query): Builder => $query->whereNull('rental_slug'),
                    ),
                TernaryFilter::make('is_active')->label('Hiển thị'),
                TernaryFilter::make('is_featured')->label('Nổi bật trên trang chủ'),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('viewOnSite')
                        ->label('Xem trên web')
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(static fn (Category $record): string => url($record->url), shouldOpenInNewTab: true),
                    self::guardDelete(DeleteAction::make()),
                ]),
            ]);
    }

    /**
     * Products are tied to their category (foreign key: restrict) and children would
     * become roots, so a category can only be deleted once it is empty.
     */
    public static function guardDelete(DeleteAction $action): DeleteAction
    {
        return $action
            ->disabled(static fn (Category $record): bool => self::isInUse($record))
            ->tooltip(static fn (Category $record): ?string => self::isInUse($record)
                ? 'Chuyển hết sản phẩm và danh mục con sang nơi khác trước khi xoá.'
                : null);
    }

    private static function isInUse(Category $record): bool
    {
        $attributes = $record->getAttributes();

        if (array_key_exists('products_count', $attributes) && array_key_exists('children_count', $attributes)) {
            return ($attributes['products_count'] + $attributes['children_count']) > 0;
        }

        return $record->products()->exists() || $record->children()->exists();
    }
}
