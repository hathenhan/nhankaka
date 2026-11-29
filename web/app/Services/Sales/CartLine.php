<?php

namespace App\Services\Sales;

use App\Enums\LineType;
use App\Enums\RentalUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RentalPlan;
use App\Services\Rental\RentalQuote;
use App\Support\Money;

/**
 * One cart line priced from the database right now. Built only by
 * {@see OrderCalculator}; amounts are int VND.
 *
 * Sale line:   unitPrice = price each,              lineTotal = unitPrice × quantity.
 * Rental line: unitPrice = price per unit of time,  lineTotal = unitPrice × duration × quantity,
 *              `rental` carries the period, deposit, first-period fee and delivery fee.
 */
final readonly class CartLine
{
    /**
     * @param  int  $maxQuantity  Highest quantity this line may have (1–20, less when stock or the flash sale is short)
     */
    public function __construct(
        public string $id,
        public LineType $type,
        public Product $product,
        public ?ProductVariant $variant,
        public int $quantity,
        public int $unitPrice,
        public int $lineTotal,
        public ?int $listPrice = null,
        public bool $isFlashSale = false,
        public ?RentalPlan $plan = null,
        public ?RentalQuote $rental = null,
        public int $maxQuantity = Cart::MAX_QUANTITY,
    ) {}

    public function isRental(): bool
    {
        return $this->type === LineType::Rental;
    }

    public function isSale(): bool
    {
        return $this->type === LineType::Sale;
    }

    public function name(): string
    {
        return (string) $this->product->name;
    }

    public function variantName(): ?string
    {
        return $this->variant?->name;
    }

    public function sku(): ?string
    {
        return $this->variant?->sku ?: $this->product->sku;
    }

    public function imagePath(): ?string
    {
        return $this->product->primaryImagePath();
    }

    /**
     * Page of the product in the mode it was added in.
     */
    public function url(): string
    {
        return $this->isRental()
            ? ($this->product->rental_url ?? $this->product->url)
            : $this->product->url;
    }

    /**
     * Refundable deposit of the whole line (0 for a sale line).
     */
    public function deposit(): int
    {
        return $this->rental?->depositTotal ?? 0;
    }

    /**
     * What is collected up front of a rental fee: one month for monthly plans, everything otherwise.
     */
    public function firstPeriodFee(): int
    {
        return $this->rental?->firstPeriodFee ?? 0;
    }

    /**
     * Delivery fee of the rental plan; null = quoted later (or a sale line).
     */
    public function deliveryFee(): ?int
    {
        return $this->rental?->deliveryFee;
    }

    public function unit(): ?RentalUnit
    {
        return $this->rental?->unit;
    }

    /**
     * "3 tháng", "10 ngày".
     */
    public function durationLabel(): ?string
    {
        return $this->rental === null ? null : $this->rental->duration.' '.$this->rental->unit->unitLabel();
    }

    /**
     * "01/12/2026 – 01/03/2027".
     */
    public function periodLabel(): ?string
    {
        return $this->rental === null
            ? null
            : $this->rental->startDate->format('d/m/Y').' – '.$this->rental->endDate->format('d/m/Y');
    }

    /**
     * GA4 item of the line (`Shop.track` e-commerce payloads).
     *
     * @return array<string, mixed>
     */
    public function trackingItem(): array
    {
        return array_filter([
            'item_id' => (string) ($this->sku() ?: $this->product->getKey()),
            'item_name' => $this->name(),
            'item_variant' => $this->isRental() ? 'Thuê '.$this->durationLabel() : $this->variantName(),
            'item_category' => $this->product->category?->name,
            'price' => $this->isRental() ? intdiv($this->lineTotal, max(1, $this->quantity)) : $this->unitPrice,
            'quantity' => $this->quantity,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * Plain data for JSON responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'product_id' => $this->product->getKey(),
            'variant_id' => $this->variant?->getKey(),
            'name' => $this->name(),
            'variant_name' => $this->variantName(),
            'url' => $this->url(),
            'quantity' => $this->quantity,
            'max_quantity' => $this->maxQuantity,
            'unit_price' => $this->unitPrice,
            'unit_price_text' => Money::format($this->unitPrice),
            'line_total' => $this->lineTotal,
            'line_total_text' => Money::format($this->lineTotal),
            'rental' => $this->rental === null ? null : [
                'plan_id' => $this->plan?->getKey(),
                'unit' => $this->rental->unit->value,
                'duration' => $this->rental->duration,
                'start_date' => $this->rental->startDate->toDateString(),
                'end_date' => $this->rental->endDate->toDateString(),
                'deposit' => $this->rental->depositTotal,
                'first_period_fee' => $this->rental->firstPeriodFee,
                'delivery_fee' => $this->rental->deliveryFee,
            ],
        ];
    }
}
