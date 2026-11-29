<?php

namespace App\Filament\Resources\Sales\RentalContracts;

use App\Enums\DepositStatus;
use App\Enums\RentalContractStatus;
use App\Models\RentalContract;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lifecycle of a rental contract, each step re-checked under a row lock so two staff
 * members cannot apply conflicting moves.
 */
final class RentalContractOperations
{
    /**
     * Hand the equipment over: pending → active. A deposit that was received is marked held.
     */
    public static function activate(RentalContract $contract, bool $depositReceived): void
    {
        self::locked($contract, static function (RentalContract $row) use ($depositReceived): void {
            if ($row->status !== RentalContractStatus::Pending) {
                throw new DomainException('Chỉ hợp đồng đang chờ bàn giao mới kích hoạt được.');
            }

            $row->status = RentalContractStatus::Active;

            if ($depositReceived && $row->deposit_amount > 0 && $row->deposit_status === DepositStatus::Pending) {
                $row->deposit_status = DepositStatus::Held;
            }
        });
    }

    /**
     * Push the end date out (active / extended contracts only).
     */
    public static function extend(RentalContract $contract, CarbonInterface $newEnd, ?string $note = null): void
    {
        self::locked($contract, static function (RentalContract $row) use ($newEnd, $note): void {
            if (! $row->isOngoing()) {
                throw new DomainException('Chỉ hợp đồng đang thuê mới gia hạn được.');
            }

            if ($newEnd->copy()->startOfDay()->lte($row->end_date)) {
                throw new DomainException('Ngày kết thúc mới phải sau ngày kết thúc hiện tại ('.$row->end_date->format('d/m/Y').').');
            }

            $row->note = self::appendNote($row->note, 'Gia hạn từ '.$row->end_date->format('d/m/Y').' đến '.$newEnd->format('d/m/Y').($note ? ': '.$note : '').'.');
            $row->end_date = $newEnd->copy()->startOfDay();
            $row->status = RentalContractStatus::Extended;
        });
    }

    /**
     * The customer gave the equipment back.
     */
    public static function markReturned(RentalContract $contract, ?string $note = null): void
    {
        self::locked($contract, static function (RentalContract $row) use ($note): void {
            if (! $row->isOngoing()) {
                throw new DomainException('Chỉ hợp đồng đang thuê mới đánh dấu đã trả được.');
            }

            $row->status = RentalContractStatus::Returned;
            $row->returned_at = now();
            $row->next_billing_date = null;

            if ($note) {
                $row->note = self::appendNote($row->note, 'Nhận lại thiết bị: '.$note);
            }
        });
    }

    /**
     * Settle the deposit after the equipment is back: give it back or keep it.
     */
    public static function settleDeposit(RentalContract $contract, bool $refund, ?string $note = null): void
    {
        self::locked($contract, static function (RentalContract $row) use ($refund, $note): void {
            if ($row->deposit_status !== DepositStatus::Held) {
                throw new DomainException('Hợp đồng không có khoản cọc đang giữ.');
            }

            if ($row->isOngoing() || $row->status === RentalContractStatus::Pending) {
                throw new DomainException('Chỉ xử lý tiền cọc sau khi hợp đồng kết thúc.');
            }

            if (! $refund && blank($note)) {
                throw new DomainException('Cần ghi lý do khi khấu trừ tiền cọc.');
            }

            $row->deposit_status = $refund ? DepositStatus::Refunded : DepositStatus::Forfeited;
            $row->note = self::appendNote($row->note, ($refund ? 'Hoàn cọc' : 'Khấu trừ cọc').($note ? ': '.$note : '').'.');
        });
    }

    public static function isOverdue(RentalContract $contract): bool
    {
        return $contract->isOngoing() && $contract->end_date->lt(today());
    }

    public static function isDueSoon(RentalContract $contract, int $days = 7): bool
    {
        return $contract->isOngoing() && ! $contract->end_date->lt(today()) && $contract->end_date->lte(today()->addDays($days));
    }

    /**
     * @param  callable(RentalContract): void  $change
     */
    private static function locked(RentalContract $contract, callable $change): void
    {
        DB::transaction(static function () use ($contract, $change): void {
            $row = RentalContract::query()->whereKey($contract->getKey())->lockForUpdate()->firstOrFail();
            $change($row);
            $row->save();
            $contract->setRawAttributes($row->getAttributes(), true);
        });
    }

    private static function appendNote(?string $existing, string $line): string
    {
        return Str::limit(trim(($existing ? $existing."\n" : '').now()->format('d/m/Y').': '.$line), 4000, '');
    }
}
