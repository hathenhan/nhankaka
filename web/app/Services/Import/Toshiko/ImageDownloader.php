<?php

namespace App\Services\Import\Toshiko;

use App\Services\Import\Toshiko\Http\FetchException;
use App\Services\Import\Toshiko\Http\PoliteFetcher;
use Closure;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Throwable;

/**
 * Downloads snapshot images to the public disk as import/toshiko/<sha1 of url>.<ext>.
 * Existing files are kept, the payload must really be a raster image and may not exceed 8 MB.
 */
final class ImageDownloader
{
    public const DIRECTORY = 'import/toshiko';

    public const MAX_BYTES = 8 * 1024 * 1024;

    /** Accepted (sniffed) MIME types → file extension. SVG is refused on purpose: it can carry scripts. */
    public const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
    ];

    public function __construct(
        private readonly PoliteFetcher $fetcher,
        private readonly Filesystem $disk,
    ) {}

    /** Path on the public disk of an already downloaded image, or null. */
    public function existingPath(string $url): ?string
    {
        $base = self::DIRECTORY.'/'.sha1($url);

        foreach (array_unique(array_values(self::MIME_EXTENSIONS)) as $extension) {
            if ($this->disk->exists($base.'.'.$extension)) {
                return $base.'.'.$extension;
            }
        }

        return null;
    }

    /**
     * @param  list<array{url: string, type: string, tier: int}>  $images
     * @param  int|null  $limit  maximum number of new downloads (existing files do not count)
     * @param  Closure(string, string, ?string): void|null  $progress  receives (status, url, detail)
     * @return array{downloaded: int, existing: int, failed: int, skipped: int, bytes: int, failures: list<array{url: string, error: string}>}
     */
    public function download(array $images, ?int $limit = null, ?Closure $progress = null): array
    {
        $result = ['downloaded' => 0, 'existing' => 0, 'failed' => 0, 'skipped' => 0, 'bytes' => 0, 'failures' => []];

        foreach ($images as $image) {
            $url = $image['url'];

            if ($this->existingPath($url) !== null) {
                $result['existing']++;
                $progress?->__invoke('existing', $url, null);

                continue;
            }

            if ($limit !== null && $limit <= $result['downloaded'] + $result['failed']) {
                $result['skipped']++;

                continue;
            }

            try {
                $path = $this->downloadOne($url, $bytes);
                $result['downloaded']++;
                $result['bytes'] += $bytes;
                $progress?->__invoke('downloaded', $url, $path);
            } catch (Throwable $exception) {
                $result['failed']++;
                $result['failures'][] = ['url' => $url, 'error' => $exception->getMessage()];
                $progress?->__invoke('failed', $url, $exception->getMessage());
            }
        }

        return $result;
    }

    /**
     * Remote URL → path on the public disk, for every image that exists locally.
     *
     * @param  list<array{url: string, type: string, tier: int}>  $images
     * @return array<string, string>
     */
    public function map(array $images): array
    {
        $map = [];

        foreach ($images as $image) {
            $path = $this->existingPath($image['url']);

            if ($path !== null) {
                $map[$image['url']] = $path;
            }
        }

        return $map;
    }

    /**
     * @throws FetchException
     */
    private function downloadOne(string $url, ?int &$bytes = null): string
    {
        $response = $this->fetcher->download($url, self::MAX_BYTES, ['image/']);
        $body = $response['body'];
        $bytes = strlen($body);
        $sniffed = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($body);
        $extension = self::MIME_EXTENSIONS[$sniffed] ?? null;

        if ($extension === null) {
            throw new FetchException($url, 'The payload is not an accepted image (detected "'.$sniffed.'", header "'.$response['content_type'].'")');
        }

        $path = self::DIRECTORY.'/'.sha1($url).'.'.$extension;

        if (! $this->disk->put($path, $body)) {
            throw new FetchException($url, 'Could not write '.$path.' to the public disk');
        }

        return $path;
    }
}
