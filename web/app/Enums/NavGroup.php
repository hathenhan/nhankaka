<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Industry group a category belongs to (drives the mega menu and the home rails).
 */
enum NavGroup: string implements HasLabel
{
    use HasOptions;

    case Health = 'health';
    case Industrial = 'industrial';

    public function label(): string
    {
        return match ($this) {
            self::Health => 'Chăm sóc sức khỏe',
            self::Industrial => 'Thiết bị công nghiệp',
        };
    }
}
