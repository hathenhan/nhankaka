<?php

namespace Database\Factories;

use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: 10 % off the product's price, unlimited quantity, in a running sale.
 *
 * @extends Factory<FlashSaleItem>
 */
class FlashSaleItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'flash_sale_id' => FlashSale::factory(),
            'product_id' => Product::factory(),
            'sale_price' => function (array $attributes): int {
                $price = (int) Product::query()->whereKey($attributes['product_id'])->value('price');

                return $price > 0 ? (int) (floor($price * 0.9 / 10_000) * 10_000) : 1_990_000;
            },
            'quantity_limit' => null,
            'sold_count' => 0,
        ];
    }

    /**
     * Limited stock that is already gone.
     */
    public function soldOut(int $limit = 5): static
    {
        return $this->state(['quantity_limit' => $limit, 'sold_count' => $limit]);
    }
}
