<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Role of a back-office user (table `users`, panel `/backend`).
 */
enum UserRole: string implements HasLabel
{
    use HasOptions;

    case Admin = 'admin';
    case Manager = 'manager';
    case Sales = 'sales';
    case Content = 'content';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Quản trị viên',
            self::Manager => 'Quản lý',
            self::Sales => 'Nhân viên kinh doanh',
            self::Content => 'Biên tập nội dung',
        };
    }
}
