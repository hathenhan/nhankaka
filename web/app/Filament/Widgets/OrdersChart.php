<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Gate;

/**
 * Orders and collected revenue per day over the last 30 days: one grouped query.
 */
class OrdersChart extends ChartWidget
{
    protected static ?int $sort = 20;

    protected ?string $heading = 'Đơn hàng & doanh thu 30 ngày';

    protected ?string $maxHeight = '300px';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Order::class);
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $start = CarbonImmutable::today()->subDays(29);

        $rows = Order::query()
            ->where('placed_at', '>=', $start)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->selectRaw('date(placed_at) as day, count(*) as orders, coalesce(sum(paid_total), 0) as revenue')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $labels = [];
        $orders = [];
        $revenue = [];

        for ($i = 0; $i < 30; $i++) {
            $day = $start->addDays($i);
            $row = $rows->get($day->toDateString());

            $labels[] = $day->format('d/m');
            $orders[] = (int) ($row?->orders ?? 0);
            $revenue[] = (int) ($row?->revenue ?? 0);
        }

        return [
            'datasets' => [
                ['type' => 'bar', 'label' => 'Số đơn', 'data' => $orders, 'backgroundColor' => '#4C2A92', 'borderRadius' => 4, 'yAxisID' => 'y'],
                ['type' => 'line', 'label' => 'Doanh thu đã thu (triệu đồng)', 'data' => array_map(static fn (int $v): float => round($v / 1_000_000, 2), $revenue), 'borderColor' => '#FFC629', 'backgroundColor' => '#FFC629', 'tension' => 0.3, 'yAxisID' => 'y1'],
            ],
            'labels' => $labels,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => ['beginAtZero' => true, 'position' => 'left', 'ticks' => ['precision' => 0], 'title' => ['display' => true, 'text' => 'Đơn']],
                'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false], 'title' => ['display' => true, 'text' => 'Triệu đồng']],
            ],
        ];
    }
}
