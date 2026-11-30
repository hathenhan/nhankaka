<?php

namespace App\Filament\Resources\Sales\RentalContracts;

use App\Enums\DepositStatus;
use App\Enums\RentalContractStatus;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Resources\Sales\RentalContracts\Pages\ManageRentalContracts;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\RentalContract;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Money;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

class RentalContractResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = RentalContract::class;

    protected static ?string $slug = 'rental-contracts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SALES;

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'hợp đồng thuê';

    protected static ?string $pluralModelLabel = 'hợp đồng thuê';

    protected static ?string $navigationLabel = 'Hợp đồng thuê';

    protected static ?string $recordTitleAttribute = 'code';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Hợp đồng')->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('code')->label('Mã hợp đồng')->copyable()->fontFamily('mono')->weight('bold'),
                TextEntry::make('order.code')->label('Đơn hàng')->url(static fn (RentalContract $record): string => OrderResource::getUrl('view', ['record' => $record->order_id])),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('product.name')->label('Thiết bị')->placeholder('Sản phẩm đã xoá'),
                TextEntry::make('quantity')->label('Số lượng'),
                TextEntry::make('price_per_unit')->label('Giá thuê')->formatStateUsing(static fn (int $state, RentalContract $record): string => Money::format($state).' / '.$record->unit->label()),
                TextEntry::make('start_date')->label('Bắt đầu')->date('d/m/Y'),
                TextEntry::make('end_date')->label('Kết thúc')->date('d/m/Y'),
                TextEntry::make('next_billing_date')->label('Kỳ thu tiếp theo')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('deposit_amount')->label('Tiền cọc')->formatStateUsing(static fn (int $state): string => Money::format($state)),
                TextEntry::make('deposit_status')->label('Tình trạng cọc')->badge(),
                TextEntry::make('returned_at')->label('Ngày trả')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('customer.name')->label('Khách hàng')->placeholder('Khách vãng lai'),
                TextEntry::make('note')->label('Ghi chú / lịch sử')->placeholder('—')->columnSpanFull()->extraAttributes(['style' => 'white-space:pre-line']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['order:id,code,customer_name,customer_phone', 'product:id,name']))
            ->defaultSort('end_date')
            ->columns([
                TextColumn::make('code')->label('Mã HĐ')->searchable()->weight('bold')->fontFamily('mono'),
                TextColumn::make('order.customer_name')->label('Khách hàng')->description(static fn (RentalContract $record): ?string => $record->order?->customer_phone)->searchable(['customer_name', 'customer_phone']),
                TextColumn::make('product.name')->label('Thiết bị')->limit(40)->placeholder('—'),
                TextColumn::make('start_date')->label('Bắt đầu')->date('d/m/Y')->sortable(),
                TextColumn::make('end_date')
                    ->label('Kết thúc')
                    ->date('d/m/Y')
                    ->sortable()
                    ->description(static fn (RentalContract $record): ?string => match (true) {
                        RentalContractOperations::isOverdue($record) => 'Quá hạn '.$record->end_date->diffInDays(today()).' ngày',
                        RentalContractOperations::isDueSoon($record) => 'Còn '.today()->diffInDays($record->end_date).' ngày',
                        default => null,
                    })
                    ->color(static fn (RentalContract $record): ?string => match (true) {
                        RentalContractOperations::isOverdue($record) => 'danger',
                        RentalContractOperations::isDueSoon($record) => 'warning',
                        default => null,
                    }),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('overdue')
                    ->label('Hạn')
                    ->badge()
                    ->state(static fn (RentalContract $record): ?string => RentalContractOperations::isOverdue($record) ? 'Quá hạn' : null)
                    ->color('danger'),
                TextColumn::make('deposit_status')->label('Cọc')->badge()->description(static fn (RentalContract $record): ?string => $record->deposit_amount > 0 ? Money::format($record->deposit_amount) : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(RentalContractStatus::class),
                SelectFilter::make('deposit_status')->label('Tiền cọc')->options(DepositStatus::class),
                Filter::make('due_soon')
                    ->label('Sắp hết hạn (7 ngày)')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->ongoing()->whereBetween('end_date', [today()->toDateString(), today()->addDays(7)->toDateString()])),
                Filter::make('overdue')
                    ->label('Quá hạn')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->ongoing()->where('end_date', '<', today()->toDateString())),
            ])
            ->recordActions([
                ViewAction::make()->label('Xem'),
                ActionGroup::make([
                    self::activateAction(),
                    self::extendAction(),
                    self::returnAction(),
                    self::refundDepositAction(),
                    self::forfeitDepositAction(),
                ]),
            ]);
    }

    private static function activateAction(): Action
    {
        return Action::make('activate')
            ->label('Kích hoạt (bàn giao)')
            ->icon(Heroicon::OutlinedPlay)
            ->color('success')
            ->authorize('update')
            ->visible(static fn (RentalContract $record): bool => $record->status === RentalContractStatus::Pending)
            ->requiresConfirmation()
            ->modalHeading('Kích hoạt hợp đồng thuê')
            ->modalDescription('Xác nhận đã bàn giao thiết bị cho khách.')
            ->fillForm(static fn (RentalContract $record): array => ['deposit_received' => $record->deposit_amount > 0])
            ->schema([Toggle::make('deposit_received')->label('Đã nhận tiền cọc')->visible(static fn (RentalContract $record): bool => $record->deposit_amount > 0)])
            ->action(static fn (RentalContract $record, array $data) => self::run(static fn () => RentalContractOperations::activate($record, (bool) ($data['deposit_received'] ?? false)), 'Đã kích hoạt hợp đồng'));
    }

    private static function extendAction(): Action
    {
        return Action::make('extend')
            ->label('Gia hạn')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->authorize('update')
            ->visible(static fn (RentalContract $record): bool => $record->isOngoing())
            ->requiresConfirmation()
            ->modalHeading('Gia hạn hợp đồng')
            ->fillForm(static fn (RentalContract $record): array => ['end_date' => $record->end_date->copy()->addMonth()->toDateString()])
            ->schema([
                DatePicker::make('end_date')->label('Ngày kết thúc mới')->required()->native(false)->displayFormat('d/m/Y')
                    ->minDate(static fn (RentalContract $record) => $record->end_date->copy()->addDay()),
                Textarea::make('note')->label('Ghi chú')->rows(2)->maxLength(500),
            ])
            ->action(static fn (RentalContract $record, array $data) => self::run(static fn () => RentalContractOperations::extend($record, Carbon::parse($data['end_date']), $data['note'] ?? null), 'Đã gia hạn hợp đồng'));
    }

    private static function returnAction(): Action
    {
        return Action::make('returned')
            ->label('Đã trả thiết bị')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->authorize('update')
            ->visible(static fn (RentalContract $record): bool => $record->isOngoing())
            ->requiresConfirmation()
            ->modalHeading('Khách đã trả thiết bị?')
            ->modalDescription('Hợp đồng sẽ kết thúc. Xử lý tiền cọc ở bước tiếp theo.')
            ->schema([Textarea::make('note')->label('Tình trạng thiết bị khi nhận lại')->rows(2)->maxLength(500)])
            ->action(static fn (RentalContract $record, array $data) => self::run(static fn () => RentalContractOperations::markReturned($record, $data['note'] ?? null), 'Đã ghi nhận trả thiết bị'));
    }

    private static function refundDepositAction(): Action
    {
        return Action::make('refundDeposit')
            ->label('Hoàn cọc')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->authorize('update')
            ->visible(static fn (RentalContract $record): bool => $record->deposit_status === DepositStatus::Held && ! $record->isOngoing() && $record->status !== RentalContractStatus::Pending)
            ->requiresConfirmation()
            ->modalHeading('Hoàn tiền cọc cho khách')
            ->modalDescription(static fn (RentalContract $record): string => 'Xác nhận đã hoàn '.Money::format($record->deposit_amount).' cho khách.')
            ->schema([Textarea::make('note')->label('Ghi chú (hình thức hoàn, số chứng từ)')->rows(2)->maxLength(500)])
            ->action(static fn (RentalContract $record, array $data) => self::run(static fn () => RentalContractOperations::settleDeposit($record, true, $data['note'] ?? null), 'Đã hoàn cọc'));
    }

    private static function forfeitDepositAction(): Action
    {
        return Action::make('forfeitDeposit')
            ->label('Khấu trừ cọc')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->authorize('update')
            ->visible(static fn (RentalContract $record): bool => $record->deposit_status === DepositStatus::Held && ! $record->isOngoing() && $record->status !== RentalContractStatus::Pending)
            ->requiresConfirmation()
            ->modalHeading('Khấu trừ tiền cọc')
            ->modalDescription('Giữ lại tiền cọc (hỏng hóc, trả muộn…). Cần ghi rõ lý do.')
            ->schema([Textarea::make('note')->label('Lý do khấu trừ')->required()->rows(2)->maxLength(500)])
            ->action(static fn (RentalContract $record, array $data) => self::run(static fn () => RentalContractOperations::settleDeposit($record, false, $data['note'] ?? null), 'Đã khấu trừ cọc'));
    }

    private static function run(callable $change, string $success): void
    {
        try {
            $change();
            Notification::make()->title($success)->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title('Không thực hiện được')->body($e->getMessage())->danger()->send();
        }
    }

    public static function getNavigationBadge(): ?string
    {
        $count = RentalContract::query()->ongoing()->where('end_date', '<=', today()->addDays(7)->toDateString())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRentalContracts::route('/'),
        ];
    }
}
