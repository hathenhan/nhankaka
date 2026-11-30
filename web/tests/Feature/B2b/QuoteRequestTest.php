<?php

namespace Tests\Feature\B2b;

use App\Enums\QuoteNeed;
use App\Events\QuoteRequested;
use App\Mail\B2b\NewQuoteAdminMail;
use App\Mail\B2b\QuoteReceivedMail;
use App\Models\Category;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuoteRequestTest extends TestCase
{
    use RefreshDatabase;

    private Product $forklift;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('forms');
        $root = Category::factory()->industrial()->withRental()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien']);
        $this->forklift = Product::factory()->create(['category_id' => $root->id, 'name' => 'Xe nâng stacker 1 tấn', 'slug' => 'stacker-1-tan']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge([
            'need' => 'rent',
            'product_id' => $this->forklift->id,
            'quantity' => 2,
            'rental_duration' => '6 tháng',
            'customer_name' => 'Nguyễn Văn An',
            'phone' => '0981 580 123',
            'email' => 'an@congty.vn',
            'company_name' => 'Công ty TNHH Kho Vận An',
            'tax_code' => '0312345678',
            'province_code' => 'ha-noi',
            'message' => 'Cần thuê 2 xe cho kho lạnh.',
            'website' => '',
        ], $override);
    }

    public function test_landing_page_is_indexable_with_form_and_faq_schema(): void
    {
        $response = $this->get('/bao-gia')->assertOk();
        $html = $response->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/bao-gia').'"', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('FAQPage', $html);
        $response->assertSee('Yêu cầu báo giá xe nâng điện, pin xe nâng, máy làm đá')
            ->assertSee('name="website"', false)
            ->assertSee('Xe nâng stacker 1 tấn')
            ->assertSee('Gọi lại sớm')
            ->assertDontSee('30 phút');
    }

    public function test_valid_post_stores_request_with_code_and_attribution_and_redirects(): void
    {
        Event::fake([QuoteRequested::class]);
        $this->get('/?utm_source=google&utm_campaign=xe-nang&gclid=abc123')->assertOk();

        $response = $this->post('/bao-gia', $this->payload());

        $quote = QuoteRequest::query()->firstOrFail();
        $response->assertRedirect('/bao-gia/cam-on/'.$quote->code);
        $this->assertMatchesRegularExpression('/^BG-\d{6}-[A-Z0-9]{5}$/', $quote->code);
        $this->assertSame('0981580123', $quote->phone);
        $this->assertSame(QuoteNeed::Rent, $quote->need);
        $this->assertSame($this->forklift->id, $quote->product_id);
        $this->assertSame(2, $quote->quantity);
        $this->assertSame('6 tháng', $quote->rental_duration);
        $this->assertSame('0312345678', $quote->tax_code);
        $this->assertSame('google', $quote->utm_source);
        $this->assertSame('xe-nang', $quote->utm_campaign);
        $this->assertSame('abc123', $quote->gclid);
        Event::assertDispatched(QuoteRequested::class, fn (QuoteRequested $e) => $e->quoteRequest->is($quote));
    }

    public function test_mails_are_queued_to_admin_and_customer(): void
    {
        Mail::fake();
        Settings::set('checkout.lead_notify_email', 'sales@toshiko.test');

        $this->post('/bao-gia', $this->payload())->assertRedirect();

        Mail::assertQueued(NewQuoteAdminMail::class, fn (NewQuoteAdminMail $mail) => $mail->hasTo('sales@toshiko.test') && $mail->quote->phone === '0981580123');
        Mail::assertQueued(QuoteReceivedMail::class, fn (QuoteReceivedMail $mail) => $mail->hasTo('an@congty.vn'));
    }

    public function test_customer_mail_is_skipped_without_email_and_admin_mail_without_setting(): void
    {
        Mail::fake();
        Settings::set('checkout.lead_notify_email', 'sales@toshiko.test');

        $this->post('/bao-gia', $this->payload(['email' => '']))->assertRedirect();

        Mail::assertQueued(NewQuoteAdminMail::class);
        Mail::assertNotQueued(QuoteReceivedMail::class);

        Mail::fake();
        Settings::set('checkout.lead_notify_email', '');
        Settings::set('checkout.order_notify_email', '');
        $this->post('/bao-gia', $this->payload(['email' => '']))->assertRedirect();
        Mail::assertNothingQueued();
    }

    public function test_rental_duration_is_dropped_for_non_rental_needs(): void
    {
        $this->post('/bao-gia', $this->payload(['need' => 'buy']))->assertRedirect();

        $this->assertNull(QuoteRequest::query()->firstOrFail()->rental_duration);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'missing need' => [['need' => ''], 'need'],
            'unknown need' => [['need' => 'steal'], 'need'],
            'missing name' => [['customer_name' => ''], 'customer_name'],
            'missing phone' => [['phone' => ''], 'phone'],
            'bad phone' => [['phone' => '12345'], 'phone'],
            'bad email' => [['email' => 'khong-phai-email'], 'email'],
            'tax code too short' => [['tax_code' => '12345'], 'tax_code'],
            'tax code letters' => [['tax_code' => '03123abc78'], 'tax_code'],
            'tax code 11 digits' => [['tax_code' => '03123456789'], 'tax_code'],
            'zero quantity' => [['quantity' => 0], 'quantity'],
            'huge quantity' => [['quantity' => 1000], 'quantity'],
            'unknown province' => [['province_code' => 'atlantis'], 'province_code'],
            'unknown product' => [['product_id' => 999999], 'product_id'],
            'too long message' => [['message' => str_repeat('a', 2001)], 'message'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_validation_matrix(array $override, string $field): void
    {
        $this->from('/bao-gia')->post('/bao-gia', $this->payload($override))
            ->assertRedirect('/bao-gia')
            ->assertSessionHasErrors($field);

        $this->assertSame(0, QuoteRequest::query()->count());
    }

    public function test_optional_fields_and_both_tax_code_lengths_are_accepted(): void
    {
        $this->post('/bao-gia', $this->payload(['need' => 'buy', 'product_id' => '', 'email' => '', 'company_name' => '', 'tax_code' => '', 'province_code' => '', 'message' => '']))->assertRedirect();
        $this->post('/bao-gia', $this->payload(['tax_code' => '0312345678-001']))->assertRedirect();

        $this->assertSame(2, QuoteRequest::query()->count());
        $this->assertSame('0312345678001', QuoteRequest::query()->latest('id')->first()->tax_code);
    }

    public function test_inactive_or_non_industrial_product_is_rejected(): void
    {
        $inactive = Product::factory()->inactive()->create(['category_id' => $this->forklift->category_id]);
        $health = Product::factory()->create(['category_id' => Category::factory()->create()->id]);

        $this->post('/bao-gia', $this->payload(['product_id' => $inactive->id]))->assertSessionHasErrors('product_id');
        $this->post('/bao-gia', $this->payload(['product_id' => $health->id]))->assertSessionHasErrors('product_id');
        $this->assertSame(0, QuoteRequest::query()->count());
    }

    public function test_honeypot_stores_nothing_and_sends_nothing(): void
    {
        Event::fake([QuoteRequested::class]);
        Mail::fake();

        $this->post('/bao-gia', $this->payload(['website' => 'http://spam.example']))->assertRedirect('/bao-gia');

        $this->assertSame(0, QuoteRequest::query()->count());
        Event::assertNotDispatched(QuoteRequested::class);
        Mail::assertNothingQueued();
    }

    public function test_post_is_throttled(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/bao-gia', $this->payload(['phone' => '']))->assertRedirect();
        }

        $this->post('/bao-gia', $this->payload())->assertStatus(429);
    }

    public function test_thank_you_page_is_reached_by_code_only_and_is_noindex(): void
    {
        $quote = QuoteRequest::factory()->forProduct($this->forklift)->create(['customer_name' => 'Người Bí Mật', 'phone' => '0911222333']);

        $response = $this->get('/bao-gia/cam-on/'.$quote->code)->assertOk();

        $response->assertSee($quote->code)->assertSee('Xe nâng stacker 1 tấn')->assertSee('quoteThanks', false)
            ->assertDontSee('Người Bí Mật')->assertDontSee('0911222333');
        $this->assertStringContainsString('noindex', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $response->assertHeader('Cache-Control', 'no-store, private');

        $this->get('/bao-gia/cam-on/'.$quote->id)->assertNotFound();
        $this->get('/bao-gia/cam-on/BG-000000-AAAAA')->assertNotFound();
    }
}
