{{-- Registration (/tai-khoan/dang-ky). Variables: $seo --}}
@extends('account.auth-layout')

@section('title', 'Đăng ký tài khoản')
@section('lead', 'Chỉ mất một phút để tạo tài khoản Toshiko.')

@section('content')
    <form method="post" action="{{ route('account.register.submit') }}" class="space-y-4" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf
        <div class="hidden" aria-hidden="true">
            <label for="register-website">Website</label>
            <input id="register-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
        </div>

        <x-form.input name="name" label="Họ và tên" required autocomplete="name" maxlength="100" />
        <x-form.input name="phone" type="tel" label="Số điện thoại" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="09xx xxx xxx" />
        <x-form.input name="email" type="email" label="Email" autocomplete="email" maxlength="150" autocapitalize="none" spellcheck="false" hint="Không bắt buộc, nhưng cần có email để lấy lại mật khẩu khi quên." />
        <x-form.input name="password" type="password" label="Mật khẩu" required autocomplete="new-password" hint="Tối thiểu 8 ký tự." />
        <x-form.input name="password_confirmation" type="password" label="Nhập lại mật khẩu" required autocomplete="new-password" />

        <x-ui.button type="submit" variant="cta" size="lg" block x-bind:aria-busy="sending">Tạo tài khoản</x-ui.button>
        <p class="text-center text-[13px] leading-snug text-muted">Bằng việc đăng ký, bạn đồng ý với <a href="/chinh-sach-bao-mat" class="font-semibold text-brand hover:underline">chính sách bảo mật</a> của Toshiko.</p>
    </form>
@endsection

@section('footer')
    Đã có tài khoản? <a href="{{ route('account.login') }}" class="font-semibold text-brand hover:underline">Đăng nhập</a>
@endsection
