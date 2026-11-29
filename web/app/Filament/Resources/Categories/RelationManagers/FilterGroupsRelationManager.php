<?php

namespace App\Filament\Resources\Categories\RelationManagers;

use App\Filament\Resources\FilterGroups\Schemas\FilterGroupForm;
use App\Filament\Resources\FilterGroups\Tables\FilterGroupsTable;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FilterGroupsRelationManager extends RelationManager
{
    protected static string $relationship = 'filterGroups';

    protected static ?string $title = 'Bộ lọc của danh mục';

    protected static ?string $modelLabel = 'nhóm lọc';

    protected static ?string $pluralModelLabel = 'nhóm lọc';

    public function form(Schema $schema): Schema
    {
        $categoryId = (int) $this->getOwnerRecord()->getKey();

        return $schema->columns(2)->components(FilterGroupForm::components(static fn (): int => $categoryId));
    }

    public function table(Table $table): Table
    {
        return FilterGroupsTable::configure($table, withCategory: false)
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('options'))
            ->headerActions([
                CreateAction::make()->modalWidth('3xl'),
            ]);
    }
}
