<?php

namespace Tests\Feature\Admin\Catalog;

use App\Filament\Resources\Reviews\Pages\ManageReviews;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_renders_and_filters_pending_reviews(): void
    {
        $this->actingAsAdmin();

        $pending = Review::factory()->create(['author_name' => 'Nguyễn Văn An']);
        $approved = Review::factory()->approved()->create();

        Livewire::test(ManageReviews::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$pending, $approved])
            ->filterTable('is_approved', false)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$approved]);

        $this->get('/backend/reviews')->assertOk()->assertSee('Nguyễn Văn An')->assertSee('Chờ duyệt');
    }

    public function test_approving_updates_the_product_rating(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create();
        Review::factory()->approved()->rating(5)->create(['product_id' => $product->id]);
        $pending = Review::factory()->rating(2)->create(['product_id' => $product->id]);
        $product->refresh();
        $this->assertSame([5.0, 1], [$product->rating_avg, $product->rating_count]);

        Livewire::test(ManageReviews::class)
            ->callAction(TestAction::make('approve')->table($pending))
            ->assertHasNoErrors();

        $this->assertTrue($pending->refresh()->is_approved);
        $product->refresh();
        $this->assertSame([3.5, 2], [$product->rating_avg, $product->rating_count]);

        Livewire::test(ManageReviews::class)
            ->callAction(TestAction::make('reject')->table($pending));

        $product->refresh();
        $this->assertSame([5.0, 1], [$product->rating_avg, $product->rating_count]);
    }

    public function test_bulk_approve_and_reply(): void
    {
        $this->actingAsAdmin();

        $product = Product::factory()->create();
        $reviews = Review::factory()->count(2)->rating(4)->create(['product_id' => $product->id]);

        Livewire::test(ManageReviews::class)
            ->selectTableRecords($reviews)
            ->callAction(TestAction::make('approveSelected')->table()->bulk())
            ->assertHasNoErrors();

        $this->assertSame(2, Review::query()->approved()->count());
        $this->assertSame([4.0, 2], [$product->refresh()->rating_avg, $product->rating_count]);

        Livewire::test(ManageReviews::class)
            ->callAction(TestAction::make('reply')->table($reviews[0]), ['admin_reply' => 'Cảm ơn anh đã tin dùng Toshiko!'])
            ->assertHasNoFormErrors();

        $reply = $reviews[0]->refresh();
        $this->assertSame('Cảm ơn anh đã tin dùng Toshiko!', $reply->admin_reply);
        $this->assertNotNull($reply->replied_at);

        Livewire::test(ManageReviews::class)
            ->callAction(TestAction::make('edit')->table($reviews[1]), ['rating' => 2, 'content' => 'Máy chạy hơi ồn so với mong đợi.'])
            ->assertHasNoFormErrors();

        $this->assertSame(2, $reviews[1]->refresh()->rating);
        $this->assertSame([3.0, 2], [$product->refresh()->rating_avg, $product->rating_count]);
    }

    public function test_sales_role_can_read_but_not_moderate(): void
    {
        $this->actingAs(User::factory()->sales()->create());
        $review = Review::factory()->create();

        Livewire::test(ManageReviews::class)
            ->assertOk()
            ->assertActionHidden(TestAction::make('approve')->table($review));

        $this->assertFalse($review->refresh()->is_approved);
    }

    public function test_content_role_moderates(): void
    {
        $this->actingAs(User::factory()->create());
        $review = Review::factory()->create();

        Livewire::test(ManageReviews::class)
            ->callAction(TestAction::make('approve')->table($review));

        $this->assertTrue($review->refresh()->is_approved);
    }
}
