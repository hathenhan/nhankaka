<?php

namespace Tests\Unit\Perf;

use App\Services\Perf\ImagePath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImagePathTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function validPaths(): array
    {
        return [
            'plain' => ['products/t90/1.jpg', 'products/t90/1.jpg'],
            'upper-case extension' => ['banners/HERO.JPG', 'banners/HERO.JPG'],
            'png' => ['a.png', 'a.png'],
            'webp' => ['x/y/z.webp', 'x/y/z.webp'],
            'vietnamese name' => ['san-pham/ghế massage 1.jpeg', 'san-pham/ghế massage 1.jpeg'],
            'svg pass-through' => ['logos/toshiko.svg', 'logos/toshiko.svg'],
            'gif pass-through' => ['anim/x.gif', 'anim/x.gif'],
            'dots inside a name' => ['products/t90.v2.final.jpg', 'products/t90.v2.final.jpg'],
        ];
    }

    #[DataProvider('validPaths')]
    public function test_valid_paths_are_accepted(string $path, string $expected): void
    {
        $this->assertSame($expected, ImagePath::normalise($path));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedPaths(): array
    {
        return [
            'empty' => [''],
            'parent traversal' => ['../.env'],
            'nested traversal' => ['products/../../.env.jpg'],
            'traversal to an image' => ['products/../../../etc/x.jpg'],
            'traversal at the end' => ['products/..'],
            'current directory segment' => ['./products/a.jpg'],
            'dot segment inside' => ['products/./a.jpg'],
            'double slash' => ['products//a.jpg'],
            'trailing slash' => ['products/a.jpg/'],
            'absolute unix path' => ['/etc/passwd.jpg'],
            'absolute windows path' => ['C:\\Windows\\win.ini.jpg'],
            'windows drive with slash' => ['C:/Windows/a.jpg'],
            'backslash traversal' => ['..\\..\\a.jpg'],
            'backslash inside' => ['products\\a.jpg'],
            'stream wrapper' => ['php://filter/resource=a.jpg'],
            'file wrapper' => ['file:///etc/passwd.jpg'],
            'null byte' => ["a.php\0.jpg"],
            'newline' => ["a\n.jpg"],
            'encoded traversal' => ['%2e%2e/%2e%2e/.env.jpg'],
            'encoded slash' => ['products%2F..%2F..%2Fa.jpg'],
            'double encoded traversal' => ['%252e%252e%252f.jpg'],
            'encoded null byte' => ['a.php%00.jpg'],
            'hidden file' => ['.env'],
            'hidden image' => ['products/.secret.jpg'],
            'hidden directory' => ['.git/a.png'],
            'php file' => ['shell.php'],
            'php disguised' => ['shell.jpg.php'],
            'phtml' => ['x/shell.phtml'],
            'phar' => ['x.phar'],
            'html' => ['x.html'],
            'no extension' => ['products/readme'],
            'derived directory' => ['_derived/640/a.jpg.webp'],
            'too long' => [str_repeat('a/', 600).'x.jpg'],
            'leading space segment' => [' products/a.jpg'],
            'invalid utf-8' => ["products/\xC3\x28.jpg"],
        ];
    }

    #[DataProvider('rejectedPaths')]
    public function test_dangerous_or_unsupported_paths_are_rejected(string $path): void
    {
        $this->assertNull(ImagePath::normalise($path));
    }

    public function test_pass_through_formats(): void
    {
        $this->assertTrue(ImagePath::isPassThrough('a/b.SVG'));
        $this->assertTrue(ImagePath::isPassThrough('a/b.gif'));
        $this->assertFalse(ImagePath::isPassThrough('a/b.jpg'));
    }
}
