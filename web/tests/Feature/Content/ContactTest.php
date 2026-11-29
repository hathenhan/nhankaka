<?php

namespace Tests\Feature\Content;

use App\Enums\LeadType;
use App\Events\LeadCreated;
use App\Mail\Content\NewLeadAdminMail;
use App\Models\Lead;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_page_shows_company_info_and_form(): void
    {
        $response = $this->get('/lien-he')->assertOk();

        $response->assertSee('Liên hệ Toshiko')
            ->assertSee('0981 580 000')
            ->assertSee('0916 150 000')
            ->assertSee('745-747 Quang Trung')
            ->assertSee('name="website"', false)
            ->assertSee('name="_token"', false)
            ->assertDontSee('Cảm ơn bạn đã liên hệ');
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_sent_state_is_static_and_noindex(): void
    {
        $response = $this->get('/lien-he?sent=1')->assertOk();

        $response->assertSee('Cảm ơn bạn đã liên hệ Toshiko')->assertSee('noindex', false);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/lien-he').'"', $response->getContent());
    }

    public function test_valid_submission_creates_contact_lead_with_attribution_and_queues_mail(): void
    {
        Mail::fake();
        Settings::set('checkout.lead_notify_email', 'sales@example.com');

        $this->get('/lien-he?utm_source=facebook&utm_campaign=tet');
        $this->post('/lien-he', ['name' => 'Nguyễn Văn A', 'phone' => '0981 580 123', 'email' => 'a@example.com', 'message' => 'Tôi cần tư vấn ghế massage'])
            ->assertRedirect('/lien-he?sent=1');

        $lead = Lead::query()->sole();
        $this->assertSame(LeadType::Contact, $lead->type);
        $this->assertSame('0981580123', $lead->phone);
        $this->assertSame('Nguyễn Văn A', $lead->name);
        $this->assertSame('a@example.com', $lead->email);
        $this->assertSame('facebook', $lead->utm_source);
        $this->assertSame('tet', $lead->utm_campaign);

        Mail::assertQueued(NewLeadAdminMail::class, fn (NewLeadAdminMail $mail) => $mail->hasTo('sales@example.com') && $mail->lead->is($lead));
    }

    public function test_mail_falls_back_to_order_email_and_is_skipped_without_any(): void
    {
        Mail::fake();
        Settings::set('checkout.order_notify_email', 'orders@example.com');

        $this->post('/lien-he', ['name' => 'An', 'phone' => '0981580123', 'message' => 'Xin chào bạn'])->assertRedirect();
        Mail::assertQueued(NewLeadAdminMail::class, fn ($mail) => $mail->hasTo('orders@example.com'));

        Mail::fake();
        Settings::set('checkout.order_notify_email', '');
        $this->post('/lien-he', ['name' => 'Bình', 'phone' => '0981580124', 'message' => 'Xin chào bạn'])->assertRedirect();
        Mail::assertNothingQueued();
        $this->assertSame(2, Lead::count());
    }

    public function test_validation_errors(): void
    {
        $this->from('/lien-he')->post('/lien-he', ['name' => '', 'phone' => '123', 'message' => ''])
            ->assertRedirect('/lien-he')
            ->assertSessionHasErrors(['name', 'phone', 'message']);

        $this->post('/lien-he', ['name' => 'An', 'phone' => '0981580123', 'email' => 'khong-hop-le', 'message' => 'Xin chào bạn'])
            ->assertSessionHasErrors('email');
        $this->assertSame(0, Lead::count());
    }

    public function test_honeypot_redirects_without_creating_a_lead(): void
    {
        Event::fake([LeadCreated::class]);

        $this->post('/lien-he', ['name' => 'Bot', 'phone' => '0981580123', 'message' => 'spam spam', 'website' => 'http://spam'])
            ->assertRedirect('/lien-he?sent=1');

        $this->assertSame(0, Lead::count());
        Event::assertNotDispatched(LeadCreated::class);
    }

    public function test_form_is_throttled(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/lien-he', ['name' => 'A', 'phone' => '0981580'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'message' => 'Xin chào bạn']);
        }

        $this->post('/lien-he', ['name' => 'A', 'phone' => '0981580999', 'message' => 'Xin chào bạn'])->assertStatus(429);
    }
}
