<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Review;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a pending (not yet approved) guest review, like a fresh submission.
 *
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'customer_id' => null,
            'author_name' => $this->vnName(),
            'phone' => $this->vnPhone(),
            'email' => null,
            'rating' => fake()->numberBetween(4, 5),
            'content' => fake()->randomElement([
                'Sản phẩm dùng rất êm, cả nhà đều thích. Nhân viên giao hàng và lắp đặt nhiệt tình.',
                'Chất lượng tốt so với tầm giá, giao hàng nhanh, đóng gói cẩn thận.',
                'Đã dùng được một tháng, máy chạy ổn định, ít ồn. Sẽ giới thiệu cho bạn bè.',
                'Tư vấn kỹ, bảo hành rõ ràng. Rất hài lòng với dịch vụ của Toshiko.',
            ]),
            'images' => null,
            'is_approved' => false,
            'is_verified_purchase' => false,
            'admin_reply' => null,
            'replied_at' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(['is_approved' => true]);
    }

    public function rating(int $stars): static
    {
        return $this->state(['rating' => $stars]);
    }

    public function verified(): static
    {
        return $this->state(['is_verified_purchase' => true]);
    }

    public function byCustomer(?Customer $customer = null): static
    {
        return $this->state(['customer_id' => $customer ?? Customer::factory()]);
    }

    public function replied(): static
    {
        return $this->state(fn (): array => [
            'admin_reply' => 'Toshiko cảm ơn anh/chị đã tin tưởng và ủng hộ. Chúc anh/chị và gia đình nhiều sức khoẻ!',
            'replied_at' => now(),
        ]);
    }
}
