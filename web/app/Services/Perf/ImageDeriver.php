<?php

namespace App\Services\Perf;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use RuntimeException;

/**
 * Resized WebP derivatives of images on the public disk (`perf.images.disk`, a local
 * disk). A derivative of `products/t90/1.jpg` at 640 px lives at
 * `_derived/640/products/t90/1.jpg.webp` on the same disk, is written atomically
 * (temporary file + rename) and is reused until the source changes.
 */
final class ImageDeriver
{
    /**
     * Absolute path of an existing source file, or null when it does not exist or
     * resolves (through a symlink) outside the disk root.
     */
    public function sourcePath(string $relative): ?string
    {
        $root = $this->root();
        $real = realpath($root.DIRECTORY_SEPARATOR.$relative);

        if ($real === false || ! is_file($real) || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    public function derivedPath(int $width, string $relative): string
    {
        return $this->root().DIRECTORY_SEPARATOR
            .trim((string) config('perf.images.derived_directory', '_derived'), '/')
            .DIRECTORY_SEPARATOR.$width.DIRECTORY_SEPARATOR.$relative.'.webp';
    }

    /**
     * The derivative exists and is not older than its source.
     */
    public function isFresh(string $source, string $target): bool
    {
        return is_file($target) && filemtime($target) >= filemtime($source);
    }

    /**
     * Scale the source down to at most `$width` pixels wide (never up) and write it as
     * WebP. Throws a RuntimeException when the file is not a decodable image or is too
     * large to decode safely.
     */
    public function generate(string $source, string $target, int $width): void
    {
        $info = @getimagesize($source);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new RuntimeException('Not a decodable image.');
        }

        if ((int) config('perf.images.max_source_pixels', 40_000_000) < $info[0] * $info[1]) {
            throw new RuntimeException('Source image is too large to resize.');
        }

        $image = ImageManager::usingDriver(GdDriver::class, autoOrientation: true, decodeAnimation: false)
            ->decodePath($source);

        $image->scaleDown(width: $width);

        $encoded = (string) $image->encode(new WebpEncoder(
            quality: (int) config('perf.images.quality', 80),
            strip: true,
        ));

        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create the derivative directory.');
        }

        $temporary = $directory.DIRECTORY_SEPARATOR.'.'.basename($target).'.'.bin2hex(random_bytes(6)).'.tmp';

        if (@file_put_contents($temporary, $encoded) === false) {
            throw new RuntimeException('Cannot write the derivative.');
        }

        if (! @rename($temporary, $target)) {
            @unlink($temporary);

            throw new RuntimeException('Cannot move the derivative into place.');
        }
    }

    private function root(): string
    {
        $root = Storage::disk((string) config('perf.images.disk', 'public'))->path('');
        $real = realpath($root);

        return rtrim($real === false ? $root : $real, DIRECTORY_SEPARATOR);
    }
}
