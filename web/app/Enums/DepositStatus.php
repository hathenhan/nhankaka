<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * State of a refundable rental deposit.
 */
enum DepositStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case Pending = 'pending';
    case Held = 'held';
    case Refunded = 'refunded';
    case Forfeited = 'forfeited';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ thu cọc',
            self::Held => 'Đang giữ cọc',
            self::Refunded => 'Đã hoàn cọc',
            self::Forfeited => 'Khấu trừ cọc',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Held => 'info',
            self::Refunded => 'success',
            self::Forfeited => 'danger',
        };
    }
}
