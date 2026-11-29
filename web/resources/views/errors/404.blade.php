{{-- 404: the address does not exist (any more). Normal layout; noindex. --}}
<x-layouts.app :seo="\App\Support\Seo\SeoData::make('Không tìm thấy trang')->noindex()">
    @include('errors.partials.content', [
        'code' => 404,
        'title' => 'Không tìm thấy trang bạn cần',
        'message' => 'Đường dẫn có thể đã thay đổi hoặc sản phẩm không còn kinh doanh. Bạn hãy thử tìm kiếm hoặc chọn một danh mục bên dưới.',
    ])
</x-layouts.app>
