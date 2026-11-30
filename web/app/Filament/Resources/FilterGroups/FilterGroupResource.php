<?php

namespace App\Filament\Resources\FilterGroups;

use App\Filament\Resources\FilterGroups\Pages\ManageFilterGroups;
use App\Filament\Resources\FilterGroups\Schemas\FilterGroupForm;
use App\Filament\Resources\FilterGroups\Tables\FilterGroupsTable;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\FilterGroup;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FilterGroupResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = FilterGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CATALOG;

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'nhóm lọc';

    protected static ?string $pluralModelLabel = 'bộ lọc';

    protected static ?string $navigationLabel = 'Bộ lọc';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return FilterGroupForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FilterGroupsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category', 'options']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFilterGroups::route('/'),
        ];
    }
}
