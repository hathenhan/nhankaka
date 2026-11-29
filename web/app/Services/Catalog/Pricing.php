<?php

namespace App\Services\Catalog;

use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\ProductVariant;

/**
 * Single place that decides what a product costs: regular price, variant price,
 * flash-sale price, struck-through price and discount percentage.
 *
 * Rules:
 *  - a product flagged `price_on_request` has no price at all;
 *  - with a variant, the variant's price and list price are the regular ones;
 *  - a running flash-sale item replaces the regular price only when it is lower
 *    (it applies to every variant of the product);
 *  - the list price is kept only when it is greater than the selling price; under
 *    a flash sale the regular price becomes the list price when it is the higher one.
 *
 * For listings load products with `Product::withCardData()` (or eager-load
 * `activeFlashSaleItem.flashSale`): the loaded relation is used as it is. Only when
 * it is not loaded is it fetched, once per product, so never call quote() in a
 * loop over products that were loaded without it.
 */
class Pricing
{
    public function quote(Product $product, ?ProductVariant $variant = null): PriceQuote
    {
        if ($product->price_on_request) {
            return PriceQuote::onRequest();
        }

        $price = max(0, (int) ($variant?->price ?? $product->price));
        $listPrice = $variant !== null ? $variant->list_price : $product->list_price;

        $flashItem = $this->applicableFlashItem($product, $price);

        if ($flashItem !== null) {
            $listPrice = max($price, (int) $listPrice);
            $price = $flashItem->sale_price;
        }

        if ($listPrice === null || $listPrice <= $price) {
            $listPrice = null;
        }

        return new PriceQuote(
            price: $price,
            listPrice: $listPrice,
            discountPercent: $listPrice === null ? null : self::discountPercent($price, $listPrice),
            isFlashSale: $flashItem !== null,
            flashEndsAt: $flashItem?->flashSale?->ends_at,
            onRequest: false,
            flashRemaining: $flashItem?->remainingQuantity(),
        );
    }

    /**
     * Whole percent saved, rounded down so the badge never overstates: 27.990.000 → 21.990.000 is 21%.
     */
    public static function discountPercent(int $price, int $listPrice): int
    {
        if ($listPrice <= 0 || $price >= $listPrice) {
            return 0;
        }

        return max(0, intdiv(($listPrice - max(0, $price)) * 100, $listPrice));
    }

    private function applicableFlashItem(Product $product, int $regularPrice): ?FlashSaleItem
    {
        if (! $product->relationLoaded('activeFlashSaleItem')) {
            if (! $product->exists) {
                return null;
            }

            $product->load('activeFlashSaleItem.flashSale');
        }

        $item = $product->activeFlashSaleItem;

        if ($item === null) {
            return null;
        }

        $item->loadMissing('flashSale');

        // The relation may have been loaded a while ago (queued job, long request): check again.
        if ($item->flashSale === null || ! $item->flashSale->isRunning() || $item->isSoldOut()) {
            return null;
        }

        if ($item->sale_price <= 0 || $item->sale_price >= $regularPrice) {
            return null;
        }

        return $item;
    }
}
