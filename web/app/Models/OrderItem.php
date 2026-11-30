<?php

namespace App\Models;

use App\Enums\LineType;
use App\Enums\RentalUnit;
use App\Services\Sales\OrderReservations;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One order line with a snapshot of the product as it was bought.
 *
 * Sale line:   unit_price = price each,             line_total = unit_price × quantity.
 * Rental line: unit_price = price per unit of time, line_total = unit_price × rental_duration × quantity,
 *              rental_deposit = total refundable deposit of the line.
 *
 * `stock_source` ("variant" | "product" | null) and `flash_sale_item_id` record what placement
 * reserved for a sale line; {@see OrderReservations} gives exactly that back.
 *
 * @property-read string $display_name
 */
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    /** Values of `stock_source`: whose tracked stock placement took for a sale line. */
    public const STOCK_VARIANT = 'variant';

    public const STOCK_PRODUCT = 'product';

    protected $fillable = [
        'order_id',
        'product_id',
        'variant_id',
        'stock_source',
        'flash_sale_item_id',
        'product_name',
        'variant_name',
        'sku',
        'image_path',
        'line_type',
        'unit_price',
        'quantity',
        'line_total',
        'rental_plan_id',
        'rental_unit',
        'rental_duration',
        'rental_start_date',
        'rental_end_date',
        'rental_deposit',
        'meta',
    ];

    protected $attributes = [
        'line_type' => 'sale',
        'quantity' => 1,
        'rental_deposit' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_type' => LineType::class,
            'unit_price' => 'integer',
            'quantity' => 'integer',
            'line_total' => 'integer',
            'rental_unit' => RentalUnit::class,
            'rental_duration' => 'integer',
            'rental_start_date' => 'date',
            'rental_end_date' => 'date',
            'rental_deposit' => 'integer',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Flash-sale item whose quota this line counted at placement.
     *
     * @return BelongsTo<FlashSaleItem, $this>
     */
    public function flashSaleItem(): BelongsTo
    {
        return $this->belongsTo(FlashSaleItem::class);
    }

    /**
     * @return BelongsTo<RentalPlan, $this>
     */
    public function rentalPlan(): BelongsTo
    {
        return $this->belongsTo(RentalPlan::class);
    }

    /**
     * @return HasOne<RentalContract, $this>
     */
    public function rentalContract(): HasOne
    {
        return $this->hasOne(RentalContract::class);
    }

    /**
     * Product name with the variant, from the snapshot: "Ghế massage T90 – Màu be".
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => filled($this->variant_name)
            ? $this->product_name.' – '.$this->variant_name
            : (string) $this->product_name);
    }

    public function isRental(): bool
    {
        return $this->line_type === LineType::Rental;
    }

    public function isSale(): bool
    {
        return $this->line_type === LineType::Sale;
    }
}
