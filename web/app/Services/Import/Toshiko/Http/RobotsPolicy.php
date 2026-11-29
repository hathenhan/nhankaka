<?php

namespace App\Services\Import\Toshiko\Http;

/**
 * robots.txt rules for the importer's user agent, plus a hard-coded deny list that always applies
 * (even when robots.txt cannot be fetched or is edited later).
 */
final class RobotsPolicy
{
    /** Paths the importer must never request, whatever robots.txt says. */
    public const ALWAYS_DISALLOWED = [
        '/backend', '/gio-hang', '/tai-khoan', '/order-index', '/return-url', '/cancel-url', '/api', '/feed',
    ];

    /**
     * @param  list<string>  $disallow  path prefixes from robots.txt
     * @param  list<string>  $allow  path prefixes from robots.txt
     */
    public function __construct(
        private readonly array $disallow = [],
        private readonly array $allow = [],
    ) {}

    /** Parses robots.txt and keeps the group that matches $userAgent (falling back to "*"). */
    public static function fromRobotsTxt(string $robotsTxt, string $userAgent): self
    {
        $groups = [];
        $agents = [];
        $inRules = false;

        foreach (preg_split('/\R/', $robotsTxt) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');

            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }

                $agents[] = strtolower($value);
                $groups[strtolower($value)] ??= ['disallow' => [], 'allow' => []];

                continue;
            }

            if ($field !== 'disallow' && $field !== 'allow') {
                continue;
            }

            $inRules = true;

            if ($value === '') {
                continue;
            }

            foreach ($agents as $agent) {
                $groups[$agent][$field][] = $value;
            }
        }

        $token = strtolower(explode('/', $userAgent)[0]);
        $group = null;

        foreach ($groups as $agent => $rules) {
            if ($agent !== '*' && $agent !== '' && str_contains($token, $agent)) {
                $group = $rules;

                break;
            }
        }

        $group ??= $groups['*'] ?? ['disallow' => [], 'allow' => []];

        return new self(array_values(array_unique($group['disallow'])), array_values(array_unique($group['allow'])));
    }

    public function isAllowed(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $path = $path === '' ? '/' : $path;
        $query = parse_url($url, PHP_URL_QUERY);
        $target = $path.($query ? '?'.$query : '');

        foreach (self::ALWAYS_DISALLOWED as $prefix) {
            if (str_starts_with(strtolower($path), $prefix)) {
                return false;
            }
        }

        // Standard precedence: the longest matching rule wins, Allow wins a tie.
        $longestDisallow = $this->longestMatch($this->disallow, $target);
        $longestAllow = $this->longestMatch($this->allow, $target);

        return $longestDisallow === 0 || $longestAllow >= $longestDisallow;
    }

    /** @return list<string> */
    public function disallowed(): array
    {
        return array_values(array_unique([...self::ALWAYS_DISALLOWED, ...$this->disallow]));
    }

    /**
     * @param  list<string>  $rules
     */
    private function longestMatch(array $rules, string $target): int
    {
        $longest = 0;

        foreach ($rules as $rule) {
            $pattern = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '#')).'#';

            if (preg_match($pattern, $target)) {
                $longest = max($longest, strlen($rule));
            }
        }

        return $longest;
    }
}
