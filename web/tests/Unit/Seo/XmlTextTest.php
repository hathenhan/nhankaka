<?php

namespace Tests\Unit\Seo;

use App\Services\Seo\XmlText;
use PHPUnit\Framework\TestCase;

class XmlTextTest extends TestCase
{
    public function test_clean_removes_control_characters_and_invalid_utf8(): void
    {
        $this->assertSame('Ghế massage', XmlText::clean("Ghế\x00 mas\x0Bsage"));
        $this->assertSame('a?b', XmlText::clean("a\xFFb"));
        $this->assertSame("dòng 1\ndòng 2\t", XmlText::clean("dòng 1\ndòng 2\t"));
    }

    public function test_cdata_cannot_close_the_section(): void
    {
        $this->assertSame('a]]]]><![CDATA[>b', XmlText::cdata('a]]>b'));
    }
}
