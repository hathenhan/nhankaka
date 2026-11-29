<?php

namespace App\Filament\Resources\FlashSales\RelationManagers;

use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Products of a flash sale: one row per product, sale price strictly below the
 * product's regular price (a product with "price on request" cannot take part).
 */
class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Sản phẩm trong chương trình';

    protected static ?string $modelLabel = 'sản phẩm';

    protected static ?string $pluralModelLabel = 'sản phẩm';

    public function form(Schema $schema): Schema
    {
        $flashSaleId = (int) $this->getOwnerRecord()->getKey();

        return $schema->columns(2)->components([
            Select::make('product_id')
                ->label('Sản phẩm')
                ->relationship(
                    'product',
                    'name',
                    // A product appears once per sale (unique index flash_sale_id + product_id).
                    static fn (Builder $query, ?Model $record): Builder => $query
                        ->where('price_on_request', false)
                        ->whereNotIn('id', FlashSaleItem::query()
                            ->where('flash_sale_id', $flashSaleId)
                            ->when($record instanceof FlashSaleItem, static fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                            ->select('product_id')),
                )
                ->getOptionLabelFromRecordUsing(static fn (Product $record): string => $record->name.' — '.Money::format($record->price))
                ->searchable(['name', 'sku'])
                ->required()
                ->live()
                ->columnSpanFull(),
            Fields::money('sale_price', 'Giá flash sale')
                ->required()
                ->minValue(1)
                ->helperText(static function (Get $get): ?string {
                    $product = self::product($get('product_id'));

                    return $product === null ? null : 'Giá bán hiện tại: '.Money::format($product->price);
                })
                ->rule(static fn (Get $get) => static function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $product = self::product($get('product_id'));

                    if ($product === null) {
                        return;
                    }

                    if ($product->price_on_request || $product->price <= 0) {
                        $fail('Sản phẩm "giá liên hệ" không thể tham gia flash sale.');

                        return;
                    }

                    if ((int) $value >= $product->price) {
                        $fail('Giá flash sale phải thấp hơn giá bán '.Money::format($product->price).'.');
                    }
                }),
            TextInput::make('quantity_limit')
                ->label('Giới hạn số lượng')
                ->helperText('Để trống: không giới hạn.')
                ->integer()
                ->minValue(1)
                ->maxValue(4_294_967_295),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('product.name')
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('product'))
            ->defaultSort('id')
            ->columns([
                TextColumn::make('product.name')->label('Sản phẩm')->searchable()->sortable()->wrap(),
                Columns::money('product.price', 'Giá bán'),
                Columns::money('sale_price', 'Giá flash sale'),
                TextColumn::make('discount')
                    ->label('Giảm')
                    ->state(static fn (FlashSaleItem $record): string => $record->product->price > 0
                        ? '-'.(int) round(100 - $record->sale_price * 100 / $record->product->price).'%'
                        : '')
                    ->alignEnd(),
                TextColumn::make('quantity_limit')->label('Giới hạn')->placeholder('Không giới hạn')->numeric()->alignEnd(),
                TextColumn::make('sold_count')->label('Đã bán')->numeric()->sortable()->alignEnd(),
            ])
            ->headerActions([
                CreateAction::make(),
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

    private static function product(mixed $id): ?Product
    {
        return is_numeric($id) ? Product::query()->find((int) $id, ['id', 'name', 'price', 'price_on_request']) : null;
    }
}
