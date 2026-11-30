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

    public function test_phone_is_written_as_a_text_formula_so_excel_keeps_the_leading_zero(): void
    {
        $this->assertSame('="0981580000"', CsvExport::cell(CsvExport::phone('0981580000')));
        $this->assertSame('="+84 981 580 000"', CsvExport::cell(CsvExport::phone('+84 981 580 000')));
        $this->assertSame('', CsvExport::phone(null));
        // Anything that is not phone-like is neutralised as before, never emitted as a formula.
        $this->assertSame("'=1+1", CsvExport::cell(CsvExport::phone('=1+1')));
        $this->assertSame("'=cmd|' /C calc'!A0", CsvExport::cell(CsvExport::phone("=cmd|' /C calc'!A0")));
    }

    #[DataProvider('cells')]
    public function test_cell_is_neutralised(mixed $value, string|int|float $expected): void
    {
        $this->assertSame($expected, CsvExport::cell($value));
    }
}
