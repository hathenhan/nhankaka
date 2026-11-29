<?php

namespace Tests\Feature\Models;

use App\Enums\BannerPlacement;
use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Enums\DepositStatus;
use App\Enums\FooterGroup;
use App\Enums\InstallmentType;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\LineType;
use App\Enums\NavGroup;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Enums\QuoteNeed;
use App\Enums\QuoteStatus;
use App\Enums\Region;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Enums\StockStatus;
use App\Enums\StoreType;
use App\Enums\UserRole;
use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnumsTest extends TestCase
{
    /**
     * Enum => backing values exactly as docs/ARCHITECTURE.md §4 lists them.
     */
    private const CONTRACT = [
        NavGroup::class => ['health', 'industrial'],
        StockStatus::class => ['in_stock', 'out_of_stock', 'preorder', 'contact'],
        RentalUnit::class => ['day', 'week', 'month'],
        CouponType::class => ['fixed', 'percent'],
        CouponScope::class => ['all', 'categories', 'products'],
        OrderStatus::class => ['pending', 'confirmed', 'processing', 'shipping', 'completed', 'cancelled', 'refunded'],
        PaymentStatus::class => ['unpaid', 'deposit_paid', 'paid', 'refunded', 'failed'],
        PaymentOption::class => ['full', 'deposit'],
        LineType::class => ['sale', 'rental'],
        PaymentPurpose::class => ['full', 'deposit', 'remaining'],
        PaymentTxnStatus::class => ['pending', 'succeeded', 'failed', 'cancelled', 'expired', 'refunded'],
        InstallmentType::class => ['credit_card', 'finance_company'],
        DepositStatus::class => ['pending', 'held', 'refunded', 'forfeited'],
        RentalContractStatus::class => ['pending', 'active', 'extended', 'returned', 'cancelled'],
        QuoteNeed::class => ['buy', 'rent', 'battery_buy', 'battery_rent', 'maintenance', 'other'],
        QuoteStatus::class => ['new', 'contacted', 'quoted', 'won', 'lost'],
        LeadType::class => ['callback', 'consult', 'contact', 'installment', 'showroom'],
        LeadStatus::class => ['new', 'contacted', 'converted', 'invalid'],
        FooterGroup::class => ['policy', 'guide', 'about'],
        StoreType::class => ['showroom', 'dealer'],
        Region::class => ['north', 'central', 'south'],
        BannerPlacement::class => ['home_hero', 'home_mid', 'category_top', 'popup'],
        UserRole::class => ['admin', 'manager', 'sales', 'content'],
    ];

    private const WITH_COLOR = [
        OrderStatus::class, PaymentStatus::class, PaymentTxnStatus::class, QuoteStatus::class,
        LeadStatus::class, RentalContractStatus::class, DepositStatus::class, StockStatus::class,
    ];

    /**
     * @return array<string, array{0: class-string<BackedEnum>, 1: list<string>}>
     */
    public static function enumProvider(): array
    {
        $cases = [];

        foreach (self::CONTRACT as $enum => $values) {
            $cases[class_basename($enum)] = [$enum, $values];
        }

        return $cases;
    }

    public function test_every_enum_of_the_contract_exists(): void
    {
        $this->assertCount(23, self::CONTRACT);

        foreach (array_keys(self::CONTRACT) as $enum) {
            $this->assertTrue(enum_exists($enum), "Enum [{$enum}] is missing.");
            $this->assertFileExists(app_path('Enums/'.class_basename($enum).'.php'));
        }
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @param  list<string>  $values
     */
    #[DataProvider('enumProvider')]
    public function test_enum_values_match_the_contract_and_fit_the_column(string $enum, array $values): void
    {
        $this->assertSame($values, array_map(fn (BackedEnum $case): string => $case->value, $enum::cases()));
        $this->assertSame($values, $enum::values());

        foreach ($values as $value) {
            $this->assertLessThanOrEqual(30, strlen($value), 'Enum columns are string(30).');
        }
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     */
    #[DataProvider('enumProvider')]
    public function test_enum_has_distinct_vietnamese_labels_and_filament_labels(string $enum): void
    {
        $this->assertContains(HasLabel::class, class_implements($enum));

        $labels = [];

        foreach ($enum::cases() as $case) {
            $label = $case->label();

            $this->assertNotSame('', trim($label));
            $this->assertNotSame($case->value, $label, "{$enum}::{$case->name} needs a human label.");
            $this->assertSame($label, $case->getLabel());
            $labels[] = $label;
        }

        $this->assertSame($labels, array_values(array_unique($labels)), "Labels of {$enum} must be distinct.");
        $this->assertSame(array_combine($enum::values(), $labels), $enum::options());
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     */
    #[DataProvider('enumProvider')]
    public function test_status_enums_have_a_filament_colour(string $enum): void
    {
        $implementsColor = in_array(HasColor::class, class_implements($enum), true);

        $this->assertSame(in_array($enum, self::WITH_COLOR, true), $implementsColor);

        if ($implementsColor) {
            foreach ($enum::cases() as $case) {
                $this->assertContains($case->getColor(), ['gray', 'primary', 'info', 'success', 'warning', 'danger']);
            }
        }
    }

    public function test_labels_use_vietnamese_diacritics(): void
    {
        $this->assertSame('Chờ xác nhận', OrderStatus::Pending->label());
        $this->assertSame('Đã xác nhận', OrderStatus::Confirmed->label());
        $this->assertSame('Đang xử lý', OrderStatus::Processing->label());
        $this->assertSame('Đang giao', OrderStatus::Shipping->label());
        $this->assertSame('Hoàn thành', OrderStatus::Completed->label());
        $this->assertSame('Đã huỷ', OrderStatus::Cancelled->label());
        $this->assertSame('Đã hoàn tiền', OrderStatus::Refunded->label());
        $this->assertSame('Còn hàng', StockStatus::InStock->label());
        $this->assertSame('Đã thanh toán', PaymentStatus::Paid->label());
        $this->assertSame('Tháng', RentalUnit::Month->label());
        $this->assertSame('tháng', RentalUnit::Month->unitLabel());
        $this->assertSame('Miền Trung', Region::Central->label());
    }

    public function test_rental_unit_days(): void
    {
        $this->assertSame(1, RentalUnit::Day->days());
        $this->assertSame(7, RentalUnit::Week->days());
        $this->assertSame(30, RentalUnit::Month->days());
    }

    public function test_order_status_transition_matrix(): void
    {
        $allowed = [
            'pending' => ['confirmed', 'cancelled'],
            'confirmed' => ['processing', 'cancelled'],
            'processing' => ['shipping', 'cancelled'],
            'shipping' => ['completed'],
            'completed' => ['refunded'],
            'cancelled' => ['refunded'],
            'refunded' => [],
        ];

        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                $this->assertSame(
                    in_array($to->value, $allowed[$from->value], true),
                    $from->canTransitionTo($to),
                    "{$from->value} → {$to->value}",
                );
            }

            $this->assertSame($allowed[$from->value], array_map(fn (OrderStatus $s): string => $s->value, $from->allowedTransitions()));
        }
    }

    public function test_order_status_helpers(): void
    {
        $this->assertTrue(OrderStatus::Refunded->isFinal());
        $this->assertFalse(OrderStatus::Completed->isFinal());
        $this->assertFalse(OrderStatus::Cancelled->isFinal());

        $this->assertTrue(OrderStatus::Pending->isOpen());
        $this->assertTrue(OrderStatus::Shipping->isOpen());
        $this->assertFalse(OrderStatus::Completed->isOpen());
        $this->assertFalse(OrderStatus::Cancelled->isOpen());

        $this->assertSame(OrderStatus::Pending, OrderStatus::from('pending'));
        $this->assertNull(OrderStatus::tryFrom('unknown'));
    }
}
