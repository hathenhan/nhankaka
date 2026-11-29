<?php

namespace App\Models;

use App\Enums\DepositStatus;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Models\Concerns\GeneratesCodes;
use App\Models\Concerns\PreparesForSave;
use Database\Factories\RentalContractFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rental agreement created from one rental order line: what is rented, for how
 * long, at which price, and what happens to the deposit.
 */
class RentalContract extends Model
{
    /** @use HasFactory<RentalContractFactory> */
    use GeneratesCodes, HasFactory, PreparesForSave;

    public const CODE_PREFIX = 'HD-';

    protected $fillable = [
        'code',
        'order_id',
        'order_item_id',
        'customer_id',
        'product_id',
        'quantity',
        'unit',
        'price_per_unit',
        'start_date',
        'end_date',
        'deposit_amount',
        'deposit_status',
        'status',
        'next_billing_date',
        'returned_at',
        'note',
    ];

    protected $attributes = [
        'quantity' => 1,
        'deposit_amount' => 0,
        'deposit_status' => 'pending',
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit' => RentalUnit::class,
            'price_per_unit' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'deposit_amount' => 'integer',
            'deposit_status' => DepositStatus::class,
            'status' => RentalContractStatus::class,
            'next_billing_date' => 'date',
            'returned_at' => 'datetime',
        ];
    }

    protected function prepareForSave(): void
    {
        if (! $this->exists && blank($this->code)) {
            $this->code = self::generateCode();
        }
    }

    /**
     * A fresh unique contract code such as "HD-251129-7XK3M".
     */
    public static function generateCode(): string
    {
        return self::uniqueDatedCode(self::CODE_PREFIX);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Equipment is with the customer (active or extended).
     */
    public function isOngoing(): bool
    {
        return in_array($this->status, [RentalContractStatus::Active, RentalContractStatus::Extended], true);
    }

    public function scopeOngoing(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), [
            RentalContractStatus::Active->value,
            RentalContractStatus::Extended->value,
        ]);
    }
}
