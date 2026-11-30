<?php

namespace App\Filament\Resources\Content\Redirects;

use App\Filament\Resources\Content\Redirects\Pages\ManageRedirects;
use App\Filament\Support\Columns;
use App\Filament\Support\Fields;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\Redirect;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class RedirectResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = Redirect::class;

    protected static ?string $slug = 'redirects';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CONTENT;

    protected static ?int $navigationSort = 60;

    protected static ?string $modelLabel = 'chuyển hướng';

    protected static ?string $pluralModelLabel = 'chuyển hướng';

    protected static ?string $navigationLabel = 'Chuyển hướng';

    protected static ?string $recordTitleAttribute = 'from_path';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('from_path')
                ->label('Đường dẫn cũ')
                ->required()
                ->maxLength(500)
                ->placeholder('/ghe-massage-cu')
                ->helperText('Chỉ đường dẫn, không có tên miền hay tham số "?". Hệ thống tự thêm dấu "/" ở đầu.')
                ->dehydrateStateUsing(static fn (?string $state): string => Redirect::normalizePath((string) $state))
                ->rule(static fn (?Model $record) => Fields::rule(static function (string $value) use ($record): ?string {
                    $error = RedirectRules::checkFrom($value);

                    if ($error !== null) {
                        return $error;
                    }

                    return Redirect::query()
                        ->where('from_path', Redirect::normalizePath($value))
                        ->when($record?->getKey(), static fn ($query, $id) => $query->whereKeyNot($id))
                        ->exists() ? 'Đã có chuyển hướng cho đường dẫn này.' : null;
                })),
            TextInput::make('to_url')
                ->label('Chuyển đến')
                ->required()
                ->maxLength(1000)
                ->placeholder('/ghe-massage-moi hoặc https://…')
                ->rule(static fn (Get $get, ?Model $record) => Fields::rule(
                    static fn (string $value): ?string => RedirectRules::checkTo($value, (string) $get('from_path'), $record?->getKey()),
                )),
            Select::make('status_code')->label('Loại')->options([301 => '301 – vĩnh viễn (giữ SEO)', 302 => '302 – tạm thời'])->default(301)->required()->native(false),
            Toggle::make('is_active')->label('Đang bật')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('from_path')->label('Đường dẫn cũ')->searchable()->fontFamily('mono'),
                TextColumn::make('to_url')->label('Chuyển đến')->searchable()->fontFamily('mono')->limit(70),
                TextColumn::make('status_code')->label('Loại')->badge()->color('gray'),
                TextColumn::make('hits')->label('Lượt chuyển')->numeric()->sortable()->alignEnd(),
                Columns::toggle('is_active', 'Bật'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedirects::route('/')];
    }
}
