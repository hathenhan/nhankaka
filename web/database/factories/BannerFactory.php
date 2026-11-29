<?php

namespace Database\Factories;

use App\Enums\BannerPlacement;
use App\Models\Banner;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: an always-on home hero banner.
 *
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'placement' => BannerPlacement::HomeHero,
            'title' => fake()->randomElement(['Ghế massage Toshiko – Thư giãn chuẩn Nhật', 'Thuê xe nâng điện chỉ từ 6 triệu/tháng', 'Trả góp 0% – Nhận hàng ngay']),
            'subtitle' => 'Miễn phí vận chuyển và lắp đặt toàn quốc',
            'image_path' => 'demo/banners/hero.webp',
            'mobile_image_path' => 'demo/banners/hero-mobile.webp',
            'link_url' => '/ghe-massage',
            'category_id' => null,
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function placement(BannerPlacement $placement): static
    {
        return $this->state(['placement' => $placement]);
    }

    public function forCategory(?Category $category = null): static
    {
        return $this->state([
            'placement' => BannerPlacement::CategoryTop,
            'category_id' => $category ?? Category::factory(),
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addWeek(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->subDay(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
