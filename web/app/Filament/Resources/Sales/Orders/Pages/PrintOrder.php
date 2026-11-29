<?php

namespace App\Filament\Resources\Sales\Orders\Pages;

use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Bare printable order sheet (no panel chrome): opened in a new tab from the order page.
 */
class PrintOrder extends Page
{
    use InteractsWithRecord;

    protected static string $resource = OrderResource::class;

    protected static string $layout = 'filament.print.layout';

    protected string $view = 'filament.print.order';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canView($this->getRecord()), 403);
    }

    protected function resolveRecord(int|string $key): Order
    {
        /** @var Order $order */
        $order = parent::resolveRecord($key);

        return $order->load(['items', 'payments']);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Đơn hàng '.$this->getRecord()->code;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return ['order' => $this->getRecord()];
    }
}
