<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * What a single payment transaction pays for.
 */
enum PaymentPurpose: string implements HasLabel
{
    use HasOptions;

    case Full = 'full';
    case Deposit = 'deposit';
    case Remaining = 'remaining';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Thanh toán toàn bộ',
            self::Deposit => 'Đặt cọc',
            self::Remaining => 'Thanh toán phần còn lại',
        };
    }
}
