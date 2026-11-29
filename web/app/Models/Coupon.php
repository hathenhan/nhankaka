<?php

namespace App\Models;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use Carbon\CarbonInterface;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Discount code. Coupons only ever discount sale lines (docs/ARCHITECTURE.md §6).
 */
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'description',
        'type',
        'value',
        'max_discount',
        'min_order_amount',
        'usage_limit',
        'used_count',
        'starts_at',
        'ends_at',
        'scope',
        'scope_ids',
        'is_active',
    ];

    protected $attributes = [
        'min_order_amount' => 0,
        'used_count' => 0,
        'scope' => 'all',
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'max_discount' => 'integer',
            'min_order_amount' => 'integer',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'scope' => CouponScope::class,
            'scope_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Codes are stored upper-case without surrounding whitespace.
     *
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::set(static fn (string $value): string => self::normalizeCode($value));
    }

    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper(trim($code), 'UTF-8');
    }

    /**
     * Look a coupon up the way a customer types it (case and whitespace insensitive).
     */
    public static function findByCode(?string $code): ?self
    {
        $code = self::normalizeCode((string) $code);

        return $code === '' ? null : static::query()->where('code', $code)->first();
    }

    /**
     * Switched on, inside its time window and not used up.
     */
    public function scopeUsable(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $startsAt = $query->qualifyColumn('starts_at');
        $endsAt = $query->qualifyColumn('ends_at');
        $usageLimit = $query->qualifyColumn('usage_limit');
        $usedCount = $query->qualifyColumn('used_count');

        $query->where($query->qualifyColumn('is_active'), true)
            ->where(static function (Builder $query) use ($startsAt, $now): void {
                $query->whereNull($startsAt)->orWhere($startsAt, '<=', $now);
            })
            ->where(static function (Builder $query) use ($endsAt, $now): void {
                $query->whereNull($endsAt)->orWhere($endsAt, '>=', $now);
            })
            ->where(static function (Builder $query) use ($usageLimit, $usedCount): void {
                $query->whereNull($usageLimit)->orWhereColumn($usedCount, '<', $usageLimit);
            });
    }

    public function hasStarted(?CarbonInterface $now = null): bool
    {
        return $this->starts_at === null || $this->starts_at->lte($now ?? now());
    }

    public function hasExpired(?CarbonInterface $now = null): bool
    {
        return $this->ends_at !== null && $this->ends_at->lt($now ?? now());
    }

    public function isUsedUp(): bool
    {
        return $this->usage_limit !== null && $this->used_count >= $this->usage_limit;
    }

    /**
     * Whether the coupon can be applied to an order whose eligible sale lines
     * add up to $subtotal: active, within its window, usage left, minimum reached.
     */
    public function isValidFor(int $subtotal, ?CarbonInterface $now = null): bool
    {
        return $this->is_active
            && $this->hasStarted($now)
            && ! $this->hasExpired($now)
            && ! $this->isUsedUp()
            && $subtotal > 0
            && $subtotal >= $this->min_order_amount;
    }

    /**
     * Discount in VND for the given eligible subtotal. Percent coupons are rounded
     * down and capped by `max_discount`; the result never exceeds the subtotal.
     * Validity is not checked here, see {@see self::isValidFor()}.
     */
    public function discountFor(int $eligibleSubtotal): int
    {
        if ($eligibleSubtotal <= 0) {
            return 0;
        }

        $discount = match ($this->type) {
            CouponType::Fixed => $this->value,
            CouponType::Percent => intdiv($eligibleSubtotal * min(100, $this->value), 100),
        };

        if ($this->type === CouponType::Percent && $this->max_discount !== null) {
            $discount = min($discount, $this->max_discount);
        }

        return max(0, min($discount, $eligibleSubtotal));
    }

    /**
     * Whether a product's sale line counts towards the eligible subtotal.
     * Category-scoped coupons also cover the sub-categories of the listed ones.
     */
    public function appliesTo(Product $product): bool
    {
        $ids = array_map('intval', $this->scope_ids ?? []);

        return match ($this->scope) {
            CouponScope::All => true,
            CouponScope::Products => in_array((int) $product->getKey(), $ids, true),
            CouponScope::Categories => $this->coversCategoryOf($product, $ids),
        };
    }

    /**
     * @param  list<int>  $categoryIds
     */
    private function coversCategoryOf(Product $product, array $categoryIds): bool
    {
        if (in_array((int) $product->category_id, $categoryIds, true)) {
            return true;
        }

        $product->loadMissing('category');

        return $product->category !== null
            && array_intersect($product->category->ancestorIds(), $categoryIds) !== [];
    }
}
