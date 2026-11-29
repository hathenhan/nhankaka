<?php

namespace App\Models;

use App\Support\Vn;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Storefront account (auth guard `customer`, provider `customers`, password
 * broker `customers`). Back-office staff are App\Models\User.
 *
 * @property-read string $display_name
 */
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'password',
        'company_name',
        'tax_code',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderByDesc('is_default')->orderBy('id');
    }

    /**
     * @return HasOne<CustomerAddress, $this>
     */
    public function defaultAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)->where('is_default', true);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @return HasMany<ProductQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    /**
     * @return HasMany<RentalContract, $this>
     */
    public function rentalContracts(): HasMany
    {
        return $this->hasMany(RentalContract::class);
    }

    // -----------------------------------------------------------------
    // Accessors & mutators
    // -----------------------------------------------------------------

    /**
     * Stored as `0xxxxxxxxx` so that it can be matched against order phones.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(static fn (?string $value): ?string => Vn::normalizePhone($value));
    }

    /**
     * Lower-cased; an empty string becomes null so the unique index tolerates "no email".
     *
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::set(static function (?string $value): ?string {
            $value = mb_strtolower(trim((string) $value), 'UTF-8');

            return $value === '' ? null : $value;
        });
    }

    /**
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(
            fn (): string => (string) (filled($this->name) ? $this->name : ($this->phone ?? $this->email ?? 'Khách hàng')),
        );
    }

    // -----------------------------------------------------------------
    // Scopes & helpers
    // -----------------------------------------------------------------

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Find an account by the login a customer typed: a phone number in any
     * common format, or an e-mail address.
     */
    public static function findByLogin(?string $login): ?self
    {
        $login = trim((string) $login);

        if ($login === '') {
            return null;
        }

        if (str_contains($login, '@')) {
            return static::query()->where('email', mb_strtolower($login, 'UTF-8'))->first();
        }

        $phone = Vn::normalizePhone($login);

        return $phone === null ? null : static::query()->where('phone', $phone)->first();
    }
}
