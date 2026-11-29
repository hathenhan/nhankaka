<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * State of a single payment transaction.
 */
enum PaymentTxnStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Đang chờ',
            self::Succeeded => 'Thành công',
            self::Failed => 'Thất bại',
            self::Cancelled => 'Đã huỷ',
            self::Expired => 'Hết hạn',
            self::Refunded => 'Đã hoàn tiền',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Succeeded => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
            self::Expired => 'gray',
            self::Refunded => 'info',
        };
    }
}
