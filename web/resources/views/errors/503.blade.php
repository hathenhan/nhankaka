{{-- 503: maintenance mode / service unavailable. Static layout: no database, no cache, no settings table. --}}
<x-layouts.app static title="Website đang bảo trì">
    @include('errors.partials.content', [
        'code' => 503,
        'title' => 'Website đang bảo trì',
        'message' => 'Toshiko đang nâng cấp hệ thống để phục vụ bạn tốt hơn và sẽ hoạt động trở lại trong ít phút. Cần đặt hàng ngay, bạn vui lòng gọi hotline.',
        'static' => true,
        'retry' => true,
    ])
</x-layouts.app>
