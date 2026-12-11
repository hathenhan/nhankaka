<?php

namespace Database\Seeders\Support;

/**
 * Text and spec tables of the sample products, per product family (see
 * data/demo/products.php). Values are generic: no third-party brand names.
 */
final class DemoCopy
{
    /** Vietnamese decimal: 1.5 => "1,5". */
    private static function n(int|float $value): string
    {
        return str_replace('.', ',', (string) $value);
    }

    /**
     * @param  array<string, mixed>  $p
     */
    public static function shortDescription(string $family, string $name, array $p): string
    {
        return match ($family) {
            'ice-cube' => "Công suất {$p['kg']} kg đá viên mỗi 24 giờ, làm mát bằng ".mb_strtolower($p['cool']).', thân inox 304 và kho chứa '.$p['store'].' kg; phù hợp '.($p['kg'] <= 60 ? 'quán cà phê, trà sữa nhỏ.' : ($p['kg'] <= 250 ? 'nhà hàng, quán bar, khách sạn.' : 'chuỗi nhà hàng, khách sạn lớn, cơ sở sản xuất.')),
            'ice-flake' => "Đá vảy {$p['kg']} kg mỗi 24 giờ, làm lạnh nhanh cho hải sản, thịt và chế biến thực phẩm; dàn bay hơi inox bền, vận hành ổn định.",
            'ice-mini' => 'Máy làm đá mini để bàn, ra đá trong 8 phút mỗi mẻ, cắm điện là dùng; phù hợp quán nhỏ, văn phòng và gia đình.',
            'forklift-pallet' => 'Xe nâng tay điện tải trọng '.self::n($p['t']).' tấn, nâng thấp, bánh êm, pin lithium sạc nhanh; gọn nhẹ cho kho nhỏ và siêu thị.',
            'forklift-stacker' => 'Xe nâng stacker điện '.self::n($p['t'])." tấn, nâng cao {$p['lift']}, điều khiển bằng tay lái, hợp kho kệ vừa và nhỏ.",
            'forklift-reach' => 'Reach truck đứng lái '.self::n($p['t'])." tấn, nâng cao {$p['lift']}, càng vươn để xếp hàng lên kệ cao trong lối đi hẹp.",
            'forklift-seated' => 'Xe nâng điện ngồi lái '.self::n($p['t'])." tấn, nâng cao {$p['lift']}, động cơ AC êm, không khí thải, vận hành cả ca.",
            'battery-lithium' => "Pin lithium LiFePO4 {$p['v']}V {$p['ah']}Ah cho xe nâng điện, sạc nhanh, không bảo dưỡng, hệ thống quản lý pin BMS bảo vệ toàn diện.",
            'battery-lead' => "Bình ắc quy axit-chì {$p['v']}V {$p['ah']}Ah cho xe nâng điện, giá đầu tư thấp, dễ thay thế, cần châm nước cất định kỳ.",
            'charger' => "Bộ sạc {$p['v']}V {$p['a']}A cho pin xe nâng, nhiều bảo vệ an toàn, hiển thị trạng thái sạc bằng đèn LED.",
            'massage-gun' => "{$p['name']} {$p['levels']} cấp lực, {$p['heads']} đầu thay, pin dùng khoảng {$p['time']}, giúp cơ bắp thả lỏng và hồi phục sau buổi tập.",
            'massage-foot' => "{$p['name']}: {$p['type']}; giúp thư giãn bàn chân, lưu thông máu và dễ ngủ hơn.",
            'massage-pillow' => "{$p['name']}: {$p['type']}; giúp thư giãn cổ vai gáy khi làm việc hoặc di chuyển.",
            'sauna-room' => "Phòng xông hơi {$p['type']} cho {$p['people']} người, khung gỗ, bộ điều khiển hẹn giờ và ngắt điện an toàn; lắp đặt nhanh trong nhà.",
            'fitness-gear' => "{$p['name']} chắc chắn, gọn nhẹ, tải trọng đến {$p['load']} kg, giúp tập cơ bụng đúng tư thế tại nhà.",
            'rehab-bike' => "Xe đạp phục hồi chức năng: {$p['type']}; {$p['levels']} cấp kháng lực, chịu tải {$p['load']} kg, vận hành êm, an toàn với người lớn tuổi.",
        };
    }

    /**
     * @param  array<string, mixed>  $p
     */
    public static function description(string $family, string $name, array $p): string
    {
        $intro = match (true) {
            str_starts_with($family, 'ice') => 'Máy phù hợp nhu cầu cung cấp đá sạch, ổn định mỗi ngày cho quán nước, nhà hàng, khách sạn hoặc cơ sở chế biến. Thân máy bằng inox 304, tiếp xúc nước đá an toàn và dễ vệ sinh.',
            str_starts_with($family, 'forklift') => 'Thiết bị vận hành bằng điện, êm, không khí thải, phù hợp kho kín, nhà máy thực phẩm và kho lạnh. Hệ thống phanh điện từ và các cảm biến an toàn giúp người lái yên tâm trong ca làm việc.',
            str_starts_with($family, 'battery') => 'Sản phẩm cấp nguồn cho xe nâng điện cùng cấp điện áp. Trước khi đặt hàng, hãy kiểm tra kích thước khoang pin và loại giắc cắm của xe để bảo đảm tương thích.',
            $family === 'charger' => 'Bộ sạc dùng cho pin xe nâng cùng điện áp, có bảo vệ quá dòng, quá áp, đảo cực và quá nhiệt; nên dùng đúng công nghệ pin ghi trong thông số.',
            $family === 'sauna-room' => 'Phòng xông hơi lắp ghép nhanh, khung gỗ xử lý chống ẩm, cửa kính cường lực và bộ điều khiển hẹn giờ giúp bạn thư giãn tại nhà an toàn.',
            default => 'Thiết bị gọn nhẹ, dùng được ở nhà lẫn văn phòng, an toàn khi thao tác và dễ lau chùi.',
        };

        $specs = array_slice(self::specs($family, '', $p), 1, 5);
        $items = implode('', array_map(static fn (array $s): string => '<li><strong>'.e($s[0]).':</strong> '.e((string) $s[1]).'</li>', $specs));

        return '<p><strong>'.e($name).'</strong> là sản phẩm mẫu của Toshiko. '.$intro.'</p>'
            .'<h2>Thông số nổi bật</h2><ul>'.$items.'</ul>'
            .'<h2>Lưu ý</h2><p>Đây là sản phẩm mẫu để minh hoạ giao diện cửa hàng. Để biết cấu hình, giá và điều kiện giao hàng thực tế, bạn gọi hotline của cửa hàng.</p>';
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<string>
     */
    public static function highlights(string $family, array $p): array
    {
        return match (true) {
            str_starts_with($family, 'ice') => [$p['kg'].' kg/ngày', 'Inox 304', 'Làm mát '.mb_strtolower($p['cool']), 'Kho chứa '.$p['store'].' kg'],
            str_starts_with($family, 'forklift') => ['Tải '.self::n($p['t']).' tấn', 'Nâng '.$p['lift'], $p['volt'].'V', 'Pin lithium'],
            $family === 'charger' => [$p['v'].'V', $p['a'].'A', 'Bảo vệ quá dòng, quá nhiệt'],
            str_starts_with($family, 'battery') => [$p['v'].'V', $p['ah'].'Ah', $p['tech'], number_format($p['cycles'], 0, ',', '.').' chu kỳ'],
            $family === 'sauna-room' => [$p['type'], $p['people'].' người', $p['wood']],
            $family === 'massage-gun' => [$p['levels'].' cấp lực', $p['heads'].' đầu', 'Pin sạc'],
            $family === 'rehab-bike' => [$p['levels'].' cấp kháng lực', 'Tải '.$p['load'].' kg', 'Êm, an toàn'],
            default => [$p['type'] ?? 'Gọn nhẹ', 'Bảo hành chính hãng'],
        };
    }

    /**
     * @return list<string>
     */
    public static function promotions(string $family, bool $rentable): array
    {
        $promotions = str_starts_with($family, 'ice') || str_starts_with($family, 'forklift') || str_starts_with($family, 'battery') || $family === 'charger'
            ? ['Tư vấn cấu hình và khảo sát mặt bằng miễn phí', 'Hỗ trợ kỹ thuật trọn đời sản phẩm']
            : ['Giao hàng không tính phí trên cả nước', 'Đổi sản phẩm mới nếu lỗi trong 15 ngày đầu'];

        if ($rentable) {
            $promotions[] = 'Có thể thuê theo tháng, đặt cọc được hoàn lại';
        }

        return $promotions;
    }

    public static function warranty(string $family): string
    {
        return match (true) {
            $family === 'sauna-room' => 'Bảo hành 24 tháng',
            str_starts_with($family, 'battery-lithium') => 'Bảo hành 24 tháng hoặc 2.000 chu kỳ',
            str_starts_with($family, 'battery-lead') => 'Bảo hành 12 tháng',
            default => 'Bảo hành 12 tháng',
        };
    }

    /**
     * @param  array<string, mixed>  $p
     */
    public static function weight(string $family, array $p): ?float
    {
        $weight = $p['weight'] ?? null;

        if (! is_numeric($weight)) {
            return null;
        }

        return $family === 'massage-gun' ? round($weight / 1000, 2) : (float) $weight;
    }

    /**
     * 10–15 rows per family.
     *
     * @param  array<string, mixed>  $p
     * @return list<array{0: string, 1: string|int|float}>
     */
    public static function specs(string $family, string $model, array $p): array
    {
        return match (true) {
            str_starts_with($family, 'ice') => [
                ['Model', $model],
                ['Công suất làm đá', $p['kg'].' kg/24 giờ'],
                ['Loại đá', match ($family) {
                    'ice-cube' => 'Đá viên', 'ice-flake' => 'Đá vảy', default => 'Đá viên mini'
                }],
                ['Kích thước đá', $p['cube']],
                ['Làm mát', $p['cool']],
                ['Môi chất lạnh', $p['gas']],
                ['Điện áp', $p['volt']],
                ['Công suất điện', self::n($p['kw']).' kW'],
                ['Kho chứa đá', $p['store'].' kg'],
                ['Vật liệu', 'Inox 304 (phần tiếp xúc nước đá)'],
                ['Nguồn nước cấp', 'Nước sạch đã lọc, áp lực 0,15–0,4 MPa'],
                ['Kích thước (D x R x C)', $p['dims']],
                ['Khối lượng', $p['weight'].' kg'],
                ['Bảo hành', '12 tháng'],
            ],
            str_starts_with($family, 'forklift') => [
                ['Model', $model],
                ['Loại xe', $p['type']],
                ['Tải trọng nâng', self::n($p['t']).' tấn ('.number_format((int) ($p['t'] * 1000), 0, ',', '.').' kg)'],
                ['Chiều cao nâng', $p['lift']],
                ['Tâm tải', '500 mm'],
                ['Kích thước càng (D x R)', $p['fork']],
                ['Điện áp', $p['volt'].'V'],
                ['Pin', 'Lithium LiFePO4 '.$p['volt'].'V '.$p['ah'].'Ah'],
                ['Động cơ', $p['drive']],
                ['Tốc độ di chuyển', $p['speed']],
                ['Phanh', 'Phanh điện từ tự động'],
                ['Khối lượng bản thân (không pin)', $p['weight'].' kg'],
                ['Nhiệt độ làm việc', '-5°C đến 40°C'],
                ['Bảo hành', '12 tháng (xe), 24 tháng (pin lithium)'],
            ],
            str_starts_with($family, 'battery') => [
                ['Model', $model],
                ['Công nghệ', $p['tech']],
                ['Điện áp danh định', $p['v'].'V'],
                ['Dung lượng', $p['ah'].' Ah'],
                ['Năng lượng', self::n(round($p['v'] * $p['ah'] / 1000, 1)).' kWh'],
                ['Số chu kỳ sạc xả', number_format($p['cycles'], 0, ',', '.')],
                ['Kích thước (D x R x C)', $p['dims']],
                ['Khối lượng', $p['weight'].' kg'],
                ['Thời gian sạc', $p['charge']],
                ['Hệ thống quản lý', $p['tech'] === 'LiFePO4' ? 'BMS bảo vệ quá dòng, quá áp, quá nhiệt, cân bằng cell' : 'Không có BMS, kiểm tra tỷ trọng dung dịch'],
                ['Bảo dưỡng', $p['tech'] === 'LiFePO4' ? 'Không cần châm nước' : 'Châm nước cất định kỳ'],
                ['Nhiệt độ làm việc', $p['tech'] === 'LiFePO4' ? '-20°C đến 55°C' : '0°C đến 45°C'],
                ['Giắc cắm', 'Theo xe, tuỳ chọn khi đặt hàng'],
                ['Bảo hành', self::warranty($p['tech'] === 'LiFePO4' ? 'battery-lithium' : 'battery-lead')],
            ],
            $family === 'charger' => [
                ['Model', $model],
                ['Điện áp ra', $p['v'].'V'],
                ['Dòng sạc', $p['a'].' A'],
                ['Công suất', self::n(round($p['v'] * $p['a'] / 1000 / 0.93, 1)).' kW'],
                ['Điện áp vào', '380V / 3 pha'],
                ['Công nghệ pin hỗ trợ', 'Lithium LiFePO4 và axit-chì (chọn chế độ)'],
                ['Hiệu suất', '≥ 93%'],
                ['Bảo vệ', 'Quá dòng, quá áp, đảo cực, quá nhiệt, chập mạch'],
                ['Làm mát', 'Quạt cưỡng bức'],
                ['Hiển thị', 'Đèn LED trạng thái sạc'],
                ['Kích thước (D x R x C)', $p['dims']],
                ['Khối lượng', $p['weight'].' kg'],
                ['Bảo hành', '12 tháng'],
            ],
            $family === 'massage-gun' => [
                ['Model', $model],
                ['Công suất', $p['w'].' W'],
                ['Số cấp lực', $p['levels']],
                ['Số đầu massage', $p['heads']],
                ['Biên độ rung', '10 mm'],
                ['Pin', $p['mah'].' mAh, sạc Type-C'],
                ['Thời gian dùng', $p['time']],
                ['Độ ồn', 'Dưới 50 dB'],
                ['Khối lượng', $p['weight'].' g'],
                ['Phụ kiện', 'Hộp đựng, cáp sạc, hướng dẫn'],
                ['Bảo hành', '12 tháng'],
            ],
            $family === 'massage-foot' => [
                ['Model', $model],
                ['Loại', $p['type']],
                ['Công suất', $p['w'].' W'],
                ['Số chế độ', $p['modes']],
                ['Chườm ấm', 'Có'],
                ['Hẹn giờ', '15 phút'],
                ['Nguồn điện', '220V / 50Hz'],
                ['Chất liệu', 'Nhựa ABS, vải chống bám bẩn'],
                ['Khối lượng', self::n($p['weight']).' kg'],
                ['Phụ kiện', 'Dây nguồn, hướng dẫn sử dụng'],
                ['Bảo hành', '12 tháng'],
            ],
            $family === 'massage-pillow' => [
                ['Model', $model],
                ['Loại', $p['type']],
                ['Công suất', $p['w'].' W'],
                ['Số chế độ', $p['modes']],
                ['Nhiệt hồng ngoại', 'Có'],
                ['Hẹn giờ', '15 phút'],
                ['Nguồn điện', '12V (xe hơi) / 220V (adapter)'],
                ['Chất liệu', 'Vải lưới thoáng khí'],
                ['Khối lượng', self::n($p['weight']).' kg'],
                ['Phụ kiện', 'Dây sạc xe hơi, adapter, hướng dẫn'],
                ['Bảo hành', '12 tháng'],
            ],
            $family === 'sauna-room' => [
                ['Model', $model],
                ['Loại xông', $p['type']],
                ['Số người', $p['people']],
                ['Kích thước (D x R x C)', $p['dims']],
                ['Công suất', self::n($p['kw']).' kW'],
                ['Nhiệt độ', $p['temp']],
                ['Vật liệu', $p['wood']],
                ['Cửa', 'Kính cường lực chịu nhiệt 8 mm'],
                ['Điều khiển', 'Màn hình số, hẹn giờ, ngắt điện khi quá nhiệt'],
                ['Đèn đọc sách', 'Có'],
                ['Loa Bluetooth', 'Có'],
                ['Nguồn điện', $p['kw'] > 3 ? '220V, dây nguồn riêng' : '220V / 50Hz'],
                ['Khối lượng', $p['weight'].' kg'],
                ['Bảo hành', '24 tháng'],
            ],
            $family === 'fitness-gear' => [
                ['Model', $model],
                ['Tải trọng tối đa', $p['load'].' kg'],
                ['Kích thước', $p['dims']],
                ['Khối lượng', self::n($p['weight']).' kg'],
                ['Số mức điều chỉnh', $p['levels']],
                ['Khung', 'Thép sơn tĩnh điện'],
                ['Đệm', 'Mút dày bọc da PU'],
                ['Gấp gọn', 'Có'],
                ['Chân đế', 'Cao su chống trượt'],
                ['Phù hợp', 'Người trưởng thành, tập tại nhà'],
                ['Bảo hành', '12 tháng'],
            ],
            default => [
                ['Model', $model],
                ['Loại', $p['type']],
                ['Tải trọng tối đa', $p['load'].' kg'],
                ['Số cấp kháng lực', $p['levels']],
                ['Kháng lực', 'Từ tính, êm, không cần bảo dưỡng'],
                ['Kích thước', $p['dims']],
                ['Khối lượng', $p['weight'].' kg'],
                ['Tựa lưng', $p['back'] ? 'Có' : 'Không'],
                ['Màn hình', 'LCD hiển thị thời gian, vòng quay, calo'],
                ['Nguồn', 'Pin AA'],
                ['Bàn đạp', 'Có quai giữ chân, chống trượt'],
                ['Bảo hành', '12 tháng'],
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<array{0: string, 1: string}>
     */
    public static function faqs(string $family, string $name, array $p, bool $rentable): array
    {
        $faqs = match (true) {
            str_starts_with($family, 'ice') => [
                ["{$name} cần chuẩn bị gì trước khi lắp?", 'Cần ổ cắm đúng điện áp, nguồn nước sạch và đường thoát nước. Kỹ thuật viên sẽ khảo sát và hướng dẫn chuẩn bị mặt bằng.'],
                ['Máy có cần bộ lọc nước không?', 'Nên lắp bộ lọc trước máy để đá trong, sạch và hạn chế đóng cặn dàn bay hơi.'],
                ['Bao lâu cần vệ sinh máy một lần?', 'Khoảng 2–3 tháng một lần, hoặc ngắn hơn nếu nước nhiều cặn. Chúng tôi hướng dẫn quy trình vệ sinh khi bàn giao.'],
            ],
            str_starts_with($family, 'forklift') => [
                ['Xe có kèm pin và bộ sạc không?', 'Giá bán và giá thuê đã bao gồm pin lithium và bộ sạc đi kèm theo cấu hình ghi trong thông số.'],
                ['Người lái có cần chứng chỉ không?', 'Người vận hành cần được đào tạo an toàn lao động và nắm quy trình sử dụng xe nâng. Toshiko hướng dẫn khi bàn giao.'],
                ['Xe dùng được trên nền nào?', 'Xe điện phù hợp nền bê tông phẳng trong nhà hoặc sân có mặt phẳng tốt. Với nền dốc hoặc gồ ghề, hãy hỏi tư vấn trước khi chọn.'],
            ],
            str_starts_with($family, 'battery') => [
                ['Làm sao biết pin có vừa với xe nâng của tôi?', "Cần trùng điện áp ({$p['v']}V), vừa kích thước khoang pin và cùng loại giắc cắm. Gửi model xe để được kiểm tra tương thích."],
                ['Pin dùng được bao lâu mỗi lần sạc?', 'Phụ thuộc cường độ nâng hạ và tải. Thông thường pin '.$p['ah'].'Ah đáp ứng một đến hai ca làm việc.'],
                ['Có dùng chung bộ sạc cho lithium và axit-chì được không?', 'Không nên. Mỗi công nghệ cần chế độ sạc riêng; hãy chọn bộ sạc đúng loại pin.'],
            ],
            $family === 'charger' => [
                ['Bộ sạc có dùng được cho pin lithium không?', 'Có, chọn chế độ lithium LiFePO4 hoặc axit-chì theo loại pin của xe.'],
                ['Cần nguồn điện gì để dùng bộ sạc?', 'Cần nguồn 380V 3 pha và aptomat phù hợp. Nên nhờ thợ điện kiểm tra trước khi lắp.'],
                ['Bộ sạc tương thích với những xe nâng nào?', 'Bộ sạc dùng cho xe nâng cùng điện áp ra. Danh sách xe tương thích hiển thị ở phần sản phẩm liên quan.'],
            ],
            $family === 'sauna-room' => [
                ['Cần chuẩn bị gì trước khi lắp?', 'Cần mặt sàn phẳng, ổ cắm riêng đúng công suất và không gian thông thoáng. Kỹ thuật viên sẽ khảo sát và lắp đặt tận nơi.'],
                ['Một lượt xông nên kéo dài bao lâu?', 'Khoảng 10–20 phút mỗi lượt, nghỉ và uống nước giữa các lượt.'],
                ['Ai không nên dùng phòng xông hơi?', 'Người bệnh tim, người huyết áp chưa ổn định, người đang sốt, phụ nữ có thai và trẻ nhỏ nên hỏi bác sĩ trước khi xông.'],
            ],
            default => [
                ['Sản phẩm dùng bao lâu mỗi lần?', 'Nên dùng 15–20 phút mỗi lần theo hướng dẫn. Dừng lại nếu thấy khó chịu.'],
                ['Có được bảo hành không?', 'Có, thời hạn bảo hành là 12 tháng theo chính sách của cửa hàng.'],
                ['Trường hợp nào nên thận trọng khi dùng?', 'Nếu bạn đang mang thai, có thiết bị điện tử cấy trong người hoặc có bệnh lý nền, hãy hỏi bác sĩ trước khi bắt đầu dùng.'],
            ],
        };

        if ($rentable) {
            $faqs[] = ['Có thể thuê thay vì mua không?', 'Có. Sản phẩm này có gói thuê kèm tiền đặt cọc được hoàn lại khi trả thiết bị nguyên trạng. Xem chi tiết ở phần thuê trong trang sản phẩm.'];
        }

        return $faqs;
    }

    /**
     * Filter options as [group code, option name] pairs; names match the seeded filter options.
     *
     * @param  array<string, mixed>  $p
     * @return list<array{0: string, 1: string}>
     */
    public static function filters(string $family, array $p, string $category): array
    {
        return match (true) {
            str_starts_with($family, 'ice') => [
                ['cong-suat', $p['kg'] < 100 ? 'Dưới 100 kg/ngày' : ($p['kg'] <= 300 ? '100-300 kg/ngày' : ($p['kg'] < 1000 ? '300-1000 kg/ngày' : 'Trên 1 tấn/ngày'))],
                ['loai-da', $family === 'ice-flake' ? 'Đá vảy' : 'Đá viên'],
                ['lam-mat', $p['cool']],
            ],
            str_starts_with($family, 'forklift') => [
                ['tai-trong', $p['t'] < 1.5 ? 'Dưới 1,5 tấn' : ($p['t'] <= 2 ? '1,5-2 tấn' : ($p['t'] <= 3 ? '2,5-3 tấn' : 'Trên 3 tấn'))],
                ['chieu-cao-nang', $p['height'] < 3 ? 'Dưới 3 m' : ($p['height'] <= 5 ? '3-5 m' : 'Trên 5 m')],
                ['loai-pin', 'Lithium'],
                ['tinh-trang', 'Mới 100%'],
            ],
            str_starts_with($family, 'battery') => [
                ['dien-ap', $p['v'].'V'],
                ['dung-luong', $p['ah'] < 200 ? 'Dưới 200 Ah' : ($p['ah'] <= 400 ? '200-400 Ah' : 'Trên 400 Ah')],
                ['cong-nghe', $p['tech']],
            ],
            $family === 'charger' => [['dien-ap', $p['v'].'V']],
            $family === 'massage-gun' => [['vung', 'Toàn thân'], ['tinh-nang', 'Pin sạc'], ['tinh-nang', 'Rung']],
            $family === 'massage-foot' => [['vung', 'Chân'], ['tinh-nang', 'Nhiệt hồng ngoại']],
            $family === 'massage-pillow' => [['vung', 'Cổ vai gáy'], ['tinh-nang', 'Nhiệt hồng ngoại']],
            $family === 'sauna-room' => [['loai', $p['type']], ['so-nguoi', $p['people'] <= 1 ? '1 người' : ($p['people'] == 2 ? '2 người' : '3-4 người')]],
            $family === 'rehab-bike' => [['loai', 'Phục hồi chức năng'], ['khang-luc', 'Từ tính']],
            default => [],
        };
    }

    public static function rentalSummary(string $family): string
    {
        return match (true) {
            str_starts_with($family, 'ice') => 'Thuê theo tháng, giá đã gồm lắp đặt, bảo trì định kỳ và hỗ trợ kỹ thuật. Tiền đặt cọc được hoàn lại khi trả máy nguyên trạng.',
            str_starts_with($family, 'forklift') => 'Thuê theo ngày hoặc theo tháng, giao xe tận kho kèm pin và sạc. Phí giao xe được báo theo địa chỉ; tiền đặt cọc hoàn lại khi trả xe.',
            default => 'Thuê pin theo tháng, bao gồm bảo trì, kiểm tra BMS định kỳ và thay thế khi dung lượng suy giảm dưới ngưỡng cam kết.',
        };
    }

    public static function rentalTerms(string $family): string
    {
        $subject = match (true) {
            str_starts_with($family, 'ice') => 'máy',
            str_starts_with($family, 'forklift') => 'xe',
            default => 'pin',
        };

        return '<ul>'
            ."<li>Khách hàng đặt cọc theo từng {$subject}; khoản cọc được hoàn lại sau khi kiểm tra {$subject} nguyên trạng.</li>"
            .'<li>Giá thuê chưa gồm tiền điện, nước và chi phí vận hành khác; phí giao nhận được báo trước khi ký hợp đồng.</li>'
            .'<li>Hư hỏng do sử dụng sai hướng dẫn được bồi thường theo hợp đồng; hao mòn thông thường không tính phí.</li>'
            ."<li>Có thể gia hạn hoặc chuyển sang mua {$subject} theo thoả thuận.</li>"
            .'</ul>';
    }
}
