{{-- Login (/tai-khoan/dang-nhap). Variables: $seo --}}
@extends('account.auth-layout')

@section('title', 'Đăng nhập')
@section('lead', 'Chào mừng bạn quay lại Toshiko. Đăng nhập để xem đơn hàng và đặt hàng nhanh hơn.')

@section('content')
    <form method="post" action="{{ route('account.login.submit') }}" class="space-y-4" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf
        <div class="hidden" aria-hidden="true">
            <label for="login-website">Website</label>
            <input id="login-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
        </div>

        <x-form.input name="login" label="Số điện thoại hoặc email" required autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="09xx xxx xxx hoặc ten@email.com" />
        <x-form.input name="password" type="password" label="Mật khẩu" required autocomplete="current-password" />

        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <x-form.checkbox name="remember" value="1" label="Ghi nhớ đăng nhập" />
            <a href="{{ route('account.password.request') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">Quên mật khẩu?</a>
        </div>

        <x-ui.button type="submit" variant="cta" size="lg" block x-bind:aria-busy="sending">Đăng nhập</x-ui.button>
    </form>
@endsection

@section('footer')
    Chưa có tài khoản? <a href="{{ route('account.register') }}" class="font-semibold text-brand hover:underline">Đăng ký ngay</a>
    <p class="mt-2"><a href="/tra-cuu-don-hang" class="font-semibold text-brand hover:underline">Tra cứu đơn hàng không cần đăng nhập</a></p>
@endsection
