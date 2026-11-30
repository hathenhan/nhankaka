<?php

namespace App\Filament\Resources\Sales\Customers;

use App\Filament\Resources\Sales\Customers\Pages\ListCustomers;
use App\Filament\Resources\Sales\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Sales\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Customer;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Storefront customers. Read-only here apart from (de)activation; the password is never shown.
 */
class CustomerResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Customer::class;

    protected static ?string $slug = 'customers';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SALES;

    protected static ?int $navigationSort = 60;

    protected static ?string $modelLabel = 'khách hàng';

    protected static ?string $pluralModelLabel = 'khách hàng';

    protected static ?string $navigationLabel = 'Khách hàng';

    protected static ?string $recordTitleAttribute = 'name';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Thông tin tài khoản')->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('name')->label('Họ tên')->weight('bold'),
                TextEntry::make('phone')->label('Điện thoại')->placeholder('—')->copyable(),
                TextEntry::make('email')->label('Email')->placeholder('—')->copyable(),
                TextEntry::make('company_name')->label('Công ty')->placeholder('—'),
                TextEntry::make('tax_code')->label('Mã số thuế')->placeholder('—'),
                TextEntry::make('is_active')->label('Trạng thái')->badge()
                    ->formatStateUsing(static fn (bool $state): string => $state ? 'Đang hoạt động' : 'Đã khoá')
                    ->color(static fn (bool $state): string => $state ? 'success' : 'danger'),
                TextEntry::make('created_at')->label('Đăng ký')->dateTime('d/m/Y H:i'),
                TextEntry::make('last_login_at')->label('Đăng nhập gần nhất')->dateTime('d/m/Y H:i')->placeholder('Chưa từng'),
                TextEntry::make('lifetime')
                    ->label('Tổng đã thanh toán')
                    ->state(static fn (Customer $record): string => Money::format((int) $record->orders()->sum('paid_total'))),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->withCount('orders'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Họ tên')->searchable()->sortable()->weight('bold'),
                TextColumn::make('phone')->label('Điện thoại')->searchable()->copyable()->placeholder('—'),
                TextColumn::make('email')->label('Email')->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('company_name')->label('Công ty')->searchable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('orders_count')->label('Đơn hàng')->sortable()->alignEnd(),
                IconColumn::make('is_active')->label('Hoạt động')->boolean(),
                TextColumn::make('last_login_at')->label('Đăng nhập gần nhất')->dateTime('d/m/Y H:i')->placeholder('Chưa từng')->sortable()->toggleable(),
                TextColumn::make('created_at')->label('Đăng ký')->dateTime('d/m/Y')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Hoạt động'),
            ])
            ->recordActions([
                ViewAction::make()->label('Xem'),
                self::toggleActiveAction(),
            ]);
    }

    /**
     * Lock or unlock a storefront account (an inactive customer cannot log in).
     */
    public static function toggleActiveAction(): Action
    {
        return Action::make('toggleActive')
            ->label(static fn (Customer $record): string => $record->is_active ? 'Khoá tài khoản' : 'Mở khoá')
            ->icon(static fn (Customer $record): Heroicon => $record->is_active ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedLockOpen)
            ->color(static fn (Customer $record): string => $record->is_active ? 'danger' : 'success')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalDescription(static fn (Customer $record): string => $record->is_active
                ? 'Khách sẽ không đăng nhập được nữa. Đơn hàng cũ vẫn được giữ nguyên.'
                : 'Khách sẽ đăng nhập lại được.')
            ->action(static function (Customer $record): void {
                $record->update(['is_active' => ! $record->is_active]);
            });
    }

    public static function getRelations(): array
    {
        return [OrdersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
