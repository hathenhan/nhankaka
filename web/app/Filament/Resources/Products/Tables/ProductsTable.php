<?php

namespace App\Filament\Resources\Products\Tables;

use App\Enums\StockStatus;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Columns;
use App\Filament\Support\RoleAccess;
use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductsTable
{
    /**
     * Columns a copy must not inherit: identifiers, counters and derived values.
     */
    private const NOT_REPLICATED = [
        'id', 'created_at', 'updated_at', 'slug', 'sku', 'sold_count', 'view_count', 'rating_avg', 'rating_count', 'search_text',
        'published_at', 'source_url',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['primaryImage', 'brand']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Columns::image('primary_image', 'Ảnh')
                    ->getStateUsing(static fn (Product $record): string => url((string) $record->imageUrl(120))),
                TextColumn::make('name')
                    ->label('Tên sản phẩm')
                    ->description(static fn (Product $record): ?string => $record->sku)
                    ->searchable(['name', 'sku', 'model'])
                    ->sortable()
                    ->wrap(),
                TextColumn::make('category.name')->label('Danh mục')->sortable()->toggleable(),
                TextColumn::make('brand.name')->label('Thương hiệu')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('price')
                    ->label('Giá bán')
                    ->formatStateUsing(static fn (Product $record): string => $record->price_on_request ? 'Liên hệ' : Money::format($record->price))
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('stock_status')->label('Tình trạng')->badge()->sortable(),
                Columns::toggle('is_active', 'Hiển thị'),
                Columns::toggle('is_featured', 'Nổi bật'),
                TextColumn::make('sold_count')->label('Đã bán')->numeric()->sortable()->alignEnd(),
                Columns::updatedAt(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Danh mục')
                    ->options(static fn (): array => CategoryOptions::tree())
                    ->searchable()
                    ->query(static function (Builder $query, array $data): void {
                        $category = filled($data['value'] ?? null) ? Category::query()->find($data['value']) : null;

                        if ($category !== null) {
                            $query->whereIn('category_id', $category->descendantIds());
                        }
                    }),
                SelectFilter::make('brand_id')->label('Thương hiệu')->relationship('brand', 'name')->searchable()->preload(),
                SelectFilter::make('stock_status')->label('Tình trạng')->options(StockStatus::class),
                TernaryFilter::make('is_active')->label('Hiển thị'),
                TernaryFilter::make('is_featured')->label('Nổi bật'),
                TernaryFilter::make('is_hot_sale')->label('Hot sale'),
                TernaryFilter::make('allows_rental')->label('Cho thuê'),
                TernaryFilter::make('price_on_request')->label('Giá liên hệ'),
                TernaryFilter::make('is_demo')->label('Dữ liệu mẫu'),
            ])
            ->recordActions([
                // Sales (read-only) get the product sheet, editors the form.
                ViewAction::make()->hidden(static fn (Product $record): bool => RoleAccess::user()?->can('update', $record) ?? false),
                EditAction::make(),
                ActionGroup::make([
                    Action::make('viewOnSite')
                        ->label('Xem trên web')
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(static fn (Product $record): string => url($record->url), shouldOpenInNewTab: true),
                    ReplicateAction::make()
                        ->label('Nhân bản')
                        ->excludeAttributes(self::NOT_REPLICATED)
                        ->mutateRecordDataUsing(static function (array $data): array {
                            $data['name'] = $data['name'].' (bản sao)';
                            $data['is_active'] = false;

                            return $data;
                        })
                        ->afterReplicaSaved(static fn (Product $record, Product $replica) => self::copyChildren($record, $replica))
                        ->successNotificationTitle('Đã nhân bản sản phẩm (đang ẩn, hãy kiểm tra rồi bật hiển thị)'),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::flagBulkAction('show', 'Bật hiển thị', Heroicon::OutlinedEye, ['is_active' => true]),
                    self::flagBulkAction('hide', 'Ẩn sản phẩm', Heroicon::OutlinedEyeSlash, ['is_active' => false]),
                    self::flagBulkAction('feature', 'Đánh dấu nổi bật', Heroicon::OutlinedStar, ['is_featured' => true]),
                    self::flagBulkAction('unfeature', 'Bỏ nổi bật', Heroicon::OutlinedNoSymbol, ['is_featured' => false]),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * @param  array<string, bool>  $attributes
     */
    private static function flagBulkAction(string $name, string $label, Heroicon $icon, array $attributes): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->authorize('update')
            ->requiresConfirmation()
            ->deselectRecordsAfterCompletion()
            ->successNotificationTitle('Đã cập nhật các sản phẩm đã chọn')
            // Saved one by one so the model events (page-cache bump) run.
            ->action(static function (Collection $records, BulkAction $action) use ($attributes): void {
                $records->each(static fn (Product $product) => $product->update($attributes));
                $action->success();
            });
    }

    /**
     * Copy what belongs to the product: images, variants (without SKU), specs, FAQs,
     * rental plans and the category / filter / compatibility links.
     */
    private static function copyChildren(Product $source, Product $replica): void
    {
        foreach (['images', 'variants', 'specs', 'faqs', 'rentalPlans'] as $relation) {
            foreach ($source->{$relation}()->get() as $child) {
                $copy = $child->replicate();

                if ($relation === 'variants') {
                    $copy->sku = null;
                }

                $replica->{$relation}()->save($copy);
            }
        }

        $replica->extraCategories()->sync($source->extraCategories()->allRelatedIds()->all());
        $replica->filterOptions()->sync($source->filterOptions()->allRelatedIds()->all());
        $replica->compatibleProducts()->sync($source->compatibleProducts()->allRelatedIds()->all());
    }
}
