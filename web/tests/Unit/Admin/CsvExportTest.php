<?php

namespace Tests\Unit\Admin;

use App\Filament\Exports\CsvExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvExportTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string|int|float}>
     */
    public static function cells(): array
    {
        return [
            'equals' => ['=HYPERLINK("http://x")', "'=HYPERLINK(\"http://x\")"],
            'plus' => ['+84981580000', "'+84981580000"],
            'minus' => ['-2+3', "'-2+3"],
            'at' => ['@SUM(A1)', "'@SUM(A1)"],
            'tab' => ["\t=1", "'\t=1"],
            'carriage return' => ["\r=1", "'\r=1"],
            'plain text' => ['Nguyễn Văn An', 'Nguyễn Văn An'],
            'phone' => ['0981580000', '0981580000'],
            'inner sign' => ['a=b', 'a=b'],
            'null' => [null, ''],
            'int' => [27_990_000, 27_990_000],
            'bool' => [true, 1],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('cells')]
    public function test_cell_is_neutralised(mixed $value, string|int|float $expected): void
    {
        $this->assertSame($expected, CsvExport::cell($value));
    }
}
