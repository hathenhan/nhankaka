<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Sales\Leads\LeadResource;
use App\Models\Lead;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Gate;

class LatestLeads extends TableWidget
{
    protected static ?int $sort = 40;

    protected static ?string $heading = 'Khách tiềm năng mới nhất';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Lead::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Lead::query()->latest('created_at')->latest('id'))
            ->paginated([8])
            ->defaultPaginationPageOption(8)
            ->columns([
                TextColumn::make('name')->label('Khách hàng')->placeholder('Không để tên')->description(static fn (Lead $record): string => $record->phone)->limit(24),
                TextColumn::make('type')->label('Loại')->badge()->color('gray'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('created_at')->label('Gửi lúc')->since()->tooltip(static fn (Lead $record): string => $record->created_at->format('d/m/Y H:i')),
            ])
            ->recordUrl(static fn (): string => LeadResource::getUrl('index'))
            ->emptyStateHeading('Chưa có khách tiềm năng')
            ->emptyStateDescription('Yêu cầu gọi lại và form liên hệ sẽ hiện ở đây.');
    }
}
