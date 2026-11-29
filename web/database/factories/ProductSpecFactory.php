<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductSpec>
 */
class ProductSpecFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$label, $value] = fake()->randomElement([
            ['Công suất', '150 W'],
            ['Điện áp', '220 V / 50 Hz'],
            ['Kích thước', '150 × 76 × 115 cm'],
            ['Trọng lượng', '95 kg'],
            ['Tải trọng tối đa', '150 kg'],
            ['Chất liệu', 'Da PU cao cấp'],
            ['Xuất xứ', 'Thương hiệu Nhật Bản'],
        ]);

        return [
            'product_id' => Product::factory(),
            'group_name' => 'Thông số chung',
            'label' => $label,
            'value' => $value,
            'sort_order' => 0,
        ];
    }
}
