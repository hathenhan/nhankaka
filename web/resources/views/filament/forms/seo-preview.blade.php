{{-- Google-style result preview. Data: title, description, url (null while the page has no URL yet), siteName. --}}
<div style="border:1px solid rgb(0 0 0 / .1); border-radius:.75rem; padding:1rem 1.25rem; background:#fff; max-width:42rem;">
    <div style="font-size:.75rem; font-weight:600; color:#6b7280; text-transform:uppercase; letter-spacing:.04em; margin-bottom:.5rem;">
        Xem trước trên Google
    </div>
    <div style="font-size:.875rem; color:#202124;">{{ $siteName }}</div>
    <div data-seo-preview="url" style="font-size:.75rem; color:#4d5156; word-break:break-all;">
        {{ $url ?? 'Đường dẫn sẽ có sau khi chọn danh mục và lưu.' }}
    </div>
    <div data-seo-preview="title" style="font-size:1.25rem; line-height:1.3; color:#1a0dab; margin-top:.25rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
        {{ $title !== '' ? $title : 'Tiêu đề trang' }}
    </div>
    <div data-seo-preview="description" style="font-size:.875rem; line-height:1.58; color:#4d5156; margin-top:.25rem;">
        {{ $description !== '' ? $description : 'Mô tả sẽ lấy từ thẻ mô tả hoặc mô tả ngắn.' }}
    </div>
    @if ($url)
        <div style="font-size:.75rem; color:#6b7280; margin-top:.75rem;">
            URL chính tắc (canonical): <span style="font-family:ui-monospace,monospace;">{{ $url }}</span>
        </div>
    @endif
</div>
