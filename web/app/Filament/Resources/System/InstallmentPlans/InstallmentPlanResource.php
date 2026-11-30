<?php

namespace App\Filament\Resources\System\InstallmentPlans;

use App\Enums\InstallmentType;
use App\Filament\Resources\System\InstallmentPlans\Pages\ManageInstallmentPlans;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\InstallmentPlan;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Conversion table of the instalment calculator (/tra-gop/{product}).
 */
class InstallmentPlanResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = InstallmentPlan::class;

    protected static ?string $slug = 'installment-plans';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_SYSTEM;

    protected static ?int $navigationSort = 70;

    protected static ?string $modelLabel = 'gói trả góp';

    protected static ?string $pluralModelLabel = 'gói trả góp';

    protected static ?string $navigationLabel = 'Gói trả góp';

    protected static ?string $recordTitleAttribute = 'provider';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('provider')->label('Đơn vị cung cấp')->placeholder('Thẻ tín dụng VPBank, HD SAISON…')->required()->maxLength(255),
            Select::make('type')->label('Hình thức')->options(InstallmentType::class)->required()->native(false),
            TextInput::make('tenor_months')->label('Kỳ hạn (tháng)')->integer()->required()->minValue(1)->maxValue(60)->suffix('tháng'),
            TextInput::make('interest_rate_percent')->label('Lãi suất (%/tháng, phẳng)')->numeric()->required()->minValue(0)->maxValue(100)->default(0)->suffix('%')->helperText('0 = trả góp 0%.'),
            TextInput::make('fee_percent')->label('Phí chuyển đổi (% số tiền trả góp)')->numeric()->required()->minValue(0)->maxValue(100)->default(0)->suffix('%'),
            TextInput::make('min_down_payment_percent')->label('Trả trước tối thiểu (%)')->integer()->required()->minValue(0)->maxValue(100)->default(0)->suffix('%'),
            Fields::money('min_amount', 'Giá trị đơn tối thiểu')->required()->default(0),
            Fields::money('max_amount', 'Giá trị đơn tối đa')->gte('min_amount')->helperText('Để trống: không giới hạn.'),
            TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->label('Đang áp dụng')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('provider')->label('Đơn vị')->searchable()->sortable(),
                TextColumn::make('type')->label('Hình thức')->badge(),
                TextColumn::make('tenor_months')->label('Kỳ hạn')->formatStateUsing(static fn (int $state): string => $state.' tháng')->sortable(),
                TextColumn::make('interest_rate_percent')->label('Lãi suất')->formatStateUsing(static fn (float $state): string => rtrim(rtrim(number_format($state, 2, ',', '.'), '0'), ',').'%/tháng')->alignEnd(),
                TextColumn::make('fee_percent')->label('Phí chuyển đổi')->formatStateUsing(static fn (float $state): string => rtrim(rtrim(number_format($state, 2, ',', '.'), '0'), ',').'%')->alignEnd(),
                TextColumn::make('min_down_payment_percent')->label('Trả trước')->formatStateUsing(static fn (int $state): string => $state.'%')->alignEnd(),
                TextColumn::make('min_amount')->label('Đơn từ')->formatStateUsing(static fn (int $state, InstallmentPlan $record): string => Money::format($state).($record->max_amount !== null ? ' – '.Money::format($record->max_amount) : '')),
                Columns::toggle('is_active', 'Áp dụng'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Hình thức')->options(InstallmentType::class),
                TernaryFilter::make('is_active')->label('Đang áp dụng'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageInstallmentPlans::route('/')];
    }
}
