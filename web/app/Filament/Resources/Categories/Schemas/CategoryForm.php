<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Enums\NavGroup;
use App\Enums\UserRole;
use App\Filament\Support\CategoryOptions;
use App\Filament\Support\Fields;
use App\Filament\Support\RoleAccess;
use App\Filament\Support\SeoFields;
use App\Models\Category;
use App\Support\Routing\SlugResolver;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class CategoryForm
{
    private const ROOT_TAKEN = 'Đường dẫn này là đường dẫn dành riêng của hệ thống hoặc đã được một danh mục gốc, trang thuê hay trang nội dung khác sử dụng.';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make('category')
                    ->persistTabInQueryString('tab')
                    ->tabs([
                        self::generalTab(),
                        self::contentTab(),
                        self::rentalTab(),
                        self::seoTab(),
                    ]),
            ]);
    }

    /**
     * The tree position, the URL-defining fields and the rental landing switch are
     * structural: the content role edits copy and SEO only (disabled fields are not saved).
     */
    public static function structureLocked(): bool
    {
        return ! RoleAccess::has(UserRole::Manager);
    }

    /**
     * Hidden rental fields are not submitted, so a category that became a child
     * would keep its rental slug and Category::save() would refuse it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        if (filled($data['parent_id'] ?? null)) {
            $data['rental_slug'] = null;
        }

        return $data;
    }

    private static function generalTab(): Tab
    {
        return Tab::make('Thông tin')
            ->icon(Heroicon::OutlinedInformationCircle)
            ->columns(2)
            ->schema([
                Fields::name(label: 'Tên danh mục'),
                Fields::slug()
                    ->unique(ignoreRecord: true)
                    ->different('rental_slug')
                    ->validationMessages(['different' => 'Đường dẫn bán hàng và đường dẫn trang thuê phải khác nhau.'])
                    ->rule(static fn (Get $get, ?Model $record) => Fields::rule(static function (string $slug) use ($get, $record): ?string {
                        $resolver = app(SlugResolver::class);
                        $parent = self::parent($get('parent_id'));

                        if ($parent === null) {
                            return $resolver->isRootSlugTaken($slug, $record) ? self::ROOT_TAKEN : null;
                        }

                        return $resolver->isChildSlugTaken($parent, $slug, $record)
                            ? 'Danh mục cha đã có danh mục con hoặc sản phẩm dùng đường dẫn này.'
                            : null;
                    }))
                    ->disabled(static fn (string $operation): bool => $operation === 'edit' && self::structureLocked()),
                Select::make('parent_id')
                    ->label('Danh mục cha')
                    ->helperText('Cây danh mục có hai cấp: để trống nếu đây là danh mục gốc.')
                    ->options(static fn (?Model $record): array => array_diff_key(CategoryOptions::roots(), [$record?->getKey() => true]))
                    ->live()
                    ->rule(static fn (?Model $record) => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if (blank($value)) {
                            return;
                        }

                        if (self::parent($value) === null) {
                            $fail('Danh mục cha phải là một danh mục gốc.');
                        } elseif ($record instanceof Category && $record->children()->exists()) {
                            $fail('Danh mục này đang có danh mục con nên không thể trở thành danh mục con.');
                        }
                    })
                    ->disabled(self::structureLocked(...)),
                Select::make('nav_group')
                    ->label('Ngành hàng (nhóm menu)')
                    ->options(NavGroup::class)
                    ->required()
                    ->default(NavGroup::Health->value)
                    ->disabled(self::structureLocked(...)),
                Textarea::make('short_description')->label('Mô tả ngắn (dưới tiêu đề)')->rows(3)->maxLength(2000)->columnSpanFull(),
                Fields::image('image_path', 'Ảnh đại diện', 'categories'),
                Fields::image('banner_path', 'Banner đầu trang', 'categories'),
                TextInput::make('icon')
                    ->label('Biểu tượng (heroicon)')
                    ->placeholder('heroicon-o-bolt')
                    ->maxLength(100)
                    ->regex('/^heroicon-[a-z]-[a-z0-9-]+$/')
                    ->validationMessages(['regex' => 'Nhập tên heroicon, ví dụ heroicon-o-bolt.']),
                TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
                Section::make('Hiển thị')
                    ->columns(4)
                    ->columnSpanFull()
                    ->disabled(self::structureLocked(...))
                    ->schema([
                        Toggle::make('is_active')->label('Đang hiển thị')->default(true),
                        Toggle::make('show_in_menu')->label('Hiện trên menu')->default(true),
                        Toggle::make('is_featured')->label('Nổi bật trên trang chủ')->default(false),
                        Toggle::make('free_shipping')->label('Miễn phí giao hàng')->default(true),
                    ]),
            ]);
    }

    private static function contentTab(): Tab
    {
        return Tab::make('Nội dung SEO & FAQ')
            ->icon(Heroicon::OutlinedDocumentText)
            ->schema([
                Fields::richText('content', 'Bài viết SEO (dưới danh sách sản phẩm)'),
                self::faqs('faqs', 'Câu hỏi thường gặp'),
            ]);
    }

    private static function rentalTab(): Tab
    {
        return Tab::make('Trang thuê')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->visible(static fn (Get $get): bool => blank($get('parent_id')))
            ->columns(2)
            ->schema([
                Fields::slug('rental_slug', 'Đường dẫn trang thuê')
                    ->placeholder('thue-xe-nang-dien')
                    ->helperText('Chỉ danh mục gốc mới có trang thuê. Để trống: không có trang thuê.')
                    ->unique(ignoreRecord: true)
                    ->rule(static fn (?Model $record) => Fields::rule(
                        static fn (string $slug): ?string => app(SlugResolver::class)->isRootSlugTaken($slug, $record) ? self::ROOT_TAKEN : null,
                    ))
                    ->disabled(self::structureLocked(...)),
                TextInput::make('rental_name')
                    ->label('Tên trang thuê')
                    ->placeholder('Thuê xe nâng điện')
                    ->maxLength(255)
                    ->requiredWith('rental_slug'),
                Textarea::make('rental_short_description')->label('Mô tả ngắn trang thuê')->rows(3)->maxLength(2000)->columnSpanFull(),
                Fields::richText('rental_content', 'Bài viết trang thuê'),
                self::faqs('rental_faqs', 'Câu hỏi thường gặp về thuê')->columnSpanFull(),
                Section::make('SEO trang thuê')
                    ->columnSpanFull()
                    ->schema(SeoFields::make(
                        path: static fn (Get $get): ?string => filled($get('rental_slug')) ? '/'.$get('rental_slug') : null,
                        titleField: 'rental_meta_title',
                        descriptionField: 'rental_meta_description',
                        titleFallbacks: ['rental_name', 'name'],
                        descriptionFallbacks: ['rental_short_description'],
                    )),
            ]);
    }

    private static function seoTab(): Tab
    {
        return Tab::make('SEO')
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->schema(SeoFields::make(
                path: static function (Get $get): ?string {
                    $slug = (string) $get('slug');

                    if ($slug === '') {
                        return null;
                    }

                    $parent = self::parent($get('parent_id'));

                    return $parent === null ? '/'.$slug : '/'.$parent->slug.'/'.$slug;
                },
            ));
    }

    private static function faqs(string $name, string $label): Repeater
    {
        return Repeater::make($name)
            ->label($label)
            ->defaultItems(0)
            ->reorderable()
            ->addActionLabel('Thêm câu hỏi')
            ->itemLabel(static fn (array $state): ?string => $state['q'] ?? null)
            ->schema([
                TextInput::make('q')->label('Câu hỏi')->required()->maxLength(500),
                Textarea::make('a')->label('Trả lời')->required()->rows(3)->maxLength(5000),
            ]);
    }

    private static function parent(mixed $id): ?Category
    {
        return is_numeric($id) ? Category::query()->roots()->find((int) $id) : null;
    }
}
