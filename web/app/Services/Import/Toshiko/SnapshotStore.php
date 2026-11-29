<?php

namespace App\Services\Import\Toshiko;

use RuntimeException;

/**
 * Reads and writes the JSON seed files of the snapshot (pretty-printed UTF-8, one file per entity type).
 */
final class SnapshotStore
{
    public const FILES = [
        'categories' => 'categories.json',
        'products' => 'products.json',
        'stores' => 'stores.json',
        'pages' => 'pages.json',
        'post_categories' => 'post_categories.json',
        'posts' => 'posts.json',
        'meta' => 'meta.json',
        'image_map' => 'image-map.json',
    ];

    public const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function __construct(private readonly string $directory) {}

    public static function defaultDirectory(): string
    {
        return database_path('seeders/data/toshiko');
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function path(string $name): string
    {
        return rtrim($this->directory, '/').'/'.(self::FILES[$name] ?? $name);
    }

    public function exists(string $name): bool
    {
        return is_file($this->path($name));
    }

    /**
     * @return array<int|string, mixed>|null null when the file does not exist
     */
    public function read(string $name): ?array
    {
        if (! $this->exists($name)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($this->path($name)), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Invalid JSON in '.$this->path($name).': '.json_last_error_msg());
        }

        return $decoded;
    }

    /**
     * @param  array<int|string, mixed>  $data
     */
    public function write(string $name, array $data): string
    {
        $path = $this->path($name);
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create directory '.$directory);
        }

        $json = json_encode($data, self::JSON_FLAGS | JSON_THROW_ON_ERROR);
        $temporary = $path.'.tmp';
        file_put_contents($temporary, $json."\n");
        rename($temporary, $path);

        return $path;
    }
}
