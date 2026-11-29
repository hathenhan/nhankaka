<?php

namespace Database\Factories;

use App\Enums\QuoteNeed;
use App\Enums\QuoteStatus;
use App\Models\Product;
use App\Models\QuoteRequest;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a new B2B purchase enquiry without a specific product.
 * `code` is filled by the model.
 *
 * @extends Factory<QuoteRequest>
 */
class QuoteRequestFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_name' => $this->vnName(),
            'phone' => $this->vnPhone(),
            'email' => null,
            'company_name' => $this->vnCompany(),
            'tax_code' => $this->vnTaxCode(),
            'province_code' => $this->vnProvince()['code'],
            'need' => QuoteNeed::Buy,
            'product_id' => null,
            'quantity' => fake()->numberBetween(1, 5),
            'rental_duration' => null,
            'message' => 'Công ty cần báo giá xe nâng điện 2 tấn cho kho hàng, vui lòng liên hệ trong giờ hành chính.',
            'status' => QuoteStatus::New,
            'quoted_amount' => null,
            'assigned_user_id' => null,
            'internal_note' => null,
            'source' => 'web',
        ];
    }

    public function rent(): static
    {
        return $this->state([
            'need' => QuoteNeed::Rent,
            'rental_duration' => '6 tháng',
            'message' => 'Cần thuê 2 xe nâng điện trong 6 tháng cho mùa cao điểm.',
        ]);
    }

    public function forProduct(?Product $product = null): static
    {
        return $this->state(['product_id' => $product ?? Product::factory()->onRequest()]);
    }

    public function quoted(int $amount = 450_000_000): static
    {
        return $this->state(['status' => QuoteStatus::Quoted, 'quoted_amount' => $amount]);
    }
}
