{{-- Add / edit an address. Variables: $seo, $address (App\Models\CustomerAddress, unsaved when adding), $provinces (grouped options) --}}
@extends('account.layout')

@section('title', $address->exists ? 'Sửa địa chỉ' : 'Thêm địa chỉ')

@section('content')
    <form method="post" action="{{ $address->exists ? route('account.addresses.update', $address) : route('account.addresses.store') }}" class="max-w-2xl space-y-4 rounded-lg border border-line bg-white p-5 sm:p-6" x-data="{ sending: false }" x-on:submit="sending = true" novalidate>
        @csrf
        @if ($address->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input name="recipient_name" label="Người nhận" required :value="$address->recipient_name" autocomplete="name" maxlength="100" />
            <x-form.input name="phone" type="tel" label="Số điện thoại" required :value="$address->phone" inputmode="tel" autocomplete="tel" maxlength="20" />
        </div>
        <x-form.select name="province_code" label="Tỉnh / Thành phố" required :value="$address->province_code" :options="$provinces" placeholder="Chọn tỉnh / thành phố" autocomplete="address-level1" />
        <x-form.input name="ward" label="Phường / Xã" :value="$address->ward" maxlength="100" autocomplete="address-level2" />
        <x-form.input name="address_line" label="Địa chỉ cụ thể" required :value="$address->address_line" maxlength="255" autocomplete="street-address" placeholder="Số nhà, tên đường, tòa nhà…" />
        <x-form.checkbox name="is_default" value="1" label="Đặt làm địa chỉ mặc định" :checked="$address->is_default" />

        <div class="flex flex-wrap gap-3 pt-2">
            <x-ui.button type="submit" variant="cta" x-bind:aria-busy="sending">{{ $address->exists ? 'Lưu thay đổi' : 'Lưu địa chỉ' }}</x-ui.button>
            <x-ui.button :href="route('account.addresses')" variant="outline">Huỷ</x-ui.button>
        </div>
    </form>
@endsection
