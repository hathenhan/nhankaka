<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function data(Customer $c, array $override = []): array
    {
        return array_merge([
            'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email,
            'company_name' => '', 'tax_code' => '',
        ], $override);
    }

    public function test_name_company_and_tax_code_update_without_a_password(): void
    {
        $me = $this->actingAsCustomer();

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['name' => 'Tên Mới', 'company_name' => 'Công ty TNHH ABC', 'tax_code' => '0101234567']))
            ->assertRedirect('/tai-khoan/thong-tin')->assertSessionHas('status');

        $me->refresh();
        $this->assertSame('Tên Mới', $me->name);
        $this->assertSame('Công ty TNHH ABC', $me->company_name);
        $this->assertSame('0101234567', $me->tax_code);
    }

    public function test_phone_change_needs_the_current_password(): void
    {
        $me = $this->actingAsCustomer();
        $old = $me->phone;

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['phone' => '0912 345 678']))->assertSessionHasErrors('current_password');
        $this->put('/tai-khoan/thong-tin', $this->data($me, ['phone' => '0912 345 678', 'current_password' => 'sai']))->assertSessionHasErrors('current_password');
        $this->assertSame($old, $me->fresh()->phone);

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['phone' => '0912 345 678', 'current_password' => 'password']))->assertSessionHasNoErrors();
        $this->assertSame('0912345678', $me->fresh()->phone);
    }

    public function test_email_change_needs_the_current_password_too(): void
    {
        $me = $this->actingAsCustomer();

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['email' => 'moi@example.com']))->assertSessionHasErrors('current_password');
        $this->put('/tai-khoan/thong-tin', $this->data($me, ['email' => 'Moi@Example.com', 'current_password' => 'password']))->assertSessionHasNoErrors();
        $this->assertSame('moi@example.com', $me->fresh()->email);
    }

    public function test_phone_and_email_stay_unique(): void
    {
        $other = Customer::factory()->create();
        $me = $this->actingAsCustomer();

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['phone' => $other->phone, 'current_password' => 'password']))->assertSessionHasErrors('phone');
        $this->put('/tai-khoan/thong-tin', $this->data($me, ['email' => $other->email, 'current_password' => 'password']))->assertSessionHasErrors('email');
    }

    public function test_the_own_phone_in_another_format_is_not_a_change(): void
    {
        $me = $this->actingAsCustomer(Customer::factory()->create(['phone' => '0981580001']));

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['phone' => '+84 981 580 001']))->assertSessionHasNoErrors();
    }

    public function test_validation(): void
    {
        $me = $this->actingAsCustomer();

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['name' => '']))->assertSessionHasErrors('name');
        $this->put('/tai-khoan/thong-tin', $this->data($me, ['tax_code' => '12345']))->assertSessionHasErrors('tax_code');
        $this->put('/tai-khoan/thong-tin', $this->data($me, ['tax_code' => '0101234567-001']))->assertSessionHasNoErrors();
    }

    public function test_active_flag_and_other_columns_cannot_be_set_from_the_form(): void
    {
        $me = $this->actingAsCustomer();

        $this->put('/tai-khoan/thong-tin', $this->data($me, ['is_active' => '0', 'password' => 'hacked-pass-1']));

        $this->assertTrue($me->fresh()->is_active);
        $this->assertTrue(Hash::check('password', $me->fresh()->password));
    }

    public function test_the_pages_render(): void
    {
        $this->actingAsCustomer(Customer::factory()->business()->create());

        $this->get('/tai-khoan/thong-tin')->assertOk();
        $this->get('/tai-khoan/mat-khau')->assertOk();
    }

    public function test_password_change_rules(): void
    {
        $me = $this->actingAsCustomer();
        $new = ['password' => 'mat-khau-moi-1', 'password_confirmation' => 'mat-khau-moi-1'];

        $this->put('/tai-khoan/mat-khau', $new)->assertSessionHasErrors('current_password');
        $this->put('/tai-khoan/mat-khau', $new + ['current_password' => 'sai'])->assertSessionHasErrors('current_password');
        $this->put('/tai-khoan/mat-khau', ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->put('/tai-khoan/mat-khau', ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $me->fresh()->password));
    }

    public function test_password_change_keeps_this_session_and_ends_others(): void
    {
        $me = $this->actingAsCustomer();
        $this->get('/tai-khoan')->assertOk();
        $idBefore = session()->getId();

        $this->put('/tai-khoan/mat-khau', ['current_password' => 'password', 'password' => 'mat-khau-moi-1', 'password_confirmation' => 'mat-khau-moi-1'])
            ->assertRedirect('/tai-khoan/mat-khau')->assertSessionHas('status');

        $this->assertTrue(Hash::check('mat-khau-moi-1', $me->fresh()->password));
        $this->assertNotSame($idBefore, session()->getId());
        $this->get('/tai-khoan')->assertOk();

        // Another browser, whose session still carries the fingerprint of the old password.
        $this->flushSession();
        $this->actingAsCustomer($me->fresh());
        $this->withSession(['account.password_fingerprint' => hash_hmac('sha256', 'old-hash', (string) config('app.key'))])
            ->get('/tai-khoan')->assertRedirect('/tai-khoan/dang-nhap');
    }
}
