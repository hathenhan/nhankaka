<?php

namespace Database\Factories;

use App\Enums\Region;
use App\Enums\StoreType;
use App\Models\Store;
use App\Support\Provinces;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $province = $this->vnProvince();
        $street = $this->vnStreetAddress();

        return [
            'name' => "Showroom Toshiko {$street}",
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'type' => StoreType::Showroom,
            'region' => Region::from($province['region']),
            'province_code' => $province['code'],
            'address' => "{$street}, {$this->vnWard()}, {$province['name']}",
            'phone' => '0981 580 000',
            'opening_hours' => '08:00 – 22:00 (cả Thứ 7, Chủ nhật)',
            'latitude' => fake()->randomFloat(7, 10.3, 21.3),
            'longitude' => fake()->randomFloat(7, 105.3, 108.3),
            'map_url' => null,
            'image_path' => 'demo/stores/showroom.webp',
            'description' => 'Trải nghiệm trực tiếp ghế massage, máy chạy bộ và thiết bị chăm sóc sức khoẻ Toshiko.',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function dealer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StoreType::Dealer,
            'name' => str_replace('Showroom Toshiko', 'Đại lý Toshiko', (string) $attributes['name']),
        ]);
    }

    public function inRegion(Region $region): static
    {
        return $this->state(fn (): array => [
            'region' => $region,
            'province_code' => fake()->randomElement(array_keys(Provinces::byRegion()[$region->value])),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
