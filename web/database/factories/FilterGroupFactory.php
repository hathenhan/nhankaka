<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\FilterGroup;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FilterGroup>
 */
class FilterGroupFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => fake()->randomElement(['Con lăn massage', 'Khoảng giá', 'Công suất động cơ', 'Tải trọng nâng', 'Điện áp', 'Dung lượng pin']),
            'code' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    /**
     * A filter that applies to every category.
     */
    public function global(): static
    {
        return $this->state(['category_id' => null]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
