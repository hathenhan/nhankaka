{{-- Change password (/tai-khoan/mat-khau). Variables: $seo --}}
@extends('account.layout')

@section('title', 'Đổi mật khẩu')

@section('content')
    <form method="post" action="{{ route('account.password.change') }}" class="max-w-xl space-y-4 rounded-lg border border-line bg-white p-5 sm:p-6" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf @method('PUT')
        <x-form.input name="current_password" type="password" label="Mật khẩu hiện tại" required autocomplete="current-password" />
        <x-form.input name="password" type="password" label="Mật khẩu mới" required autocomplete="new-password" hint="Tối thiểu 8 ký tự. Sau khi đổi, các thiết bị khác sẽ bị đăng xuất." />
        <x-form.input name="password_confirmation" type="password" label="Nhập lại mật khẩu mới" required autocomplete="new-password" />
        <x-ui.button type="submit" variant="cta" x-bind:aria-busy="sending">Đổi mật khẩu</x-ui.button>
    </form>
@endsection
