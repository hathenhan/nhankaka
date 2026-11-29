{{-- Request a password reset link (/tai-khoan/quen-mat-khau). Variables: $seo --}}
@extends('account.auth-layout')

@section('title', 'Quên mật khẩu')
@section('lead', 'Nhập email đã đăng ký, chúng tôi sẽ gửi liên kết để bạn đặt lại mật khẩu.')

@section('content')
    <form method="post" action="{{ route('account.password.email') }}" class="space-y-4" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf
        <div class="hidden" aria-hidden="true">
            <label for="forgot-website">Website</label>
            <input id="forgot-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
        </div>

        <x-form.input name="email" type="email" label="Email" required autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="150" />
        <x-ui.button type="submit" variant="cta" size="lg" block x-bind:aria-busy="sending">Gửi liên kết đặt lại</x-ui.button>
        <p class="text-[13px] leading-snug text-muted">Tài khoản chỉ có số điện thoại, chưa có email? Hãy gọi hotline để được hỗ trợ.</p>
    </form>
@endsection

@section('footer')
    <a href="{{ route('account.login') }}" class="font-semibold text-brand hover:underline">Quay lại đăng nhập</a>
@endsection
