<?php

namespace App\Filament\Resources\Sales\Orders;

use App\Filament\Resources\Sales\Orders\Pages\ListOrders;
use App\Filament\Resources\Sales\Orders\Pages\PrintOrder;
use App\Filament\Resources\Sales\Orders\Pages\ViewOrder;
use App\Filament\Resources\Sales\Orders\Schemas\OrderInfolist;
use App\Filament\Resources\Sales\Orders\Tables\OrdersTable;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Order;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Orders. Created by the storefront, worked here, never deleted (see OrderPolicy).
 */
class OrderResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Order::class;

    protected static ?string $slug = 'orders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SALES;

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'đơn hàng';

    protected static ?string $pluralModelLabel = 'đơn hàng';

    protected static ?string $navigationLabel = 'Đơn hàng';

    protected static ?string $recordTitleAttribute = 'code';

    /**
     * @var list<string>
     */
    protected static array $globallySearchableAttributes = ['code', 'customer_name', 'customer_phone'];

    public static function infolist(Schema $schema): Schema
    {
        return OrderInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Order $record */
        return [
            'Khách' => $record->customer_name.' · '.$record->customer_phone,
            'Trạng thái' => $record->status->label(),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Order::query()->where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
            'print' => PrintOrder::route('/{record}/print'),
        ];
    }
}
