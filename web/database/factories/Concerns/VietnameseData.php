<?php

namespace Database\Factories\Concerns;

use App\Support\Vn;
use Illuminate\Support\Str;

/**
 * Realistic Vietnamese sample data for factories, independent of the Faker
 * locale and of any network or file access.
 */
trait VietnameseData
{
    /** @var list<string> */
    private const VN_FAMILY_NAMES = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý'];

    /** @var list<string> */
    private const VN_MIDDLE_NAMES = ['Văn', 'Thị', 'Hữu', 'Đức', 'Minh', 'Ngọc', 'Thanh', 'Quốc', 'Hoài', 'Thu', 'Gia', 'Xuân'];

    /** @var list<string> */
    private const VN_GIVEN_NAMES = ['An', 'Bình', 'Châu', 'Dũng', 'Giang', 'Hà', 'Hải', 'Hạnh', 'Hiếu', 'Hoa', 'Hùng', 'Hương', 'Khánh', 'Lan', 'Linh', 'Long', 'Mai', 'Nam', 'Nga', 'Phúc', 'Phương', 'Quân', 'Sơn', 'Tâm', 'Thảo', 'Trang', 'Tuấn', 'Việt', 'Yến'];

    /** @var list<string> */
    private const VN_MOBILE_PREFIXES = ['032', '033', '034', '035', '036', '037', '038', '039', '070', '076', '077', '078', '079', '081', '082', '083', '084', '085', '086', '088', '089', '090', '091', '093', '094', '096', '097', '098', '052', '056', '058', '059'];

    /** @var list<string> */
    private const VN_STREETS = ['Nguyễn Trãi', 'Lê Lợi', 'Trần Hưng Đạo', 'Hai Bà Trưng', 'Điện Biên Phủ', 'Nguyễn Văn Linh', 'Phạm Văn Đồng', 'Võ Văn Kiệt', 'Cách Mạng Tháng Tám', 'Lý Thường Kiệt', 'Quang Trung', 'Hoàng Quốc Việt'];

    /** @var list<string> */
    private const VN_WARDS = ['Phường Thanh Xuân', 'Phường Cầu Giấy', 'Phường Hải Châu', 'Phường Bến Thành', 'Phường Tân Định', 'Phường Ninh Kiều', 'Phường Hồng Bàng', 'Xã Đông Anh', 'Phường Thủ Đức', 'Phường Hoà Khánh'];

    /**
     * Official province codes with their sales region.
     *
     * @var list<array{code: string, name: string, region: string}>
     */
    private const VN_PROVINCES = [
        ['code' => '01', 'name' => 'Hà Nội', 'region' => 'north'],
        ['code' => '31', 'name' => 'Hải Phòng', 'region' => 'north'],
        ['code' => '22', 'name' => 'Quảng Ninh', 'region' => 'north'],
        ['code' => '46', 'name' => 'Huế', 'region' => 'central'],
        ['code' => '48', 'name' => 'Đà Nẵng', 'region' => 'central'],
        ['code' => '56', 'name' => 'Khánh Hoà', 'region' => 'central'],
        ['code' => '79', 'name' => 'TP. Hồ Chí Minh', 'region' => 'south'],
        ['code' => '75', 'name' => 'Đồng Nai', 'region' => 'south'],
        ['code' => '92', 'name' => 'Cần Thơ', 'region' => 'south'],
    ];

    /** @var list<string> */
    private const VN_COMPANIES = ['Công ty TNHH Kho Vận Minh Phát', 'Công ty Cổ phần Thuỷ sản Biển Đông', 'Công ty TNHH Logistics Tân Cảng', 'Công ty Cổ phần Thực phẩm An Khang', 'Công ty TNHH Sản xuất Bao bì Hoà Bình', 'Công ty TNHH Thương mại Dịch vụ Phú Thịnh', 'Nhà hàng Hải sản Sông Hàn', 'Công ty Cổ phần Nước đá Tinh khiết Sài Gòn'];

    protected function vnName(): string
    {
        return implode(' ', [
            fake()->randomElement(self::VN_FAMILY_NAMES),
            fake()->randomElement(self::VN_MIDDLE_NAMES),
            fake()->randomElement(self::VN_GIVEN_NAMES),
        ]);
    }

    /**
     * A valid mobile number in the normalised `0xxxxxxxxx` form.
     */
    protected function vnPhone(): string
    {
        return fake()->randomElement(self::VN_MOBILE_PREFIXES).fake()->numerify('#######');
    }

    /**
     * A mobile number no other row of this run uses (for unique columns).
     */
    protected function vnUniquePhone(): string
    {
        return fake()->unique()->numerify(fake()->randomElement(self::VN_MOBILE_PREFIXES).'#######');
    }

    /**
     * An example.com address derived from a name, unique within this run.
     */
    protected function vnUniqueEmail(?string $name = null): string
    {
        $local = Str::replace('-', '.', Vn::slug($name ?? $this->vnName()));

        return $local.'.'.fake()->unique()->numerify('#####').'@example.com';
    }

    protected function vnCompany(): string
    {
        return fake()->randomElement(self::VN_COMPANIES);
    }

    protected function vnTaxCode(): string
    {
        return fake()->numerify('03########');
    }

    protected function vnStreetAddress(): string
    {
        return fake()->numberBetween(1, 499).' '.fake()->randomElement(self::VN_STREETS);
    }

    protected function vnWard(): string
    {
        return fake()->randomElement(self::VN_WARDS);
    }

    /**
     * @return array{code: string, name: string, region: string}
     */
    protected function vnProvince(): array
    {
        return fake()->randomElement(self::VN_PROVINCES);
    }

    /**
     * Slug of a label plus a short random tail, so rows never collide on unique
     * slug columns no matter how often a label repeats or a seeder is re-run.
     */
    protected function vnUniqueSlug(string $label): string
    {
        return Vn::slug($label).'-'.Str::lower(Str::random(5));
    }

    /**
     * A round VND amount (multiple of $step) between the bounds.
     */
    protected function vnd(int $min, int $max, int $step = 10_000): int
    {
        return fake()->numberBetween(intdiv($min, $step), intdiv($max, $step)) * $step;
    }
}
