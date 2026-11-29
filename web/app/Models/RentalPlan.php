<?php

namespace App\Models;

use App\Enums\RentalUnit;
use App\Models\Concerns\BustsPageCache;
use Database\Factories\RentalPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A way to rent a product: price per day / week / month, duration bounds and the
 * refundable deposit per unit of product. `delivery_fee` null means "quoted later".
 */
class RentalPlan extends Model
{
    /** @use HasFactory<RentalPlanFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'unit',
        'price_per_unit',
        'min_duration',
        'max_duration',
        'deposit_amount',
        'delivery_fee',
        'includes',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'min_duration' => 1,
        'deposit_amount' => 0,
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => RentalUnit::class,
            'price_per_unit' => 'integer',
            'min_duration' => 'integer',
            'max_duration' => 'integer',
            'deposit_amount' => 'integer',
            'delivery_fee' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Whether a duration (in plan units) is within the plan's bounds.
     */
    public function allowsDuration(int $duration): bool
    {
        return $duration >= max(1, $this->min_duration)
            && ($this->max_duration === null || $duration <= $this->max_duration);
    }
}
