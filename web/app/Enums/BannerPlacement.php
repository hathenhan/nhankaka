<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Slot a banner is rendered in.
 */
enum BannerPlacement: string implements HasLabel
{
    use HasOptions;

    case HomeHero = 'home_hero';
    case HomeMid = 'home_mid';
    case CategoryTop = 'category_top';
    case Popup = 'popup';

    public function label(): string
    {
        return match ($this) {
            self::HomeHero => 'Trang chủ – banner chính',
            self::HomeMid => 'Trang chủ – banner giữa trang',
            self::CategoryTop => 'Đầu trang danh mục',
            self::Popup => 'Popup',
        };
    }
}
