<?php

namespace Database\Factories;

use App\Models\FilterGroup;
use App\Models\FilterOption;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FilterOption>
 */
class FilterOptionFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'filter_group_id' => FilterGroup::factory(),
            'name' => fake()->randomElement(['Con lăn 2D', 'Con lăn 3D', 'Con lăn 4D', 'Dưới 20 triệu', '24V', '48V', '80V', '1,5 tấn', '2 tấn', '3 tấn']),
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'sort_order' => 0,
        ];
    }
}
