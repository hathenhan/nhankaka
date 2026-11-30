<?php

namespace App\Services\Sales;

use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Events\OrderPlaced;
use App\Models\Coupon;
use App\Models\FlashSaleItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Cache\PageCacheVersion;
use App\Support\Money;
use App\Support\Provinces;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns a cart into an order.
 *
 * Everything that costs money is read from the database inside one transaction:
 * the lines are loaded again under a row lock and priced by {@see OrderCalculator}
 * (the same class the cart and the checkout page use), the coupon is locked and
 * checked again, tracked stock and flash-sale quotas are taken with guarded
 * updates that cannot oversell. The order stores a snapshot of customer, address,
 * invoice data, amounts (docs/ARCHITECTURE.md §6) and of every line.
 *
 * Double submits: a checkout token identifies one attempt. Placement runs under
 * a cache lock on the token and remembers token → order, so the same token
 * posted again (double click, browser retry) returns the first order.
 */
class OrderService
{
    /**
     * How long a used checkout token still leads to its order.
     */
    private const TOKEN_TTL_HOURS = 24;

    public function __construct(private readonly OrderCalculator $calculator) {}

    /**
     * The order a checkout token already produced, if any.
     */
    public function findByToken(string $token): ?Order
    {
        $code = Cache::get($this->tokenKey($token));

        return is_string($code) ? Order::query()->where('code', $code)->first() : null;
    }

    /**
     * @throws CheckoutException when the order cannot be placed as submitted (Vietnamese message)
     */
    public function place(CheckoutData $data, Cart $cart): Order
    {
        try {
            return Cache::lock('checkout-lock:'.hash('sha256', $data->token), 30)
                ->block(10, fn (): Order => $this->findByToken($data->token) ?? $this->create($data, $cart));
        } catch (LockTimeoutException) {
            throw new CheckoutException('Đơn hàng của bạn đang được xử lý. Vui lòng đợi trong giây lát rồi kiểm tra lại.');
        }
    }

    private function create(CheckoutData $data, Cart $cart): Order
    {
        $soldOut = false;

        $order = DB::transaction(function () use ($data, $cart, &$soldOut): Order {
            $lines = $cart->reload(lock: true);

            if ($cart->notices() !== []) {
                throw new CheckoutException('Giỏ hàng vừa thay đổi: '.implode(' ', $cart->notices()).' Vui lòng kiểm tra lại trước khi đặt hàng.', cartChanged: true);
            }

            if ($lines === []) {
                throw new CheckoutException('Giỏ hàng đang trống.', cartChanged: true);
            }

            $coupon = $this->lockCoupon($cart, $lines);
            $totals = $this->calculator->totals($lines, $coupon, $data->paymentOption);

            // A flash-sale quota that just ran out, a price edited by staff… The customer agreed to
            // the total on the page, not to this one: show the new total instead of charging it.
            if ($data->expectedTotal !== null && $data->expectedTotal !== $totals->grandTotal) {
                throw new CheckoutException(sprintf(
                    'Giá hoặc khuyến mãi của sản phẩm trong giỏ hàng vừa thay đổi: tổng đơn hàng hiện là %s. Vui lòng kiểm tra lại rồi bấm Đặt hàng lần nữa.',
                    Money::format($totals->grandTotal),
                ));
            }

            if ($data->paymentOption === PaymentOption::Deposit && ! $totals->depositAvailable) {
                throw new CheckoutException('Đơn hàng này không áp dụng hình thức đặt cọc. Vui lòng chọn thanh toán toàn bộ.');
            }

            foreach ($lines as $line) {
                if ($line->isSale()) {
                    $soldOut = $this->takeStock($line) || $soldOut;
                }
            }

            if ($coupon !== null) {
                $this->useCoupon($coupon);
            }

            $order = new Order([
                'customer_id' => $data->customerId,
                'status' => OrderStatus::Pending,
                'payment_status' => PaymentStatus::Unpaid,
                'payment_method' => $data->paymentMethod,
                'payment_option' => $totals->paymentOption,
                'customer_name' => $data->customerName,
                'customer_phone' => $data->customerPhone,
                'customer_email' => $data->customerEmail,
                'province_code' => $data->provinceCode,
                'province_name' => Provinces::name($data->provinceCode),
                'ward' => $data->ward,
                'address_line' => $data->addressLine,
                'note' => $data->note,
                'wants_vat_invoice' => $data->wantsVatInvoice,
                'company_name' => $data->wantsVatInvoice ? $data->companyName : null,
                'company_tax_code' => $data->wantsVatInvoice ? $data->companyTaxCode : null,
                'company_address' => $data->wantsVatInvoice ? $data->companyAddress : null,
                'subtotal' => $totals->subtotal,
                'rental_total' => $totals->rentalTotal,
                'discount_total' => $totals->discountTotal,
                'shipping_fee' => $totals->shippingFee,
                'deposit_total' => $totals->depositTotal,
                'grand_total' => $totals->grandTotal,
                'amount_due_now' => $totals->amountDueNow,
                'paid_total' => 0,
                'coupon_code' => $coupon?->code,
                ...$this->attribution($data),
            ]);
            $order->save();

            foreach ($lines as $line) {
                $order->items()->create($this->itemAttributes($line));
            }

            // Order::transitionTo() only records moves; the initial state is written here.
            $order->statusHistories()->create([
                'from_status' => null,
                'to_status' => OrderStatus::Pending,
                'note' => 'Khách đặt hàng trên website.',
            ]);

            return $order;
        });

        Cache::put($this->tokenKey($data->token), $order->code, now()->addHours(self::TOKEN_TTL_HOURS));

        $cart->clear();

        if ($soldOut) {
            // Stock is taken with query-builder updates: tell the cached product pages.
            PageCacheVersion::bump();
        }

        DB::afterCommit(static function () use ($order): void {
            try {
                OrderPlaced::dispatch($order);
            } catch (Throwable $e) {
                // Mail, CRM push… must never undo or hide a stored order.
                report($e);
            }
        });

        return $order;
    }

    /**
     * The coupon of the cart, locked and checked again for these lines.
     *
     * @param  array<string, CartLine>  $lines
     */
    private function lockCoupon(Cart $cart, array $lines): ?Coupon
    {
        $code = $cart->couponCode();

        if ($code === null) {
            return null;
        }

        $coupon = Coupon::query()->where('code', Coupon::normalizeCode($code))->lockForUpdate()->first();
        $error = $coupon === null
            ? 'Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.'
            : $this->calculator->couponError($coupon, $lines);

        if ($error !== null) {
            $cart->forgetCoupon();

            throw new CheckoutException("Đã gỡ mã giảm giá {$code}: {$error} Vui lòng kiểm tra lại tổng tiền trước khi đặt hàng.");
        }

        return $coupon;
    }

    /**
     * Count one use. The guarded update is what enforces the limit: of two
     * placements racing for the last use only one matches the row.
     */
    private function useCoupon(Coupon $coupon): void
    {
        $updated = Coupon::query()
            ->whereKey($coupon->getKey())
            ->where(static function ($query): void {
                $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
            })
            ->increment('used_count');

        if ($updated === 0) {
            throw new CheckoutException("Mã giảm giá {$coupon->code} đã hết lượt sử dụng. Vui lòng gỡ mã và đặt hàng lại.");
        }
    }

    /**
     * Take the tracked stock and the flash-sale quota of a sale line.
     *
     * @return bool whether a tracked stock reached zero
     *
     * @throws CheckoutException when someone else was faster
     */
    private function takeStock(CartLine $line): bool
    {
        $quantity = $line->quantity;
        $soldOut = false;
        $name = $line->name();

        $source = $this->stockSource($line);

        if ($source === OrderItem::STOCK_VARIANT) {
            $updated = ProductVariant::query()
                ->whereKey($line->variant->getKey())
                ->where('stock_qty', '>=', $quantity)
                ->decrement('stock_qty', $quantity);

            if ($updated === 0) {
                throw new CheckoutException("Sản phẩm \"{$name}\" vừa hết hàng. Vui lòng kiểm tra lại giỏ hàng.", cartChanged: true);
            }

            $soldOut = $line->variant->stock_qty - $quantity <= 0;
        } elseif ($source === OrderItem::STOCK_PRODUCT) {
            $updated = Product::query()
                ->whereKey($line->product->getKey())
                ->where('stock_qty', '>=', $quantity)
                ->decrement('stock_qty', $quantity);

            if ($updated === 0) {
                throw new CheckoutException("Sản phẩm \"{$name}\" vừa hết hàng. Vui lòng kiểm tra lại giỏ hàng.", cartChanged: true);
            }

            $soldOut = $line->product->stock_qty - $quantity <= 0;
        }

        $item = $this->flashSaleItem($line);

        if ($item !== null) {
            $updated = FlashSaleItem::query()
                ->whereKey($item->getKey())
                ->where(static function ($query) use ($quantity): void {
                    $query->whereNull('quantity_limit')
                        ->orWhereRaw('sold_count + ? <= quantity_limit', [$quantity]);
                })
                ->increment('sold_count', $quantity);

            if ($updated === 0) {
                throw new CheckoutException("Giá flash sale của \"{$name}\" vừa hết suất. Vui lòng kiểm tra lại giỏ hàng.", cartChanged: true);
            }

            $soldOut = $soldOut || ($item->quantity_limit !== null && $item->sold_count + $quantity >= $item->quantity_limit);
        }

        // Display counter only; never bumps the page cache.
        Product::query()->whereKey($line->product->getKey())->increment('sold_count', $quantity);

        return $soldOut;
    }

    /**
     * Which tracked stock a sale line takes: the variant's when it is tracked, else the product's.
     * Stored on the order item so a cancellation gives it back to the same row.
     */
    private function stockSource(CartLine $line): ?string
    {
        return match (true) {
            ! $line->isSale() => null,
            $line->variant !== null && $line->variant->stock_qty !== null => OrderItem::STOCK_VARIANT,
            $line->product->stock_qty !== null => OrderItem::STOCK_PRODUCT,
            default => null,
        };
    }

    /**
     * The flash-sale item whose quota a line bought at the flash price counts against.
     */
    private function flashSaleItem(CartLine $line): ?FlashSaleItem
    {
        return $line->isSale() && $line->isFlashSale ? $line->product->activeFlashSaleItem : null;
    }

    /**
     * Snapshot of a line as an order item.
     *
     * @return array<string, mixed>
     */
    private function itemAttributes(CartLine $line): array
    {
        $attributes = [
            'product_id' => $line->product->getKey(),
            'variant_id' => $line->variant?->getKey(),
            'stock_source' => $this->stockSource($line),
            'flash_sale_item_id' => $this->flashSaleItem($line)?->getKey(),
            'product_name' => $line->name(),
            'variant_name' => $line->variantName(),
            'sku' => $line->sku(),
            'image_path' => $line->imagePath(),
            'line_type' => $line->type,
            'unit_price' => $line->unitPrice,
            'quantity' => $line->quantity,
            'line_total' => $line->lineTotal,
            'rental_deposit' => $line->deposit(),
        ];

        if ($line->rental === null) {
            return $attributes + [
                'meta' => array_filter([
                    'list_price' => $line->listPrice,
                    'flash_sale' => $line->isFlashSale ?: null,
                    'url' => $line->url(),
                ], static fn (mixed $value): bool => $value !== null),
            ];
        }

        return $attributes + [
            'rental_plan_id' => $line->plan?->getKey(),
            'rental_unit' => $line->rental->unit,
            'rental_duration' => $line->rental->duration,
            'rental_start_date' => $line->rental->startDate->toDateString(),
            'rental_end_date' => $line->rental->endDate->toDateString(),
            'meta' => [
                'plan_name' => $line->plan?->name,
                'includes' => $line->plan?->includes,
                'first_period_fee' => $line->rental->firstPeriodFee,
                'delivery_fee' => $line->rental->deliveryFee,
                'url' => $line->url(),
            ],
        ];
    }

    /**
     * Only the attribution columns, whatever the DTO carries.
     *
     * @return array<string, string|null>
     */
    private function attribution(CheckoutData $data): array
    {
        $columns = ['source', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'fbclid', 'referrer', 'landing_page', 'ip', 'user_agent'];
        $values = array_intersect_key($data->attribution, array_flip($columns));

        if (blank($values['source'] ?? null)) {
            $values['source'] = 'web';
        }

        return $values;
    }

    private function tokenKey(string $token): string
    {
        return 'checkout-order:'.hash('sha256', $token);
    }
}
