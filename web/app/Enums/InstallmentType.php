<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Kind of instalment provider.
 */
enum InstallmentType: string implements HasLabel
{
    use HasOptions;

    case CreditCard = 'credit_card';
    case FinanceCompany = 'finance_company';

    public function label(): string
    {
        return match ($this) {
            self::CreditCard => 'Thẻ tín dụng',
            self::FinanceCompany => 'Công ty tài chính',
        };
    }
}
