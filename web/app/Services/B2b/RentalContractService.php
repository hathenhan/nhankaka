<?php

namespace App\Services\B2b;

use App\Enums\DepositStatus;
use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RentalContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rental contracts: one per rental order line, created once the order is confirmed.
 *
 * - `createForOrder()` is idempotent (one contract per `order_item_id`) and keeps `deposit_status` in step with
 *   `orders.paid_total`.
 * - `syncStatuses()` (daily command) activates contracts on their start date and computes `next_billing_date`
 *   of monthly contracts.
 * - `extend()`, `markReturned()`, `refundDeposit()`, `forfeitDeposit()` are called by the admin panel and refuse
 *   invalid states with a DomainException carrying a Vietnamese message.
 *
 * `deposit_amount` of a contract is the total refundable deposit of the order line (already multiplied by quantity).
 */
class RentalContractService
{
    /**
     * Order statuses from which rental contracts exist.
     *
     * @var list<OrderStatus>
     */
    private const CONTRACT_STATUSES = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipping, OrderStatus::Completed];

    /**
     * Creates the missing contracts of a confirmed order and refreshes the deposit status of all of them.
     *
     * @return Collection<int, RentalContract> every contract of the order
     */
    public function createForOrder(Order $order): Collection
    {
        return DB::transaction(function () use ($order): Collection {
            // Serialise concurrent listeners (OrderStatusChanged + OrderPaid) on the order row.
            $fresh = Order::query()->whereKey($order->getKey())->lockForUpdate()->first() ?? $order;

            if (! in_array($fresh->status, self::CONTRACT_STATUSES, true)) {
                return new Collection;
            }

            $existing = RentalContract::query()->where('order_id', $fresh->id)->pluck('order_item_id')->all();

            $items = OrderItem::query()
                ->where('order_id', $fresh->id)
                ->where('line_type', LineType::Rental->value)
                ->whereNotIn('id', $existing === [] ? [0] : $existing)
                ->orderBy('id')
                ->get();

            foreach ($items as $item) {
                $this->createContract($fresh, $item);
            }

            $this->syncDeposits($fresh);

            return RentalContract::query()->where('order_id', $fresh->id)->orderBy('id')->get();
        });
    }

    /**
     * deposit_status pending → held once the order's paid_total covers the order's rental deposits.
     */
    public function syncDeposits(Order $order): int
    {
        $contracts = RentalContract::query()
            ->where('order_id', $order->id)
            ->where('deposit_status', DepositStatus::Pending->value)
            ->where('deposit_amount', '>', 0)
            ->whereNotIn('status', [RentalContractStatus::Cancelled->value, RentalContractStatus::Returned->value])
            ->get();

        if ($contracts->isEmpty()) {
            return 0;
        }

        $paid = (int) Order::query()->whereKey($order->id)->value('paid_total');
        $required = (int) RentalContract::query()->where('order_id', $order->id)->sum('deposit_amount');

        if ($paid < $required) {
            return 0;
        }

        foreach ($contracts as $contract) {
            $contract->update(['deposit_status' => DepositStatus::Held]);
        }

        return $contracts->count();
    }

    /**
     * Daily maintenance: pending → active on the start date (cancelled when the order was cancelled or
     * refunded), and next_billing_date of monthly contracts.
     *
     * @return array{activated: int, cancelled: int, billing: int}
     */
    public function syncStatuses(?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::instance($today ?? now())->startOfDay();
        $result = ['activated' => 0, 'cancelled' => 0, 'billing' => 0];

        RentalContract::query()
            ->whereIn('status', [RentalContractStatus::Pending->value, RentalContractStatus::Active->value, RentalContractStatus::Extended->value])
            ->with('order:id,status')
            ->orderBy('id')
            ->each(function (RentalContract $contract) use ($today, &$result): void {
                $orderStatus = $contract->order?->status;

                if ($contract->status === RentalContractStatus::Pending && in_array($orderStatus, [OrderStatus::Cancelled, OrderStatus::Refunded], true)) {
                    $contract->update(['status' => RentalContractStatus::Cancelled, 'next_billing_date' => null]);
                    $result['cancelled']++;

                    return;
                }

                if ($contract->status === RentalContractStatus::Pending && $contract->start_date->startOfDay()->lte($today)) {
                    $contract->status = RentalContractStatus::Active;
                    $result['activated']++;
                }

                $billing = $this->nextBillingDate($contract, $today);

                if ($contract->isDirty('status') || ! $this->sameDate($contract->next_billing_date, $billing)) {
                    if (! $contract->isDirty('status')) {
                        $result['billing']++;
                    }

                    $contract->next_billing_date = $billing;
                    $contract->save();
                }
            });

        return $result;
    }

    /**
     * Next billing date of a monthly contract: the first start + N months (N ≥ 1) that is not in the past
     * and before the end date; null for day / week contracts and when no further billing is due.
     */
    public function nextBillingDate(RentalContract $contract, ?CarbonInterface $today = null): ?CarbonImmutable
    {
        if ($contract->unit !== RentalUnit::Month || $contract->status === RentalContractStatus::Returned || $contract->status === RentalContractStatus::Cancelled) {
            return null;
        }

        $today = CarbonImmutable::instance($today ?? now())->startOfDay();
        $start = CarbonImmutable::instance($contract->start_date)->startOfDay();
        $end = CarbonImmutable::instance($contract->end_date)->startOfDay();

        for ($n = 1; $n <= 600; $n++) {
            $date = $start->addMonthsNoOverflow($n);

            if ($date->gte($end)) {
                return null;
            }

            if ($date->gte($today)) {
                return $date;
            }
        }

        return null;
    }

    /**
     * Extend an ongoing contract to a later end date.
     *
     * @throws DomainException
     */
    public function extend(RentalContract $contract, CarbonInterface $newEnd): RentalContract
    {
        return DB::transaction(function () use ($contract, $newEnd): RentalContract {
            $contract = $this->lock($contract);

            if (! $contract->isOngoing()) {
                throw new DomainException('Chỉ gia hạn được hợp đồng đang thuê.');
            }

            $newEnd = CarbonImmutable::instance($newEnd)->startOfDay();

            if ($newEnd->lte(CarbonImmutable::instance($contract->end_date)->startOfDay())) {
                throw new DomainException('Ngày kết thúc mới phải sau ngày kết thúc hiện tại ('.$contract->end_date->format('d/m/Y').').');
            }

            $contract->end_date = $newEnd;
            $contract->status = RentalContractStatus::Extended;
            $contract->next_billing_date = $this->nextBillingDate($contract);
            $contract->save();

            return $contract;
        });
    }

    /**
     * Equipment is back: the contract ends and a held deposit becomes ready to be refunded or forfeited.
     *
     * @throws DomainException
     */
    public function markReturned(RentalContract $contract, ?CarbonInterface $at = null): RentalContract
    {
        return DB::transaction(function () use ($contract, $at): RentalContract {
            $contract = $this->lock($contract);

            if (! $contract->isOngoing()) {
                throw new DomainException('Chỉ ghi nhận trả thiết bị cho hợp đồng đang thuê.');
            }

            $contract->status = RentalContractStatus::Returned;
            $contract->returned_at = $at ?? now();
            $contract->next_billing_date = null;
            $contract->save();

            return $contract;
        });
    }

    /**
     * @throws DomainException
     */
    public function refundDeposit(RentalContract $contract): RentalContract
    {
        return $this->closeDeposit($contract, DepositStatus::Refunded, null);
    }

    /**
     * @throws DomainException
     */
    public function forfeitDeposit(RentalContract $contract, ?string $reason = null): RentalContract
    {
        return $this->closeDeposit($contract, DepositStatus::Forfeited, $reason);
    }

    private function closeDeposit(RentalContract $contract, DepositStatus $to, ?string $reason): RentalContract
    {
        return DB::transaction(function () use ($contract, $to, $reason): RentalContract {
            $contract = $this->lock($contract);
            $verb = $to === DepositStatus::Refunded ? 'hoàn' : 'khấu trừ';

            if (! in_array($contract->status, [RentalContractStatus::Returned, RentalContractStatus::Cancelled], true)) {
                throw new DomainException("Chỉ {$verb} cọc sau khi khách đã trả thiết bị hoặc hợp đồng đã huỷ.");
            }

            if ($contract->deposit_status !== DepositStatus::Held) {
                throw new DomainException(match ($contract->deposit_status) {
                    DepositStatus::Pending => "Chưa thu tiền cọc nên không thể {$verb} cọc.",
                    default => 'Tiền cọc đã được xử lý ('.mb_strtolower($contract->deposit_status->label()).').',
                });
            }

            $contract->deposit_status = $to;

            if ($to === DepositStatus::Forfeited && filled($reason)) {
                $contract->note = trim(($contract->note ? $contract->note."\n" : '').'Khấu trừ cọc: '.trim((string) $reason));
            }

            $contract->save();

            return $contract;
        });
    }

    private function createContract(Order $order, OrderItem $item): RentalContract
    {
        $unit = $item->rental_unit ?? RentalUnit::Month;
        $start = CarbonImmutable::instance($item->rental_start_date ?? $order->confirmed_at ?? now())->startOfDay();
        $end = $item->rental_end_date !== null
            ? CarbonImmutable::instance($item->rental_end_date)->startOfDay()
            : $this->endDate($start, $unit, max(1, (int) $item->rental_duration));

        $contract = new RentalContract([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'customer_id' => $order->customer_id,
            'product_id' => $item->product_id,
            'quantity' => max(1, (int) $item->quantity),
            'unit' => $unit,
            'price_per_unit' => (int) $item->unit_price,
            'start_date' => $start,
            'end_date' => $end,
            'deposit_amount' => (int) $item->rental_deposit,
            'deposit_status' => DepositStatus::Pending,
            'status' => RentalContractStatus::Pending,
        ]);
        $contract->next_billing_date = $this->nextBillingDate($contract, $start);
        $contract->save();

        return $contract;
    }

    private function endDate(CarbonImmutable $start, RentalUnit $unit, int $duration): CarbonImmutable
    {
        return match ($unit) {
            RentalUnit::Day => $start->addDays($duration),
            RentalUnit::Week => $start->addWeeks($duration),
            RentalUnit::Month => $start->addMonthsNoOverflow($duration),
        };
    }

    private function lock(RentalContract $contract): RentalContract
    {
        $fresh = RentalContract::query()->whereKey($contract->getKey())->lockForUpdate()->firstOrFail();

        // Keep the caller's instance current too (the admin panel keeps using it).
        $contract->setRawAttributes($fresh->getRawOriginal(), true);

        return $contract;
    }

    private function sameDate(?CarbonInterface $a, ?CarbonInterface $b): bool
    {
        return $a === null || $b === null ? $a === $b : $a->toDateString() === $b->toDateString();
    }
}
