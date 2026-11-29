<?php

namespace App\Console\Commands\Toshiko;

use App\Services\Import\Toshiko\Http\PoliteFetcher;
use App\Services\Import\Toshiko\SnapshotCrawler;
use App\Services\Import\Toshiko\SnapshotStore;
use App\Services\Import\Toshiko\SnapshotValidator;
use App\Services\Import\Toshiko\Support\Url;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Snapshots the public catalog of the owner's live site https://toshiko.vn into JSON seed data.
 */
class SnapshotCommand extends Command
{
    public const SECTIONS = ['categories', 'products', 'stores', 'pages', 'posts'];

    protected $signature = 'toshiko:snapshot
        {--only= : Comma separated sections to crawl: categories,products,stores,pages,posts (default: all)}
        {--posts=24 : Number of latest blog posts to import}
        {--refresh : Ignore the HTML cache and download every page again}
        {--path= : Output directory (default: database/seeders/data/toshiko)}
        {--cache= : HTML cache directory (default: storage/app/toshiko-cache)}
        {--delay=1100 : Pause between two requests in milliseconds (never below 1000)}';

    protected $description = 'Snapshot the public catalog of toshiko.vn (categories, products, stores, pages, posts) into JSON seed files';

    public function handle(HttpFactory $http): int
    {
        $sections = $this->sections();

        if ($sections === null) {
            return self::INVALID;
        }

        $store = new SnapshotStore($this->option('path') ?: SnapshotStore::defaultDirectory());
        $fetcher = new PoliteFetcher(
            http: $http,
            cacheDir: $this->option('cache') ?: storage_path('app/toshiko-cache'),
            delayMs: max(PoliteFetcher::MIN_DELAY_MS, (int) $this->option('delay')),
        );

        $crawler = new SnapshotCrawler(
            fetcher: $fetcher,
            refresh: (bool) $this->option('refresh'),
            log: function (string $message): void {
                if ($this->output->isVerbose()) {
                    $this->line($message);
                }
            },
        );

        $this->info('Snapshot of '.Url::BASE.' into '.$store->directory());
        $this->line('Sections: '.implode(', ', $sections).' | user agent: '.PoliteFetcher::USER_AGENT);
        $started = microtime(true);

        try {
            $robots = $crawler->loadRobots();
            $sitemaps = $crawler->sitemaps();
        } catch (Throwable $exception) {
            $this->error('Cannot read robots.txt / the sitemaps: '.$exception->getMessage());

            return self::FAILURE;
        }

        $sitemapCounts = $crawler->sitemapCounts();
        $meta = $store->read('meta') ?? [];
        $meta['sections'] = is_array($meta['sections'] ?? null) ? $meta['sections'] : [];
        $counts = [];

        foreach ($sections as $section) {
            $this->line('Crawling '.$section.' ...');
            $before = $fetcher->stats();
            $sectionStarted = microtime(true);
            $written = [];

            switch ($section) {
                case 'categories':
                    $categories = SnapshotCrawler::publicCategories($crawler->crawlCategories());
                    $written['categories'] = $categories;
                    break;
                case 'products':
                    $written['products'] = $crawler->crawlProducts();
                    break;
                case 'stores':
                    $written['stores'] = $crawler->crawlStores();
                    break;
                case 'pages':
                    $written['pages'] = $crawler->crawlPages();
                    break;
                case 'posts':
                    $result = $crawler->crawlPosts((int) $this->option('posts'));
                    $written['post_categories'] = $result['categories'];
                    $written['posts'] = $result['posts'];
                    break;
            }

            $after = $fetcher->stats();

            foreach ($written as $name => $rows) {
                $store->write($name, $rows);
                $counts[$name] = count($rows);
                $meta['sections'][$name] = [
                    'count' => count($rows),
                    'sitemap_count' => $sitemapCounts[$name] ?? null,
                    'crawled_at' => date(DATE_ATOM),
                    'requests' => $after['requests'] - $before['requests'],
                    'cache_hits' => $after['cache_hits'] - $before['cache_hits'],
                    'seconds' => round(microtime(true) - $sectionStarted, 1),
                    'source_urls' => $crawler->sourceUrls($name),
                ];
            }
        }

        $failures = $crawler->failures();
        // Products need the category listings and posts their categories, so those are crawled as well.
        $failedSections = array_values(array_unique(array_merge(
            $sections,
            in_array('products', $sections, true) ? ['categories'] : [],
            in_array('posts', $sections, true) ? ['post_categories'] : [],
        )));

        // Failures of sections that were not crawled in this run are kept from the previous meta.json.
        $previousFailures = array_values(array_filter(
            is_array($meta['failures'] ?? null) ? $meta['failures'] : [],
            static fn (mixed $failure): bool => is_array($failure) && ! in_array($failure['section'] ?? null, $failedSections, true),
        ));

        $meta = [
            'source' => Url::BASE,
            'generated_at' => date(DATE_ATOM),
            // When the pages used by this run were really downloaded (cached pages keep their date).
            'downloaded_between' => $fetcher->downloadWindow(),
            'importer' => PoliteFetcher::USER_AGENT,
            'posts_limit' => in_array('posts', $sections, true) ? (int) $this->option('posts') : ($meta['posts_limit'] ?? null),
            'robots_disallow' => $robots->disallowed(),
            'sitemap_index' => SnapshotCrawler::SITEMAP_INDEX,
            'sitemaps' => $sitemaps['index'],
            'sitemap_counts' => $sitemapCounts,
            'sections' => $meta['sections'],
            'failures' => [...$previousFailures, ...$failures],
            'skipped' => $this->mergeSkipped($meta['skipped'] ?? [], $crawler->skipped(), $failedSections),
            'warnings' => $crawler->warnings(),
            'notes' => [
                'Customer reviews, reviewer names, Q&A threads and rating numbers are deliberately not imported.',
                'Every *_html field is sanitised (whitelisted tags, absolute URLs, no scripts / styles / event handlers).',
                'Only the latest posts are imported; sitemap_counts.posts is the number of posts on the live site.',
                'Image URLs point at toshiko.vn; run toshiko:download-images to copy them to the public disk.',
            ],
        ];

        $store->write('meta', $meta);
        $validation = (new SnapshotValidator($store))->validate($sections);
        $this->summary($counts, $meta, $validation, $fetcher->stats(), microtime(true) - $started);

        return $failures === [] && $validation['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Skipped pages of sections that were not crawled in this run are kept from the previous meta.json.
     *
     * @param  list<array{section: string, url: string, reason: string}>  $current
     * @param  list<string>  $crawledSections
     * @return list<array{section: string, url: string, reason: string}>
     */
    private function mergeSkipped(mixed $previous, array $current, array $crawledSections): array
    {
        $kept = array_values(array_filter(
            is_array($previous) ? $previous : [],
            static fn (mixed $entry): bool => is_array($entry) && ! in_array($entry['section'] ?? null, $crawledSections, true),
        ));

        return [...$kept, ...$current];
    }

    /**
     * @return list<string>|null
     */
    private function sections(): ?array
    {
        $only = trim((string) $this->option('only'));

        if ($only === '') {
            return self::SECTIONS;
        }

        $requested = array_values(array_unique(array_filter(array_map('trim', explode(',', $only)))));
        $unknown = array_diff($requested, self::SECTIONS);

        if ($unknown !== [] || $requested === []) {
            $this->error('Unknown section(s): '.implode(', ', $unknown).'. Allowed: '.implode(', ', self::SECTIONS).'.');

            return null;
        }

        // Keep the canonical order: products need the category listings first.
        return array_values(array_intersect(self::SECTIONS, $requested));
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, mixed>  $meta
     * @param  array{errors: list<string>, warnings: list<string>, stats: array<string, mixed>}  $validation
     * @param  array{requests: int, cache_hits: int, retries: int, bytes: int}  $http
     */
    private function summary(array $counts, array $meta, array $validation, array $http, float $seconds): void
    {
        $rows = [];

        foreach ($counts as $name => $count) {
            $section = $meta['sections'][$name];
            $failed = count(array_filter($meta['failures'], static fn (array $failure): bool => $failure['section'] === $name));
            $stats = $validation['stats'][$name] ?? [];
            unset($stats['count'], $stats['sitemap_count']);

            $rows[] = [
                SnapshotStore::FILES[$name],
                $count,
                $section['sitemap_count'] ?? '-',
                $section['requests'],
                $section['cache_hits'],
                $failed,
                implode(', ', array_map(static fn (string $key, mixed $value): string => $key.'='.$value, array_keys($stats), $stats)),
            ];
        }

        $this->newLine();
        $this->table(['File', 'Items', 'In sitemap', 'Requests', 'Cache hits', 'Failed', 'Details'], $rows);
        $this->line(sprintf(
            'HTTP: %d requests, %d cache hits, %d retries, %.1f MB downloaded in %.0f s.',
            $http['requests'], $http['cache_hits'], $http['retries'], $http['bytes'] / 1_048_576, $seconds,
        ));

        foreach ($meta['failures'] as $failure) {
            $this->error(sprintf('FAILED [%s] %s: %s', $failure['section'], $failure['url'], $failure['error']));
        }

        foreach ([...$meta['warnings'], ...$validation['warnings']] as $warning) {
            $this->warn('Warning: '.$warning);
        }

        foreach ($validation['errors'] as $error) {
            $this->error('Invalid: '.$error);
        }

        if ($meta['failures'] === [] && $validation['errors'] === []) {
            $this->info('Snapshot is valid.');
        }
    }
}
