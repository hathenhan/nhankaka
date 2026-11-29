<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Aggregate payment state of an order (see ARCHITECTURE §6).
 */
enum PaymentStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case Unpaid = 'unpaid';
    case DepositPaid = 'deposit_paid';
    case Paid = 'paid';
    case Refunded = 'refunded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Chưa thanh toán',
            self::DepositPaid => 'Đã đặt cọc',
            self::Paid => 'Đã thanh toán',
            self::Refunded => 'Đã hoàn tiền',
            self::Failed => 'Thanh toán thất bại',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Unpaid => 'gray',
            self::DepositPaid => 'warning',
            self::Paid => 'success',
            self::Refunded => 'info',
            self::Failed => 'danger',
        };
    }
}
