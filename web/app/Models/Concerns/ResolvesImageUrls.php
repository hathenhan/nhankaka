<?php

namespace App\Models\Concerns;

/**
 * Turns a stored image path into a URL without hard-depending on the image
 * pipeline: uses App\Support\Media\ImageUrl when that class is available,
 * otherwise falls back to the original file.
 */
trait ResolvesImageUrls
{
    protected static function resolveImageUrl(?string $path, int $width): ?string
    {
        $imageUrl = 'App\\Support\\Media\\ImageUrl';

        if (class_exists($imageUrl)) {
            return $imageUrl::for($path, $width);
        }

        if ($path === null || $path === '') {
            return null;
        }

        if (preg_match('#^(https?:)?//#i', $path) === 1) {
            return $path;
        }

        return '/storage/'.ltrim($path, '/');
    }
}
