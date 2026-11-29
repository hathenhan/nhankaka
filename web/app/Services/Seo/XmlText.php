<?php

namespace App\Services\Seo;

/**
 * Text that is safe inside an XML 1.0 document: valid UTF-8, no control characters.
 */
final class XmlText
{
    public static function clean(string $text): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8')) ?? '';
    }

    /**
     * Content of a CDATA section ("]]>" cannot occur inside one).
     */
    public static function cdata(string $text): string
    {
        return str_replace(']]>', ']]]]><![CDATA[>', self::clean($text));
    }
}
