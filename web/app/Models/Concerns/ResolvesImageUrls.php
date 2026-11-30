<?php

namespace App\Models\Concerns;

use App\Support\Media\ImageUrl;

/**
 * Turns a stored image path into a URL through the image pipeline
 * (App\Support\Media\ImageUrl, docs/ARCHITECTURE.md §5).
 */
trait ResolvesImageUrls
{
    protected static function resolveImageUrl(?string $path, int $width): string
    {
        return ImageUrl::for($path, $width);
    }
}
