<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductQuestion;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a pending top-level question from a guest.
 *
 * @extends Factory<ProductQuestion>
 */
class ProductQuestionFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'parent_id' => null,
            'customer_id' => null,
            'author_name' => $this->vnName(),
            'phone' => $this->vnPhone(),
            'email' => null,
            'content' => fake()->randomElement([
                'Sản phẩm này có hỗ trợ trả góp 0% không ạ?',
                'Shop có giao hàng và lắp đặt ở Đà Nẵng không?',
                'Cho mình hỏi thời gian bảo hành động cơ là bao lâu?',
                'Thuê theo tháng thì cần đặt cọc bao nhiêu ạ?',
            ]),
            'is_approved' => false,
            'is_staff' => false,
        ];
    }

    public function approved(): static
    {
        return $this->state(['is_approved' => true]);
    }

    /**
     * An approved staff answer to the given question.
     */
    public function staffReplyTo(ProductQuestion $question): static
    {
        return $this->state([
            'product_id' => $question->product_id,
            'parent_id' => $question->getKey(),
            'author_name' => 'Toshiko Việt Nam',
            'phone' => null,
            'content' => 'Chào anh/chị, Toshiko đã liên hệ tư vấn chi tiết qua số điện thoại anh/chị để lại. Cảm ơn anh/chị đã quan tâm!',
            'is_approved' => true,
            'is_staff' => true,
        ]);
    }
}
