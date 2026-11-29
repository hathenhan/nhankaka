<?php

namespace Tests\Feature\Catalog\Product;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

class ReviewSubmissionTest extends ProductPageTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return array_merge([
            'rating' => 5,
            'author_name' => 'Nguyễn Văn An',
            'phone' => '0981 580 000',
            'email' => '',
            'content' => 'Ghế massage rất êm, cả nhà đều thích dùng buổi tối.',
            'website' => '',
        ], $overrides);
    }

    public function test_a_valid_review_is_stored_unapproved_and_does_not_change_the_rating(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->postJson('/san-pham/'.$product->slug.'/danh-gia', $this->valid());

        $response->assertOk()->assertJson(['ok' => true]);
        $this->assertStringContainsString('đang chờ duyệt', $response->json('message'));

        $review = Review::query()->sole();
        $this->assertFalse($review->is_approved);
        $this->assertSame('0981580000', $review->phone);
        $this->assertSame(5, $review->rating);
        $this->assertNull($review->email);
        $this->assertSame(0, $product->fresh()->rating_count);

        // Not shown before approval.
        $this->get($product->url)->assertDontSee('Nguyễn Văn An');
    }

    public function test_an_approved_review_appears_and_updates_the_rating_summary(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        $this->postJson('/san-pham/'.$product->slug.'/danh-gia', $this->valid(['rating' => 4]))->assertOk();

        Review::query()->sole()->update(['is_approved' => true]);

        $product->refresh();
        $this->assertSame(1, $product->rating_count);
        $this->assertSame(4.0, $product->rating_avg);

        $response = $this->get($product->url);
        $response->assertSee('Nguyễn Văn An');
        $response->assertSee('Đánh giá (1)');
        $response->assertSee('4,0');
    }

    public function test_validation_errors_are_reported_per_field(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->postJson('/san-pham/'.$product->slug.'/danh-gia', [
            'rating' => 6,
            'author_name' => '',
            'phone' => '12345',
            'email' => 'khong-phai-email',
            'content' => 'Quá ngắn',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['rating', 'author_name', 'phone', 'email', 'content']);
        $this->assertSame(0, Review::query()->count());
    }

    public function test_up_to_three_images_of_at_most_3_mb_are_stored_on_the_public_disk(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->post('/san-pham/'.$product->slug.'/danh-gia', $this->valid([
            'images' => [
                UploadedFile::fake()->image('ghe-1.jpg', 800, 600)->size(500),
                UploadedFile::fake()->image('ghe-2.png', 600, 600)->size(2900),
            ],
        ]), ['Accept' => 'application/json']);

        $response->assertOk();
        $paths = Review::query()->sole()->images;
        $this->assertCount(2, $paths);

        foreach ($paths as $path) {
            $this->assertStringStartsWith('reviews/'.$product->getKey().'/', $path);
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_image_rules_reject_too_many_too_large_and_non_images(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        $url = '/san-pham/'.$product->slug.'/danh-gia';
        $headers = ['Accept' => 'application/json'];

        $this->post($url, $this->valid(['images' => array_map(static fn (int $i) => UploadedFile::fake()->image("a{$i}.jpg"), range(1, 4))]), $headers)
            ->assertStatus(422)->assertJsonValidationErrors('images');

        $this->post($url, $this->valid(['images' => [UploadedFile::fake()->image('big.jpg')->size(3073)]]), $headers)
            ->assertStatus(422)->assertJsonValidationErrors('images.0');

        $this->post($url, $this->valid(['images' => [UploadedFile::fake()->create('virus.php', 10, 'application/x-php')]]), $headers)
            ->assertStatus(422)->assertJsonValidationErrors('images.0');

        $this->assertSame(0, Review::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_honeypot_answers_like_a_success_but_stores_nothing(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $this->postJson('/san-pham/'.$product->slug.'/danh-gia', $this->valid(['website' => 'http://spam.example']))
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(0, Review::query()->count());
    }

    public function test_submissions_are_throttled(): void
    {
        RateLimiter::clear('forms');
        $product = $this->fullProduct($this->healthRoot());

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/san-pham/'.$product->slug.'/danh-gia', $this->valid())->assertOk();
        }

        $this->postJson('/san-pham/'.$product->slug.'/danh-gia', $this->valid())->assertStatus(429);
        $this->assertSame(6, Review::query()->count());
    }

    public function test_an_inactive_or_unknown_product_cannot_be_reviewed(): void
    {
        $product = Product::factory()->inactive()->create();

        $this->postJson('/san-pham/'.$product->slug.'/danh-gia', $this->valid())->assertNotFound();
        $this->postJson('/san-pham/khong-ton-tai/danh-gia', $this->valid())->assertNotFound();
    }

    public function test_a_plain_form_post_redirects_back_to_the_product(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $this->post('/san-pham/'.$product->slug.'/danh-gia', $this->valid())
            ->assertRedirect($product->url.'#danh-gia');
    }

    public function test_the_page_has_the_review_form_with_honeypot_and_no_old_input(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->get($product->url);

        $response->assertSee('reviewForm(', false);
        $response->assertSee('name="website" id="review-website"', false);
        $response->assertSee('name="rating"', false);
        $response->assertSee('minlength="15"', false);
        $response->assertSee('accept="image/jpeg,image/png,image/webp"', false);
    }
}
