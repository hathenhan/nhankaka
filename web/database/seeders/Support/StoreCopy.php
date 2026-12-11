<?php

namespace Database\Seeders\Support;

use App\Support\Vn;

/**
 * Description of a showroom / dealer written only from its own fields (name, type, address,
 * province, opening hours, phone). The toshiko.vn snapshot carries a description per store,
 * but that is the old site's text: the new store must not repeat it.
 *
 * Several sentence variants per part; the choice is deterministic per store (crc32 of the
 * slug), so the 127 descriptions read varied and re-seeding gives the same text. No fact
 * beyond the fields (no services, products in stock, parking, …) is stated.
 */
final class StoreCopy
{
    /**
     * @param  array{slug: string, name: string, type: string, address: string, province?: ?string, phone?: ?string, opening_hours?: ?string}  $store
     */
    public static function describe(array $store): string
    {
        $name = trim($store['name']);
        $address = rtrim(trim($store['address']), '.');
        $province = trim((string) ($store['province'] ?? ''));
        $phone = trim((string) ($store['phone'] ?? ''));
        $phone = $phone === '' ? '' : (Vn::formatPhone($phone) ?: $phone);
        $hours = trim((string) ($store['opening_hours'] ?? ''));
        $showroom = $store['type'] === 'showroom';

        // The address is quoted as stored; the province (new administrative unit) is named on
        // its own only when the address does not already contain it.
        $where = $address;
        $area = $province !== '' && mb_stripos(Vn::unaccent($address), Vn::unaccent(preg_replace('/^(TP\.|Tỉnh|Thành phố)\s*/u', '', $province) ?? $province)) === false ? $province : null;
        $at = $area !== null ? " tại {$area}" : '';

        $h = crc32($store['slug']);
        $pick = static fn (array $variants, int $salt): string => $variants[intdiv($h, $salt) % count($variants)];

        // "showroom Toshiko X", "đại lý Điện máy Y", but not "đại lý Đại lý Z".
        $kind = self::prefixed($showroom ? 'showroom' : 'đại lý', $name);
        $Kind = mb_strtoupper(mb_substr($kind, 0, 1)).mb_substr($kind, 1);

        $intro = $showroom ? [
            "{$name} là showroom của thương hiệu Toshiko, đặt ở {$where}.",
            "{$Kind} nằm tại {$where}.",
            $area !== null ? "Ở {$area}, bạn có thể tìm đến {$kind} theo địa chỉ {$where}." : "Bạn có thể tìm đến {$kind} theo địa chỉ {$where}.",
            "Địa chỉ của {$kind}: {$where}.",
            "{$name} là showroom trưng bày sản phẩm Toshiko{$at}, ở {$where}.",
        ] : [
            "{$name} là điểm bán sản phẩm Toshiko{$at}, địa chỉ cửa hàng: {$where}.",
            "{$name} (đại lý Toshiko) nằm ở {$where}.",
            $area !== null ? "Khách ở {$area} có thể mua sản phẩm Toshiko qua {$kind}, địa chỉ {$where}." : "Bạn có thể mua sản phẩm Toshiko qua {$kind}, địa chỉ {$where}.",
            "{$Kind} bán sản phẩm mang thương hiệu Toshiko, cửa hàng đặt tại {$where}.",
            "Địa điểm của {$kind}: {$where}.",
        ];

        $middle = $showroom ? [
            'Tại đây bạn được xem tận mắt sản phẩm Toshiko trước khi quyết định mua.',
            'Đến showroom, bạn nhìn tận mắt kích thước, màu sắc và chất liệu thay vì chỉ chọn qua hình ảnh.',
            'Ghé showroom là cách dễ nhất để so sánh trực tiếp vài mẫu Toshiko cạnh nhau.',
            'Xem sản phẩm ngoài đời giúp bạn ước lượng chỗ đặt trong nhà chính xác hơn so với chỉ nhìn ảnh.',
        ] : [
            'Mẫu trưng bày và hàng có sẵn khác nhau giữa các đại lý, nên hỏi trước khi đến để khỏi mất công.',
            'Bạn có thể hỏi đại lý mẫu Toshiko mình quan tâm hiện có tại cửa hàng hay không.',
            'Mua ở đại lý gần nhà giúp bạn dễ quay lại khi cần hỏi thêm về sản phẩm.',
            'Nếu đã chọn được mẫu trên website, hãy mang tên model khi đến để đại lý tra cứu nhanh.',
        ];

        $time = self::hours($hours);
        $timeLine = $time === null ? null : $pick([
            "Giờ đón khách: {$time}.",
            "Cửa hàng mở cửa {$time}.",
            "Bạn có thể ghé trong khung giờ {$time}.",
            "Thời gian mở cửa là {$time}.",
        ], 13);

        $contact = $phone === '' ? null : $pick([
            "Số điện thoại liên hệ: {$phone}.",
            "Muốn hỏi đường hoặc hỏi về sản phẩm, bạn gọi {$phone}.",
            "Trước khi ghé, bạn có thể gọi {$phone} để hỏi thêm.",
            "Mọi câu hỏi về sản phẩm, giá hay đường đến cửa hàng, bạn liên hệ số {$phone}.",
        ], 31);

        $tail = array_values(array_filter([$timeLine, $contact]));

        if (intdiv($h, 97) % 2 === 1) {
            $tail = array_reverse($tail);
        }

        return implode(' ', [$pick($intro, 1), $pick($middle, 7), ...$tail]);
    }

    /**
     * "$word $name" unless the name already starts with that word.
     */
    private static function prefixed(string $word, string $name): string
    {
        return str_starts_with(mb_strtolower(Vn::unaccent($name)), mb_strtolower(Vn::unaccent($word)).' ') ? $name : "{$word} {$name}";
    }

    /**
     * "08:00 – 22:00" → "từ 08:00 đến 22:00"; anything else is kept as written.
     */
    private static function hours(string $hours): ?string
    {
        if ($hours === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}[:h]\d{2})\s*[–—-]\s*(\d{1,2}[:h]\d{2})$/u', $hours, $m)) {
            return "từ {$m[1]} đến {$m[2]}";
        }

        return $hours;
    }
}
