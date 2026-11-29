<?php

namespace App\Services\Catalog;

use Carbon\CarbonInterface;

/**
 * The price of a product (or variant) as it must be shown and charged right now.
 * Built by {@see Pricing::quote()}; amounts are int VND.
 */
final readonly class PriceQuote
{
    /**
     * @param  int  $price  What the customer pays per piece (0 when on request)
     * @param  int|null  $listPrice  Struck-through price; only set when greater than $price
     * @param  int|null  $discountPercent  Whole percent off the list price, floored; null without a list price
     * @param  bool  $isFlashSale  $price comes from a running flash sale
     * @param  CarbonInterface|null  $flashEndsAt  End of that flash sale (countdown)
     * @param  bool  $onRequest  "Liên hệ báo giá": no price is shown or charged
     * @param  int|null  $flashRemaining  Pieces left at the flash price; null = unlimited or no flash sale
     */
    public function __construct(
        public int $price,
        public ?int $listPrice = null,
        public ?int $discountPercent = null,
        public bool $isFlashSale = false,
        public ?CarbonInterface $flashEndsAt = null,
        public bool $onRequest = false,
        public ?int $flashRemaining = null,
    ) {}

    public static function onRequest(): self
    {
        return new self(price: 0, onRequest: true);
    }

    /**
     * Amount saved against the list price (0 without a discount).
     */
    public function saving(): int
    {
        return $this->listPrice === null ? 0 : max(0, $this->listPrice - $this->price);
    }

    public function hasDiscount(): bool
    {
        return $this->saving() > 0;
    }

    /**
     * Plain data for JSON responses and `data-` attributes.
     *
     * @return array{price: int, list_price: int|null, discount_percent: int|null, saving: int, is_flash_sale: bool, flash_ends_at: string|null, flash_remaining: int|null, on_request: bool}
     */
    public function toArray(): array
    {
        return [
            'price' => $this->price,
            'list_price' => $this->listPrice,
            'discount_percent' => $this->discountPercent,
            'saving' => $this->saving(),
            'is_flash_sale' => $this->isFlashSale,
            'flash_ends_at' => $this->flashEndsAt?->toIso8601String(),
            'flash_remaining' => $this->flashRemaining,
            'on_request' => $this->onRequest,
        ];
    }
}
