<?php

namespace App\Services\Content;

use Normalizer;
use RuntimeException;

/**
 * Duplicate-content check against the text of the old toshiko.vn site (the snapshot under
 * database/seeders/data/toshiko). Same algorithm as the writers' dupcheck.py:
 *
 * - normalisation: tags become spaces, HTML entities are decoded, Unicode NFC, lower case,
 *   tokens are \w+ runs;
 * - every 5-word sequence (shingle) of a text is looked up in the set of all shingles of the
 *   old corpus (every string of every snapshot file except URL/slug/image keys);
 * - containment = shingles found / shingles checked, longest run = longest stretch of
 *   consecutive found shingles, in words (run + 4).
 *
 * Shingles never span two separate texts. An item's own facts (a store's address, a product
 * name) can be passed as $ignore: their occurrences are cut out of the text before shingling,
 * so they count neither as copied nor as checked words.
 *
 * The corpus shingle set is cached in storage/framework/cache, keyed by the content hash of
 * the corpus files, so it is rebuilt only when the snapshot changes.
 */
final class DuplicateChecker
{
    public const SHINGLE = 5;

    /** Bump when the normalisation changes: invalidates cached corpora. */
    private const VERSION = 1;

    private const CACHE_PREFIX = 'content-duplicates-';

    public const CORPUS_FILES = ['products', 'posts', 'pages', 'categories', 'stores', 'post_categories'];

    /** Keys whose values are not prose (same list as dupcheck.py). */
    private const SKIP_KEYS = ['slug', 'source_url', 'image', 'images', 'thumbnail', 'cover_image', 'url', 'href', 'src'];

    /** @var array<string, true>|null */
    private ?array $corpus = null;

    private readonly string $corpusDir;

    private readonly string $cacheDir;

    /**
     * @param  list<string>  $files  corpus file names (without .json) inside $corpusDir
     */
    public function __construct(?string $corpusDir = null, ?string $cacheDir = null, private readonly array $files = self::CORPUS_FILES)
    {
        $this->corpusDir = rtrim($corpusDir ?? database_path('seeders/data/toshiko'), '/');
        $this->cacheDir = rtrim($cacheDir ?? storage_path('framework/cache'), '/');
    }

    /**
     * Normalised word tokens of a text (HTML allowed).
     *
     * @return list<string>
     */
    public static function words(?string $text): array
    {
        if ($text === null || $text === '') {
            return [];
        }

        $text = (string) preg_replace('/<[^>]+>/u', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        $text = mb_strtolower($text, 'UTF-8');

        preg_match_all('/\w+/u', $text, $m);

        return $m[0];
    }

    /**
     * Every string inside a value (lists and maps walked recursively, URL/slug/image keys skipped).
     *
     * @return list<string>
     */
    public static function textsOf(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $out = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, self::SKIP_KEYS, true)) {
                continue;
            }

            array_push($out, ...self::textsOf($item));
        }

        return $out;
    }

    /**
     * @param  list<?string>  $texts  separate texts of one item (title, body, FAQ answers, …)
     * @param  list<?string>  $ignore  facts of the item that may appear verbatim (name, address, …)
     */
    public function check(array $texts, array $ignore = []): DuplicateReport
    {
        $corpus = $this->corpus();
        $ignoreTokens = array_values(array_filter(array_map(static fn (?string $p): array => self::words($p), $ignore)));

        $total = 0;
        $hits = 0;
        $best = 0;
        $bestText = '';

        foreach ($texts as $text) {
            foreach ($this->segments(self::words($text), $ignoreTokens) as $words) {
                $run = 0;
                $count = count($words) - self::SHINGLE + 1;

                for ($i = 0; $i < $count; $i++) {
                    $total++;

                    if (isset($corpus[implode(' ', array_slice($words, $i, self::SHINGLE))])) {
                        $hits++;
                        $run++;

                        if ($run + self::SHINGLE - 1 > $best) {
                            $best = $run + self::SHINGLE - 1;
                            $bestText = implode(' ', array_slice($words, $i - $run + 1, $best));
                        }
                    } else {
                        $run = 0;
                    }
                }
            }
        }

        return new DuplicateReport($total, $hits, $best, $bestText);
    }

    /**
     * Number of distinct shingles in the reference corpus.
     */
    public function corpusSize(): int
    {
        return count($this->corpus());
    }

    /**
     * Shingles of an arbitrary text, for tests and tooling.
     *
     * @return list<string>
     */
    public static function shingles(string $text): array
    {
        $words = self::words($text);
        $out = [];

        for ($i = 0, $n = count($words) - self::SHINGLE + 1; $i < $n; $i++) {
            $out[] = implode(' ', array_slice($words, $i, self::SHINGLE));
        }

        return $out;
    }

    /**
     * Split the token list at every occurrence of an ignored phrase (the phrase is dropped).
     *
     * @param  list<string>  $words
     * @param  list<list<string>>  $ignore
     * @return list<list<string>>
     */
    private function segments(array $words, array $ignore): array
    {
        if ($ignore === [] || $words === []) {
            return [$words];
        }

        $drop = [];
        $n = count($words);

        foreach ($ignore as $phrase) {
            $len = count($phrase);

            for ($i = 0; $i + $len <= $n; $i++) {
                if ($words[$i] === $phrase[0] && array_slice($words, $i, $len) === $phrase) {
                    for ($j = $i; $j < $i + $len; $j++) {
                        $drop[$j] = true;
                    }
                }
            }
        }

        $segments = [];
        $current = [];

        foreach ($words as $i => $word) {
            if (isset($drop[$i])) {
                if ($current !== []) {
                    $segments[] = $current;
                    $current = [];
                }

                continue;
            }

            $current[] = $word;
        }

        if ($current !== []) {
            $segments[] = $current;
        }

        return $segments;
    }

    /**
     * @return array<string, true>
     */
    private function corpus(): array
    {
        if ($this->corpus !== null) {
            return $this->corpus;
        }

        $paths = [];

        foreach ($this->files as $name) {
            $path = $this->corpusDir.'/'.$name.'.json';

            if (! is_file($path)) {
                throw new RuntimeException("Corpus file missing: {$path}");
            }

            $paths[$name] = $path;
        }

        $key = sha1(self::VERSION.'|'.self::SHINGLE.'|'.implode('|', array_map(
            static fn (string $name, string $path): string => $name.':'.sha1_file($path),
            array_keys($paths),
            $paths
        )));
        $cache = $this->cacheDir.'/'.self::CACHE_PREFIX.$key.'.txt';

        if (is_file($cache)) {
            $lines = file_get_contents($cache);

            if (is_string($lines)) {
                return $this->corpus = $lines === '' ? [] : array_fill_keys(explode("\n", $lines), true);
            }
        }

        $set = [];

        foreach ($paths as $path) {
            $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            foreach (self::textsOf($data) as $text) {
                $words = self::words($text);

                for ($i = 0, $n = count($words) - self::SHINGLE + 1; $i < $n; $i++) {
                    $set[implode(' ', array_slice($words, $i, self::SHINGLE))] = true;
                }
            }
        }

        $this->writeCache($cache, $set);

        return $this->corpus = $set;
    }

    /**
     * @param  array<string, true>  $set
     */
    private function writeCache(string $cache, array $set): void
    {
        if (! is_dir($this->cacheDir) && ! @mkdir($this->cacheDir, 0775, true) && ! is_dir($this->cacheDir)) {
            return; // read-only storage: work without a cache
        }

        foreach (glob($this->cacheDir.'/'.self::CACHE_PREFIX.'*.txt') ?: [] as $old) {
            @unlink($old);
        }

        $tmp = $cache.'.'.getmypid().'.tmp';

        if (@file_put_contents($tmp, implode("\n", array_keys($set))) !== false) {
            @rename($tmp, $cache);
        }
    }
}
