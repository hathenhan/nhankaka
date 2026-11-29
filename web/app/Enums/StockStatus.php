<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Stock availability of a product.
 */
enum StockStatus: string implements HasColor, HasLabel
{
    use HasOptions;

    case InStock = 'in_stock';
    case OutOfStock = 'out_of_stock';
    case Preorder = 'preorder';
    case Contact = 'contact';

    public function label(): string
    {
        return match ($this) {
            self::InStock => 'Còn hàng',
            self::OutOfStock => 'Hết hàng',
            self::Preorder => 'Đặt trước',
            self::Contact => 'Liên hệ',
        };
    }

    /**
     * Filament badge colour.
     */
    public function getColor(): string
    {
        return match ($this) {
            self::InStock => 'success',
            self::OutOfStock => 'danger',
            self::Preorder => 'warning',
            self::Contact => 'gray',
        };
    }
}
