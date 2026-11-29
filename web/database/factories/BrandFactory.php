<?php

namespace Database\Factories;

use App\Models\Brand;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Brand>
 */
class BrandFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement(['Toshiko', 'Toshiko Industrial', 'Toshiko Care', 'Toshiko Power', 'Toshiko Ice']);

        return [
            'name' => $name,
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'logo_path' => 'demo/brands/toshiko.svg',
            'description' => 'Thương hiệu thiết bị chăm sóc sức khoẻ và thiết bị công nghiệp, bảo hành chính hãng trên toàn quốc.',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
