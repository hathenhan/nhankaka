<?php

namespace App\Services\Sales;

use App\Enums\LineType;
use App\Enums\PaymentOption;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RentalPlan;
use App\Services\Catalog\Pricing;
use App\Services\Rental\RentalCalculator;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Single source of truth for the money of a cart and of an order
 * (docs/ARCHITECTURE.md §6). The cart page, the checkout page and
 * {@see OrderService::place()} all price lines and compute totals here, from
 * database models only: nothing a browser sends ever reaches this class as a price.
 *
 *     subtotal        = Σ sale lines (unit price × qty)              unit price from Pricing (flash sale, variant)
 *     rental_total    = Σ rental lines (price per unit × duration × qty)
 *     deposit_total   = Σ rental deposits (deposit × qty)
 *     discount_total  = coupon on the sale lines it applies to
 *     shipping_fee    = sale shipping (free rules, else flat fee) + Σ rental plan delivery fees (null = quoted later)
 *     grand_total     = subtotal + rental_total − discount_total + shipping_fee
 *     first_period    = Σ rental lines: one month for monthly plans, the whole fee otherwise
 *     amount_due_now  = [deposit option ? deposit(sale base) : sale base] + first_period + deposit_total
 *                       with sale base = subtotal − discount_total + shipping_fee
 *     deposit(base)   = min(base, max(base × checkout.deposit_percent / 100, checkout.deposit_min_amount))
 */
class OrderCalculator
{
    /**
     * Floor of the deposit (VND) unless setting `checkout.deposit_min_amount` says otherwise.
     */
    public const DEFAULT_DEPOSIT_MIN_AMOUNT = 1_000_000;

    public function __construct(
        private readonly Pricing $pricing,
        private readonly RentalCalculator $rentals,
    ) {}

    // -----------------------------------------------------------------
    // Lines
    // -----------------------------------------------------------------

    /**
     * Price a sale line. The caller has checked that the product can be bought.
     */
    public function saleLine(string $id, Product $product, ?ProductVariant $variant, int $quantity, int $maxQuantity = Cart::MAX_QUANTITY): CartLine
    {
        $quote = $this->pricing->quote($product, $variant);

        return new CartLine(
            id: $id,
            type: LineType::Sale,
            product: $product,
            variant: $variant,
            quantity: $quantity,
            unitPrice: $quote->price,
            lineTotal: $quote->price * $quantity,
            listPrice: $quote->listPrice,
            isFlashSale: $quote->isFlashSale,
            maxQuantity: $quote->isFlashSale && $quote->flashRemaining !== null
                ? max(1, min($maxQuantity, $quote->flashRemaining))
                : $maxQuantity,
        );
    }

    /**
     * Price a rental line.
     *
     * @throws InvalidArgumentException (Vietnamese message) for a duration, quantity or start date the plan does not allow
     */
    public function rentalLine(string $id, Product $product, RentalPlan $plan, int $duration, int $quantity, ?CarbonInterface $start = null): CartLine
    {
        $quote = $this->rentals->quote($plan, $duration, $quantity, $start);

        return new CartLine(
            id: $id,
            type: LineType::Rental,
            product: $product,
            variant: null,
            quantity: $quantity,
            unitPrice: $quote->pricePerUnit,
            lineTotal: $quote->feeTotal,
            plan: $plan,
            rental: $quote,
        );
    }

    // -----------------------------------------------------------------
    // Totals
    // -----------------------------------------------------------------

    /**
     * @param  iterable<CartLine>  $lines
     * @param  Coupon|null  $coupon  Applied as it is: check it first with {@see self::couponError()}
     */
    public function totals(iterable $lines, ?Coupon $coupon = null, PaymentOption $option = PaymentOption::Full): CartTotals
    {
        $itemCount = $subtotal = $rentalTotal = $depositTotal = $firstPeriod = $rentalDelivery = 0;
        $quotedLater = false;
        $saleLines = [];

        foreach ($lines as $line) {
            $itemCount += $line->quantity;

            if ($line->isRental()) {
                $rentalTotal += $line->lineTotal;
                $depositTotal += $line->deposit();
                $firstPeriod += $line->firstPeriodFee();

                if ($line->deliveryFee() === null) {
                    $quotedLater = true;
                } else {
                    $rentalDelivery += $line->deliveryFee();
                }
            } else {
                $subtotal += $line->lineTotal;
                $saleLines[] = $line;
            }
        }

        $discount = $coupon === null ? 0 : $coupon->discountFor($this->eligibleSubtotal($coupon, $saleLines));
        $discount = max(0, min($discount, $subtotal));

        $shipping = $this->saleShippingFee($saleLines, $subtotal) + $rentalDelivery;
        $grandTotal = $subtotal + $rentalTotal - $discount + $shipping;

        $saleBase = $subtotal - $discount + $shipping;
        $upfront = $firstPeriod + $depositTotal;

        $deposit = $this->depositFor($saleBase);
        $depositAvailable = $this->depositEnabled()
            && $subtotal >= $this->depositMinOrder()
            && $deposit < $saleBase;

        $payNowFull = $saleBase + $upfront;
        $payNowDeposit = $depositAvailable ? $deposit + $upfront : $payNowFull;

        if (! $depositAvailable) {
            $option = PaymentOption::Full;
        }

        return new CartTotals(
            itemCount: $itemCount,
            subtotal: $subtotal,
            rentalTotal: $rentalTotal,
            depositTotal: $depositTotal,
            discountTotal: $discount,
            shippingFee: $shipping,
            rentalDeliveryFee: $rentalDelivery,
            deliveryQuotedLater: $quotedLater,
            firstPeriod: $firstPeriod,
            grandTotal: $grandTotal,
            payNowFull: $payNowFull,
            payNowDeposit: $payNowDeposit,
            depositAvailable: $depositAvailable,
            depositPercent: $this->depositPercent(),
            paymentOption: $option,
            amountDueNow: $option === PaymentOption::Deposit ? $payNowDeposit : $payNowFull,
            couponCode: $coupon?->code,
        );
    }

    /**
     * Sale shipping: nothing without sale lines; free when every sale line's
     * category ships free or the subtotal reaches `shipping.free_threshold`;
     * otherwise `shipping.flat_fee`.
     *
     * @param  list<CartLine>  $saleLines
     */
    public function saleShippingFee(array $saleLines, int $subtotal): int
    {
        if ($saleLines === []) {
            return 0;
        }

        $allFree = true;

        foreach ($saleLines as $line) {
            if (! ($line->product->category?->free_shipping ?? false)) {
                $allFree = false;
                break;
            }
        }

        if ($allFree) {
            return 0;
        }

        $threshold = Settings::int('shipping.free_threshold');

        if ($threshold > 0 && $subtotal >= $threshold) {
            return 0;
        }

        return max(0, Settings::int('shipping.flat_fee'));
    }

    /**
     * The deposit asked for a sale amount: the configured percentage, at least the
     * configured floor, never more than the amount itself.
     */
    public function depositFor(int $saleBase): int
    {
        if ($saleBase <= 0) {
            return 0;
        }

        $byPercent = intdiv($saleBase * $this->depositPercent(), 100);

        return min($saleBase, max($byPercent, $this->depositMinAmount()));
    }

    public function depositEnabled(): bool
    {
        return Settings::bool('checkout.deposit_enabled');
    }

    public function depositPercent(): int
    {
        return max(1, min(100, Settings::int('checkout.deposit_percent', 20)));
    }

    public function depositMinOrder(): int
    {
        return max(0, Settings::int('checkout.deposit_min_order'));
    }

    public function depositMinAmount(): int
    {
        return max(0, Settings::int('checkout.deposit_min_amount', self::DEFAULT_DEPOSIT_MIN_AMOUNT));
    }

    // -----------------------------------------------------------------
    // Coupons
    // -----------------------------------------------------------------

    /**
     * Sum of the sale lines a coupon applies to (rental lines never count).
     *
     * @param  iterable<CartLine>  $lines
     */
    public function eligibleSubtotal(Coupon $coupon, iterable $lines): int
    {
        $eligible = 0;

        foreach ($lines as $line) {
            if ($line->isSale() && $coupon->appliesTo($line->product)) {
                $eligible += $line->lineTotal;
            }
        }

        return $eligible;
    }

    /**
     * Why a coupon cannot be used for these lines, in Vietnamese; null when it can.
     *
     * @param  iterable<CartLine>  $lines
     */
    public function couponError(Coupon $coupon, iterable $lines, ?CarbonInterface $now = null): ?string
    {
        if (! $coupon->is_active) {
            return 'Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.';
        }

        if (! $coupon->hasStarted($now)) {
            return 'Mã giảm giá chưa đến thời gian áp dụng.';
        }

        if ($coupon->hasExpired($now)) {
            return 'Mã giảm giá đã hết hạn.';
        }

        if ($coupon->isUsedUp()) {
            return 'Mã giảm giá đã hết lượt sử dụng.';
        }

        $lines = is_array($lines) ? $lines : iterator_to_array($lines, false);
        $eligible = $this->eligibleSubtotal($coupon, $lines);

        if ($eligible <= 0) {
            foreach ($lines as $line) {
                if ($line->isSale()) {
                    return 'Mã giảm giá không áp dụng cho sản phẩm trong giỏ hàng.';
                }
            }

            return 'Mã giảm giá chỉ áp dụng cho sản phẩm mua, không áp dụng cho dịch vụ thuê.';
        }

        if ($eligible < $coupon->min_order_amount) {
            return 'Mã giảm giá áp dụng cho đơn hàng từ '.Money::format($coupon->min_order_amount).'.';
        }

        return null;
    }
}
