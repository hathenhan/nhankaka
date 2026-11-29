<?php

namespace App\Filament\Resources\System\InstallmentPlans\Pages;

use App\Filament\Resources\System\InstallmentPlans\InstallmentPlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInstallmentPlans extends ManageRecords
{
    protected static string $resource = InstallmentPlanResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
