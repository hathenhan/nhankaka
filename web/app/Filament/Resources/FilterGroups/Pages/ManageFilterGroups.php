<?php

namespace App\Filament\Resources\FilterGroups\Pages;

use App\Filament\Resources\FilterGroups\FilterGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFilterGroups extends ManageRecords
{
    protected static string $resource = FilterGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth('3xl'),
        ];
    }
}
