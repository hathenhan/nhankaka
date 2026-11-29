<?php

namespace Tests\Unit\Kernel;

use App\Support\Attribution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class AttributionCleanTest extends TestCase
{
    /**
     * @return array<string, array{mixed, ?string}>
     */
    public static function values(): array
    {
        return [
            'plain' => ['google', 'google'],
            'trimmed' => ["  zalo \t", 'zalo'],
            'vietnamese' => ['Khuyến mãi tháng 11', 'Khuyến mãi tháng 11'],
            'int' => [42, '42'],
            'float' => [1.5, '1.5'],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            'null' => [null, null],
            'array' => [['a', 'b'], null],
            'nested array' => [['x' => ['y' => 'z']], null],
            'object' => [new stdClass, null],
            'bool' => [true, null],
            'control chars' => ["goo\x00gle\r\n\x1B[31m", 'google[31m'],
            'only control chars' => ["\x00\x01\x02", null],
            'invalid utf8' => ["abc\xC3\x28def", 'abc?(def'],
            'zero width' => ["face\u{200B}book", 'facebook'],
            'html stays text' => ['<script>alert(1)</script>', '<script>alert(1)</script>'],
        ];
    }

    #[DataProvider('values')]
    public function test_clean(mixed $input, ?string $expected): void
    {
        $this->assertSame($expected, Attribution::clean($input));
    }

    public function test_clean_cuts_to_255_characters_not_bytes(): void
    {
        $this->assertSame(255, mb_strlen((string) Attribution::clean(str_repeat('a', 5000))));
        $this->assertSame(str_repeat('ế', 255), Attribution::clean(str_repeat('ế', 400)));
        $this->assertSame('abcde', Attribution::clean('abcdefgh', 5));
    }

    public function test_clean_result_is_always_valid_utf8(): void
    {
        $noise = random_bytes(600);
        $clean = Attribution::clean($noise);

        $this->assertTrue($clean === null || mb_check_encoding($clean, 'UTF-8'));
        $this->assertTrue($clean === null || mb_strlen($clean) <= 255);
    }
}
