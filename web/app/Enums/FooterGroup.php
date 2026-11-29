<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Footer column a CMS page is listed in.
 */
enum FooterGroup: string implements HasLabel
{
    use HasOptions;

    case Policy = 'policy';
    case Guide = 'guide';
    case About = 'about';

    public function label(): string
    {
        return match ($this) {
            self::Policy => 'Chính sách',
            self::Guide => 'Hướng dẫn',
            self::About => 'Về Toshiko',
        };
    }
}
