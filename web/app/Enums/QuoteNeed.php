<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * What a B2B customer asks a quote for.
 */
enum QuoteNeed: string implements HasLabel
{
    use HasOptions;

    case Buy = 'buy';
    case Rent = 'rent';
    case BatteryBuy = 'battery_buy';
    case BatteryRent = 'battery_rent';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Buy => 'Mua thiết bị',
            self::Rent => 'Thuê thiết bị',
            self::BatteryBuy => 'Mua pin / ắc quy xe nâng',
            self::BatteryRent => 'Thuê pin xe nâng',
            self::Maintenance => 'Bảo trì, sửa chữa',
            self::Other => 'Nhu cầu khác',
        };
    }
}
