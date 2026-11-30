<?php

namespace App\Filament\Resources\Sales\QuoteRequests;

use App\Enums\QuoteNeed;
use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Sales\QuoteRequests\Pages\ManageQuoteRequests;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\QuoteRequest;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Money;
use App\Support\Provinces;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * B2B quote requests (forklifts, batteries, ice machines, bulk): a small sales pipeline.
 */
class QuoteRequestResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = QuoteRequest::class;

    protected static ?string $slug = 'quote-requests';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SALES;

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'yêu cầu báo giá';

    protected static ?string $pluralModelLabel = 'yêu cầu báo giá';

    protected static ?string $navigationLabel = 'Yêu cầu báo giá';

    protected static ?string $recordTitleAttribute = 'code';

    /**
     * Staff who can take a quote.
     *
     * @return array<int, string>
     */
    public static function assignees(): array
    {
        return User::query()->active()->whereIn('role', [UserRole::Admin->value, UserRole::Manager->value, UserRole::Sales->value])->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('status')->label('Trạng thái')->options(QuoteStatus::class)->required()->native(false),
            Select::make('assigned_user_id')->label('Người phụ trách')->options(static fn (): array => self::assignees())->searchable()->native(false)->placeholder('Chưa giao'),
            Fields::money('quoted_amount', 'Giá đã báo')
                ->requiredIf('status', [QuoteStatus::Quoted->value, QuoteStatus::Won->value])
                ->helperText('Bắt buộc khi trạng thái là "Đã báo giá" hoặc "Thành công".'),
            Textarea::make('internal_note')->label('Ghi chú nội bộ')->rows(4)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Yêu cầu')->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('code')->label('Mã')->copyable()->fontFamily('mono')->weight('bold'),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('need')->label('Nhu cầu')->badge()->color('gray'),
                TextEntry::make('product.name')->label('Sản phẩm')->placeholder('—')->url(static fn (QuoteRequest $record): ?string => $record->product_id !== null && ProductResource::canViewAny() ? ProductResource::getUrl('view', ['record' => $record->product_id]) : null),
                TextEntry::make('quantity')->label('Số lượng'),
                TextEntry::make('rental_duration')->label('Thời gian thuê')->placeholder('—'),
                TextEntry::make('quoted_amount')->label('Giá đã báo')->formatStateUsing(static fn (int $state): string => Money::format($state))->placeholder('Chưa báo'),
                TextEntry::make('assignedUser.name')->label('Phụ trách')->placeholder('Chưa giao'),
                TextEntry::make('created_at')->label('Gửi lúc')->dateTime('d/m/Y H:i'),
                TextEntry::make('message')->label('Nội dung khách gửi')->placeholder('—')->columnSpanFull(),
                TextEntry::make('internal_note')->label('Ghi chú nội bộ')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Khách hàng')->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('customer_name')->label('Họ tên')->weight('bold'),
                TextEntry::make('phone')->label('Điện thoại')->copyable()->url(static fn (QuoteRequest $record): string => 'tel:'.$record->phone),
                TextEntry::make('email')->label('Email')->placeholder('—')->copyable(),
                TextEntry::make('company_name')->label('Công ty')->placeholder('—'),
                TextEntry::make('tax_code')->label('Mã số thuế')->placeholder('—'),
                TextEntry::make('province_code')->label('Tỉnh / thành')->formatStateUsing(static fn (?string $state): string => $state ? Provinces::name($state) : '—'),
            ]),
            Section::make('Nguồn & CRM')->collapsible()->collapsed()->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('utm_source')->label('utm_source')->placeholder('—'),
                TextEntry::make('utm_medium')->label('utm_medium')->placeholder('—'),
                TextEntry::make('utm_campaign')->label('utm_campaign')->placeholder('—'),
                TextEntry::make('landing_page')->label('Trang đích')->placeholder('—')->columnSpanFull(),
                TextEntry::make('crm_status')->label('CRM')->columnSpanFull()->state(static fn (QuoteRequest $record): string => match (true) {
                    $record->crm_synced_at !== null => 'Đã đồng bộ '.$record->crm_synced_at->format('d/m/Y H:i'),
                    $record->crm_sync_error !== null => 'Lỗi: '.$record->crm_sync_error,
                    default => 'Chưa đồng bộ',
                }),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['product:id,name', 'assignedUser:id,name']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Mã')->searchable()->weight('bold')->fontFamily('mono'),
                TextColumn::make('customer_name')->label('Khách hàng')->searchable(['customer_name', 'phone', 'company_name'])
                    ->description(static fn (QuoteRequest $record): string => $record->phone.($record->company_name ? ' · '.$record->company_name : '')),
                TextColumn::make('need')->label('Nhu cầu')->badge()->color('gray'),
                TextColumn::make('product.name')->label('Sản phẩm')->limit(36)->placeholder('—')->description(static fn (QuoteRequest $record): string => 'SL: '.$record->quantity),
                TextColumn::make('quoted_amount')->label('Giá đã báo')->formatStateUsing(static fn (?int $state): string => $state === null ? '—' : Money::format($state))->alignEnd()->sortable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('assignedUser.name')->label('Phụ trách')->placeholder('Chưa giao')->toggleable(),
                TextColumn::make('created_at')->label('Gửi lúc')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('need')->label('Nhu cầu')->options(QuoteNeed::class),
                SelectFilter::make('assigned_user_id')->label('Phụ trách')->options(static fn (): array => self::assignees()),
            ])
            ->recordActions([
                ViewAction::make()->label('Xem'),
                EditAction::make()->label('Xử lý')->modalHeading('Xử lý yêu cầu báo giá'),
                ActionGroup::make([
                    self::moveAction(QuoteStatus::Contacted, 'Đã liên hệ', Heroicon::OutlinedPhone, [QuoteStatus::New]),
                    self::moveAction(QuoteStatus::Won, 'Thành công', Heroicon::OutlinedCheckBadge, [QuoteStatus::New, QuoteStatus::Contacted, QuoteStatus::Quoted]),
                    self::moveAction(QuoteStatus::Lost, 'Không thành công', Heroicon::OutlinedXCircle, [QuoteStatus::New, QuoteStatus::Contacted, QuoteStatus::Quoted]),
                    self::assignToMeAction(),
                ]),
            ]);
    }

    /**
     * @param  list<QuoteStatus>  $from
     */
    private static function moveAction(QuoteStatus $to, string $label, Heroicon $icon, array $from): Action
    {
        return Action::make('mark'.ucfirst($to->value))
            ->label($label)
            ->icon($icon)
            ->authorize('update')
            ->visible(static fn (QuoteRequest $record): bool => in_array($record->status, $from, true))
            ->requiresConfirmation()
            ->action(static fn (QuoteRequest $record) => $record->update(['status' => $to]));
    }

    private static function assignToMeAction(): Action
    {
        return Action::make('assignToMe')
            ->label('Nhận xử lý')
            ->icon(Heroicon::OutlinedUserPlus)
            ->authorize('update')
            ->visible(static fn (QuoteRequest $record): bool => $record->assigned_user_id !== auth()->id())
            ->action(static fn (QuoteRequest $record) => $record->update(['assigned_user_id' => auth()->id()]));
    }

    public static function getNavigationBadge(): ?string
    {
        $count = QuoteRequest::query()->where('status', QuoteStatus::New->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageQuoteRequests::route('/'),
        ];
    }
}
