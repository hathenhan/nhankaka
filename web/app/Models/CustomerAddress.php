<?php

namespace App\Models;

use App\Support\Vn;
use Database\Factories\CustomerAddressFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saved delivery address. `province_code` refers to config/vn_provinces.php.
 */
class CustomerAddress extends Model
{
    /** @use HasFactory<CustomerAddressFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'recipient_name',
        'phone',
        'province_code',
        'ward',
        'address_line',
        'is_default',
    ];

    protected $attributes = [
        'is_default' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(static fn (?string $value): string => (string) Vn::normalizePhone($value));
    }

    /**
     * Make this the customer's only default address.
     */
    public function markAsDefault(): void
    {
        static::query()
            ->where('customer_id', $this->customer_id)
            ->whereKeyNot($this->getKey())
            ->where('is_default', true)
            ->update(['is_default' => false]);

        $this->forceFill(['is_default' => true])->save();
    }
}
