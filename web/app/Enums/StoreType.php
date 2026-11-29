<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of point of sale.
 */
enum StoreType: string implements HasLabel
{
    use HasOptions;

    case Showroom = 'showroom';
    case Dealer = 'dealer';

    public function label(): string
    {
        return match ($this) {
            self::Showroom => 'Showroom',
            self::Dealer => 'Đại lý',
        };
    }
}
