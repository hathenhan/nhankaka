<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a lead came from.
 */
enum LeadType: string implements HasLabel
{
    use HasOptions;

    case Callback = 'callback';
    case Consult = 'consult';
    case Contact = 'contact';
    case Installment = 'installment';
    case Showroom = 'showroom';

    public function label(): string
    {
        return match ($this) {
            self::Callback => 'Yêu cầu gọi lại',
            self::Consult => 'Tư vấn sản phẩm',
            self::Contact => 'Liên hệ',
            self::Installment => 'Đăng ký trả góp',
            self::Showroom => 'Đặt lịch trải nghiệm tại showroom',
        };
    }
}
