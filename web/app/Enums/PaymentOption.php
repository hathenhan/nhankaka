<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Whether the customer pays everything now or only a deposit.
 */
enum PaymentOption: string implements HasLabel
{
    use HasOptions;

    case Full = 'full';
    case Deposit = 'deposit';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Thanh toán toàn bộ',
            self::Deposit => 'Đặt cọc trước',
        };
    }
}
