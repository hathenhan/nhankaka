{{-- 419: the CSRF token of a form expired. Normal layout; noindex. --}}
<x-layouts.app :seo="\App\Support\Seo\SeoData::make('Phiên làm việc đã hết hạn')->noindex()">
    @include('errors.partials.content', [
        'code' => 419,
        'title' => 'Phiên làm việc đã hết hạn',
        'message' => 'Trang đã mở quá lâu nên thao tác vừa rồi chưa được ghi nhận. Bạn vui lòng tải lại trang và thực hiện lại.',
        'retry' => true,
    ])
</x-layouts.app>
