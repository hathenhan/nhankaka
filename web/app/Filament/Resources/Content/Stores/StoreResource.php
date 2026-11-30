<?php

namespace App\Filament\Resources\Content\Stores;

use App\Enums\Region;
use App\Enums\StoreType;
use App\Filament\Resources\Content\Stores\Pages\ManageStores;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Store;
use App\Providers\Filament\AdminPanelProvider;
use App\Support\Provinces;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Showrooms and dealers shown on /cua-hang.
 */
class StoreResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Store::class;

    protected static ?string $slug = 'stores';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CONTENT;

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'cửa hàng';

    protected static ?string $pluralModelLabel = 'cửa hàng';

    protected static ?string $navigationLabel = 'Cửa hàng';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::name(label: 'Tên cửa hàng'),
            Fields::slug()->unique(ignoreRecord: true),
            Select::make('type')->label('Loại')->options(StoreType::class)->required()->native(false),
            Select::make('province_code')
                ->label('Tỉnh / thành phố')
                ->options(Provinces::groupedOptions())
                ->searchable()
                ->native(false)
                ->live()
                ->afterStateUpdated(static function (?string $state, Set $set): void {
                    if (filled($state) && Provinces::exists($state)) {
                        $set('region', Provinces::region($state)?->value);
                    }
                }),
            Select::make('region')->label('Miền')->options(Region::class)->required()->native(false),
            TextInput::make('phone')->label('Điện thoại')->tel()->maxLength(50),
            TextInput::make('address')->label('Địa chỉ')->required()->maxLength(500)->columnSpanFull(),
            TextInput::make('opening_hours')->label('Giờ mở cửa')->placeholder('08:00 – 21:00, cả tuần')->maxLength(255)->columnSpanFull(),
            TextInput::make('latitude')->label('Vĩ độ (latitude)')->numeric()->minValue(-90)->maxValue(90)->placeholder('20.9871')->requiredWith('longitude'),
            TextInput::make('longitude')->label('Kinh độ (longitude)')->numeric()->minValue(-180)->maxValue(180)->placeholder('105.8412')->requiredWith('latitude')
                ->helperText('Lấy toạ độ bằng cách nhấn chuột phải vào địa điểm trên Google Maps.'),
            TextInput::make('map_url')->label('Liên kết Google Maps')->url()->maxLength(1000)->columnSpanFull(),
            Fields::image('image_path', 'Ảnh cửa hàng', 'stores')->columnSpanFull(),
            Textarea::make('description')->label('Giới thiệu')->rows(4)->maxLength(5000)->columnSpanFull(),
            TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->label('Đang hiển thị')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Tên')->searchable()->sortable()->description(static fn (Store $record): string => $record->address),
                TextColumn::make('type')->label('Loại')->badge(),
                TextColumn::make('region')->label('Miền')->badge()->color('gray'),
                TextColumn::make('province_code')->label('Tỉnh / thành')->formatStateUsing(static fn (?string $state): string => $state ? (Provinces::name($state) ?? $state) : '—')->toggleable(),
                TextColumn::make('phone')->label('Điện thoại')->placeholder('—')->toggleable(),
                Columns::toggle('is_active', 'Hiển thị'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Loại')->options(StoreType::class),
                SelectFilter::make('region')->label('Miền')->options(Region::class),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStores::route('/')];
    }
}
