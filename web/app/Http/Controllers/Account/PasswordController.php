<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ForgotPasswordRequest;
use App\Http\Requests\Account\ResetPasswordRequest;
use App\Models\Customer;
use App\Notifications\Account\ResetPasswordNotification;
use App\Support\Seo\SeoData;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password recovery by e-mail through the `customers` password broker.
 * The answer to a recovery request never depends on whether the e-mail has an account.
 */
class PasswordController extends Controller
{
    public const SENT = 'Nếu email này đã đăng ký tài khoản, chúng tôi vừa gửi hướng dẫn đặt lại mật khẩu. Vui lòng kiểm tra hộp thư (cả mục thư rác).';

    public const INVALID = 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu liên kết mới.';

    public function showForgot(): Response
    {
        return $this->page('account.auth.forgot', 'Quên mật khẩu', 'Nhập email đã đăng ký để nhận liên kết đặt lại mật khẩu tài khoản Toshiko.');
    }

    public function sendLink(ForgotPasswordRequest $request): RedirectResponse
    {
        if (! $request->isSpam()) {
            // Whatever the outcome (no account, deactivated, throttled) is not shown.
            Password::broker('customers')->sendResetLink(
                ['email' => (string) $request->validated('email')],
                static function (Customer $customer, string $token): void {
                    if ($customer->is_active) {
                        $customer->notify(new ResetPasswordNotification($token));
                    }
                },
            );
        }

        return back()->with('status', self::SENT);
    }

    public function showReset(Request $request, string $token): Response
    {
        return response()
            ->view('account.auth.reset', [
                'seo' => SeoData::make()->title('Đặt lại mật khẩu')->noindex(),
                'token' => $token,
                'email' => (string) $request->query('email', ''),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function reset(ResetPasswordRequest $request): RedirectResponse
    {
        if ($request->isSpam()) {
            return back()->withErrors(['email' => self::INVALID]);
        }

        $status = Password::broker('customers')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            static function (Customer $customer, string $password): void {
                $customer->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($customer));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for a bad token, an unknown e-mail and an expired link.
            return back()->withInput($request->only('email'))->withErrors(['email' => self::INVALID]);
        }

        return redirect()
            ->route('account.login')
            ->with('status', 'Đã đặt lại mật khẩu. Bạn có thể đăng nhập bằng mật khẩu mới.');
    }

    private function page(string $view, string $title, string $description): Response
    {
        return response()
            ->view($view, [
                'seo' => SeoData::make()->title($title)->description($description)->noindex(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
