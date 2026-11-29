<?php

namespace App\Filament\Exports;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streamed CSV download for the admin tables.
 *
 * Filament's own exporters need extra tables and a queue worker; a plain streamed
 * response is enough for a few thousand rows and works on every host. The file is
 * UTF-8 with a BOM so Excel shows Vietnamese correctly, and every text cell that a
 * spreadsheet could read as a formula is neutralised.
 */
final class CsvExport
{
    public const BOM = "\xEF\xBB\xBF";

    /**
     * @param  list<string>  $headings
     * @param  Closure(): iterable<list<scalar|null>>  $rows  produces the rows lazily (cursor / lazy collection)
     */
    public static function download(string $filename, array $headings, Closure $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($headings, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, self::BOM);
            fputcsv($out, array_map(self::cell(...), $headings), ',', '"', '');

            foreach ($rows() as $row) {
                fputcsv($out, array_map(self::cell(...), $row), ',', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Text starting with = + - @ (or a tab / carriage return that some programs
     * skip before the sign) is prefixed with a single quote so it stays text.
     */
    public static function cell(mixed $value): string|int|float
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }
}
