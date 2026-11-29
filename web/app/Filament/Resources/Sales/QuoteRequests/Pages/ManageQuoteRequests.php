<?php

namespace App\Filament\Resources\Sales\QuoteRequests\Pages;

use App\Enums\QuoteStatus;
use App\Filament\Resources\Sales\QuoteRequests\QuoteRequestResource;
use App\Models\QuoteRequest;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageQuoteRequests extends ManageRecords
{
    protected static string $resource = QuoteRequestResource::class;

    /**
     * One tab per pipeline step.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = QuoteRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $tabs = ['all' => Tab::make('Tất cả')->badge((int) $counts->sum())];

        foreach (QuoteStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge((int) ($counts[$status->value] ?? 0))
                ->badgeColor($status->getColor())
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', $status->value));
        }

        return $tabs;
    }
}
