<?php

namespace Database\Factories;

use App\Enums\NavGroup;
use App\Models\Category;
use App\Support\Vn;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement([
            'Ghế massage', 'Máy chạy bộ', 'Xe đạp tập', 'Máy massage', 'Phòng xông hơi', 'Thiết bị hỗ trợ chức năng',
        ]);

        return [
            'parent_id' => null,
            'name' => $name,
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['name']),
            'nav_group' => NavGroup::Health,
            'short_description' => "Khám phá các mẫu {$name} Toshiko chính hãng, bảo hành dài hạn, miễn phí vận chuyển và lắp đặt tận nhà.",
            'content' => "<h2>{$name} Toshiko có gì nổi bật?</h2><p>Sản phẩm được thiết kế cho gia đình Việt, vận hành êm ái và tiết kiệm điện.</p>",
            'image_path' => 'demo/categories/category.webp',
            'icon' => 'heroicon-o-squares-2x2',
            'banner_path' => null,
            'faqs' => [
                ['q' => "Mua {$name} ở đâu chính hãng?", 'a' => 'Bạn có thể đặt hàng trực tuyến hoặc đến hệ thống showroom Toshiko trên toàn quốc.'],
                ['q' => 'Thời gian giao hàng bao lâu?', 'a' => 'Từ 1–3 ngày tại các thành phố lớn, 3–5 ngày với các tỉnh thành khác.'],
            ],
            'meta_title' => null,
            'meta_description' => null,
            'rental_slug' => null,
            'rental_name' => null,
            'rental_short_description' => null,
            'rental_content' => null,
            'rental_faqs' => null,
            'rental_meta_title' => null,
            'rental_meta_description' => null,
            'free_shipping' => true,
            'show_in_menu' => true,
            'is_featured' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * An industrial category (ice machines, forklifts, batteries).
     */
    public function industrial(): static
    {
        return $this->state(fn (): array => [
            'name' => fake()->randomElement(['Máy làm đá', 'Xe nâng điện', 'Pin xe nâng']),
            'nav_group' => NavGroup::Industrial,
            'free_shipping' => false,
        ]);
    }

    /**
     * Give the category a rental landing: "/thue-…".
     */
    public function withRental(): static
    {
        return $this->state(fn (): array => [
            'rental_slug' => fn (array $attributes): string => 'thue-'.Vn::slug($attributes['name']).'-'.Str::lower(Str::random(5)),
            'rental_name' => fn (array $attributes): string => 'Thuê '.Str::lcfirst($attributes['name']),
            'rental_short_description' => 'Cho thuê theo ngày, tuần hoặc tháng. Giao lắp tận nơi, bảo trì trọn gói trong suốt thời gian thuê.',
            'rental_content' => '<h2>Quy trình thuê thiết bị</h2><p>Chọn gói thuê, đặt cọc và nhận thiết bị trong 24–48 giờ.</p>',
            'rental_faqs' => [
                ['q' => 'Thuê tối thiểu bao lâu?', 'a' => 'Tuỳ gói thuê, tối thiểu từ 1 ngày đến 1 tháng.'],
                ['q' => 'Tiền cọc được hoàn khi nào?', 'a' => 'Tiền cọc được hoàn trong 3 ngày làm việc sau khi trả thiết bị.'],
            ],
        ]);
    }

    /**
     * Make the category a child of the given one (same industry group).
     */
    public function childOf(Category $parent): static
    {
        return $this->state(fn (): array => [
            'parent_id' => $parent->getKey(),
            'nav_group' => $parent->nav_group,
        ]);
    }

    public function featured(): static
    {
        return $this->state(['is_featured' => true]);
    }

    public function hiddenFromMenu(): static
    {
        return $this->state(['show_in_menu' => false]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
