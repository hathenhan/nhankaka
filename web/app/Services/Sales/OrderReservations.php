<?php

namespace App\Services\Sales;

use App\Enums\LineType;
use App\Models\Coupon;
use App\Models\FlashSaleItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Gives back what {@see OrderService::place()} reserved for an order: the tracked
 * stock of its sale lines (to the variant or the product, as recorded in
 * `order_items.stock_source`), the flash-sale quota (`order_items.flash_sale_item_id`),
 * `products.sold_count` and the coupon use. Rental lines reserve nothing at placement.
 *
 * Called by Order::transitionTo() inside the transaction that moves the order to
 * Cancelled, so the release commits or rolls back with the cancellation itself.
 * It runs at most once per order: `orders.reservations_released_at` is checked and
 * set under the order row lock. A refund (after a cancellation, or of a completed
 * order whose goods are physically out) never releases anything.
 *
 * Counters never go below zero; stock is only ever added back (a row whose stock
 * is no longer tracked stays untracked: NULL + n is NULL).
 */
class OrderReservations
{
    /**
     * @return bool whether something was released now (false: already done before)
     */
    public function release(Order $order): bool
    {
        $backInStock = false;

        $released = DB::transaction(function () use ($order, &$backInStock): bool {
            $releasedAt = Order::query()->whereKey($order->getKey())->lockForUpdate()->value('reservations_released_at');

            if ($releasedAt !== null) {
                return false;
            }

            $items = OrderItem::query()
                ->where('order_id', $order->getKey())
                ->where('line_type', LineType::Sale->value)
                ->orderBy('product_id')
                ->orderBy('variant_id')
                ->get();

            foreach ($items as $item) {
                $backInStock = $this->releaseItem($item) || $backInStock;
            }

            if (filled($order->coupon_code)) {
                $this->decrementFloor(Coupon::query()->where('code', $order->coupon_code), 'used_count', 1);
            }

            $now = $order->freshTimestamp();
            Order::query()->whereKey($order->getKey())->update(['reservations_released_at' => $now]);
            $order->reservations_released_at = $now;
            $order->syncOriginalAttribute('reservations_released_at');

            return true;
        });

        if ($backInStock) {
            // Mirrors placement: stock is changed with query-builder updates, so tell the
            // cached product pages when something sold out is available again.
            DB::afterCommit(static fn () => PageCacheVersion::bump());
        }

        return $released;
    }

    /**
     * @return bool whether a sold-out stock or a full flash-sale quota became available again
     */
    private function releaseItem(OrderItem $item): bool
    {
        $quantity = (int) $item->quantity;

        if ($quantity <= 0) {
            return false;
        }

        $reopened = false;

        $stock = match ($item->stock_source) {
            OrderItem::STOCK_VARIANT => $item->variant_id === null ? null : ProductVariant::query()->whereKey($item->variant_id),
            OrderItem::STOCK_PRODUCT => $item->product_id === null ? null : Product::query()->whereKey($item->product_id),
            default => null,
        };

        if ($stock !== null) {
            $before = (clone $stock)->value('stock_qty');
            $stock->whereNotNull('stock_qty')->increment('stock_qty', $quantity);
            $reopened = $before !== null && (int) $before <= 0;
        }

        if ($item->flash_sale_item_id !== null) {
            $flash = FlashSaleItem::query()->whereKey($item->flash_sale_item_id)->first(['id', 'sold_count', 'quantity_limit']);

            if ($flash !== null) {
                $reopened = $reopened || ($flash->quantity_limit !== null && $flash->sold_count >= $flash->quantity_limit);
                $this->decrementFloor(FlashSaleItem::query()->whereKey($flash->getKey()), 'sold_count', $quantity);
            }
        }

        if ($item->product_id !== null) {
            $this->decrementFloor(Product::query()->whereKey($item->product_id), 'sold_count', $quantity);
        }

        return $reopened;
    }

    /**
     * Subtract `$amount` from a counter, stopping at zero (the columns are unsigned).
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    private function decrementFloor(Builder $query, string $column, int $amount): void
    {
        if ((clone $query)->where($column, '>=', $amount)->decrement($column, $amount) === 0) {
            (clone $query)->where($column, '>', 0)->update([$column => 0]);
        }
    }
}
