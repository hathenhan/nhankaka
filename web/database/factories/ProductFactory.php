<?php

namespace Database\Factories;

use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\RentalPlan;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Defaults are deterministic where behaviour depends on them: active, for sale,
 * in stock, no list price, no rental. Use the states to opt in.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(['Ghế massage', 'Máy chạy bộ', 'Xe đạp tập', 'Máy massage cầm tay', 'Phòng xông hơi']);
        $model = fake()->randomElement(['T', 'X', 'S', 'K', 'G']).fake()->numberBetween(10, 99).fake()->randomElement(['', '', ' Pro', ' Plus', ' Max']);

        return [
            'category_id' => Category::factory(),
            'brand_id' => null,
            'name' => "{$type} Toshiko {$model}",
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'sku' => 'TSK-'.Str::upper(Str::random(8)),
            'model' => $model,
            'short_description' => "{$type} Toshiko {$model} vận hành êm ái, thiết kế hiện đại, phù hợp với mọi không gian gia đình.",
            'description' => '<h2>Thiết kế và công nghệ</h2><p>Sản phẩm ứng dụng công nghệ mới nhất của Toshiko, bền bỉ và tiết kiệm điện.</p>'
                .'<h2>Chính sách bảo hành</h2><p>Bảo hành chính hãng, bảo trì trọn đời, lỗi 1 đổi 1 trong 15 ngày đầu.</p>',
            'highlights' => ['Bảo hành 6 năm', 'Miễn phí vận chuyển', 'Trả góp 0%'],
            'promotions' => ['Tặng thảm lót chống ồn', 'Miễn phí lắp đặt tại nhà'],
            'price' => $this->vnd(2_990_000, 59_990_000),
            'list_price' => null,
            'price_on_request' => false,
            'allows_sale' => true,
            'allows_rental' => false,
            'installment_available' => false,
            'stock_status' => StockStatus::InStock,
            'stock_qty' => null,
            'warranty_text' => 'Bảo hành chính hãng 6 năm',
            'video_url' => null,
            'sold_count' => 0,
            'view_count' => 0,
            'rating_avg' => 0,
            'rating_count' => 0,
            'is_active' => true,
            'is_featured' => false,
            'is_hot_sale' => false,
            'is_demo' => false,
            'rental_summary' => null,
            'rental_terms' => null,
            'meta_title' => null,
            'meta_description' => null,
            'rental_meta_title' => null,
            'rental_meta_description' => null,
            'weight_kg' => fake()->randomFloat(1, 5, 150),
            'published_at' => null,
            'source_url' => null,
        ];
    }

    /**
     * Rentable product with one active monthly plan.
     */
    public function rentable(): static
    {
        return $this
            ->state([
                'allows_rental' => true,
                'rental_summary' => 'Thuê theo tháng, giao lắp tận nơi, bảo trì miễn phí trong suốt thời gian thuê.',
                'rental_terms' => '<p>Đặt cọc khi nhận thiết bị. Hoàn cọc trong 3 ngày làm việc sau khi trả thiết bị nguyên vẹn.</p>',
            ])
            ->afterCreating(function (Product $product): void {
                RentalPlan::factory()->monthly()->for($product)->create();
            });
    }

    /**
     * "Price on request": no public price, the CTA becomes a quote request.
     */
    public function onRequest(): static
    {
        return $this->state([
            'price' => 0,
            'list_price' => null,
            'price_on_request' => true,
            'stock_status' => StockStatus::Contact,
        ]);
    }

    /**
     * Attach a gallery of $count images, the first one primary.
     */
    public function withImages(int $count = 3): static
    {
        return $this->afterCreating(function (Product $product) use ($count): void {
            for ($i = 0; $i < $count; $i++) {
                ProductImage::factory()->for($product)->create([
                    'sort_order' => $i,
                    'is_primary' => $i === 0,
                ]);
            }
        });
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * Active but scheduled for a later date, so not visible yet.
     */
    public function scheduled(): static
    {
        return $this->state(fn (): array => ['published_at' => now()->addWeek()]);
    }

    public function featured(): static
    {
        return $this->state(['is_featured' => true]);
    }

    public function hotSale(): static
    {
        return $this->state(['is_hot_sale' => true]);
    }

    /**
     * Add a struck-through list price so that the selling price is about $percent % off.
     */
    public function discounted(int $percent = 20): static
    {
        return $this->state([
            'list_price' => fn (array $attributes): int => (int) (ceil($attributes['price'] * 100 / max(1, 100 - $percent) / 10_000) * 10_000),
        ]);
    }

    public function outOfStock(): static
    {
        return $this->state(['stock_status' => StockStatus::OutOfStock, 'stock_qty' => 0]);
    }

    public function withInstallment(): static
    {
        return $this->state(['installment_available' => true]);
    }

    public function withBrand(): static
    {
        return $this->state(['brand_id' => Brand::factory()]);
    }

    /**
     * Sample-data marker (rows a "remove demo data" command may delete).
     */
    public function demo(): static
    {
        return $this->state(['is_demo' => true]);
    }
}
