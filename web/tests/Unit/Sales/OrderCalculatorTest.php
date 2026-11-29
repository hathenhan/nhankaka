<?php

namespace Tests\Unit\Sales;

use App\Enums\PaymentOption;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RentalPlan;
use App\Services\Sales\CartLine;
use App\Services\Sales\OrderCalculator;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Concrete numbers for every amount of docs/ARCHITECTURE.md §6.
 */
class OrderCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private OrderCalculator $calculator;

    private Category $freeCategory;

    private Category $paidCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = app(OrderCalculator::class);
        $this->freeCategory = Category::factory()->create(['free_shipping' => true]);
        $this->paidCategory = Category::factory()->create(['free_shipping' => false]);

        Settings::setMany([
            'shipping.flat_fee' => 50_000,
            'shipping.free_threshold' => 0,
            'checkout.deposit_enabled' => true,
            'checkout.deposit_percent' => 20,
            'checkout.deposit_min_order' => 10_000_000,
            'checkout.deposit_min_amount' => 1_000_000,
        ]);
    }

    private function product(int $price, ?Category $category = null, array $attributes = []): Product
    {
        $product = Product::factory()->create($attributes + ['price' => $price, 'list_price' => null, 'category_id' => ($category ?? $this->freeCategory)->getKey()]);

        return $product->load('category.parent');
    }

    private function sale(Product $product, int $quantity = 1, ?ProductVariant $variant = null): CartLine
    {
        return $this->calculator->saleLine('s'.$product->getKey(), $product, $variant, $quantity);
    }

    private function rental(RentalPlan $plan, int $duration, int $quantity = 1): CartLine
    {
        $product = $plan->product()->with('category.parent')->firstOrFail();

        return $this->calculator->rentalLine('r'.$plan->getKey(), $product, $plan, $duration, $quantity, CarbonImmutable::tomorrow());
    }

    private function plan(string $unit, int $price, int $deposit = 0, ?int $deliveryFee = null, array $attributes = []): RentalPlan
    {
        $product = Product::factory()->create(['allows_rental' => true, 'category_id' => $this->paidCategory->getKey()]);

        return RentalPlan::factory()->create($attributes + [
            'product_id' => $product->getKey(),
            'unit' => $unit,
            'price_per_unit' => $price,
            'deposit_amount' => $deposit,
            'delivery_fee' => $deliveryFee,
            'min_duration' => 1,
            'max_duration' => null,
        ]);
    }

    public function test_an_empty_cart_is_all_zero(): void
    {
        $totals = $this->calculator->totals([]);

        $this->assertSame(0, $totals->itemCount);
        $this->assertSame(0, $totals->grandTotal);
        $this->assertSame(0, $totals->amountDueNow);
        $this->assertSame(0, $totals->shippingFee);
        $this->assertFalse($totals->depositAvailable);
    }

    public function test_sale_lines_add_up_to_the_subtotal(): void
    {
        $totals = $this->calculator->totals([
            $this->sale($this->product(27_990_000), 2),
            $this->sale($this->product(1_500_000), 3),
        ]);

        $this->assertSame(5, $totals->itemCount);
        $this->assertSame(60_480_000, $totals->subtotal);
        $this->assertSame(0, $totals->rentalTotal);
        $this->assertSame(0, $totals->shippingFee);
        $this->assertSame(60_480_000, $totals->grandTotal);
        $this->assertSame(60_480_000, $totals->amountDueNow);
        $this->assertSame(60_480_000, $totals->payable());
        $this->assertSame(0, $totals->payLater());
    }

    public function test_a_running_flash_sale_price_is_charged(): void
    {
        $product = $this->product(20_000_000);
        FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_990_000,
            'quantity_limit' => 5,
            'sold_count' => 2,
        ]);

        $line = $this->sale($product->fresh()->load('category.parent'), 2);

        $this->assertTrue($line->isFlashSale);
        $this->assertSame(15_990_000, $line->unitPrice);
        $this->assertSame(31_980_000, $line->lineTotal);
        $this->assertSame(20_000_000, $line->listPrice);
        $this->assertSame(3, $line->maxQuantity, 'only the remaining flash quota can be bought');
        $this->assertSame(31_980_000, $this->calculator->totals([$line])->subtotal);
    }

    public function test_an_ended_flash_sale_is_ignored(): void
    {
        $product = $this->product(20_000_000);
        FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->ended()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_990_000,
        ]);

        $line = $this->sale($product->fresh()->load('category.parent'));

        $this->assertFalse($line->isFlashSale);
        $this->assertSame(20_000_000, $line->unitPrice);
    }

    public function test_a_variant_price_replaces_the_product_price_and_takes_a_lower_flash_price(): void
    {
        $product = $this->product(20_000_000);
        $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'price' => 22_000_000, 'list_price' => null]);

        $this->assertSame(22_000_000, $this->sale($product, 1, $variant)->unitPrice);

        FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 18_000_000,
        ]);

        $line = $this->sale($product->fresh()->load('category.parent'), 2, $variant);

        $this->assertSame(18_000_000, $line->unitPrice);
        $this->assertSame(36_000_000, $line->lineTotal);
    }

    public function test_percent_coupon_is_capped_by_max_discount(): void
    {
        $lines = [$this->sale($this->product(30_000_000))];

        $uncapped = Coupon::factory()->percent(10)->create();
        $capped = Coupon::factory()->percent(10, 1_000_000)->create();

        $this->assertSame(3_000_000, $this->calculator->totals($lines, $uncapped)->discountTotal);

        $totals = $this->calculator->totals($lines, $capped);

        $this->assertSame(1_000_000, $totals->discountTotal);
        $this->assertSame(29_000_000, $totals->grandTotal);
        $this->assertSame(29_000_000, $totals->amountDueNow);
        $this->assertSame($capped->code, $totals->couponCode);
    }

    public function test_percent_coupon_rounds_down(): void
    {
        $coupon = Coupon::factory()->percent(7)->create();

        $this->assertSame(69_999, $this->calculator->totals([$this->sale($this->product(999_999))], $coupon)->discountTotal);
    }

    public function test_fixed_coupon_larger_than_the_subtotal_never_goes_below_zero(): void
    {
        $coupon = Coupon::factory()->fixed(5_000_000)->create();
        $totals = $this->calculator->totals([$this->sale($this->product(1_200_000), 2)], $coupon);

        $this->assertSame(2_400_000, $totals->subtotal);
        $this->assertSame(2_400_000, $totals->discountTotal);
        $this->assertSame(0, $totals->grandTotal);
        $this->assertSame(0, $totals->amountDueNow);
    }

    public function test_a_coupon_never_discounts_rental_lines_or_shipping(): void
    {
        $coupon = Coupon::factory()->fixed(5_000_000)->create();
        $plan = $this->plan('day', 300_000, 1_000_000, 200_000);

        $totals = $this->calculator->totals([
            $this->sale($this->product(1_000_000, $this->paidCategory)),
            $this->rental($plan, 4),
        ], $coupon);

        $this->assertSame(1_000_000, $totals->discountTotal);
        $this->assertSame(1_200_000, $totals->rentalTotal);
        $this->assertSame(250_000, $totals->shippingFee);
        // 1.000.000 + 1.200.000 − 1.000.000 + 250.000
        $this->assertSame(1_450_000, $totals->grandTotal);
        // sale base 250.000 + rental 1.200.000 + deposit 1.000.000
        $this->assertSame(2_450_000, $totals->amountDueNow);
    }

    public function test_category_scoped_coupon_only_counts_matching_lines(): void
    {
        $inScope = $this->product(10_000_000, $this->freeCategory);
        $outOfScope = $this->product(4_000_000, $this->paidCategory);
        $coupon = Coupon::factory()->percent(10)->forCategories([$this->freeCategory->getKey()])->create();

        $lines = [$this->sale($inScope), $this->sale($outOfScope)];

        $this->assertSame(10_000_000, $this->calculator->eligibleSubtotal($coupon, $lines));
        $this->assertSame(1_000_000, $this->calculator->totals($lines, $coupon)->discountTotal);
        $this->assertNull($this->calculator->couponError($coupon, $lines));
        $this->assertSame(
            'Mã giảm giá không áp dụng cho sản phẩm trong giỏ hàng.',
            $this->calculator->couponError($coupon, [$this->sale($outOfScope)]),
        );
    }

    public function test_category_scoped_coupon_covers_child_categories(): void
    {
        $child = Category::factory()->childOf($this->freeCategory)->create();
        $coupon = Coupon::factory()->fixed(500_000)->forCategories([$this->freeCategory->getKey()])->create();

        $this->assertSame(500_000, $this->calculator->totals([$this->sale($this->product(3_000_000, $child))], $coupon)->discountTotal);
    }

    public function test_product_scoped_coupon_only_counts_listed_products(): void
    {
        $listed = $this->product(8_000_000);
        $other = $this->product(2_000_000);
        $coupon = Coupon::factory()->percent(50)->forProducts([$listed->getKey()])->create();

        $this->assertSame(4_000_000, $this->calculator->totals([$this->sale($listed), $this->sale($other)], $coupon)->discountTotal);
    }

    public function test_coupon_errors(): void
    {
        $lines = [$this->sale($this->product(2_000_000))];

        $this->assertSame('Mã giảm giá đã hết hạn.', $this->calculator->couponError(Coupon::factory()->expired()->create(), $lines));
        $this->assertSame('Mã giảm giá chưa đến thời gian áp dụng.', $this->calculator->couponError(Coupon::factory()->upcoming()->create(), $lines));
        $this->assertSame('Mã giảm giá đã hết lượt sử dụng.', $this->calculator->couponError(Coupon::factory()->usedUp()->create(), $lines));
        $this->assertSame('Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.', $this->calculator->couponError(Coupon::factory()->inactive()->create(), $lines));
        $this->assertSame(
            'Mã giảm giá áp dụng cho đơn hàng từ 5.000.000đ.',
            $this->calculator->couponError(Coupon::factory()->minOrder(5_000_000)->create(), $lines),
        );
        $this->assertSame(
            'Mã giảm giá chỉ áp dụng cho sản phẩm mua, không áp dụng cho dịch vụ thuê.',
            $this->calculator->couponError(Coupon::factory()->create(), [$this->rental($this->plan('day', 100_000), 2)]),
        );
        $this->assertNull($this->calculator->couponError(Coupon::factory()->minOrder(2_000_000)->create(), $lines));
    }

    public function test_shipping_is_free_when_every_sale_category_ships_free(): void
    {
        $totals = $this->calculator->totals([
            $this->sale($this->product(1_000_000, $this->freeCategory)),
            $this->sale($this->product(2_000_000, $this->freeCategory)),
        ]);

        $this->assertSame(0, $totals->shippingFee);
    }

    public function test_flat_fee_applies_once_when_a_category_does_not_ship_free(): void
    {
        $totals = $this->calculator->totals([
            $this->sale($this->product(1_000_000, $this->freeCategory)),
            $this->sale($this->product(2_000_000, $this->paidCategory), 3),
        ]);

        $this->assertSame(50_000, $totals->shippingFee);
        $this->assertSame(7_050_000, $totals->grandTotal);
    }

    public function test_free_threshold_waives_the_flat_fee(): void
    {
        Settings::set('shipping.free_threshold', 5_000_000);

        $below = $this->calculator->totals([$this->sale($this->product(4_999_999, $this->paidCategory))]);
        $reached = $this->calculator->totals([$this->sale($this->product(5_000_000, $this->paidCategory))]);

        $this->assertSame(50_000, $below->shippingFee);
        $this->assertSame(0, $reached->shippingFee);
    }

    public function test_a_rental_only_cart_pays_no_sale_shipping(): void
    {
        $totals = $this->calculator->totals([$this->rental($this->plan('day', 100_000), 3)]);

        $this->assertSame(0, $totals->shippingFee);
        $this->assertTrue($totals->deliveryQuotedLater);
    }

    public function test_rental_delivery_fee_is_added_once_per_rental_line(): void
    {
        $withFee = $this->plan('day', 200_000, 0, 300_000);
        $quotedLater = $this->plan('week', 1_000_000, 0, null);

        $totals = $this->calculator->totals([
            $this->rental($withFee, 2, 3),
            $this->rental($quotedLater, 1),
        ]);

        // 200.000 × 2 days × 3 pieces + 1.000.000
        $this->assertSame(2_200_000, $totals->rentalTotal);
        $this->assertSame(300_000, $totals->shippingFee, 'the fee is per line, not per piece');
        $this->assertSame(300_000, $totals->rentalDeliveryFee);
        $this->assertTrue($totals->deliveryQuotedLater);
        $this->assertSame(2_500_000, $totals->grandTotal);
        $this->assertSame(2_500_000, $totals->amountDueNow);
    }

    public function test_daily_and_weekly_rentals_are_due_in_full_with_their_deposit(): void
    {
        $daily = $this->plan('day', 350_000, 2_000_000);
        $weekly = $this->plan('week', 1_500_000, 3_000_000);

        $totals = $this->calculator->totals([$this->rental($daily, 5, 2), $this->rental($weekly, 2)]);

        // 350.000 × 5 × 2 + 1.500.000 × 2
        $this->assertSame(6_500_000, $totals->rentalTotal);
        // 2.000.000 × 2 + 3.000.000
        $this->assertSame(7_000_000, $totals->depositTotal);
        $this->assertSame(6_500_000, $totals->firstPeriod);
        $this->assertSame(6_500_000, $totals->grandTotal);
        $this->assertSame(13_500_000, $totals->amountDueNow);
        $this->assertSame(13_500_000, $totals->payable());
        $this->assertSame(0, $totals->payLater());
    }

    public function test_monthly_rental_only_collects_the_first_month_up_front(): void
    {
        $monthly = $this->plan('month', 8_000_000, 16_000_000, 500_000);

        $totals = $this->calculator->totals([$this->rental($monthly, 6, 2)]);

        // 8.000.000 × 6 months × 2 pieces
        $this->assertSame(96_000_000, $totals->rentalTotal);
        $this->assertSame(32_000_000, $totals->depositTotal);
        // one month × 2 pieces
        $this->assertSame(16_000_000, $totals->firstPeriod);
        $this->assertSame(500_000, $totals->shippingFee);
        $this->assertSame(96_500_000, $totals->grandTotal);
        // delivery 500.000 + first month 16.000.000 + deposits 32.000.000
        $this->assertSame(48_500_000, $totals->amountDueNow);
        $this->assertSame(128_500_000, $totals->payable());
        $this->assertSame(80_000_000, $totals->payLater());
    }

    public function test_a_rental_line_carries_period_and_deposit(): void
    {
        $line = $this->rental($this->plan('month', 8_000_000, 16_000_000), 3);

        $this->assertTrue($line->isRental());
        $this->assertSame(8_000_000, $line->unitPrice);
        $this->assertSame(24_000_000, $line->lineTotal);
        $this->assertSame(16_000_000, $line->deposit());
        $this->assertSame(8_000_000, $line->firstPeriodFee());
        $this->assertSame('3 tháng', $line->durationLabel());
        $this->assertTrue($line->rental->endDate->equalTo(CarbonImmutable::tomorrow()->addMonthsNoOverflow(3)));
    }

    public function test_rental_duration_outside_the_plan_and_past_start_dates_are_rejected(): void
    {
        $plan = $this->plan('month', 8_000_000, 0, null, ['min_duration' => 3, 'max_duration' => 12]);
        $product = $plan->product()->with('category.parent')->firstOrFail();

        foreach ([[2, CarbonImmutable::tomorrow()], [13, CarbonImmutable::tomorrow()], [3, CarbonImmutable::yesterday()]] as [$duration, $start]) {
            try {
                $this->calculator->rentalLine('x', $product, $plan, $duration, 1, $start);
                $this->fail('Expected the rental to be rejected.');
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_deposit_option_takes_the_percentage_of_the_sale_amount(): void
    {
        $lines = [$this->sale($this->product(30_000_000))];

        $full = $this->calculator->totals($lines);
        $deposit = $this->calculator->totals($lines, null, PaymentOption::Deposit);

        $this->assertTrue($full->depositAvailable);
        $this->assertSame(20, $full->depositPercent);
        $this->assertSame(30_000_000, $full->amountDueNow);
        $this->assertSame(6_000_000, $full->payNowDeposit);

        $this->assertSame(PaymentOption::Deposit, $deposit->paymentOption);
        $this->assertSame(6_000_000, $deposit->amountDueNow);
        $this->assertSame(30_000_000, $deposit->grandTotal);
        $this->assertSame(24_000_000, $deposit->payLater());
    }

    public function test_deposit_is_computed_after_discount_and_shipping(): void
    {
        $coupon = Coupon::factory()->fixed(2_000_000)->create();
        $lines = [$this->sale($this->product(30_000_000, $this->paidCategory))];

        $totals = $this->calculator->totals($lines, $coupon, PaymentOption::Deposit);

        // 20% of (30.000.000 − 2.000.000 + 50.000) = 5.610.000
        $this->assertSame(5_610_000, $totals->amountDueNow);
        $this->assertSame(28_050_000, $totals->grandTotal);
    }

    public function test_deposit_never_falls_below_the_configured_minimum(): void
    {
        Settings::set('checkout.deposit_min_amount', 3_000_000);

        $totals = $this->calculator->totals([$this->sale($this->product(12_000_000))], null, PaymentOption::Deposit);

        // 20% would be 2.400.000: the floor of 3.000.000 wins
        $this->assertSame(3_000_000, $totals->amountDueNow);
        $this->assertSame(3_000_000, $this->calculator->depositFor(12_000_000));
        $this->assertSame(800_000, $this->calculator->depositFor(800_000), 'never more than the amount itself');
        $this->assertSame(0, $this->calculator->depositFor(0));
    }

    public function test_deposit_option_needs_the_minimum_order_and_the_setting(): void
    {
        $small = [$this->sale($this->product(9_999_999))];
        $big = [$this->sale($this->product(10_000_000))];

        $this->assertFalse($this->calculator->totals($small)->depositAvailable);
        $this->assertTrue($this->calculator->totals($big)->depositAvailable);

        // Asking for a deposit that is not available falls back to the full amount.
        $forced = $this->calculator->totals($small, null, PaymentOption::Deposit);
        $this->assertSame(PaymentOption::Full, $forced->paymentOption);
        $this->assertSame(9_999_999, $forced->amountDueNow);

        Settings::set('checkout.deposit_enabled', false);
        $this->assertFalse($this->calculator->totals($big)->depositAvailable);
    }

    public function test_deposit_option_on_a_mixed_cart_only_reduces_the_sale_part(): void
    {
        $monthly = $this->plan('month', 5_000_000, 10_000_000, 400_000);
        $lines = [
            $this->sale($this->product(40_000_000)),
            $this->rental($monthly, 3),
        ];

        $full = $this->calculator->totals($lines);
        $deposit = $this->calculator->totals($lines, null, PaymentOption::Deposit);

        $this->assertSame(40_000_000, $full->subtotal);
        $this->assertSame(15_000_000, $full->rentalTotal);
        $this->assertSame(10_000_000, $full->depositTotal);
        $this->assertSame(400_000, $full->shippingFee);
        $this->assertSame(55_400_000, $full->grandTotal);
        // sale base 40.400.000 + first month 5.000.000 + deposit 10.000.000
        $this->assertSame(55_400_000, $full->amountDueNow);
        // 20% of 40.400.000 = 8.080.000, + 5.000.000 + 10.000.000
        $this->assertSame(23_080_000, $deposit->amountDueNow);
        $this->assertSame(65_400_000, $deposit->payable());
        $this->assertSame(42_320_000, $deposit->payLater());
    }

    public function test_totals_serialise_amounts_as_numbers_and_text(): void
    {
        $data = $this->calculator->totals([$this->sale($this->product(27_990_000))])->toArray();

        $this->assertSame(1, $data['count']);
        $this->assertSame(27_990_000, $data['grand_total']);
        $this->assertSame('27.990.000đ', $data['grand_total_text']);
        $this->assertSame('full', $data['payment_option']);
    }
}
