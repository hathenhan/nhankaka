<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Billing unit of a rental plan.
 */
enum RentalUnit: string implements HasLabel
{
    use HasOptions;

    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    public function label(): string
    {
        return match ($this) {
            self::Day => 'Ngày',
            self::Week => 'Tuần',
            self::Month => 'Tháng',
        };
    }

    /**
     * Lower-case unit for running text: "1.200.000đ/tháng", "tối thiểu 3 tháng".
     */
    public function unitLabel(): string
    {
        return match ($this) {
            self::Day => 'ngày',
            self::Week => 'tuần',
            self::Month => 'tháng',
        };
    }

    /**
     * Nominal length in days, for comparing plans of different units.
     */
    public function days(): int
    {
        return match ($this) {
            self::Day => 1,
            self::Week => 7,
            self::Month => 30,
        };
    }
}
