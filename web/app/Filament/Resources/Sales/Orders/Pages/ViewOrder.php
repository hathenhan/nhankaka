<?php

namespace App\Filament\Resources\Sales\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Support\Fields;
use App\Jobs\Crm\PushOrderToCrm;
use App\Models\Order;
use App\Support\Provinces;
use App\Support\Vn;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function resolveRecord(int|string $key): Order
    {
        /** @var Order $order */
        $order = parent::resolveRecord($key);

        return $order->load(['items', 'payments', 'statusHistories.user']);
    }

    public function getTitle(): string
    {
        return 'Đơn hàng '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->statusActions(),
            $this->recordPaymentAction(),
            $this->cancelAction(),
            ActionGroup::make([
                $this->editDetailsAction(),
                $this->noteAction(),
                $this->resendCrmAction(),
                Action::make('print')
                    ->label('In đơn')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (): string => OrderResource::getUrl('print', ['record' => $this->getRecord()]), shouldOpenInNewTab: true),
            ])->label('Khác')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray'),
        ];
    }

    /**
     * One button per status the order can move to (cancelling has its own action).
     *
     * @return list<Action>
     */
    private function statusActions(): array
    {
        $actions = [];

        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipping, OrderStatus::Completed, OrderStatus::Refunded] as $to) {
            $actions[] = Action::make('moveTo'.ucfirst($to->value))
                ->label(match ($to) {
                    OrderStatus::Confirmed => 'Xác nhận đơn',
                    OrderStatus::Processing => 'Bắt đầu xử lý',
                    OrderStatus::Shipping => 'Giao hàng',
                    OrderStatus::Completed => 'Hoàn thành',
                    default => 'Đã hoàn tiền',
                })
                ->icon(Heroicon::OutlinedArrowRight)
                ->color($to === OrderStatus::Refunded ? 'gray' : 'primary')
                ->authorize('update')
                ->visible(fn (): bool => in_array($to, OrderOperations::nextStatuses($this->getRecord()), true))
                ->modalHeading('Chuyển đơn sang "'.$to->label().'"')
                ->modalSubmitActionLabel('Chuyển trạng thái')
                ->schema([Textarea::make('note')->label('Ghi chú (không bắt buộc)')->rows(2)->maxLength(500)])
                ->action(function (array $data) use ($to): void {
                    $this->guard(function () use ($to, $data): void {
                        OrderOperations::transition($this->getRecord(), $to, $data['note'] ?? null, auth()->id());
                        Notification::make()->title('Đã chuyển đơn sang "'.$to->label().'"')->success()->send();
                    });
                });
        }

        return $actions;
    }

    private function cancelAction(): Action
    {
        return Action::make('cancelOrder')
            ->label('Huỷ đơn')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('update')
            ->visible(fn (): bool => $this->getRecord()->canBeCancelled())
            ->requiresConfirmation()
            ->modalHeading('Huỷ đơn hàng')
            ->modalDescription('Đơn đã huỷ không thể mở lại. Nếu khách đã thanh toán, hãy đánh dấu "Đã hoàn tiền" sau khi hoàn tiền.')
            ->modalSubmitActionLabel('Huỷ đơn')
            ->schema([Textarea::make('reason')->label('Lý do huỷ')->required()->rows(2)->maxLength(500)])
            ->action(function (array $data): void {
                $this->guard(function () use ($data): void {
                    OrderOperations::transition($this->getRecord(), OrderStatus::Cancelled, $data['reason'], auth()->id());
                    Notification::make()->title('Đã huỷ đơn hàng')->success()->send();
                });
            });
    }

    private function recordPaymentAction(): Action
    {
        return Action::make('recordPayment')
            ->label('Ghi nhận thanh toán')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->authorize('update')
            ->visible(fn (): bool => OrderOperations::collectable($this->getRecord()) > 0)
            ->modalHeading('Ghi nhận thanh toán')
            ->modalDescription('Dùng khi khách trả tiền mặt, chuyển khoản trực tiếp hoặc quẹt thẻ tại quầy. Giao dịch qua cổng online được ghi nhận tự động.')
            ->fillForm(fn (): array => ['amount' => OrderOperations::collectable($this->getRecord()), 'method' => 'cash'])
            ->schema([
                Fields::money('amount', 'Số tiền thu')->required()->minValue(1)
                    ->helperText(fn (): string => 'Còn phải thu tối đa '.number_format(OrderOperations::collectable($this->getRecord()), 0, ',', '.').'đ.'),
                Select::make('method')->label('Hình thức')->options(OrderOperations::MANUAL_METHODS)->required()->native(false),
                Textarea::make('note')->label('Ghi chú (số chứng từ, người thu…)')->rows(2)->maxLength(500),
            ])
            ->action(function (array $data): void {
                $this->guard(function () use ($data): void {
                    OrderOperations::recordPayment($this->getRecord(), (int) $data['amount'], $data['method'], $data['note'] ?? null, auth()->id());
                    Notification::make()->title('Đã ghi nhận thanh toán')->success()->send();
                });
            });
    }

    private function editDetailsAction(): Action
    {
        return Action::make('editDetails')
            ->label('Sửa thông tin giao nhận / hoá đơn')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize('update')
            ->visible(fn (): bool => in_array($this->getRecord()->status, [OrderStatus::Pending, OrderStatus::Confirmed], true))
            ->modalHeading('Sửa thông tin giao nhận và hoá đơn')
            ->modalWidth('3xl')
            ->fillForm(fn (): array => $this->getRecord()->only([
                'customer_name', 'customer_phone', 'customer_email', 'province_code', 'ward', 'address_line',
                'wants_vat_invoice', 'company_name', 'company_tax_code', 'company_address',
            ]))
            ->schema([Grid::make(2)->schema([
                TextInput::make('customer_name')->label('Họ tên')->required()->maxLength(255),
                TextInput::make('customer_phone')->label('Điện thoại')->required()->maxLength(20)
                    ->rule(static fn () => Fields::rule(static fn (string $phone): ?string => Vn::isValidPhone($phone) ? null : 'Số điện thoại không hợp lệ.')),
                TextInput::make('customer_email')->label('Email')->email()->maxLength(255),
                Select::make('province_code')->label('Tỉnh / thành phố')->options(Provinces::options())->searchable()->native(false)->in(Provinces::codes()),
                TextInput::make('ward')->label('Phường / xã')->maxLength(255),
                TextInput::make('address_line')->label('Địa chỉ cụ thể')->maxLength(500),
                Toggle::make('wants_vat_invoice')->label('Khách cần xuất hoá đơn VAT')->live()->columnSpanFull(),
                TextInput::make('company_name')->label('Tên công ty')->maxLength(255)->requiredIf('wants_vat_invoice', true),
                TextInput::make('company_tax_code')->label('Mã số thuế')->maxLength(20)->requiredIf('wants_vat_invoice', true),
                TextInput::make('company_address')->label('Địa chỉ công ty')->maxLength(500)->columnSpanFull(),
            ])])
            ->action(function (array $data): void {
                $order = $this->getRecord();

                if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Confirmed], true)) {
                    Notification::make()->title('Đơn đã chuyển sang bước xử lý, không thể sửa thông tin nữa.')->danger()->send();

                    return;
                }

                $data['province_name'] = filled($data['province_code'] ?? null) ? Provinces::name($data['province_code']) : null;
                $order->update($data);
                OrderOperations::addNote($order, 'Nhân viên cập nhật thông tin giao nhận / hoá đơn.', auth()->id());
                $order->load('statusHistories.user');

                Notification::make()->title('Đã lưu thông tin đơn hàng')->success()->send();
            });
    }

    private function noteAction(): Action
    {
        return Action::make('addNote')
            ->label('Thêm ghi chú nội bộ')
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->authorize('update')
            ->modalHeading('Ghi chú nội bộ')
            ->modalDescription('Chỉ nhân viên nhìn thấy, hiển thị trong lịch sử đơn hàng.')
            ->schema([Textarea::make('note')->label('Nội dung')->required()->rows(3)->maxLength(1000)])
            ->action(function (array $data): void {
                OrderOperations::addNote($this->getRecord(), $data['note'], auth()->id());
                $this->getRecord()->load('statusHistories.user');

                Notification::make()->title('Đã thêm ghi chú')->success()->send();
            });
    }

    private function resendCrmAction(): Action
    {
        return Action::make('resendCrm')
            ->label('Đẩy lại CRM')
            ->icon(Heroicon::OutlinedArrowPath)
            ->authorize('update')
            ->visible(fn (): bool => class_exists(PushOrderToCrm::class) && ! $this->getRecord()->isSyncedToCrm())
            ->requiresConfirmation()
            ->modalDescription('Đưa đơn vào hàng đợi để đồng bộ lại sang CRM Toshiko.')
            ->action(function (): void {
                if (! config('crm.enabled')) {
                    Notification::make()->title('CRM đang tắt')->body('Bật CRM_ENABLED trong cấu hình máy chủ trước khi đẩy đơn.')->warning()->send();

                    return;
                }

                PushOrderToCrm::dispatch($this->getRecord());
                Notification::make()->title('Đã đưa đơn vào hàng đợi đồng bộ CRM')->success()->send();
            });
    }

    /**
     * Run a state change, turning a refused transition into a notification instead of an error page.
     */
    private function guard(callable $change): void
    {
        try {
            $change();
        } catch (DomainException $e) {
            Notification::make()->title('Không thực hiện được')->body($e->getMessage())->danger()->send();
        }

        $this->refreshRecord();
    }

    private function refreshRecord(): void
    {
        $this->record = $this->resolveRecord($this->getRecord()->getKey());
    }
}
