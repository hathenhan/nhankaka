<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\ProfileRequest;
use App\Models\Customer;
use App\Services\Account\CustomerSession;
use App\Support\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Account details and password change.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return $this->view('account.profile.edit', 'Thông tin tài khoản', ['customer' => $request->user('customer')]);
    }

    public function update(ProfileRequest $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $customer->update($request->safe()->only(['name', 'phone', 'email', 'company_name', 'tax_code']));

        return redirect()->route('account.profile')->with('status', 'Đã cập nhật thông tin tài khoản.');
    }

    public function editPassword(): Response
    {
        return $this->view('account.profile.password', 'Đổi mật khẩu', []);
    }

    public function updatePassword(ChangePasswordRequest $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $customer->forceFill([
            'password' => $request->validated('password'),
            'remember_token' => Str::random(60),
        ])->save();

        // Other browsers see another password fingerprint on their next request and are logged out;
        // this one keeps going on a fresh session ID and a fresh remember cookie.
        Auth::guard('customer')->login($customer, $request->cookies->has(Auth::guard('customer')->getRecallerName()));
        $request->session()->regenerate();
        CustomerSession::remember($request, $customer);

        return redirect()->route('account.password')->with('status', 'Đã đổi mật khẩu. Các thiết bị khác đã bị đăng xuất.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function view(string $view, string $title, array $data): Response
    {
        return response()
            ->view($view, $data + ['seo' => SeoData::make()->title($title)->noindex()])
            ->header('Cache-Control', 'no-store, private');
    }
}
