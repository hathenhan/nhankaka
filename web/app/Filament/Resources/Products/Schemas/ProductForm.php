<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\RentalUnit;
use App\Enums\StockStatus;
use App\Enums\UserRole;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Fields;
use App\Filament\Support\RoleAccess;
use App\Filament\Support\SeoFields;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\Product;
use App\Support\Routing\SlugResolver;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make('product')
                    ->persistTabInQueryString('tab')
                    ->tabs([
                        self::infoTab(),
                        self::pricingTab(),
                        self::imagesTab(),
                        self::variantsTab(),
                        self::specsTab(),
                        self::faqTab(),
                        self::rentalTab(),
                        self::filtersTab(),
                        self::compatibilityTab(),
                        self::seoTab(),
                    ]),
            ]);
    }

    /**
     * Prices, stock, variants, rental plans and listing links are commercial data:
     * the content role edits text and SEO only. A disabled field is neither
     * validated nor saved, so the lock also holds against a forged request.
     */
    public static function commercialLocked(): bool
    {
        return ! RoleAccess::has(UserRole::Manager);
    }

    private static function infoTab(): Tab
    {
        return Tab::make('Thông tin')
            ->icon(Heroicon::OutlinedInformationCircle)
            ->columns(2)
            ->schema([
                Fields::name(label: 'Tên sản phẩm'),
                Fields::slug()
                    ->unique(ignoreRecord: true)
                    ->rule(static fn (Get $get, ?Model $record) => Fields::rule(static function (string $slug) use ($get, $record): ?string {
                        $category = self::category($get('category_id'));

                        if ($category !== null && app(SlugResolver::class)->isChildSlugTaken($category->root(), $slug, $record)) {
                            return 'Đường dẫn này đã được dùng bởi một danh mục con hoặc sản phẩm khác trong cùng ngành hàng.';
                        }

                        return null;
                    })),
                Select::make('category_id')
                    ->label('Danh mục chính')
                    ->helperText('Quyết định đường dẫn của sản phẩm: /danh-muc-goc/san-pham.')
                    ->options(static fn (): array => CategoryOptions::tree())
                    ->searchable()
                    ->required()
                    ->live()
                    ->exists('categories', 'id')
                    ->disabled(self::commercialLocked(...)),
                Select::make('extraCategories')
                    ->label('Danh mục hiển thị thêm')
                    ->relationship('extraCategories', 'name')
                    ->options(static fn (): array => CategoryOptions::tree())
                    ->multiple()
                    ->disabled(self::commercialLocked(...)),
                Select::make('brand_id')
                    ->label('Thương hiệu')
                    ->relationship('brand', 'name')
                    ->searchable()
                    ->preload(),
                TextInput::make('sku')->label('Mã sản phẩm (SKU)')->maxLength(100)->unique(ignoreRecord: true),
                TextInput::make('model')->label('Model')->maxLength(100),
                TextInput::make('warranty_text')->label('Bảo hành')->placeholder('Bảo hành 6 năm tại nhà')->maxLength(255),
                Textarea::make('short_description')->label('Mô tả ngắn')->rows(3)->maxLength(2000)->columnSpanFull(),
                Fields::richText('description', 'Mô tả chi tiết'),
                TagsInput::make('highlights')
                    ->label('Điểm nổi bật')
                    ->helperText('Mỗi ý ngắn gọn, nhấn Enter để thêm (hiển thị dạng nhãn trên trang sản phẩm).')
                    ->nestedRecursiveRules(['string', 'max:120'])
                    ->columnSpanFull(),
                Repeater::make('promotions')
                    ->label('Khuyến mãi / quà tặng')
                    ->simple(TextInput::make('text')->validationAttribute('khuyến mãi')->required()->maxLength(255)->placeholder('Tặng thảm lót ghế trị giá 1.500.000đ'))
                    ->addActionLabel('Thêm khuyến mãi')
                    ->defaultItems(0)
                    ->reorderable()
                    ->columnSpanFull(),
                TextInput::make('video_url')->label('Video (YouTube)')->url()->maxLength(500)->columnSpanFull(),
            ]);
    }

    private static function pricingTab(): Tab
    {
        return Tab::make('Giá & kho')
            ->icon(Heroicon::OutlinedBanknotes)
            ->columns(2)
            ->disabled(self::commercialLocked(...))
            ->schema([
                Fields::money('price', 'Giá bán')->required()->default(0),
                Fields::money('list_price', 'Giá niêm yết (gạch ngang)')
                    ->gte('price')
                    ->validationMessages(['gte' => 'Giá niêm yết phải lớn hơn hoặc bằng giá bán.']),
                Toggle::make('price_on_request')->label('Giá liên hệ (hiện nút Yêu cầu báo giá)')->default(false),
                Toggle::make('allows_sale')->label('Cho phép mua online')->default(true),
                Toggle::make('installment_available')->label('Hỗ trợ trả góp')->default(false),
                Select::make('stock_status')->label('Tình trạng kho')->options(StockStatus::class)->required()->default(StockStatus::InStock->value),
                TextInput::make('stock_qty')->label('Số lượng tồn')->integer()->minValue(0)->maxValue(4_000_000_000),
                TextInput::make('weight_kg')->label('Khối lượng (kg)')->numeric()->minValue(0)->maxValue(999_999)->suffix('kg'),
                Section::make('Trạng thái hiển thị')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('is_active')->label('Đang hiển thị')->default(true),
                        Toggle::make('is_featured')->label('Nổi bật')->default(false),
                        Toggle::make('is_hot_sale')->label('Hot sale')->default(false),
                        Toggle::make('is_demo')->label('Dữ liệu mẫu')->default(false),
                        DateTimePicker::make('published_at')
                            ->label('Thời điểm mở bán')
                            ->helperText('Để trống: hiển thị ngay.')
                            ->seconds(false)
                            ->columnSpan(2),
                    ]),
            ]);
    }

    private static function imagesTab(): Tab
    {
        return Tab::make('Hình ảnh')
            ->icon(Heroicon::OutlinedPhoto)
            ->schema([
                Repeater::make('images')
                    ->label('Thư viện ảnh')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->grid(2)
                    ->columns(2)
                    ->defaultItems(0)
                    ->addActionLabel('Thêm ảnh')
                    ->itemLabel(static fn (array $state): ?string => $state['alt'] ?? null)
                    ->schema([
                        Fields::image('path', 'Tệp ảnh', 'products')->required()->columnSpanFull(),
                        TextInput::make('alt')->label('Mô tả ảnh (alt)')->maxLength(255),
                        Toggle::make('is_primary')->label('Ảnh đại diện')->inline(false)->fixIndistinctState(),
                    ]),
            ]);
    }

    private static function variantsTab(): Tab
    {
        return Tab::make('Biến thể')
            ->icon(Heroicon::OutlinedSwatch)
            ->disabled(self::commercialLocked(...))
            ->schema([
                Repeater::make('variants')
                    ->label('Biến thể (màu sắc, phiên bản…)')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->columns(4)
                    ->defaultItems(0)
                    ->addActionLabel('Thêm biến thể')
                    ->itemLabel(static fn (array $state): ?string => $state['name'] ?? null)
                    ->schema([
                        TextInput::make('name')->label('Tên biến thể')->required()->maxLength(255)->columnSpan(2),
                        TextInput::make('sku')->label('SKU')->maxLength(100),
                        TextInput::make('stock_qty')->label('Tồn kho')->integer()->minValue(0)->maxValue(4_000_000_000),
                        Fields::money('price', 'Giá bán')->required(),
                        Fields::money('list_price', 'Giá niêm yết')
                            ->gte('price')
                            ->validationMessages(['gte' => 'Giá niêm yết phải lớn hơn hoặc bằng giá bán.']),
                        Toggle::make('is_default')->label('Mặc định')->inline(false)->fixIndistinctState(),
                        Toggle::make('is_active')->label('Đang bán')->inline(false)->default(true),
                    ]),
            ]);
    }

    private static function specsTab(): Tab
    {
        return Tab::make('Thông số')
            ->icon(Heroicon::OutlinedTableCells)
            ->schema([
                Repeater::make('specs')
                    ->label('Thông số kỹ thuật')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->columns(3)
                    ->defaultItems(0)
                    ->addActionLabel('Thêm thông số')
                    ->schema([
                        TextInput::make('group_name')->label('Nhóm')->placeholder('Kích thước')->maxLength(255),
                        TextInput::make('label')->label('Thông số')->required()->maxLength(255),
                        TextInput::make('value')->label('Giá trị')->required()->maxLength(2000),
                    ]),
            ]);
    }

    private static function faqTab(): Tab
    {
        return Tab::make('FAQ')
            ->icon(Heroicon::OutlinedQuestionMarkCircle)
            ->schema([
                Repeater::make('faqs')
                    ->label('Câu hỏi thường gặp')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->defaultItems(0)
                    ->addActionLabel('Thêm câu hỏi')
                    ->itemLabel(static fn (array $state): ?string => $state['question'] ?? null)
                    ->schema([
                        TextInput::make('question')->label('Câu hỏi')->required()->maxLength(500),
                        Textarea::make('answer')->label('Trả lời')->required()->rows(3)->maxLength(5000),
                    ]),
            ]);
    }

    private static function rentalTab(): Tab
    {
        return Tab::make('Cho thuê')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->schema([
                Section::make('Gói thuê')
                    ->description('Sản phẩm chỉ có trang thuê khi bật cho thuê, có ít nhất một gói đang áp dụng và danh mục gốc có trang thuê.')
                    ->disabled(self::commercialLocked(...))
                    ->schema([
                        Toggle::make('allows_rental')->label('Cho thuê sản phẩm này')->default(false),
                        Repeater::make('rentalPlans')
                            ->label('Các gói thuê')
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->columns(4)
                            ->defaultItems(0)
                            ->addActionLabel('Thêm gói thuê')
                            ->itemLabel(static fn (array $state): ?string => $state['name'] ?? null)
                            ->schema([
                                TextInput::make('name')->label('Tên gói')->placeholder('Thuê theo tháng')->required()->maxLength(255)->columnSpan(2),
                                Select::make('unit')->label('Đơn vị thời gian')->options(RentalUnit::class)->required(),
                                Fields::money('price_per_unit', 'Giá thuê / đơn vị')->required(),
                                TextInput::make('min_duration')->label('Thời gian tối thiểu')->integer()->minValue(1)->maxValue(1000)->default(1)->required(),
                                TextInput::make('max_duration')
                                    ->label('Thời gian tối đa')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(1000)
                                    ->gte('min_duration')
                                    ->validationMessages(['gte' => 'Thời gian tối đa phải lớn hơn hoặc bằng thời gian tối thiểu.']),
                                Fields::money('deposit_amount', 'Tiền cọc / sản phẩm')->default(0)->required(),
                                Fields::money('delivery_fee', 'Phí giao nhận')->helperText('Để trống: báo sau.'),
                                TextInput::make('includes')->label('Bao gồm')->placeholder('Bảo trì định kỳ, thay pin…')->maxLength(2000)->columnSpan(3),
                                Toggle::make('is_active')->label('Đang áp dụng')->inline(false)->default(true),
                            ]),
                    ]),
                Section::make('Nội dung trang thuê')
                    ->schema([
                        Textarea::make('rental_summary')->label('Tóm tắt dịch vụ thuê')->rows(3)->maxLength(2000),
                        Fields::richText('rental_terms', 'Điều khoản thuê'),
                    ]),
                Section::make('SEO trang thuê')
                    ->collapsed()
                    ->schema(SeoFields::make(
                        path: static fn (Get $get, ?Model $record): ?string => $record instanceof Product ? $record->rental_url : null,
                        titleField: 'rental_meta_title',
                        descriptionField: 'rental_meta_description',
                        descriptionFallbacks: ['rental_summary', 'short_description'],
                    )),
            ]);
    }

    private static function filtersTab(): Tab
    {
        return Tab::make('Bộ lọc')
            ->icon(Heroicon::OutlinedFunnel)
            ->disabled(self::commercialLocked(...))
            ->schema([
                Select::make('filterOptions')
                    ->label('Giá trị bộ lọc')
                    ->helperText('Các nhóm lọc của danh mục gốc (và nhóm dùng chung). Chọn danh mục chính trước.')
                    ->relationship('filterOptions', 'name')
                    ->options(static fn (Get $get): array => self::filterOptions($get('category_id')))
                    ->multiple(),
            ]);
    }

    private static function compatibilityTab(): Tab
    {
        return Tab::make('Tương thích')
            ->icon(Heroicon::OutlinedLink)
            ->disabled(self::commercialLocked(...))
            ->schema([
                Select::make('compatibleProducts')
                    ->label('Sản phẩm tương thích')
                    ->helperText('Ví dụ: các dòng xe nâng dùng được viên pin này.')
                    ->relationship(
                        'compatibleProducts',
                        'name',
                        static fn (Builder $query, ?Model $record): Builder => $record === null ? $query : $query->whereKeyNot($record->getKey()),
                    )
                    ->multiple()
                    ->searchable(),
            ]);
    }

    private static function seoTab(): Tab
    {
        return Tab::make('SEO')
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->schema(SeoFields::make(
                path: static function (Get $get): ?string {
                    $category = self::category($get('category_id'));
                    $slug = (string) $get('slug');

                    return $category === null || $slug === '' ? null : '/'.$category->root()->slug.'/'.$slug;
                },
            ));
    }

    private static function category(mixed $id): ?Category
    {
        if (! is_numeric($id)) {
            return null;
        }

        return Category::query()->with('parent')->find((int) $id);
    }

    /**
     * Options of the filter groups that apply to the product's root category
     * (plus the global groups), grouped by filter group.
     *
     * @return array<string, array<int, string>>
     */
    private static function filterOptions(mixed $categoryId): array
    {
        $category = self::category($categoryId);

        if ($category === null) {
            return [];
        }

        $categoryIds = array_values(array_unique([$category->root()->getKey(), $category->getKey()]));

        return FilterGroup::query()
            ->forCategories($categoryIds)
            ->with('options')
            ->orderBy('sort_order')
            ->get()
            ->filter(static fn (FilterGroup $group): bool => $group->options->isNotEmpty())
            ->mapWithKeys(static fn (FilterGroup $group): array => [
                $group->name => $group->options->pluck('name', 'id')->all(),
            ])
            ->all();
    }
}
