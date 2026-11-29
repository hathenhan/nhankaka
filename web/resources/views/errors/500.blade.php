{{-- 500: unexpected server error. Static layout: no database, no cache, no settings table. --}}
<x-layouts.app static title="Lỗi máy chủ">
    @include('errors.partials.content', [
        'code' => 500,
        'title' => 'Đã có lỗi xảy ra',
        'message' => 'Hệ thống đang gặp sự cố và đội kỹ thuật đã được thông báo. Bạn vui lòng thử lại sau ít phút hoặc gọi hotline để được hỗ trợ đặt hàng.',
        'static' => true,
        'retry' => true,
    ])
</x-layouts.app>
