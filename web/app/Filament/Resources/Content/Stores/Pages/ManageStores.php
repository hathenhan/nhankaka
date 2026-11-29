<?php

namespace App\Filament\Resources\Content\Stores\Pages;

use App\Filament\Resources\Content\Stores\StoreResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStores extends ManageRecords
{
    protected static string $resource = StoreResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
