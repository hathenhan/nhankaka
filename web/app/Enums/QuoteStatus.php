<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Sales pipeline state of a quote request.
 */
enum QuoteStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case New = 'new';
    case Contacted = 'contacted';
    case Quoted = 'quoted';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Mới',
            self::Contacted => 'Đã liên hệ',
            self::Quoted => 'Đã báo giá',
            self::Won => 'Chốt đơn',
            self::Lost => 'Không thành công',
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
            self::Quoted => 'primary',
            self::Won => 'success',
            self::Lost => 'gray',
        };
    }
}
