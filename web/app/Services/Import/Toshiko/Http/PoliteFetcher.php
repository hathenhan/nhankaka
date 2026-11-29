<?php

namespace App\Services\Import\Toshiko\Http;

use App\Services\Import\Toshiko\Support\Url;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Polite HTTP client for the snapshot crawl:
 *  - one request at a time, at least one second between two requests,
 *  - descriptive User-Agent, robots.txt + hard deny list enforced before every request (and every redirect hop),
 *  - retry with exponential backoff on 429 / 5xx / network errors,
 *  - every fetched text document is cached on disk so re-runs do not download it again.
 */
final class PoliteFetcher
{
    public const USER_AGENT = 'ToshikoStoreImporter/1.0 (catalog snapshot importer)';

    public const MIN_DELAY_MS = 1000;

    private const MAX_REDIRECTS = 5;

    private float $lastRequestAt = 0.0;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $index = null;

    /** @var array{requests: int, cache_hits: int, retries: int, bytes: int} */
    private array $stats = ['requests' => 0, 'cache_hits' => 0, 'retries' => 0, 'bytes' => 0];

    /** @var array<string, true> text documents read in this run (downloaded or served from the cache) */
    private array $used = [];

    /**
     * @param  list<string>  $allowedHosts
     */
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $cacheDir,
        private RobotsPolicy $robots = new RobotsPolicy,
        private readonly int $delayMs = 1100,
        private readonly int $maxAttempts = 4,
        private readonly array $allowedHosts = [Url::HOST],
        private readonly int $timeoutSeconds = 45,
    ) {}

    public function useRobots(RobotsPolicy $robots): void
    {
        $this->robots = $robots;
    }

    public function robots(): RobotsPolicy
    {
        return $this->robots;
    }

    /** @return array{requests: int, cache_hits: int, retries: int, bytes: int} */
    public function stats(): array
    {
        return $this->stats;
    }

    public function isAllowed(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return preg_match('#^https://#i', $url) === 1
            && in_array($host, $this->allowedHosts, true)
            && $this->robots->isAllowed($url);
    }

    /**
     * Returns the body of a text document (HTML / XML / robots.txt), from the disk cache when possible.
     *
     * @throws FetchException
     */
    public function get(string $url, bool $refresh = false): string
    {
        $this->guard($url);
        $file = $this->cacheFile($url);

        if (! $refresh && is_file($file)) {
            $this->stats['cache_hits']++;
            $this->used[$url] = true;

            return (string) file_get_contents($file);
        }

        $response = $this->request($url, 'text/html,application/xhtml+xml,application/xml;q=0.9,text/plain;q=0.8,*/*;q=0.5');
        $body = $response->body();

        if (trim($body) === '') {
            throw new FetchException($url, 'Empty response body', $response->status());
        }

        $this->writeFile($file, $body);
        $this->remember($url, basename($file), strlen($body));
        $this->used[$url] = true;

        return $body;
    }

    /**
     * When the documents used in this run were really downloaded (a cached page keeps its original date).
     *
     * @return array{from: string, to: string}|null
     */
    public function downloadWindow(): ?array
    {
        $index = $this->index();
        $times = [];

        foreach (array_keys($this->used) as $url) {
            if (is_string($index[$url]['fetched_at'] ?? null)) {
                $times[] = $index[$url]['fetched_at'];
            }
        }

        if ($times === []) {
            return null;
        }

        usort($times, static fn (string $a, string $b): int => strtotime($a) <=> strtotime($b));

        return ['from' => $times[0], 'to' => $times[count($times) - 1]];
    }

    public function isCached(string $url): bool
    {
        return is_file($this->cacheFile($url));
    }

    /**
     * Downloads a binary file (image). Nothing is cached here: the caller stores the bytes.
     *
     * @param  list<string>  $contentTypePrefixes  accepted Content-Type prefixes, e.g. ['image/']
     * @return array{body: string, content_type: string}
     *
     * @throws FetchException
     */
    public function download(string $url, int $maxBytes, array $contentTypePrefixes = ['image/']): array
    {
        $this->guard($url);
        $abort = null;

        $options = [
            'on_headers' => function ($response) use ($maxBytes, $contentTypePrefixes, &$abort): void {
                $status = $response->getStatusCode();

                if ($status < 200 || $status >= 300) {
                    return;
                }

                $length = (int) $response->getHeaderLine('Content-Length');
                $type = strtolower($response->getHeaderLine('Content-Type'));

                if ($length > $maxBytes) {
                    $abort = 'File is larger than the '.$maxBytes.' byte limit ('.$length.' bytes)';
                } elseif (! $this->matchesType($type, $contentTypePrefixes)) {
                    $abort = 'Unexpected content type "'.$type.'"';
                }

                if ($abort !== null) {
                    throw new \RuntimeException($abort);
                }
            },
            'progress' => function ($downloadTotal, $downloaded) use ($maxBytes, &$abort): void {
                if ($downloaded > $maxBytes) {
                    $abort = 'File is larger than the '.$maxBytes.' byte limit';

                    throw new \RuntimeException($abort);
                }
            },
        ];

        try {
            $response = $this->request($url, 'image/avif,image/webp,image/png,image/jpeg,image/*;q=0.8', $options, $abort);
        } catch (FetchException $exception) {
            throw $abort === null ? $exception : new FetchException($url, $abort);
        }

        if ($abort !== null) {
            throw new FetchException($url, $abort);
        }

        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $body = $response->body();

        if (! $this->matchesType($type, $contentTypePrefixes)) {
            throw new FetchException($url, 'Unexpected content type "'.$type.'"', $response->status());
        }

        if (strlen($body) > $maxBytes) {
            throw new FetchException($url, 'File is larger than the '.$maxBytes.' byte limit ('.strlen($body).' bytes)', $response->status());
        }

        if ($body === '') {
            throw new FetchException($url, 'Empty response body', $response->status());
        }

        return ['body' => $body, 'content_type' => $type];
    }

    public function cacheFile(string $url): string
    {
        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        $extension = in_array($extension, ['xml', 'txt', 'json'], true) ? $extension : 'html';

        return rtrim($this->cacheDir, '/').'/'.sha1($url).'.'.$extension;
    }

    /**
     * @param  array<string, mixed>  $options
     *
     * @throws FetchException
     */
    private function request(string $url, string $accept, array $options = [], ?string &$abort = null): Response
    {
        $current = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->attempt($current, $accept, $options, $abort);

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                if (! $response->successful()) {
                    throw new FetchException($url, 'HTTP '.$response->status(), $response->status());
                }

                return $response;
            }

            $location = Url::absolute((string) $response->header('Location'), $current);

            if ($location === null) {
                throw new FetchException($url, 'Redirect without a usable Location header', $response->status());
            }

            $this->guard($location, 'Redirect target ');
            $current = $location;
        }

        throw new FetchException($url, 'Too many redirects');
    }

    /**
     * One URL, with retries on 429 / 5xx / network failures.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws FetchException
     */
    private function attempt(string $url, string $accept, array $options, ?string &$abort): Response
    {
        $lastError = 'No attempt made';

        for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {
            $this->throttle();
            $response = null;

            try {
                $response = $this->http
                    ->withUserAgent(self::USER_AGENT)
                    ->withHeaders(['Accept' => $accept, 'Accept-Language' => 'vi,en;q=0.5'])
                    ->withOptions(['allow_redirects' => false] + $options)
                    ->connectTimeout(15)
                    ->timeout($this->timeoutSeconds)
                    ->get($url);
            } catch (Throwable $exception) {
                $lastError = class_basename($exception).': '.$exception->getMessage();
            } finally {
                $this->lastRequestAt = microtime(true);
                $this->stats['requests']++;
            }

            // The caller aborted the transfer on purpose (size / content type): never retry that.
            if ($abort !== null) {
                throw new FetchException($url, $abort);
            }

            if ($response !== null) {
                $status = $response->status();

                if ($status !== 429 && $status < 500) {
                    $this->stats['bytes'] += strlen($response->body());

                    return $response;
                }

                $lastError = 'HTTP '.$status;
            }

            if ($attempt < $this->maxAttempts) {
                $this->stats['retries']++;
                Sleep::for($this->backoffSeconds($attempt, $response))->seconds();
            }
        }

        throw new FetchException($url, 'Giving up after '.$this->maxAttempts.' attempts ('.$lastError.')', $response?->status());
    }

    private function backoffSeconds(int $attempt, ?Response $response): int
    {
        $retryAfter = $response?->header('Retry-After');

        if (is_string($retryAfter) && ctype_digit($retryAfter)) {
            return max(1, min(120, (int) $retryAfter));
        }

        return min(60, 4 * (2 ** ($attempt - 1)));
    }

    /** Keeps at least the configured delay (never less than one second) between two requests. */
    private function throttle(): void
    {
        $delay = max(self::MIN_DELAY_MS, $this->delayMs) / 1000;

        if ($this->lastRequestAt <= 0.0) {
            return;
        }

        $wait = $delay - (microtime(true) - $this->lastRequestAt);

        if ($wait > 0) {
            Sleep::usleep((int) ceil($wait * 1_000_000));
        }
    }

    /**
     * @throws FetchException
     */
    private function guard(string $url, string $prefix = ''): void
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (! preg_match('#^https://#i', $url) || ! in_array($host, $this->allowedHosts, true)) {
            throw new FetchException($url, $prefix.'Host is outside the importer allow-list');
        }

        if (! $this->robots->isAllowed($url)) {
            throw new FetchException($url, $prefix.'Disallowed by robots.txt');
        }
    }

    /**
     * @param  list<string>  $prefixes
     */
    private function matchesType(string $type, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($type, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function index(): array
    {
        if ($this->index === null) {
            $indexFile = rtrim($this->cacheDir, '/').'/index.json';
            $decoded = is_file($indexFile) ? json_decode((string) file_get_contents($indexFile), true) : null;
            $this->index = is_array($decoded) ? $decoded : [];
        }

        return $this->index;
    }

    private function remember(string $url, string $file, int $bytes): void
    {
        $this->index();
        $this->index[$url] = ['file' => $file, 'bytes' => $bytes, 'fetched_at' => date(DATE_ATOM)];

        $this->writeFile(
            rtrim($this->cacheDir, '/').'/index.json',
            (string) json_encode($this->index, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    private function writeFile(string $file, string $contents): void
    {
        $directory = dirname($file);

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Cannot create directory '.$directory);
        }

        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($temporary, $contents);
        rename($temporary, $file);
    }
}
