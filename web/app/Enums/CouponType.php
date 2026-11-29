<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * How a coupon value is interpreted.
 */
enum CouponType: string implements HasLabel
{
    use HasOptions;

    case Fixed = 'fixed';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Giảm số tiền cố định',
            self::Percent => 'Giảm theo phần trăm',
        };
    }
}
