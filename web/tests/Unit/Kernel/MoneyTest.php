<?php

namespace Tests\Unit\Kernel;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_format_uses_dot_thousands_and_a_dong_suffix_without_space(): void
    {
        $this->assertSame('27.990.000đ', Money::format(27_990_000));
        $this->assertSame('499.000đ', Money::format(499_000));
        $this->assertSame('999đ', Money::format(999));
        $this->assertSame('0đ', Money::format(0));
        $this->assertSame('1.234.567.890đ', Money::format(1_234_567_890));
        $this->assertSame('-500.000đ', Money::format(-500_000));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function shortProvider(): array
    {
        return [
            'below one million keeps the full form' => [499_000, '499.000đ'],
            'just below one million' => [999_999, '999.999đ'],
            'zero' => [0, '0đ'],
            'exactly one million' => [1_000_000, '1 triệu'],
            'two decimals' => [27_990_000, '27,99 triệu'],
            'one decimal' => [1_500_000, '1,5 triệu'],
            'trailing zero dropped' => [2_990_000, '2,99 triệu'],
            'round number' => [5_000_000, '5 triệu'],
            'rounds half up' => [27_995_000, '28 triệu'],
            'rounds down' => [27_994_999, '27,99 triệu'],
            'hundreds of millions' => [159_900_000, '159,9 triệu'],
            'largest amount still in millions' => [999_994_999, '999,99 triệu'],
            'rounding carries into billions' => [999_995_000, '1 tỷ'],
            'billions' => [1_200_000_000, '1,2 tỷ'],
            'billions with two decimals' => [2_350_000_000, '2,35 tỷ'],
            'thousands of billions are grouped' => [1_234_500_000_000, '1.234,5 tỷ'],
            'negative' => [-27_990_000, '-27,99 triệu'],
            'negative small' => [-499_000, '-499.000đ'],
        ];
    }

    #[DataProvider('shortProvider')]
    public function test_short(int $amount, string $expected): void
    {
        $this->assertSame($expected, Money::short($amount));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function parseProvider(): array
    {
        return [
            'formatted' => ['27.990.000đ', 27_990_000],
            'formatted with space and sign' => [' 27.990.000 ₫ ', 27_990_000],
            'currency code' => ['27.990.000 VND', 27_990_000],
            'upper-case symbol' => ['499.000Đ', 499_000],
            'plain digits' => ['27990000', 27_990_000],
            'english thousands' => ['27,990,000', 27_990_000],
            'space thousands' => ['27 990 000 đ', 27_990_000],
            'single thousands group' => ['1.500', 1_500],
            'decimals of a formatted amount are rounded away' => ['27.990.000,00', 27_990_000],
            'english decimals' => ['27,990,000.50', 27_990_001],
            'millions' => ['27,99 triệu', 27_990_000],
            'millions unaccented' => ['27,99 trieu', 27_990_000],
            'millions abbreviated' => ['5tr', 5_000_000],
            'millions with dot decimal' => ['1.5 triệu', 1_500_000],
            'millions followed by a word' => ['27,99 triệu đồng', 27_990_000],
            'comma after a unit is always the decimal mark' => ['1,250 triệu', 1_250_000],
            'dot thousands before a unit' => ['1.250 triệu', 1_250_000_000],
            'billions' => ['1,2 tỷ', 1_200_000_000],
            'billions alternative spelling' => ['3 tỉ', 3_000_000_000],
            'billions grouped' => ['1.234,5 tỷ', 1_234_500_000_000],
            'thousands word' => ['500 nghìn', 500_000],
            'thousands southern word' => ['500 ngàn', 500_000],
            'k suffix' => ['499k', 499_000],
            'label in front' => ['Giá: 2.990.000đ', 2_990_000],
            'negative' => ['-500.000đ', -500_000],
            'zero' => ['0đ', 0],
            'empty' => ['', 0],
            'no digits' => ['Liên hệ', 0],
            'sub-dong fraction rounds half up' => ['0,0000005 triệu', 1],
        ];
    }

    #[DataProvider('parseProvider')]
    public function test_parse(string $input, int $expected): void
    {
        $this->assertSame($expected, Money::parse($input));
    }

    public function test_parse_reverses_format_and_short(): void
    {
        foreach ([0, 1, 999, 1_000, 499_000, 1_000_000, 27_990_000, 159_900_000, 1_200_000_000, 2_350_000_000] as $amount) {
            $this->assertSame($amount, Money::parse(Money::format($amount)), "format({$amount})");
            $this->assertSame($amount, Money::parse(Money::short($amount)), "short({$amount})");
        }
    }
}
