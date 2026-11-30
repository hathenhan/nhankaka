<?php

namespace App\Filament\Resources\Sales\Payments;

use App\Enums\PaymentTxnStatus;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Resources\Sales\Payments\Pages\ListPayments;
use App\Filament\Resources\Sales\Payments\Pages\ViewPayment;
use App\Filament\Support\Columns;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Payment;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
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
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Payment ledger: read-only list and a detail page with the raw gateway payloads.
 */
class PaymentResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Payment::class;

    protected static ?string $slug = 'payments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SALES;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'giao dịch';

    protected static ?string $pluralModelLabel = 'thanh toán';

    protected static ?string $navigationLabel = 'Thanh toán';

    protected static ?string $recordTitleAttribute = 'txn_ref';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Giao dịch')->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('txn_ref')->label('Mã tham chiếu')->copyable()->fontFamily('mono'),
                TextEntry::make('gateway_txn_id')->label('Mã giao dịch của cổng')->placeholder('—')->copyable()->fontFamily('mono'),
                TextEntry::make('order.code')->label('Đơn hàng')->url(static fn (Payment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id])),
                TextEntry::make('gateway')->label('Cổng / hình thức')->formatStateUsing(static fn (string $state): string => OrderOperations::methodLabel($state)),
                TextEntry::make('purpose')->label('Mục đích')->badge()->color('gray'),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('amount')->label('Số tiền')->formatStateUsing(static fn (int $state): string => Money::format($state))->weight('bold'),
                TextEntry::make('paid_at')->label('Thanh toán lúc')->dateTime('d/m/Y H:i:s')->placeholder('—'),
                TextEntry::make('expires_at')->label('Hết hạn lúc')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextEntry::make('bank_code')->label('Ngân hàng')->placeholder('—'),
                TextEntry::make('failure_reason')->label('Lý do thất bại')->placeholder('—')->columnSpan(['md' => 2])->color('danger'),
            ]),
            Section::make('Dữ liệu gửi đi (request)')->collapsible()->collapsed()->schema([self::payload('request_payload')]),
            Section::make('Phản hồi của cổng (response)')->collapsible()->collapsed()->schema([self::payload('response_payload')]),
            Section::make('Thông báo IPN / webhook')->collapsible()->collapsed()->schema([self::payload('ipn_payload')]),
        ]);
    }

    private static function payload(string $field): TextEntry
    {
        return TextEntry::make($field)
            ->hiddenLabel()
            ->placeholder('Không có dữ liệu.')
            ->html()
            ->formatStateUsing(static fn (mixed $state): HtmlString => new HtmlString(
                '<pre style="white-space:pre-wrap;word-break:break-all;font-size:12px;margin:0">'
                .e((string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre>',
            ));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('order:id,code'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Tạo lúc')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('txn_ref')->label('Mã tham chiếu')->searchable()->copyable()->fontFamily('mono'),
                TextColumn::make('order.code')->label('Đơn hàng')->searchable()->url(static fn (Payment $record): string => OrderResource::getUrl('view', ['record' => $record->order_id])),
                TextColumn::make('gateway')->label('Cổng')->badge()->color('gray')->formatStateUsing(static fn (string $state): string => OrderOperations::methodLabel($state)),
                TextColumn::make('purpose')->label('Mục đích')->badge()->color('gray')->toggleable(),
                Columns::money('amount', 'Số tiền'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('paid_at')->label('Thanh toán lúc')->dateTime('d/m/Y H:i')->placeholder('—')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(PaymentTxnStatus::class),
                SelectFilter::make('gateway')->label('Cổng')->options(static fn (): array => Payment::query()->distinct()->orderBy('gateway')->pluck('gateway')->mapWithKeys(static fn (string $code): array => [$code => OrderOperations::methodLabel($code)])->all()),
                Filter::make('created')
                    ->label('Ngày tạo')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label('Đến ngày')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, static fn (Builder $q, string $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
                        ->when($data['until'] ?? null, static fn (Builder $q, string $until) => $q->where('created_at', '<=', $until.' 23:59:59'))),
            ])
            ->recordActions([ViewAction::make()->label('Chi tiết')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
            'view' => ViewPayment::route('/{record}'),
        ];
    }
}
