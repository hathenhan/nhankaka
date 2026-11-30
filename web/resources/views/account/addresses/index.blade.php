{{-- Address book (/tai-khoan/dia-chi). Variables: $seo, $addresses (collection of App\Models\CustomerAddress), $max --}}
@extends('account.layout')

@section('title', 'Sổ địa chỉ')

@section('actions')
    @if ($addresses->count() < $max)
        <x-ui.button :href="route('account.addresses.create')" variant="primary" size="sm" icon="heroicon-o-plus">Thêm địa chỉ</x-ui.button>
    @endif
@endsection

@section('content')
    @php use App\Support\Provinces; @endphp
    @if ($addresses->isEmpty())
        <x-ui.empty-state title="Chưa có địa chỉ nào" icon="heroicon-o-map-pin">
            Lưu địa chỉ nhận hàng để điền nhanh mỗi khi thanh toán.
            <x-slot:action>
                <x-ui.button :href="route('account.addresses.create')" variant="cta">Thêm địa chỉ đầu tiên</x-ui.button>
            </x-slot:action>
        </x-ui.empty-state>
    @else
        <ul class="grid gap-3 md:grid-cols-2">
            @foreach ($addresses as $address)
                <li class="flex flex-col rounded-lg border bg-white p-4 sm:p-5 {{ $address->is_default ? 'border-brand' : 'border-line' }}">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-semibold text-ink">{{ $address->recipient_name }}</p>
                        @if ($address->is_default)
                            <x-ui.badge tone="brand" size="sm">Mặc định</x-ui.badge>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-muted">{{ \App\Support\Vn::formatPhone($address->phone) }}</p>
                    <p class="mt-2 flex-1 text-[15px] leading-relaxed text-ink-2">{{ collect([$address->address_line, $address->ward, Provinces::name($address->province_code)])->filter()->implode(', ') }}</p>
                    <div class="mt-3 flex flex-wrap items-center gap-x-4 border-t border-line pt-1">
                        <a href="{{ route('account.addresses.edit', $address) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">Sửa</a>
                        @unless ($address->is_default)
                            <form method="post" action="{{ route('account.addresses.default', $address) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">Đặt mặc định</button>
                            </form>
                        @endunless
                        <form method="post" action="{{ route('account.addresses.destroy', $address) }}" class="ml-auto" onsubmit="return confirm('Xoá địa chỉ này?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="inline-flex min-h-11 items-center text-sm font-semibold text-sale hover:underline">Xoá</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($addresses->count() >= $max)
            <p class="mt-4 text-sm text-muted">Bạn đã lưu tối đa {{ $max }} địa chỉ. Xoá bớt một địa chỉ để thêm địa chỉ mới.</p>
        @endif
    @endif
@endsection
