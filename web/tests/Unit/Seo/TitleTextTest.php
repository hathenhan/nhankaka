<?php

namespace Tests\Unit\Seo;

use App\Support\Seo\TitleText;
use PHPUnit\Framework\TestCase;

class TitleTextTest extends TestCase
{
    public function test_a_title_within_the_limit_is_unchanged(): void
    {
        $this->assertSame('Ghế massage Toshiko T90', TitleText::fit('  Ghế massage   Toshiko T90 '));
        $title = str_repeat('a', 60);
        $this->assertSame($title, TitleText::fit($title));
    }

    public function test_long_vietnamese_titles_are_cut_cleanly(): void
    {
        $cases = [
            // A trailing clause after a comma goes first.
            'Ghế massage Toshiko T98 chính hãng, BH động cơ 20 năm, góp 0%' => 'Ghế massage Toshiko T98 chính hãng, BH động cơ 20 năm',
            // A clause cut in the middle falls back to its "và".
            'Nghỉ ngơi giữa các buổi tập: Cách xếp lịch và nhận biết tập quá sức' => 'Nghỉ ngơi giữa các buổi tập: Cách xếp lịch',
            'Hướng dẫn chọn ghế massage phù hợp cho người trên 60 tuổi và người hay đau lưng mỏi cổ' => 'Hướng dẫn chọn ghế massage phù hợp cho người trên 60 tuổi',
            // … or to its "có" (a feature list), keeping the model code.
            'Máy chạy bộ điện đa năng Toshiko Treadmill X99 Pro Max có màn hình cảm ứng 15 inch và 2024 chương trình tập' => 'Máy chạy bộ điện đa năng Toshiko Treadmill X99 Pro Max',
            // A number never loses its unit: "3 tấn và 2,5 tấn" ends after "3 tấn".
            'Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn và 2,5 tấn dùng cho kho lạnh' => 'Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn',
            // Hyphenated model codes stay whole; the unclosed bracket goes.
            'Xe nâng tay điện Toshiko EPT20-15ET tải trọng nâng 1500kg (phiên bản pin lithium)' => 'Xe nâng tay điện Toshiko EPT20-15ET tải trọng nâng 1500kg',
            // A model number followed by an ordinary word is kept.
            'Máy chạy bộ Toshiko 7000 chính hãng nhập khẩu nguyên chiếc từ Nhật Bản bảo hành 5 năm' => 'Máy chạy bộ Toshiko 7000 chính hãng nhập khẩu nguyên chiếc',
            // A bracket cut in half goes entirely.
            'Toshiko Trung An - Đồng Tháp (Địa chỉ cũ TP Mỹ Tho, Tiền Giang)' => 'Toshiko Trung An - Đồng Tháp',
            // Trailing " | …" parts first.
            'Ghế Massage Toshiko T96 Chính Hãng, BH 20 Năm | Trả Góp 0% | Ưu đãi lớn' => 'Ghế Massage Toshiko T96 Chính Hãng, BH 20 Năm | Trả Góp 0%',
        ];

        foreach ($cases as $title => $expected) {
            $this->assertSame($expected, TitleText::fit($title), $title);
        }
    }

    public function test_no_fitted_title_is_too_long_or_ends_badly(): void
    {
        $titles = [
            'Ghế massage toàn thân cao cấp Toshiko Imperial Ultra Premium 4D bảo hành chính hãng mười hai năm tại nhà khách hàng',
            'Xe nâng điện ngồi lái Toshiko CPD20 tải trọng 2 tấn nâng cao 3 mét bảo hành 24 tháng toàn quốc',
            'Thiết bị hỗ trợ phục hồi chức năng dành cho người cao tuổi và người khuyết tật vận động tại nhà',
            'Cách chọn máy làm đá công nghiệp cho quán cà phê, nhà hàng với công suất từ 50 đến 300 kg mỗi ngày',
            'Pin xe nâng điện 48V – 80V cho các dòng xe Toshiko, Heli, Hangcha – bảo hành 5 năm',
            str_repeat('Toshiko ', 30),
            'Mộttừrấtdàikhôngcókhoảngtrắngnàoởgiữađểcắtnênphảicắtcứngởđúnggiớihạnsáumươikýtự',
        ];

        foreach ($titles as $title) {
            $fitted = TitleText::fit($title);

            $this->assertLessThanOrEqual(60, mb_strlen($fitted), $fitted);
            $this->assertNotSame('', $fitted);
            $this->assertStringStartsWith(mb_substr($fitted, 0, 10), $title);
            $this->assertDoesNotMatchRegularExpression('/(\s|^)(và|của|cho|với|để|là|dành|từ|đến|-|–|\||:)$/u', $fitted, $fitted);
            $this->assertDoesNotMatchRegularExpression('/[\s,;:(]$/u', $fitted, $fitted);
            // Every word of the result is a whole word of the title.
            $this->assertStringStartsWith($fitted, $title);
            $next = mb_substr($title, mb_strlen($fitted), 1);
            $this->assertTrue($next === '' || preg_match('/[\s,;:|–(]/u', $next) === 1 || mb_strlen($fitted) === 60, 'split word: '.$fitted);
        }
    }

    public function test_truncate_respects_units_connectors_and_limits(): void
    {
        $this->assertSame('Giá chỉ', TitleText::truncate('Giá chỉ 27,99 triệu đồng', 14));
        $this->assertSame('Xe nâng tay điện', TitleText::truncate('Xe nâng tay điện 2 tấn', 18));
        $this->assertSame('Ghế massage', TitleText::truncate('Ghế massage và máy chạy bộ', 16));
        $this->assertSame('Ghế massage T90', TitleText::truncate('Ghế massage T90 Pro', 16));
        $this->assertSame('Toshiko RB-20', TitleText::truncate('Toshiko RB-20 phục hồi', 15));
        $this->assertSame('Ngắn', TitleText::truncate('Ngắn', 10));
        $this->assertSame('', TitleText::truncate('Dài', 0));
    }

    public function test_rental_titles_lower_case_only_a_generic_first_word(): void
    {
        $this->assertSame('Thuê xe nâng tay điện 2 tấn', TitleText::rental('Xe nâng tay điện 2 tấn'));
        $this->assertSame('Cho thuê máy làm đá 300kg', TitleText::rental('Máy làm đá 300kg', 'Cho thuê'));
        $this->assertSame('Thuê pin xe nâng', TitleText::rental('Pin xe nâng'));
        $this->assertSame('Thuê xe Toshiko FB25', TitleText::rental('Xe Toshiko FB25'));

        // Brands, models, all-caps and Title Case names keep their capitals.
        $this->assertSame('Thuê Toshiko T90', TitleText::rental('Toshiko T90'));
        $this->assertSame('Cho thuê Heli CPD20', TitleText::rental('Heli CPD20', 'Cho thuê'));
        $this->assertSame('Thuê CPD20 Toshiko', TitleText::rental('CPD20 Toshiko'));
        $this->assertSame('Thuê XE NÂNG ĐIỆN', TitleText::rental('XE NÂNG ĐIỆN'));
        $this->assertSame('Thuê Xe Nâng Điện', TitleText::rental('Xe Nâng Điện'));

        // A word made generic by the caller (e.g. the first word of the category name).
        $this->assertSame('Thuê Robot Toshiko', TitleText::rental('Robot Toshiko'));
        $this->assertSame('Thuê robot hút bụi công nghiệp', TitleText::rental('Robot hút bụi công nghiệp', 'Thuê', ['Robot']));

        // A name that already says "Thuê" / "Cho thuê" keeps its prefix.
        $this->assertSame('Cho thuê xe nâng điện', TitleText::rental('Cho thuê Xe nâng điện'));
        $this->assertSame('Thuê máy làm đá', TitleText::rental('thuê Máy làm đá'));
    }

    public function test_normalize_rental_touches_only_rental_titles(): void
    {
        $this->assertSame('Cho thuê xe nâng điện ngồi lái – giá tốt', TitleText::normalizeRental('Cho thuê Xe nâng điện ngồi lái – giá tốt'));
        $this->assertSame('Thuê Toshiko T90 giá rẻ', TitleText::normalizeRental('Thuê Toshiko T90 giá rẻ'));
        $this->assertSame('Xe nâng điện Toshiko', TitleText::normalizeRental('Xe nâng điện Toshiko'));
        $this->assertSame('Thuê', TitleText::normalizeRental('Thuê'));
    }
}
