<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Models\Lead;
use App\Models\Product;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: a new callback request.
 *
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => LeadType::Callback,
            'name' => $this->vnName(),
            'phone' => $this->vnPhone(),
            'email' => null,
            'message' => null,
            'product_id' => null,
            'page_url' => '/ghe-massage',
            'status' => LeadStatus::New,
            'source' => 'web',
        ];
    }

    public function type(LeadType $type): static
    {
        return $this->state(['type' => $type]);
    }

    public function contact(): static
    {
        return $this->state([
            'type' => LeadType::Contact,
            'message' => 'Tôi muốn được tư vấn về chính sách đại lý của Toshiko.',
            'page_url' => '/lien-he',
        ]);
    }

    public function forProduct(?Product $product = null): static
    {
        return $this->state(['type' => LeadType::Consult, 'product_id' => $product ?? Product::factory()]);
    }
}
