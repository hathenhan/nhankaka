<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function valid(array $override = []): array
    {
        return array_merge([
            'name' => 'Nguyễn Văn An',
            'phone' => '0981 580 001',
            'email' => 'An@Example.com',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
        ], $override);
    }

    public function test_pages_render_noindex_and_uncached(): void
    {
        foreach (['dang-nhap', 'dang-ky', 'quen-mat-khau', 'dat-lai-mat-khau/abc?email=a@b.vn'] as $path) {
            $response = $this->get('/tai-khoan/'.$path)->assertOk();
            $response->assertSee('noindex', false);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        }
    }

    public function test_registration_creates_a_normalised_customer_and_logs_in(): void
    {
        $this->post('/tai-khoan/dang-ky', $this->valid())->assertRedirect('/tai-khoan');

        $customer = Customer::query()->firstOrFail();
        $this->assertSame('0981580001', $customer->phone);
        $this->assertSame('an@example.com', $customer->email);
        $this->assertTrue($customer->is_active);
        $this->assertNotSame('matkhau123', $customer->password);
        $this->assertAuthenticatedAs($customer, 'customer');
    }

    public function test_registration_without_email_is_allowed(): void
    {
        $this->post('/tai-khoan/dang-ky', $this->valid(['email' => '']))->assertRedirect('/tai-khoan');

        $this->assertNull(Customer::query()->firstOrFail()->email);
    }

    public function test_registration_validation(): void
    {
        $this->post('/tai-khoan/dang-ky', [])->assertSessionHasErrors(['name', 'phone', 'password']);
        $this->post('/tai-khoan/dang-ky', $this->valid(['phone' => '12345']))->assertSessionHasErrors('phone');
        $this->post('/tai-khoan/dang-ky', $this->valid(['email' => 'khong-hop-le']))->assertSessionHasErrors('email');
        $this->post('/tai-khoan/dang-ky', $this->valid(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post('/tai-khoan/dang-ky', $this->valid(['password_confirmation' => 'khac-hoan-toan']))->assertSessionHasErrors('password');

        $this->assertSame(0, Customer::query()->count());
        $this->assertGuest('customer');
    }

    public function test_phone_and_email_are_unique_in_any_format(): void
    {
        Customer::factory()->create(['phone' => '0981580001', 'email' => 'an@example.com']);

        $this->post('/tai-khoan/dang-ky', $this->valid(['phone' => '+84 981 580 001', 'email' => 'other@example.com']))
            ->assertSessionHasErrors('phone');
        $this->post('/tai-khoan/dang-ky', $this->valid(['phone' => '0981580002', 'email' => 'AN@example.com']))
            ->assertSessionHasErrors('email');

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_honeypot_creates_nothing(): void
    {
        $this->post('/tai-khoan/dang-ky', $this->valid(['website' => 'http://spam.example']))->assertRedirect('/');

        $this->assertSame(0, Customer::query()->count());
        $this->assertGuest('customer');
    }

    public function test_login_by_phone_in_any_format_and_by_email(): void
    {
        $customer = Customer::factory()->create(['phone' => '0981580001', 'email' => 'an@example.com']);

        foreach (['0981 580 001', '+84981580001', 'AN@Example.com'] as $login) {
            $this->post('/tai-khoan/dang-nhap', ['login' => $login, 'password' => 'password'])
                ->assertRedirect('/tai-khoan');
            $this->assertAuthenticatedAs($customer, 'customer');
            $this->post('/tai-khoan/dang-xuat');
            $this->assertGuest('customer');
        }

        $this->assertNotNull($customer->fresh()->last_login_at);
    }

    public function test_remember_me_sets_the_recaller_cookie(): void
    {
        Customer::factory()->create(['phone' => '0981580001']);

        $response = $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'password', 'remember' => '1']);

        $this->assertTrue(collect($response->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_customer_')));
    }

    public function test_failures_are_indistinguishable(): void
    {
        Customer::factory()->create(['phone' => '0981580001', 'email' => 'an@example.com']);
        Customer::factory()->inactive()->create(['phone' => '0981580002']);
        Customer::factory()->guest()->create(['phone' => '0981580003']);

        $messages = [];
        foreach ([
            ['0981580001', 'sai-mat-khau'],
            ['0900000000', 'password'],
            ['nobody@example.com', 'password'],
            ['0981580002', 'password'],
            ['0981580003', 'password'],
        ] as [$login, $password]) {
            $response = $this->from('/tai-khoan/dang-nhap')->post('/tai-khoan/dang-nhap', ['login' => $login, 'password' => $password]);
            $response->assertRedirect('/tai-khoan/dang-nhap')->assertSessionHasErrors('login');
            $messages[] = session('errors')->first('login');
            $this->assertGuest('customer');
            $this->flushSession();
        }

        $this->assertCount(1, array_unique($messages));
    }

    public function test_wrong_passwords_are_throttled(): void
    {
        Customer::factory()->create(['phone' => '0981580001']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'sai'])->assertStatus(302);
        }

        $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'sai'])->assertStatus(429);
        // Even the right password is refused while throttled.
        $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'password'])->assertStatus(429);
        $this->assertGuest('customer');
    }

    public function test_session_id_changes_on_login_and_logout_and_data_is_kept(): void
    {
        Customer::factory()->create(['phone' => '0981580001']);

        $this->withSession(['cart' => ['marker' => 1]])->get('/tai-khoan/dang-nhap');
        $before = session()->getId();

        $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'password']);
        $afterLogin = session()->getId();
        $this->assertNotSame($before, $afterLogin);
        $this->assertSame(['marker' => 1], session('cart'));

        $this->post('/tai-khoan/dang-xuat')->assertRedirect('/');
        $this->assertNotSame($afterLogin, session()->getId());
        $this->assertGuest('customer');
    }

    public function test_status_endpoint_reports_the_login_state_and_is_never_cached(): void
    {
        $this->getJson('/tai-khoan/trang-thai')
            ->assertOk()
            ->assertExactJson(['authenticated' => false, 'name' => null])
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAsCustomer(Customer::factory()->create(['name' => 'Nguyễn Văn An']));

        $this->getJson('/tai-khoan/trang-thai')
            ->assertOk()
            ->assertExactJson(['authenticated' => true, 'name' => 'Nguyễn Văn An']);
    }

    public function test_logout_requires_post(): void
    {
        $this->actingAsCustomer();

        $this->get('/tai-khoan/dang-xuat')->assertNotFound();
        $this->assertAuthenticated('customer');
    }

    public function test_logout_leaves_the_admin_guard_alone(): void
    {
        $admin = $this->actingAsAdmin();
        $this->actingAsCustomer();

        $this->post('/tai-khoan/dang-xuat');

        $this->assertGuest('customer');
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_logged_in_customers_skip_the_guest_pages(): void
    {
        $this->actingAsCustomer();

        foreach (['dang-nhap', 'dang-ky', 'quen-mat-khau'] as $path) {
            $this->get('/tai-khoan/'.$path)->assertRedirect('/tai-khoan');
        }
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        foreach (['', '/don-hang', '/dia-chi', '/dia-chi/them', '/thong-tin', '/mat-khau', '/don-hang/DH1'] as $path) {
            $this->get('/tai-khoan'.$path)->assertRedirect('/tai-khoan/dang-nhap');
        }
        $this->put('/tai-khoan/thong-tin', [])->assertRedirect('/tai-khoan/dang-nhap');
    }

    public function test_guests_of_the_admin_panel_still_land_on_the_backend_login(): void
    {
        $this->get('/backend')->assertRedirect('/backend/login');
    }

    public function test_a_customer_session_does_not_open_the_admin_panel(): void
    {
        $this->actingAsCustomer();

        $this->get('/backend')->assertRedirect('/backend/login');
    }

    public function test_after_login_the_customer_returns_to_the_page_that_asked(): void
    {
        Customer::factory()->create(['phone' => '0981580001']);

        $this->get('/tai-khoan/don-hang')->assertRedirect('/tai-khoan/dang-nhap');
        $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'password'])
            ->assertRedirect(url('/tai-khoan/don-hang'));
    }

    public function test_intended_url_cannot_leave_the_site(): void
    {
        foreach (['https://evil.example/phish', '//evil.example', '/\\evil.example', 'javascript:alert(1)', "/ok\r\nLocation: x", 'https://localhost.evil.example/x'] as $i => $bad) {
            $phone = '09815800'.(10 + $i);
            Customer::factory()->create(['phone' => $phone]);
            $this->withSession(['url.intended' => $bad])
                ->post('/tai-khoan/dang-nhap', ['login' => $phone, 'password' => 'password'])
                ->assertRedirect('/tai-khoan');
            $this->post('/tai-khoan/dang-xuat');
        }
    }

    public function test_redirect_query_is_honoured_only_for_internal_paths(): void
    {
        Customer::factory()->create(['phone' => '0981580001']);

        $this->get('/tai-khoan/dang-nhap?redirect=https://evil.example')->assertOk();
        $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'password'])->assertRedirect('/tai-khoan');
        $this->post('/tai-khoan/dang-xuat');

        $this->get('/tai-khoan/dang-nhap?redirect=/thanh-toan')->assertOk();
        $this->post('/tai-khoan/dang-nhap', ['login' => '0981580001', 'password' => 'password'])->assertRedirect('/thanh-toan');
    }

    public function test_a_deactivated_customer_is_logged_out_on_the_next_request(): void
    {
        $customer = $this->actingAsCustomer();
        $this->get('/tai-khoan')->assertOk();

        $customer->forceFill(['is_active' => false])->save();

        $this->get('/tai-khoan')->assertRedirect('/tai-khoan/dang-nhap');
        $this->assertGuest('customer');
    }

    public function test_a_password_change_elsewhere_ends_this_session(): void
    {
        $customer = $this->actingAsCustomer();
        $this->get('/tai-khoan')->assertOk();

        $customer->forceFill(['password' => 'brand-new-secret'])->save();

        $this->get('/tai-khoan')->assertRedirect('/tai-khoan/dang-nhap');
        $this->assertGuest('customer');
    }

    public function test_guest_orders_with_the_same_phone_are_never_attached(): void
    {
        $guestOrder = Order::factory()->create(['customer_id' => null, 'customer_phone' => '0981580001', 'customer_email' => 'an@example.com']);

        $this->post('/tai-khoan/dang-ky', $this->valid(['phone' => '0981580001']));

        $this->assertNull($guestOrder->fresh()->customer_id);
        $this->get('/tai-khoan/don-hang')->assertOk()->assertDontSee($guestOrder->code);
    }
}
