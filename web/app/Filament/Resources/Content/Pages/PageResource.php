<?php

namespace App\Filament\Resources\Content\Pages;

use App\Enums\FooterGroup;
use App\Filament\Resources\Content\ContentFields;
use App\Filament\Resources\Content\Pages\Pages\CreatePage;
use App\Filament\Resources\Content\Pages\Pages\EditPage;
use App\Filament\Resources\Content\Pages\Pages\ListPages;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Filament\Support\SeoFields;
use App\Models\Page;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * CMS pages served at a root slug (/chinh-sach-bao-hanh): policies, guides, about.
 */
class PageResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Page::class;

    protected static ?string $slug = 'pages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CONTENT;

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'trang';

    protected static ?string $pluralModelLabel = 'trang';

    protected static ?string $navigationLabel = 'Trang';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make('Nội dung')->icon(Heroicon::OutlinedPencilSquare)->columns(2)->schema([
                    Fields::name('title', 'Tiêu đề trang'),
                    ContentFields::pageSlug(),
                    Select::make('footer_group')->label('Nhóm ở chân trang')->options(FooterGroup::class)->native(false)->placeholder('Không hiện ở chân trang'),
                    TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
                    Fields::richText('content', 'Nội dung')->required(),
                    Toggle::make('is_active')->label('Đang hiển thị')->default(true)->inline(false),
                ]),
                Tab::make('SEO')->icon(Heroicon::OutlinedMagnifyingGlass)->schema(SeoFields::make(
                    static fn (Get $get): ?string => filled($get('slug')) ? '/'.$get('slug') : null,
                    titleFallbacks: ['title'],
                    descriptionFallbacks: ['content'],
                )),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('title')->label('Tiêu đề')->searchable()->sortable()->wrap(),
                TextColumn::make('slug')->label('Đường dẫn')->formatStateUsing(static fn (string $state): string => '/'.$state)->color('gray')->searchable(),
                TextColumn::make('footer_group')->label('Chân trang')->badge()->placeholder('—'),
                TextColumn::make('sort_order')->label('Thứ tự')->sortable()->alignEnd()->toggleable(),
                Columns::toggle('is_active', 'Hiển thị'),
                Columns::updatedAt(),
            ])
            ->filters([
                SelectFilter::make('footer_group')->label('Nhóm chân trang')->options(FooterGroup::class),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
