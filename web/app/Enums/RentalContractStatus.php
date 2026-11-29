<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Lifecycle of a rental contract.
 */
enum RentalContractStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case Pending = 'pending';
    case Active = 'active';
    case Extended = 'extended';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ bàn giao',
            self::Active => 'Đang thuê',
            self::Extended => 'Đã gia hạn',
            self::Returned => 'Đã trả thiết bị',
            self::Cancelled => 'Đã huỷ',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Active => 'success',
            self::Extended => 'info',
            self::Returned => 'gray',
            self::Cancelled => 'danger',
        };
    }
}
