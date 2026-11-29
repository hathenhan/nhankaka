<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Which sale lines a coupon may discount.
 */
enum CouponScope: string implements HasLabel
{
    use HasOptions;

    case All = 'all';
    case Categories = 'categories';
    case Products = 'products';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Toàn bộ sản phẩm',
            self::Categories => 'Theo danh mục',
            self::Products => 'Theo sản phẩm',
        };
    }
}
