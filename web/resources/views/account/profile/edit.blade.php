{{-- Account details (/tai-khoan/thong-tin). Variables: $seo, $customer --}}
@extends('account.layout')

@section('title', 'Thông tin tài khoản')

@section('content')
    <form method="post" action="{{ route('account.profile.update') }}" class="max-w-2xl space-y-5 rounded-lg border border-line bg-white p-5 sm:p-6" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf @method('PUT')

        <section class="space-y-4">
            <h2 class="font-display text-lg font-bold text-ink">Thông tin cá nhân</h2>
            <x-form.input name="name" label="Họ và tên" required :value="$customer->name" autocomplete="name" maxlength="100" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input name="phone" type="tel" label="Số điện thoại" required :value="$customer->phone" inputmode="tel" autocomplete="tel" maxlength="20" />
                <x-form.input name="email" type="email" label="Email" :value="$customer->email" autocomplete="email" autocapitalize="none" maxlength="150" hint="Dùng để lấy lại mật khẩu." />
            </div>
            <x-form.input name="current_password" type="password" label="Mật khẩu hiện tại" autocomplete="current-password" hint="Chỉ cần nhập khi bạn đổi số điện thoại hoặc email." />
        </section>

        <section class="space-y-4 border-t border-line pt-5">
            <h2 class="font-display text-lg font-bold text-ink">Thông tin xuất hóa đơn</h2>
            <x-form.input name="company_name" label="Tên công ty" :value="$customer->company_name" maxlength="150" autocomplete="organization" />
            <x-form.input name="tax_code" label="Mã số thuế" :value="$customer->tax_code" inputmode="numeric" maxlength="14" hint="10 hoặc 13 chữ số." />
        </section>

        <x-ui.button type="submit" variant="cta" x-bind:aria-busy="sending">Lưu thay đổi</x-ui.button>
    </form>
@endsection
