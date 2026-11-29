<?php

namespace Tests\Feature\Content;

use App\Enums\LeadType;
use App\Events\LeadCreated;
use App\Models\Lead;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_callback_creates_lead_and_fires_event(): void
    {
        Event::fake([LeadCreated::class]);
        $product = Product::factory()->create();

        $this->withUnencryptedCookies([])->postJson('/yeu-cau-goi-lai', [
            'phone' => '098 158 0123',
            'name' => 'Lan',
            'message' => 'Gọi giúp tôi',
            'product_id' => $product->id,
            'source' => 'product-page',
            'page_url' => 'https://toshiko.test/ghe-massage/abc',
        ])->assertOk()->assertJson(['ok' => true])->assertJsonStructure(['ok', 'message']);

        $lead = Lead::query()->sole();
        $this->assertSame(LeadType::Callback, $lead->type);
        $this->assertSame('0981580123', $lead->phone);
        $this->assertSame($product->id, $lead->product_id);
        $this->assertSame('product-page', $lead->source);
        $this->assertSame('https://toshiko.test/ghe-massage/abc', $lead->page_url);
        Event::assertDispatched(LeadCreated::class, fn (LeadCreated $e) => $e->lead->is($lead));
    }

    public function test_attribution_is_stored(): void
    {
        $this->get('/?utm_source=google&utm_medium=cpc&gclid=abc123');
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123'])->assertOk();

        $lead = Lead::query()->sole();
        $this->assertSame('google', $lead->utm_source);
        $this->assertSame('cpc', $lead->utm_medium);
        $this->assertSame('abc123', $lead->gclid);
        $this->assertSame('web', $lead->source);
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '12345'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone')
            ->assertJson(['ok' => false]);
        $this->postJson('/yeu-cau-goi-lai', [])->assertStatus(422);
        $this->assertSame(0, Lead::count());
    }

    public function test_honeypot_returns_success_without_creating(): void
    {
        Event::fake([LeadCreated::class]);

        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123', 'website' => 'x'])->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(0, Lead::count());
        Event::assertNotDispatched(LeadCreated::class);
    }

    public function test_same_phone_and_product_inside_window_is_not_duplicated(): void
    {
        Event::fake([LeadCreated::class]);
        $product = Product::factory()->create();
        $other = Product::factory()->create();

        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123', 'product_id' => $product->id])->assertOk();
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '+84981580123', 'product_id' => $product->id])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, Lead::count());

        // Another product is a different request.
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123', 'product_id' => $other->id])->assertOk();
        $this->assertSame(2, Lead::count());

        // After the window the same request is stored again.
        $this->travel(11)->minutes();
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123', 'product_id' => $product->id])->assertOk();
        $this->assertSame(3, Lead::count());
        Event::assertDispatchedTimes(LeadCreated::class, 3);
    }

    public function test_inactive_or_unknown_product_is_dropped_not_linked(): void
    {
        $inactive = Product::factory()->inactive()->create();

        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123', 'product_id' => $inactive->id])->assertOk();
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580124', 'product_id' => 999999])->assertOk();

        $this->assertSame(2, Lead::count());
        $this->assertSame(0, Lead::whereNotNull('product_id')->count());
    }

    public function test_text_fields_are_stripped_of_markup(): void
    {
        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580123', 'name' => '<script>x</script>Lan', 'source' => 'Home Page!<b>'])->assertOk();

        $lead = Lead::query()->sole();
        $this->assertSame('xLan', $lead->name);
        $this->assertSame('homepageb', $lead->source);
    }

    public function test_callback_is_throttled_to_five_per_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/yeu-cau-goi-lai', ['phone' => '098158012'.$i])->assertOk();
        }

        $this->postJson('/yeu-cau-goi-lai', ['phone' => '0981580129'])->assertStatus(429);
    }
}
