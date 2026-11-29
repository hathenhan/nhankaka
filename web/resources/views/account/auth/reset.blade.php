{{-- Choose a new password from the e-mailed link (/tai-khoan/dat-lai-mat-khau/{token}). Variables: $seo, $token, $email --}}
@extends('account.auth-layout')

@section('title', 'Đặt lại mật khẩu')
@section('lead', 'Nhập mật khẩu mới cho tài khoản của bạn.')

@section('content')
    <form method="post" action="{{ route('account.password.update') }}" class="space-y-4" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="hidden" aria-hidden="true">
            <label for="reset-website">Website</label>
            <input id="reset-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
        </div>

        <x-form.input name="email" type="email" label="Email" required :value="$email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="150" />
        <x-form.input name="password" type="password" label="Mật khẩu mới" required autocomplete="new-password" hint="Tối thiểu 8 ký tự." />
        <x-form.input name="password_confirmation" type="password" label="Nhập lại mật khẩu mới" required autocomplete="new-password" />
        <x-ui.button type="submit" variant="cta" size="lg" block x-bind:aria-busy="sending">Đặt lại mật khẩu</x-ui.button>
    </form>
@endsection

@section('footer')
    <a href="{{ route('account.password.request') }}" class="font-semibold text-brand hover:underline">Yêu cầu liên kết mới</a>
@endsection
