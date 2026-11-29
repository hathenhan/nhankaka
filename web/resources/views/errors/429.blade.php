{{-- 429: rate limit hit. Normal layout; noindex. --}}
<x-layouts.app :seo="\App\Support\Seo\SeoData::make('Bạn thao tác quá nhanh')->noindex()">
    @include('errors.partials.content', [
        'code' => 429,
        'title' => 'Bạn thao tác quá nhanh',
        'message' => 'Hệ thống tạm thời giới hạn số lần gửi yêu cầu để bảo vệ website. Bạn vui lòng đợi ít phút rồi thử lại.',
        'retry' => true,
    ])
</x-layouts.app>
