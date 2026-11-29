<?php

namespace Tests\Unit\Kernel;

use App\Enums\Region;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\Store;
use App\Support\Provinces;
use App\Support\Vn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProvincesTest extends TestCase
{
    use RefreshDatabase;

    public function test_there_are_34_provinces_in_three_regions(): void
    {
        $all = Provinces::all();

        $this->assertCount(34, $all);
        $this->assertSame('ha-noi', array_key_first($all));
        $this->assertSame('ca-mau', array_key_last($all));

        $byRegion = Provinces::byRegion();
        $this->assertSame(['north', 'central', 'south'], array_keys($byRegion));
        $this->assertCount(15, $byRegion['north']);
        $this->assertCount(11, $byRegion['central']);
        $this->assertCount(8, $byRegion['south']);
        $this->assertSame('Huế', $byRegion['central']['hue']);

        foreach ($all as $code => $province) {
            $this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*$/', $code);
            $this->assertNotSame('', $province['name']);
            $this->assertNotNull(Region::tryFrom($province['region']));
        }
    }

    public function test_lookups(): void
    {
        $this->assertSame('TP. Hồ Chí Minh', Provinces::name('ho-chi-minh'));
        $this->assertSame('Đắk Lắk', Provinces::name('dak-lak'));
        $this->assertNull(Provinces::name('binh-duong'));
        $this->assertNull(Provinces::name(null));

        $this->assertSame(Region::North, Provinces::region('cao-bang'));
        $this->assertSame(Region::Central, Provinces::region('lam-dong'));
        $this->assertSame(Region::South, Provinces::region('tay-ninh'));
        $this->assertNull(Provinces::region('79'));
        $this->assertNull(Provinces::region(null));

        $this->assertTrue(Provinces::exists('ha-noi'));
        $this->assertFalse(Provinces::exists('01'));
        $this->assertFalse(Provinces::exists(''));
        $this->assertFalse(Provinces::exists(null));

        $options = Provinces::options();
        $this->assertCount(34, $options);
        $this->assertSame('Hà Nội', $options['ha-noi']);
        $this->assertSame(Provinces::codes(), array_keys($options));

        $grouped = Provinces::groupedOptions();
        $this->assertSame(['Miền Bắc', 'Miền Trung', 'Miền Nam'], array_keys($grouped));
        $this->assertSame('Cần Thơ', $grouped['Miền Nam']['can-tho']);
    }

    /**
     * The 63 units that existed before the 2025 merger.
     *
     * @return array<string, array{string, string}>
     */
    public static function legacyProvinces(): array
    {
        $map = [
            'Hà Nội' => 'ha-noi', 'Hải Phòng' => 'hai-phong', 'Hải Dương' => 'hai-phong',
            'Quảng Ninh' => 'quang-ninh', 'Bắc Ninh' => 'bac-ninh', 'Bắc Giang' => 'bac-ninh',
            'Hưng Yên' => 'hung-yen', 'Thái Bình' => 'hung-yen',
            'Ninh Bình' => 'ninh-binh', 'Hà Nam' => 'ninh-binh', 'Nam Định' => 'ninh-binh',
            'Phú Thọ' => 'phu-tho', 'Vĩnh Phúc' => 'phu-tho', 'Hòa Bình' => 'phu-tho',
            'Thái Nguyên' => 'thai-nguyen', 'Bắc Kạn' => 'thai-nguyen',
            'Tuyên Quang' => 'tuyen-quang', 'Hà Giang' => 'tuyen-quang',
            'Lào Cai' => 'lao-cai', 'Yên Bái' => 'lao-cai',
            'Lai Châu' => 'lai-chau', 'Điện Biên' => 'dien-bien', 'Sơn La' => 'son-la',
            'Lạng Sơn' => 'lang-son', 'Cao Bằng' => 'cao-bang',
            'Thanh Hóa' => 'thanh-hoa', 'Nghệ An' => 'nghe-an', 'Hà Tĩnh' => 'ha-tinh',
            'Quảng Trị' => 'quang-tri', 'Quảng Bình' => 'quang-tri',
            'Thừa Thiên Huế' => 'hue',
            'Đà Nẵng' => 'da-nang', 'Quảng Nam' => 'da-nang',
            'Quảng Ngãi' => 'quang-ngai', 'Kon Tum' => 'quang-ngai',
            'Gia Lai' => 'gia-lai', 'Bình Định' => 'gia-lai',
            'Đắk Lắk' => 'dak-lak', 'Phú Yên' => 'dak-lak',
            'Khánh Hòa' => 'khanh-hoa', 'Ninh Thuận' => 'khanh-hoa',
            'Lâm Đồng' => 'lam-dong', 'Đắk Nông' => 'lam-dong', 'Bình Thuận' => 'lam-dong',
            'Hồ Chí Minh' => 'ho-chi-minh', 'Bình Dương' => 'ho-chi-minh', 'Bà Rịa - Vũng Tàu' => 'ho-chi-minh',
            'Đồng Nai' => 'dong-nai', 'Bình Phước' => 'dong-nai',
            'Tây Ninh' => 'tay-ninh', 'Long An' => 'tay-ninh',
            'Cần Thơ' => 'can-tho', 'Sóc Trăng' => 'can-tho', 'Hậu Giang' => 'can-tho',
            'Vĩnh Long' => 'vinh-long', 'Bến Tre' => 'vinh-long', 'Trà Vinh' => 'vinh-long',
            'Đồng Tháp' => 'dong-thap', 'Tiền Giang' => 'dong-thap',
            'An Giang' => 'an-giang', 'Kiên Giang' => 'an-giang',
            'Cà Mau' => 'ca-mau', 'Bạc Liêu' => 'ca-mau',
        ];

        $cases = [];

        foreach ($map as $name => $code) {
            $cases[$name] = [$name, $code];
        }

        return $cases;
    }

    public function test_the_legacy_data_set_covers_all_63_old_provinces(): void
    {
        $this->assertCount(63, self::legacyProvinces());
        $this->assertCount(63, config('vn_provinces.legacy'));

        foreach (config('vn_provinces.legacy') + config('vn_provinces.aliases') as $code) {
            $this->assertTrue(Provinces::exists($code), "Unknown target code {$code}");
        }

        // Every current province is reachable from at least one old name.
        $this->assertEqualsCanonicalizing(Provinces::codes(), array_values(array_unique(config('vn_provinces.legacy'))));
    }

    #[DataProvider('legacyProvinces')]
    public function test_legacy_names_map_to_the_merged_province(string $name, string $code): void
    {
        $unaccented = Vn::unaccent($name);
        $central = in_array($name, ['Hà Nội', 'Hải Phòng', 'Đà Nẵng', 'Cần Thơ', 'Hồ Chí Minh'], true);

        $variants = [
            $name,
            $unaccented,
            mb_strtoupper($name),
            mb_strtolower($unaccented),
            '  '.$name.'  ',
            ($central ? 'Thành phố ' : 'Tỉnh ').$name,
            ($central ? 'thanh pho ' : 'tinh ').mb_strtolower($unaccented),
            'TP. '.$name,
            'TP.'.$name,
            'Tp '.$unaccented,
        ];

        foreach ($variants as $variant) {
            $this->assertSame($code, Provinces::fromLegacyName($variant), "Failed for [{$variant}]");
        }
    }

    public function test_current_names_and_common_spellings_map_too(): void
    {
        foreach (Provinces::all() as $code => $province) {
            $this->assertSame($code, Provinces::fromLegacyName($province['name']));
            $this->assertSame($code, Provinces::fromLegacyName($code));
        }

        $expectations = [
            'TP.HCM' => 'ho-chi-minh',
            'TPHCM' => 'ho-chi-minh',
            'HCM' => 'ho-chi-minh',
            'Sài Gòn' => 'ho-chi-minh',
            'Thành phố Hồ Chí Minh' => 'ho-chi-minh',
            'Bà Rịa – Vũng Tàu' => 'ho-chi-minh',
            'Bà Rịa-Vũng Tàu' => 'ho-chi-minh',
            'Ba Ria Vung Tau' => 'ho-chi-minh',
            'Vũng Tàu' => 'ho-chi-minh',
            'Huế' => 'hue',
            'TP Huế' => 'hue',
            'Thừa Thiên - Huế' => 'hue',
            'Thanh Hoá' => 'thanh-hoa',
            'Khánh Hoà' => 'khanh-hoa',
            'Hoà Bình' => 'phu-tho',
            'Đăk Lăk' => 'dak-lak',
            'Dak Lak' => 'dak-lak',
            'Đắc Lắc' => 'dak-lak',
            'Đắk Nông' => 'lam-dong',
            'Bắc Cạn' => 'thai-nguyen',
            'Kontum' => 'quang-ngai',
            'Hanoi' => 'ha-noi',
            'HN' => 'ha-noi',
        ];

        foreach ($expectations as $name => $code) {
            $this->assertSame($code, Provinces::fromLegacyName($name), "Failed for [{$name}]");
        }
    }

    public function test_unknown_names_give_null(): void
    {
        foreach ([null, '', '   ', 'Tỉnh', 'TP.', 'Hà Tây', 'Paris', 'Quận 1', '79', 'Hà', 'Ninh'] as $name) {
            $this->assertNull(Provinces::fromLegacyName($name), 'Expected null for ['.var_export($name, true).']');
        }
    }

    public function test_factories_use_province_codes_of_this_class(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $store = Store::factory()->create();
            $this->assertTrue(Provinces::exists($store->province_code));
            $this->assertSame(Provinces::region($store->province_code), $store->region);

            $order = Order::factory()->create();
            $this->assertTrue(Provinces::exists($order->province_code));
            $this->assertSame(Provinces::name($order->province_code), $order->province_name);

            $this->assertTrue(Provinces::exists(CustomerAddress::factory()->create()->province_code));
            $this->assertTrue(Provinces::exists(QuoteRequest::factory()->create()->province_code));
        }
    }
}
