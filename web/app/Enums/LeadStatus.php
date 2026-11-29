<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Handling state of a lead.
 */
enum LeadStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case New = 'new';
    case Contacted = 'contacted';
    case Converted = 'converted';
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Mới',
            self::Contacted => 'Đã liên hệ',
            self::Converted => 'Đã chuyển đổi',
            self::Invalid => 'Không hợp lệ',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Contacted => 'info',
            self::Converted => 'success',
            self::Invalid => 'gray',
        };
    }
}
