<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostCategory;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: an uncategorised draft. Use published() for a visible article.
 *
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->randomElement([
            'Kinh nghiệm chọn mua ghế massage cho người lớn tuổi',
            'Máy chạy bộ loại nào phù hợp với căn hộ chung cư?',
            'Nên thuê hay mua xe nâng điện cho kho hàng?',
            'Cách bảo dưỡng pin lithium xe nâng đúng chuẩn',
            '5 lợi ích của xông hơi đối với sức khoẻ',
            'Máy làm đá công nghiệp: những điều cần biết trước khi đầu tư',
        ]);

        return [
            'post_category_id' => null,
            'title' => $title,
            'slug' => fn (array $attributes): string => $this->vnUniqueSlug($attributes['title']),
            'excerpt' => 'Tổng hợp những tiêu chí quan trọng giúp bạn đưa ra lựa chọn phù hợp với nhu cầu và ngân sách.',
            'content' => "<h2>{$title}</h2><p>Bài viết dưới đây tổng hợp kinh nghiệm thực tế từ đội ngũ kỹ thuật Toshiko.</p>"
                .'<h3>Những điều cần lưu ý</h3><p>Hãy cân nhắc nhu cầu sử dụng, không gian lắp đặt và chính sách bảo hành trước khi quyết định.</p>',
            'image_path' => 'demo/posts/post.webp',
            'author_name' => 'Toshiko Việt Nam',
            'faqs' => null,
            'is_published' => false,
            'published_at' => null,
            'view_count' => 0,
            'meta_title' => null,
            'meta_description' => null,
            'source_url' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);
    }

    /**
     * Marked as published but dated in the future: not visible yet.
     */
    public function scheduled(): static
    {
        return $this->state(fn (): array => [
            'is_published' => true,
            'published_at' => now()->addWeek(),
        ]);
    }

    public function inCategory(?PostCategory $category = null): static
    {
        return $this->state(['post_category_id' => $category ?? PostCategory::factory()]);
    }
}
