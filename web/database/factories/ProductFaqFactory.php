<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductFaq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductFaq>
 */
class ProductFaqFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$question, $answer] = fake()->randomElement([
            ['Sản phẩm được bảo hành bao lâu?', 'Sản phẩm được bảo hành chính hãng 6 năm và bảo trì trọn đời.'],
            ['Có hỗ trợ trả góp không?', 'Có. Toshiko hỗ trợ trả góp 0% qua thẻ tín dụng và công ty tài chính.'],
            ['Phí vận chuyển và lắp đặt thế nào?', 'Miễn phí vận chuyển và lắp đặt tại nhà trên toàn quốc.'],
            ['Tôi có thể trải nghiệm sản phẩm ở đâu?', 'Bạn có thể trải nghiệm tại hệ thống showroom Toshiko trên toàn quốc.'],
        ]);

        return [
            'product_id' => Product::factory(),
            'question' => $question,
            'answer' => $answer,
            'sort_order' => 0,
        ];
    }
}
