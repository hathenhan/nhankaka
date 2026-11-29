<?php

namespace App\Filament\Resources\Sales\Leads\Pages;

use App\Filament\Exports\ExportActions;
use App\Filament\Exports\LeadCsv;
use App\Filament\Resources\Sales\Leads\LeadResource;
use App\Models\Lead;
use Filament\Resources\Pages\ManageRecords;

class ManageLeads extends ManageRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportActions::dateRange(Lead::class, 'created_at', 'khach-tiem-nang', LeadCsv::download(...)),
        ];
    }
}
