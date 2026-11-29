<?php

namespace Database\Factories;

use App\Enums\FooterGroup;
use App\Models\Page;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->randomElement([
            'Chính sách bảo hành', 'Chính sách đổi trả', 'Chính sách vận chuyển', 'Chính sách bảo mật',
            'Hướng dẫn đặt hàng', 'Hướng dẫn thanh toán', 'Hướng dẫn trả góp', 'Giới thiệu Toshiko',
        ]);

        return [
            'title' => $title,
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['title']),
            'content' => "<h2>{$title}</h2><p>Toshiko cam kết mang đến trải nghiệm mua sắm minh bạch và thuận tiện cho khách hàng.</p>",
            'footer_group' => FooterGroup::Policy,
            'meta_title' => null,
            'meta_description' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inGroup(?FooterGroup $group): static
    {
        return $this->state(['footer_group' => $group]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
