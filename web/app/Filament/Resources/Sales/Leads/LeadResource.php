<?php

namespace App\Filament\Resources\Sales\Leads;

use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Sales\Leads\Pages\ManageLeads;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Lead;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Leads: callback requests, consultations, contact forms, instalment and showroom requests.
 */
class LeadResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Lead::class;

    protected static ?string $slug = 'leads';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoneArrowDownLeft;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SALES;

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'khách tiềm năng';

    protected static ?string $pluralModelLabel = 'khách tiềm năng';

    protected static ?string $navigationLabel = 'Khách tiềm năng';

    protected static ?string $recordTitleAttribute = 'phone';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Khách tiềm năng')->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('name')->label('Họ tên')->placeholder('Không để tên')->weight('bold'),
                TextEntry::make('phone')->label('Điện thoại')->copyable()->url(static fn (Lead $record): string => 'tel:'.$record->phone),
                TextEntry::make('email')->label('Email')->placeholder('—')->copyable(),
                TextEntry::make('type')->label('Loại')->badge()->color('gray'),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('created_at')->label('Gửi lúc')->dateTime('d/m/Y H:i'),
                TextEntry::make('product.name')->label('Sản phẩm quan tâm')->placeholder('—')->url(static fn (Lead $record): ?string => self::productUrl($record)),
                TextEntry::make('page_url')->label('Trang gửi')->placeholder('—')->columnSpan(['md' => 2]),
                TextEntry::make('message')->label('Lời nhắn')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Nguồn & CRM')->collapsible()->collapsed()->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('source')->label('Kênh')->placeholder('—'),
                TextEntry::make('utm_source')->label('utm_source')->placeholder('—'),
                TextEntry::make('utm_campaign')->label('utm_campaign')->placeholder('—'),
                TextEntry::make('crm_status')->label('CRM')->columnSpanFull()->state(static fn (Lead $record): string => match (true) {
                    $record->crm_synced_at !== null => 'Đã đồng bộ '.$record->crm_synced_at->format('d/m/Y H:i'),
                    $record->crm_sync_error !== null => 'Lỗi: '.$record->crm_sync_error,
                    default => 'Chưa đồng bộ',
                }),
            ]),
        ]);
    }

    private static function productUrl(Lead $lead): ?string
    {
        return $lead->product_id !== null && ProductResource::canViewAny()
            ? ProductResource::getUrl('view', ['record' => $lead->product_id])
            : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('product:id,name'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Gửi lúc')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('name')->label('Khách hàng')->searchable(['name', 'phone', 'email'])->placeholder('Không để tên')
                    ->description(static fn (Lead $record): string => $record->phone),
                TextColumn::make('type')->label('Loại')->badge()->color('gray'),
                TextColumn::make('product.name')->label('Sản phẩm')->limit(36)->placeholder('—')
                    ->url(static fn (Lead $record): ?string => self::productUrl($record)),
                TextColumn::make('message')->label('Lời nhắn')->limit(60)->placeholder('—')->toggleable(),
                TextColumn::make('utm_source')->label('Nguồn')->placeholder('Trực tiếp')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Loại')->options(LeadType::class),
                SelectFilter::make('status')->label('Trạng thái')->options(LeadStatus::class),
                Filter::make('open')
                    ->label('Cần xử lý (mới)')
                    ->toggle()
                    ->query(static fn (Builder $query): Builder => $query->where('status', LeadStatus::New->value)),
            ])
            ->recordActions([
                ViewAction::make()->label('Xem'),
                ActionGroup::make([
                    self::moveAction(LeadStatus::Contacted, 'Đã liên hệ', Heroicon::OutlinedPhone, [LeadStatus::New]),
                    self::moveAction(LeadStatus::Converted, 'Đã chốt đơn', Heroicon::OutlinedCheckBadge, [LeadStatus::New, LeadStatus::Contacted]),
                    self::moveAction(LeadStatus::Invalid, 'Không hợp lệ / spam', Heroicon::OutlinedNoSymbol, [LeadStatus::New, LeadStatus::Contacted]),
                ]),
            ]);
    }

    /**
     * @param  list<LeadStatus>  $from
     */
    private static function moveAction(LeadStatus $to, string $label, Heroicon $icon, array $from): Action
    {
        return Action::make('mark'.Str::studly($to->value))
            ->label($label)
            ->icon($icon)
            ->authorize('update')
            ->visible(static fn (Lead $record): bool => in_array($record->status, $from, true))
            ->action(static fn (Lead $record) => $record->update(['status' => $to]));
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Lead::query()->where('status', LeadStatus::New->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLeads::route('/'),
        ];
    }
}
