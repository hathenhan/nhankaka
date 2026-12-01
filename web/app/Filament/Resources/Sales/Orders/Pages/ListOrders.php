<?php

namespace App\Filament\Resources\Sales\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Exports\ExportActions;
use App\Filament\Exports\OrderCsv;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    /**
     * Status tabs of the pipeline; the refunded status is reachable through the "Tất cả" tab.
     * A last tab, "Cần hoàn tiền", lists the cancelled orders whose money is still to be refunded.
     */
    private const TAB_STATUSES = [
        OrderStatus::Pending,
        OrderStatus::Confirmed,
        OrderStatus::Processing,
        OrderStatus::Shipping,
        OrderStatus::Completed,
        OrderStatus::Cancelled,
    ];

    protected function getHeaderActions(): array
    {
        return [
            ExportActions::dateRange(Order::class, 'placed_at', 'don-hang', OrderCsv::download(...)),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = Order::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $tabs = ['all' => Tab::make('Tất cả')->badge((int) $counts->sum())];

        foreach (self::TAB_STATUSES as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge((int) ($counts[$status->value] ?? 0))
                ->badgeColor($status->getColor())
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('status', $status->value));
        }

        $needsRefund = OrderOperations::whereNeedsRefund(Order::query())->count();

        $tabs[OrderOperations::NEEDS_REFUND_TAB] = Tab::make('Cần hoàn tiền')
            ->icon('heroicon-o-receipt-refund')
            ->badge($needsRefund)
            ->badgeColor($needsRefund > 0 ? 'danger' : 'gray')
            ->badgeTooltip('Đơn đã huỷ nhưng đã thu tiền, chưa hoàn cho khách')
            ->modifyQueryUsing(static fn (Builder $query): Builder => OrderOperations::whereNeedsRefund($query));

        return $tabs;
    }
}
