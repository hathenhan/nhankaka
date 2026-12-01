<?php

namespace App\Filament\Widgets;

use App\Enums\LeadStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Filament\Resources\Sales\Leads\LeadResource;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Resources\Sales\QuoteRequests\QuoteRequestResource;
use App\Filament\Resources\Sales\RentalContracts\RentalContractResource;
use App\Models\Lead;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\RentalContract;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;

/**
 * Headline numbers of the day. Each card appears only for roles that can open the
 * list behind it, and every figure is one aggregate query (no collection loops).
 */
class OpsStats extends StatsOverviewWidget
{
    protected static ?int $sort = 10;

    protected ?string $heading = 'Hôm nay';

    protected ?string $pollingInterval = '120s';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Order::class)
            || Gate::allows('viewAny', Lead::class)
            || Gate::allows('viewAny', QuoteRequest::class)
            || Gate::allows('viewAny', RentalContract::class);
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $stats = [];

        if (Gate::allows('viewAny', Order::class)) {
            $month = Order::query()
                ->where('placed_at', '>=', now()->startOfMonth())
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->selectRaw('coalesce(sum(paid_total), 0) as revenue')
                ->first();
            $today = Order::query()->where('placed_at', '>=', today())->count();
            $pending = Order::query()->where('status', OrderStatus::Pending->value)->count();
            $needsRefund = OrderOperations::whereNeedsRefund(Order::query())->count();

            $stats[] = Stat::make('Đơn hôm nay', number_format($today, 0, ',', '.'))
                ->icon('heroicon-o-shopping-bag')
                ->url(OrderResource::getUrl('index'));
            $stats[] = Stat::make('Doanh thu tháng này', Money::format((int) $month->revenue))
                ->description('Đã thu, không tính đơn huỷ')
                ->icon('heroicon-o-banknotes')
                ->color('success');
            $stats[] = Stat::make('Đơn chờ xác nhận', number_format($pending, 0, ',', '.'))
                ->icon('heroicon-o-clock')
                ->color($pending > 0 ? 'warning' : 'gray')
                ->url(OrderResource::getUrl('index', ['activeTab' => OrderStatus::Pending->value]));
            $stats[] = Stat::make('Đơn huỷ cần hoàn tiền', number_format($needsRefund, 0, ',', '.'))
                ->description('Đã huỷ nhưng đã thu tiền của khách')
                ->icon('heroicon-o-receipt-refund')
                ->color($needsRefund > 0 ? 'danger' : 'gray')
                ->url(OrderResource::getUrl('index', ['activeTab' => OrderOperations::NEEDS_REFUND_TAB]));
        }

        if (Gate::allows('viewAny', Lead::class)) {
            $leads = Lead::query()->where('created_at', '>=', today())->where('status', LeadStatus::New->value)->count();

            $stats[] = Stat::make('Khách tiềm năng mới hôm nay', number_format($leads, 0, ',', '.'))
                ->icon('heroicon-o-phone-arrow-down-left')
                ->color($leads > 0 ? 'primary' : 'gray')
                ->url(LeadResource::getUrl('index'));
        }

        if (Gate::allows('viewAny', QuoteRequest::class)) {
            $quotes = QuoteRequest::query()->where('status', QuoteStatus::New->value)->count();

            $stats[] = Stat::make('Báo giá chờ xử lý', number_format($quotes, 0, ',', '.'))
                ->icon('heroicon-o-document-text')
                ->color($quotes > 0 ? 'warning' : 'gray')
                ->url(QuoteRequestResource::getUrl('index', ['activeTab' => QuoteStatus::New->value]));
        }

        if (Gate::allows('viewAny', RentalContract::class)) {
            $rentals = RentalContract::query()->ongoing()->where('end_date', '<=', today()->addDays(7)->toDateString())->count();

            $stats[] = Stat::make('Hợp đồng thuê sắp hết hạn', number_format($rentals, 0, ',', '.'))
                ->description('Trong 7 ngày tới hoặc đã quá hạn')
                ->icon('heroicon-o-clipboard-document-check')
                ->color($rentals > 0 ? 'danger' : 'gray')
                ->url(RentalContractResource::getUrl('index'));
        }

        return $stats;
    }
}
