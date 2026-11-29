<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Sales region of Vietnam.
 */
enum Region: string implements HasLabel
{
    use HasOptions;

    case North = 'north';
    case Central = 'central';
    case South = 'south';

    public function label(): string
    {
        return match ($this) {
            self::North => 'Miền Bắc',
            self::Central => 'Miền Trung',
            self::South => 'Miền Nam',
        };
    }
}
