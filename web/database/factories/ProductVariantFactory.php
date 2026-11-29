<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => fake()->randomElement(['Màu be', 'Màu đen', 'Màu nâu', 'Màu xám', 'Bản tiêu chuẩn', 'Bản cao cấp']),
            'sku' => 'TSK-'.Str::upper(Str::random(8)),
            'price' => $this->vnd(2_990_000, 59_990_000),
            'list_price' => null,
            'stock_qty' => null,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function default(): static
    {
        return $this->state(['is_default' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
