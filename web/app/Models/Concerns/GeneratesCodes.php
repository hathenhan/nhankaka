<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Human-friendly unique reference codes (orders, rental contracts, quote requests).
 *
 * @mixin Model
 */
trait GeneratesCodes
{
    /**
     * Upper-case letters and digits that cannot be confused when read aloud or
     * typed from a bank statement: no I, L, O, 0 or 1.
     */
    public const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function randomCodeSuffix(int $length = 5): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $suffix = '';

        for ($i = 0; $i < $length; $i++) {
            $suffix .= $alphabet[random_int(0, $max)];
        }

        return $suffix;
    }

    /**
     * "{prefix}{yymmdd}-{5 random chars}", retried until no row uses it.
     */
    protected static function uniqueDatedCode(string $prefix, string $column = 'code'): string
    {
        do {
            $code = $prefix.now()->format('ymd').'-'.self::randomCodeSuffix();
        } while (static::query()->where($column, $code)->exists());

        return $code;
    }
}
