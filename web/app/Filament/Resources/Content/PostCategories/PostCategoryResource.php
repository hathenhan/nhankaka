<?php

namespace App\Filament\Resources\Content\PostCategories;

use App\Filament\Resources\Content\ContentFields;
use App\Filament\Resources\Content\PostCategories\Pages\ManagePostCategories;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\PostCategory;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PostCategoryResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = PostCategory::class;

    protected static ?string $slug = 'post-categories';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CONTENT;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'chuyên mục tin tức';

    protected static ?string $pluralModelLabel = 'chuyên mục tin tức';

    protected static ?string $navigationLabel = 'Chuyên mục';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Fields::name(label: 'Tên chuyên mục'),
            ContentFields::blogSlug('post'),
            Textarea::make('description')->label('Mô tả')->rows(3)->maxLength(2000)->columnSpanFull(),
            TextInput::make('meta_title')->label('Thẻ tiêu đề (meta title)')->maxLength(255)->columnSpanFull(),
            Textarea::make('meta_description')->label('Thẻ mô tả (meta description)')->rows(2)->maxLength(500)->columnSpanFull(),
            TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
            Toggle::make('is_active')->label('Đang hiển thị')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('Tên')->searchable()->sortable(),
                TextColumn::make('slug')->label('Đường dẫn')->formatStateUsing(static fn (string $state): string => '/tin-tuc/'.$state)->color('gray'),
                TextColumn::make('posts_count')->label('Bài viết')->counts('posts')->alignEnd(),
                Columns::toggle('is_active', 'Hiển thị'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePostCategories::route('/')];
    }
}
