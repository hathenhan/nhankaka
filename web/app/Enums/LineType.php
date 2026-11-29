<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of order line.
 */
enum LineType: string implements HasLabel
{
    use HasOptions;

    case Sale = 'sale';
    case Rental = 'rental';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Mua',
            self::Rental => 'Thuê',
        };
    }
}
