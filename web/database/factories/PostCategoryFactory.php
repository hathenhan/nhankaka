<?php

namespace Database\Factories;

use App\Models\PostCategory;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostCategory>
 */
class PostCategoryFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Tư vấn chọn mua', 'Sức khoẻ & đời sống', 'Hướng dẫn sử dụng', 'Tin khuyến mãi', 'Kiến thức xe nâng']),
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'description' => 'Bài viết chia sẻ kinh nghiệm chọn mua và sử dụng thiết bị từ chuyên gia Toshiko.',
            'meta_title' => null,
            'meta_description' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
