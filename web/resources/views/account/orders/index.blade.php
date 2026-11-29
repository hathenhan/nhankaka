{{-- Order history (/tai-khoan/don-hang). Variables: $seo, $orders (paginator of App\Models\Order withCount items) --}}
@extends('account.layout')

@section('title', 'Đơn hàng của tôi')

@section('content')
    @if ($orders->isEmpty())
        <x-ui.empty-state title="Bạn chưa có đơn hàng nào" icon="heroicon-o-shopping-bag">
            Các đơn hàng đặt khi đã đăng nhập sẽ hiển thị tại đây. Đơn đặt trước đó với tư cách khách vãng lai có thể xem bằng chức năng tra cứu.
            <x-slot:action>
                <x-ui.button href="/" variant="cta">Tiếp tục mua sắm</x-ui.button>
                <x-ui.button href="/tra-cuu-don-hang" variant="outline">Tra cứu đơn hàng</x-ui.button>
            </x-slot:action>
        </x-ui.empty-state>
    @else
        <ul class="space-y-3">
            @foreach ($orders as $order)
                @include('account.orders._row', ['order' => $order])
            @endforeach
        </ul>
        <div class="mt-6">{{ $orders->links() }}</div>
        <p class="mt-6 text-sm text-muted">Đơn đặt khi chưa đăng nhập không hiển thị ở đây. <a href="/tra-cuu-don-hang" class="font-semibold text-brand hover:underline">Tra cứu bằng mã đơn và số điện thoại</a>.</p>
    @endif
@endsection
