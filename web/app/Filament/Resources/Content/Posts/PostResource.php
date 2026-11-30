<?php

namespace App\Filament\Resources\Content\Posts;

use App\Filament\Resources\Content\ContentFields;
use App\Filament\Resources\Content\Posts\Pages\CreatePost;
use App\Filament\Resources\Content\Posts\Pages\EditPost;
use App\Filament\Resources\Content\Posts\Pages\ListPosts;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Filament\Support\SeoFields;
use App\Models\Post;
use App\Models\PostCategory;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PostResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Post::class;

    protected static ?string $slug = 'posts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CONTENT;

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'bài viết';

    protected static ?string $pluralModelLabel = 'bài viết';

    protected static ?string $navigationLabel = 'Bài viết';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make('Nội dung')->icon(Heroicon::OutlinedPencilSquare)->columns(2)->schema([
                    Fields::name('title', 'Tiêu đề'),
                    ContentFields::blogSlug('category'),
                    Select::make('post_category_id')->label('Chuyên mục')->options(static fn (): array => PostCategory::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())->searchable()->native(false)->placeholder('Chưa phân loại'),
                    TextInput::make('author_name')->label('Tác giả')->maxLength(255),
                    Textarea::make('excerpt')->label('Tóm tắt')->rows(3)->maxLength(1000)->helperText('Hiện ở danh sách bài viết và làm mô tả khi chia sẻ.')->columnSpanFull(),
                    Fields::richText('content', 'Nội dung bài viết')->required(),
                    ContentFields::faqs(),
                ]),
                Tab::make('Ảnh & đăng bài')->icon(Heroicon::OutlinedCalendarDays)->columns(2)->schema([
                    Fields::image('image_path', 'Ảnh đại diện', 'posts')->helperText('Nên dùng ảnh ngang 1200×630 px (tỷ lệ 1,91:1) để chia sẻ đẹp trên Facebook / Zalo.')->columnSpanFull(),
                    Section::make('Xuất bản')->columns(2)->columnSpanFull()->schema([
                        Toggle::make('is_published')->label('Đăng bài')->live()->inline(false)
                            ->helperText('Bật để hiển thị trên website. Để tắt = bản nháp.'),
                        DateTimePicker::make('published_at')->label('Ngày đăng / hẹn giờ')->native(false)->seconds(false)->displayFormat('d/m/Y H:i')
                            ->helperText('Chọn thời điểm trong tương lai để hẹn giờ: bài chỉ hiện khi đến giờ. Để trống = đăng ngay khi bật.')
                            ->visible(static fn (Get $get): bool => (bool) $get('is_published')),
                    ]),
                ]),
                Tab::make('SEO')->icon(Heroicon::OutlinedMagnifyingGlass)->schema(SeoFields::make(
                    static fn (Get $get): ?string => filled($get('slug')) ? '/tin-tuc/'.$get('slug') : null,
                    titleFallbacks: ['title'],
                    descriptionFallbacks: ['excerpt'],
                )),
            ]),
        ]);
    }

    /**
     * Stamp the publication date: publishing without a date means "now"; a draft keeps none.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        if (empty($data['is_published'])) {
            $data['published_at'] = $data['published_at'] ?? null;
        } elseif (blank($data['published_at'] ?? null)) {
            $data['published_at'] = now();
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('category:id,name'))
            ->defaultSort('id', 'desc')
            ->columns([
                Columns::image('image_path', 'Ảnh')->toggleable(),
                TextColumn::make('title')->label('Tiêu đề')->searchable()->sortable()->wrap()->limit(80),
                TextColumn::make('category.name')->label('Chuyên mục')->placeholder('—')->toggleable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(static fn (Post $record): string => match (true) {
                        ! $record->is_published => 'Nháp',
                        $record->isPublished() => 'Đã đăng',
                        default => 'Hẹn giờ',
                    })
                    ->color(static fn (string $state): string => match ($state) {
                        'Đã đăng' => 'success',
                        'Hẹn giờ' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')->label('Ngày đăng')->dateTime('d/m/Y H:i')->sortable()->placeholder('—'),
                TextColumn::make('view_count')->label('Lượt xem')->numeric()->sortable()->alignEnd()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('post_category_id')->label('Chuyên mục')->options(static fn (): array => PostCategory::query()->orderBy('name')->pluck('name', 'id')->all()),
                Filter::make('published')->label('Đã đăng')->toggle()->query(static fn (Builder $query): Builder => $query->published()),
                Filter::make('draft')->label('Bản nháp')->toggle()->query(static fn (Builder $query): Builder => $query->where('is_published', false)),
                Filter::make('scheduled')->label('Hẹn giờ')->toggle()->query(static fn (Builder $query): Builder => $query->where('is_published', true)->where('published_at', '>', now())),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}
