<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\LoginRequest;
use App\Http\Requests\Account\RegisterRequest;
use App\Models\Customer;
use App\Services\Account\CustomerSession;
use App\Services\Account\SafeRedirect;
use App\Support\Seo\SeoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registration, login and logout of storefront customers (guard `customer`).
 *
 * A failed login always says the same thing: wrong password, unknown account and
 * deactivated account are indistinguishable.
 */
class AuthController extends Controller
{
    public const LOGIN_ERROR = 'Thông tin đăng nhập không chính xác. Vui lòng kiểm tra lại.';

    private static ?string $decoy = null;

    /**
     * `GET /tai-khoan/trang-thai`: lets a cached page show who is logged in (never cached itself).
     */
    public function status(Request $request): JsonResponse
    {
        $customer = $request->user('customer');

        return response()
            ->json(['authenticated' => $customer !== null, 'name' => $customer?->name])
            ->header('Cache-Control', 'no-store, private');
    }

    public function showLogin(Request $request): Response
    {
        // "?redirect=/gio-hang": where to go afterwards; only internal paths are kept.
        SafeRedirect::remember($request, $request->query('redirect'));

        return $this->page('account.auth.login', 'Đăng nhập tài khoản', 'Đăng nhập để theo dõi đơn hàng, lưu địa chỉ giao hàng và thanh toán nhanh hơn.');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        if ($request->isSpam()) {
            return $this->failed($request);
        }

        $customer = Customer::findByLogin($request->validated('login'));
        $password = (string) $request->validated('password');
        $hash = $customer?->password;

        // Unknown account, no password yet (created from an order) and wrong password cost the same time.
        if (! is_string($hash) || $hash === '') {
            Hash::check($password, self::decoy());
            $valid = false;
        } else {
            $valid = Hash::check($password, $hash);
        }

        // The guard does not look at is_active: a deactivated customer gets the same error.
        if (! $valid || ! $customer->is_active) {
            return $this->failed($request);
        }

        CustomerSession::login($request, $customer, $request->boolean('remember'));

        return redirect()->to(SafeRedirect::pull($request) ?? route('account.dashboard'));
    }

    public function showRegister(Request $request): Response
    {
        SafeRedirect::remember($request, $request->query('redirect'));

        return $this->page('account.auth.register', 'Đăng ký tài khoản', 'Tạo tài khoản Toshiko để theo dõi đơn hàng, lưu địa chỉ và nhận ưu đãi dành cho khách hàng thân thiết.');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        // A bot gets the same answer as a person and nothing is stored.
        if ($request->isSpam()) {
            return redirect('/');
        }

        $data = $request->validated();

        $customer = Customer::query()->create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'password' => $data['password'],
            'is_active' => true,
        ]);

        CustomerSession::login($request, $customer, false);

        return redirect()
            ->to(SafeRedirect::pull($request) ?? route('account.dashboard'))
            ->with('status', 'Tạo tài khoản thành công. Chào mừng bạn đến với Toshiko!');
    }

    public function logout(Request $request): RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            CustomerSession::logout($request);
        }

        return redirect('/')->with('status', 'Bạn đã đăng xuất.');
    }

    private function failed(Request $request): RedirectResponse
    {
        return back()
            ->withInput($request->only('login', 'remember'))
            ->withErrors(['login' => self::LOGIN_ERROR]);
    }

    private static function decoy(): string
    {
        return self::$decoy ??= Hash::make('decoy-'.bin2hex(random_bytes(8)));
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
