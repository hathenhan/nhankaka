<?php

namespace Database\Factories;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Default: an always-valid fixed 200.000đ coupon for everything.
 *
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TSK'.Str::upper(Str::random(7)),
            'description' => 'Mã giảm giá dành cho khách hàng mới',
            'type' => CouponType::Fixed,
            'value' => 200_000,
            'max_discount' => null,
            'min_order_amount' => 0,
            'usage_limit' => null,
            'used_count' => 0,
            'starts_at' => null,
            'ends_at' => null,
            'scope' => CouponScope::All,
            'scope_ids' => null,
            'is_active' => true,
        ];
    }

    public function fixed(int $amount = 200_000): static
    {
        return $this->state([
            'type' => CouponType::Fixed,
            'value' => $amount,
            'max_discount' => null,
        ]);
    }

    public function percent(int $percent = 10, ?int $maxDiscount = null): static
    {
        return $this->state([
            'type' => CouponType::Percent,
            'value' => $percent,
            'max_discount' => $maxDiscount,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);
    }

    public function upcoming(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addMonth(),
        ]);
    }

    public function usedUp(int $limit = 1): static
    {
        return $this->state(['usage_limit' => $limit, 'used_count' => $limit]);
    }

    public function minOrder(int $amount): static
    {
        return $this->state(['min_order_amount' => $amount]);
    }

    /**
     * @param  list<int>  $categoryIds
     */
    public function forCategories(array $categoryIds): static
    {
        return $this->state(['scope' => CouponScope::Categories, 'scope_ids' => array_values($categoryIds)]);
    }

    /**
     * @param  list<int>  $productIds
     */
    public function forProducts(array $productIds): static
    {
        return $this->state(['scope' => CouponScope::Products, 'scope_ids' => array_values($productIds)]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
