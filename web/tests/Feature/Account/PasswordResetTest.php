<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Notifications\Account\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_known_email_gets_the_link_and_an_unknown_one_gets_the_same_answer(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create(['email' => 'an@example.com']);

        $known = $this->from('/tai-khoan/quen-mat-khau')->post('/tai-khoan/quen-mat-khau', ['email' => 'AN@example.com']);
        $unknown = $this->from('/tai-khoan/quen-mat-khau')->post('/tai-khoan/quen-mat-khau', ['email' => 'nobody@example.com']);

        $known->assertRedirect('/tai-khoan/quen-mat-khau')->assertSessionHas('status');
        $unknown->assertRedirect('/tai-khoan/quen-mat-khau')->assertSessionHas('status');
        $this->assertSame(session('status'), $known->getSession()->get('status'));
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        $known->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();

        Notification::assertSentToTimes($customer, ResetPasswordNotification::class, 1);
        Notification::assertCount(1);
    }

    public function test_a_deactivated_customer_gets_no_mail_and_the_same_answer(): void
    {
        Notification::fake();
        Customer::factory()->inactive()->create(['email' => 'off@example.com']);

        $this->post('/tai-khoan/quen-mat-khau', ['email' => 'off@example.com'])->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_the_mail_is_in_vietnamese_and_links_to_the_reset_page(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create(['email' => 'an@example.com', 'name' => 'Lê Thị Hoa']);

        $this->post('/tai-khoan/quen-mat-khau', ['email' => 'an@example.com']);

        Notification::assertSentTo($customer, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use ($customer): bool {
            $mail = $n->toMail($customer);
            $this->assertSame('Đặt lại mật khẩu tài khoản Toshiko', $mail->subject);
            $this->assertSame('Xin chào Lê Thị Hoa,', $mail->greeting);
            $this->assertStringContainsString('/tai-khoan/dat-lai-mat-khau/'.$n->token.'?email=', $mail->actionUrl);
            $this->assertSame('Đặt lại mật khẩu', $mail->actionText);

            return true;
        });
    }

    public function test_the_full_flow_resets_the_password(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create(['email' => 'an@example.com']);
        $this->post('/tai-khoan/quen-mat-khau', ['email' => 'an@example.com']);

        $token = null;
        Notification::assertSentTo($customer, ResetPasswordNotification::class, function ($n) use (&$token): bool {
            $token = $n->token;

            return true;
        });

        $this->get('/tai-khoan/dat-lai-mat-khau/'.$token.'?email=an@example.com')->assertOk()->assertSee('Đặt lại mật khẩu');

        $this->post('/tai-khoan/dat-lai-mat-khau', [
            'token' => $token, 'email' => 'an@example.com',
            'password' => 'mat-khau-moi-1', 'password_confirmation' => 'mat-khau-moi-1',
        ])->assertRedirect('/tai-khoan/dang-nhap')->assertSessionHas('status');

        $this->assertTrue(Hash::check('mat-khau-moi-1', $customer->fresh()->password));
        $this->assertGuest('customer');

        // The token works once.
        $this->post('/tai-khoan/dat-lai-mat-khau', [
            'token' => $token, 'email' => 'an@example.com',
            'password' => 'lai-lan-nua-12', 'password_confirmation' => 'lai-lan-nua-12',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('mat-khau-moi-1', $customer->fresh()->password));

        $this->post('/tai-khoan/dang-nhap', ['login' => 'an@example.com', 'password' => 'mat-khau-moi-1'])->assertRedirect('/tai-khoan');
    }

    public function test_bad_tokens_and_unknown_emails_fail_with_one_message(): void
    {
        $customer = Customer::factory()->create(['email' => 'an@example.com']);
        $real = Password::broker('customers')->createToken($customer);
        $messages = [];

        foreach ([['wrong-token', 'an@example.com'], [$real, 'nobody@example.com'], ['wrong', 'nobody@example.com']] as [$token, $email]) {
            $this->post('/tai-khoan/dat-lai-mat-khau', [
                'token' => $token, 'email' => $email, 'password' => 'mat-khau-moi-1', 'password_confirmation' => 'mat-khau-moi-1',
            ])->assertSessionHasErrors('email');
            $messages[] = session('errors')->first('email');
            $this->flushSession();
        }

        $this->assertCount(1, array_unique($messages));
        $this->assertFalse(Hash::check('mat-khau-moi-1', $customer->fresh()->password));
    }

    public function test_the_new_password_is_validated(): void
    {
        $customer = Customer::factory()->create(['email' => 'an@example.com']);
        $token = Password::broker('customers')->createToken($customer);

        $this->post('/tai-khoan/dat-lai-mat-khau', ['token' => $token, 'email' => 'an@example.com', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/tai-khoan/dat-lai-mat-khau', ['token' => $token, 'email' => 'an@example.com', 'password' => 'mat-khau-moi-1', 'password_confirmation' => 'khac'])
            ->assertSessionHasErrors('password');
    }

    public function test_requests_are_throttled_and_validated(): void
    {
        Notification::fake();
        $this->post('/tai-khoan/quen-mat-khau', ['email' => 'not-an-email'])->assertSessionHasErrors('email');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/tai-khoan/quen-mat-khau', ['email' => 'a'.$i.'@example.com']);
        }

        $this->post('/tai-khoan/quen-mat-khau', ['email' => 'last@example.com'])->assertStatus(429);
    }

    public function test_honeypot_sends_nothing(): void
    {
        Notification::fake();
        Customer::factory()->create(['email' => 'an@example.com']);

        $this->post('/tai-khoan/quen-mat-khau', ['email' => 'an@example.com', 'website' => 'x'])->assertSessionHas('status');

        Notification::assertNothingSent();
    }
}
