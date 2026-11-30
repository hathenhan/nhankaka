<?php

namespace App\Filament\Resources\Content\Banners;

use App\Enums\BannerPlacement;
use App\Filament\Resources\Content\Banners\Pages\ManageBanners;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Banner;
use App\Models\Category;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class BannerResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Banner::class;

    protected static ?string $slug = 'banners';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CONTENT;

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'banner';

    protected static ?string $pluralModelLabel = 'banner';

    protected static ?string $navigationLabel = 'Banner';

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Recommended pixel sizes per placement: [desktop, mobile].
     */
    private const SIZES = [
        'home_hero' => ['1600×600', '750×900'],
        'home_mid' => ['1320×300', '750×400'],
        'category_top' => ['1320×280', '750×300'],
        'popup' => ['600×600', '600×600'],
    ];

    public static function recommendedSize(BannerPlacement|string|null $placement, bool $mobile): string
    {
        $key = $placement instanceof BannerPlacement ? $placement->value : (string) $placement;
        $size = self::SIZES[$key][$mobile ? 1 : 0] ?? null;

        return $size === null ? 'Chọn vị trí hiển thị để xem kích thước gợi ý.' : 'Kích thước gợi ý: '.$size.' px (JPG / PNG / WebP, tối đa 5 MB).';
    }

    private static function isCategoryTop(BannerPlacement|string|null $placement): bool
    {
        return ($placement instanceof BannerPlacement ? $placement->value : $placement) === BannerPlacement::CategoryTop->value;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('placement')->label('Vị trí hiển thị')->options(BannerPlacement::class)->required()->native(false)->live(),
            TextInput::make('title')->label('Tiêu đề')->required()->maxLength(255)->helperText('Dùng làm mô tả (alt) của ảnh.'),
            TextInput::make('subtitle')->label('Phụ đề')->maxLength(255)->columnSpanFull(),
            Fields::image('image_path', 'Ảnh desktop', 'banners')->required()
                ->helperText(static fn (Get $get): string => self::recommendedSize($get('placement'), false)),
            Fields::image('mobile_image_path', 'Ảnh mobile (không bắt buộc)', 'banners')
                ->helperText(static fn (Get $get): string => self::recommendedSize($get('placement'), true).' Để trống: dùng ảnh desktop.'),
            TextInput::make('link_url')->label('Liên kết khi bấm')->maxLength(1000)->placeholder('/ghe-massage hoặc https://…')
                ->rule(static fn () => Fields::rule(static fn (string $url): ?string => (str_starts_with($url, '/') && ! str_starts_with($url, '//')) || preg_match('~^https?://~i', $url) === 1
                    ? null
                    : 'Liên kết phải bắt đầu bằng "/" (trang trong website) hoặc "https://".')),
            Select::make('category_id')->label('Danh mục')->options(static fn (): array => Category::query()->roots()->orderBy('name')->pluck('name', 'id')->all())->searchable()->native(false)
                ->visible(static fn (Get $get): bool => self::isCategoryTop($get('placement')))
                ->required(static fn (Get $get): bool => self::isCategoryTop($get('placement')))
                ->helperText('Banner "Đầu trang danh mục" chỉ hiện ở danh mục này.'),
            DateTimePicker::make('starts_at')->label('Bắt đầu hiển thị')->native(false)->seconds(false)->displayFormat('d/m/Y H:i')->helperText('Để trống: hiển thị ngay.'),
            DateTimePicker::make('ends_at')->label('Kết thúc')->native(false)->seconds(false)->displayFormat('d/m/Y H:i')->after('starts_at')->helperText('Để trống: không hết hạn.'),
            TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->label('Đang hiển thị')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn ($query) => $query->with('category:id,name'))
            ->defaultSort('sort_order')
            ->columns([
                Columns::image('image_path', 'Ảnh'),
                TextColumn::make('title')->label('Tiêu đề')->searchable()->wrap()->description(static fn (Banner $record): ?string => $record->subtitle),
                TextColumn::make('placement')->label('Vị trí')->badge(),
                TextColumn::make('category.name')->label('Danh mục')->placeholder('—')->toggleable(),
                TextColumn::make('schedule')
                    ->label('Lịch hiển thị')
                    ->state(static fn (Banner $record): string => match (true) {
                        $record->starts_at === null && $record->ends_at === null => 'Luôn hiển thị',
                        default => ($record->starts_at?->format('d/m/Y H:i') ?? '…').' → '.($record->ends_at?->format('d/m/Y H:i') ?? '…'),
                    }),
                TextColumn::make('sort_order')->label('Thứ tự')->sortable()->alignEnd(),
                Columns::toggle('is_active', 'Hiển thị'),
            ])
            ->filters([
                SelectFilter::make('placement')->label('Vị trí')->options(BannerPlacement::class),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBanners::route('/')];
    }
}
