{{--
    Default SEO copy of the home page, used while the setting `seo.home_content` is empty.
    Variables: $site (name, tagline, hotline), $groups (HomePage::data()['groups'])
--}}
<h2>{{ $site['name'] }} – mua sắm thiết bị chăm sóc sức khỏe và thiết bị công nghiệp chính hãng</h2>
<p>
    {{ $site['name'] }} cung cấp ghế massage, máy chạy bộ, xe đạp tập, máy massage cầm tay, phòng xông hơi và thiết bị hỗ trợ
    người cao tuổi cho gia đình, cùng máy làm đá, xe nâng điện và pin xe nâng cho cửa hàng, kho xưởng và doanh nghiệp.
    Sản phẩm chính hãng, giá niêm yết rõ ràng, giao hàng và lắp đặt tận nơi, hỗ trợ trả góp 0% qua thẻ tín dụng và công ty tài chính.
</p>
@foreach ($groups as $group)
    <h3>{{ $group['label'] }}</h3>
    <ul>
        @foreach ($group['categories'] as $tile)
            <li>
                <a href="{{ $tile['category']->url }}">{{ $tile['category']->name }}</a>@if (filled($tile['category']->short_description)): {{ $tile['category']->short_description }}@endif
                @if ($tile['category']->has_rental)
                    (có dịch vụ <a href="{{ $tile['category']->rental_url }}">{{ mb_strtolower($tile['category']->rental_name ?: 'cho thuê') }}</a>)
                @endif
            </li>
        @endforeach
    </ul>
@endforeach
<h3>Vì sao chọn mua tại {{ $site['name'] }}?</h3>
<ul>
    <li>Sản phẩm chính hãng, bảo hành theo chính sách của nhà sản xuất, hỗ trợ kỹ thuật tận nơi.</li>
    <li>Miễn phí giao hàng và lắp đặt với ghế massage, máy chạy bộ, xe đạp tập; thiết bị công nghiệp được báo phí vận chuyển khi xác nhận đơn.</li>
    <li>Thanh toán linh hoạt: tiền mặt khi nhận hàng, chuyển khoản, ví điện tử, thẻ quốc tế hoặc trả góp.</li>
    <li>Doanh nghiệp có thể thuê thiết bị theo ngày hoặc tháng, hoặc gửi yêu cầu báo giá số lượng lớn kèm hóa đơn VAT.</li>
</ul>
