<?php

/*
|--------------------------------------------------------------------------
| Tỉnh / thành phố Việt Nam sau sắp xếp năm 2025 (34 đơn vị)
|--------------------------------------------------------------------------
|
| Read through App\Support\Provinces, never directly. The codes are our own
| stable slugs (stored in `province_code` columns), not the official numeric
| codes. Order matters: it is the order of selects and of the store locator.
|
*/

return [

    'provinces' => [
        // Miền Bắc (15)
        'ha-noi' => ['name' => 'Hà Nội', 'region' => 'north'],
        'hai-phong' => ['name' => 'Hải Phòng', 'region' => 'north'],
        'quang-ninh' => ['name' => 'Quảng Ninh', 'region' => 'north'],
        'bac-ninh' => ['name' => 'Bắc Ninh', 'region' => 'north'],
        'hung-yen' => ['name' => 'Hưng Yên', 'region' => 'north'],
        'ninh-binh' => ['name' => 'Ninh Bình', 'region' => 'north'],
        'phu-tho' => ['name' => 'Phú Thọ', 'region' => 'north'],
        'thai-nguyen' => ['name' => 'Thái Nguyên', 'region' => 'north'],
        'tuyen-quang' => ['name' => 'Tuyên Quang', 'region' => 'north'],
        'lao-cai' => ['name' => 'Lào Cai', 'region' => 'north'],
        'lai-chau' => ['name' => 'Lai Châu', 'region' => 'north'],
        'dien-bien' => ['name' => 'Điện Biên', 'region' => 'north'],
        'son-la' => ['name' => 'Sơn La', 'region' => 'north'],
        'lang-son' => ['name' => 'Lạng Sơn', 'region' => 'north'],
        'cao-bang' => ['name' => 'Cao Bằng', 'region' => 'north'],

        // Miền Trung (11)
        'thanh-hoa' => ['name' => 'Thanh Hóa', 'region' => 'central'],
        'nghe-an' => ['name' => 'Nghệ An', 'region' => 'central'],
        'ha-tinh' => ['name' => 'Hà Tĩnh', 'region' => 'central'],
        'quang-tri' => ['name' => 'Quảng Trị', 'region' => 'central'],
        'hue' => ['name' => 'Huế', 'region' => 'central'],
        'da-nang' => ['name' => 'Đà Nẵng', 'region' => 'central'],
        'quang-ngai' => ['name' => 'Quảng Ngãi', 'region' => 'central'],
        'gia-lai' => ['name' => 'Gia Lai', 'region' => 'central'],
        'dak-lak' => ['name' => 'Đắk Lắk', 'region' => 'central'],
        'khanh-hoa' => ['name' => 'Khánh Hòa', 'region' => 'central'],
        'lam-dong' => ['name' => 'Lâm Đồng', 'region' => 'central'],

        // Miền Nam (8)
        'ho-chi-minh' => ['name' => 'TP. Hồ Chí Minh', 'region' => 'south'],
        'dong-nai' => ['name' => 'Đồng Nai', 'region' => 'south'],
        'tay-ninh' => ['name' => 'Tây Ninh', 'region' => 'south'],
        'can-tho' => ['name' => 'Cần Thơ', 'region' => 'south'],
        'vinh-long' => ['name' => 'Vĩnh Long', 'region' => 'south'],
        'dong-thap' => ['name' => 'Đồng Tháp', 'region' => 'south'],
        'an-giang' => ['name' => 'An Giang', 'region' => 'south'],
        'ca-mau' => ['name' => 'Cà Mau', 'region' => 'south'],
    ],

    /*
    |--------------------------------------------------------------------------
    | 63 tỉnh / thành phố trước sắp xếp => mã tỉnh mới
    |--------------------------------------------------------------------------
    |
    | Keys are the unaccented slug of the old name without its "Tỉnh" /
    | "Thành phố" / "TP." prefix (what Provinces::fromLegacyName() computes).
    | The provinces that kept their name are listed too, so that this map alone
    | covers all 63 old units.
    |
    */

    'legacy' => [
        // Miền Bắc (25)
        'ha-noi' => 'ha-noi',
        'hai-phong' => 'hai-phong',
        'hai-duong' => 'hai-phong',
        'quang-ninh' => 'quang-ninh',
        'bac-ninh' => 'bac-ninh',
        'bac-giang' => 'bac-ninh',
        'hung-yen' => 'hung-yen',
        'thai-binh' => 'hung-yen',
        'ninh-binh' => 'ninh-binh',
        'ha-nam' => 'ninh-binh',
        'nam-dinh' => 'ninh-binh',
        'phu-tho' => 'phu-tho',
        'vinh-phuc' => 'phu-tho',
        'hoa-binh' => 'phu-tho',
        'thai-nguyen' => 'thai-nguyen',
        'bac-kan' => 'thai-nguyen',
        'tuyen-quang' => 'tuyen-quang',
        'ha-giang' => 'tuyen-quang',
        'lao-cai' => 'lao-cai',
        'yen-bai' => 'lao-cai',
        'lai-chau' => 'lai-chau',
        'dien-bien' => 'dien-bien',
        'son-la' => 'son-la',
        'lang-son' => 'lang-son',
        'cao-bang' => 'cao-bang',

        // Miền Trung (19)
        'thanh-hoa' => 'thanh-hoa',
        'nghe-an' => 'nghe-an',
        'ha-tinh' => 'ha-tinh',
        'quang-tri' => 'quang-tri',
        'quang-binh' => 'quang-tri',
        'thua-thien-hue' => 'hue',
        'da-nang' => 'da-nang',
        'quang-nam' => 'da-nang',
        'quang-ngai' => 'quang-ngai',
        'kon-tum' => 'quang-ngai',
        'gia-lai' => 'gia-lai',
        'binh-dinh' => 'gia-lai',
        'dak-lak' => 'dak-lak',
        'phu-yen' => 'dak-lak',
        'khanh-hoa' => 'khanh-hoa',
        'ninh-thuan' => 'khanh-hoa',
        'lam-dong' => 'lam-dong',
        'dak-nong' => 'lam-dong',
        'binh-thuan' => 'lam-dong',

        // Miền Nam (19)
        'ho-chi-minh' => 'ho-chi-minh',
        'binh-duong' => 'ho-chi-minh',
        'ba-ria-vung-tau' => 'ho-chi-minh',
        'dong-nai' => 'dong-nai',
        'binh-phuoc' => 'dong-nai',
        'tay-ninh' => 'tay-ninh',
        'long-an' => 'tay-ninh',
        'can-tho' => 'can-tho',
        'soc-trang' => 'can-tho',
        'hau-giang' => 'can-tho',
        'vinh-long' => 'vinh-long',
        'ben-tre' => 'vinh-long',
        'tra-vinh' => 'vinh-long',
        'dong-thap' => 'dong-thap',
        'tien-giang' => 'dong-thap',
        'an-giang' => 'an-giang',
        'kien-giang' => 'an-giang',
        'ca-mau' => 'ca-mau',
        'bac-lieu' => 'ca-mau',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cách viết khác thường gặp => mã tỉnh mới
    |--------------------------------------------------------------------------
    |
    | Abbreviations and alternative spellings seen in addresses and imports.
    |
    */

    'aliases' => [
        'hn' => 'ha-noi',
        'hue' => 'hue',
        'thua-thien' => 'hue',
        'danang' => 'da-nang',
        'hcm' => 'ho-chi-minh',
        'tphcm' => 'ho-chi-minh',
        'sai-gon' => 'ho-chi-minh',
        'saigon' => 'ho-chi-minh',
        'ba-ria' => 'ho-chi-minh',
        'vung-tau' => 'ho-chi-minh',
        'br-vt' => 'ho-chi-minh',
        'brvt' => 'ho-chi-minh',
        'bac-can' => 'thai-nguyen',
        'kontum' => 'quang-ngai',
        'dac-lac' => 'dak-lak',
        'daklak' => 'dak-lak',
        'dac-nong' => 'lam-dong',
        'daknong' => 'lam-dong',
    ],

];
