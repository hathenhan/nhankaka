<?php

namespace App\Console\Commands\Toshiko;

use App\Services\Import\Toshiko\Http\PoliteFetcher;
use App\Services\Import\Toshiko\Http\RobotsPolicy;
use App\Services\Import\Toshiko\ImageCollector;
use App\Services\Import\Toshiko\ImageDownloader;
use App\Services\Import\Toshiko\SnapshotCrawler;
use App\Services\Import\Toshiko\SnapshotStore;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Copies the images referenced by the toshiko.vn snapshot to the public disk and rebuilds image-map.json.
 */
class DownloadImagesCommand extends Command
{
    protected $signature = 'toshiko:download-images
        {--limit= : Maximum number of new downloads in this run (default: no limit)}
        {--only= : Comma separated types: products,posts,stores,categories,pages (default: all)}
        {--path= : Snapshot directory (default: database/seeders/data/toshiko)}
        {--cache= : HTML cache directory, used for robots.txt (default: storage/app/toshiko-cache)}
        {--delay=1100 : Pause between two requests in milliseconds (never below 1000)}';

    protected $description = 'Download the images referenced by the toshiko.vn snapshot to storage/app/public/import/toshiko and write image-map.json';

    public function handle(HttpFactory $http): int
    {
        $types = $this->types();

        if ($types === false) {
            return self::INVALID;
        }

        $limit = $this->option('limit');

        if ($limit !== null && (! ctype_digit((string) $limit) || (int) $limit < 1)) {
            $this->error('--limit must be a positive integer.');

            return self::INVALID;
        }

        $store = new SnapshotStore($this->option('path') ?: SnapshotStore::defaultDirectory());
        $collector = new ImageCollector($store);
        $all = $collector->collect();

        if ($all === []) {
            $this->error('No image found in '.$store->directory().'. Run php artisan toshiko:snapshot first.');

            return self::FAILURE;
        }

        $fetcher = new PoliteFetcher(
            http: $http,
            cacheDir: $this->option('cache') ?: storage_path('app/toshiko-cache'),
            delayMs: max(PoliteFetcher::MIN_DELAY_MS, (int) $this->option('delay')),
        );

        try {
            $fetcher->useRobots(RobotsPolicy::fromRobotsTxt($fetcher->get(SnapshotCrawler::ROBOTS_URL), PoliteFetcher::USER_AGENT));
        } catch (Throwable $exception) {
            $this->warn('robots.txt could not be read ('.$exception->getMessage().'); only the built-in deny list applies.');
        }

        $selected = $types === null ? $all : $collector->collect($types);
        $allowed = array_values(array_filter($selected, static fn (array $image): bool => $fetcher->isAllowed($image['url'])));
        $external = count($selected) - count($allowed);
        $downloader = new ImageDownloader($fetcher, Storage::disk('public'));

        $this->info(sprintf(
            '%d image URLs referenced (%d selected, %d on other hosts or disallowed by robots.txt are left remote).',
            count($all), count($selected), $external,
        ));

        $result = $downloader->download(
            $allowed,
            $limit === null ? null : (int) $limit,
            function (string $status, string $url, ?string $detail): void {
                if ($status === 'failed') {
                    $this->warn('  failed  '.$url.': '.$detail);
                } elseif ($status === 'downloaded' && $this->output->isVerbose()) {
                    $this->line('  saved   '.$detail.'  <-  '.$url);
                }
            },
        );

        // The map is rebuilt from what is on this machine's public disk, for every type.
        $map = $downloader->map($all);
        $store->write('image_map', $map);

        $this->table(
            ['Referenced', 'Selected', 'Downloaded now', 'Already on disk', 'Failed', 'Not attempted (limit)', 'Left remote', 'In image-map.json'],
            [[count($all), count($selected), $result['downloaded'], $result['existing'], $result['failed'], $result['skipped'], $external, count($map)]],
        );
        $this->line(sprintf(
            '%.1f MB written to %s | map: %s',
            $result['bytes'] / 1_048_576,
            Storage::disk('public')->path(ImageDownloader::DIRECTORY),
            $store->path('image_map'),
        ));

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>|null|false null = every type, false = invalid option
     */
    private function types(): array|null|false
    {
        $only = trim((string) $this->option('only'));

        if ($only === '') {
            return null;
        }

        $requested = array_values(array_unique(array_filter(array_map('trim', explode(',', $only)))));
        $unknown = array_diff($requested, array_keys(ImageCollector::TYPES));

        if ($unknown !== [] || $requested === []) {
            $this->error('Unknown type(s): '.implode(', ', $unknown).'. Allowed: '.implode(', ', array_keys(ImageCollector::TYPES)).'.');

            return false;
        }

        return $requested;
    }
}
