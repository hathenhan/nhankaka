<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Throwable;

/**
 * Marketing attribution of the current visitor.
 *
 * The CaptureAttribution middleware calls {@see self::capture()} on every page view;
 * orders, quote requests and leads are filled with {@see self::toArray()}:
 *
 *     Order::create([...$data, ...app(Attribution::class)->toArray()]);
 *
 * Model: **last non-direct click wins**. A page view that carries a campaign
 * parameter, a click id or an external referrer replaces what was stored; a direct
 * visit (or a click inside the site) keeps it. Everything read from the request is
 * hostile input: values are cast, cleaned and cut to 255 characters, and nothing in
 * here may ever throw.
 */
final class Attribution
{
    /**
     * Query-string parameters that identify a campaign click.
     */
    public const CLICK_KEYS = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'fbclid',
    ];

    /**
     * What is kept in the session.
     */
    public const STORED_KEYS = [...self::CLICK_KEYS, 'referrer', 'landing_page'];

    public const SOURCE = 'web';

    public const MAX_LENGTH = 255;

    public function __construct(private readonly Request $request) {}

    public static function for(Request $request): self
    {
        return new self($request);
    }

    /**
     * Read the current request and remember its click when it is a non-direct one
     * (or when nothing is stored yet). Returns true when the session was written.
     */
    public function capture(): bool
    {
        try {
            $session = $this->session();

            if ($session === null) {
                return false;
            }

            $stored = $this->stored();
            $click = $this->clickFromRequest();
            $referrer = $this->externalReferrer();
            $isNonDirect = $click !== [] || $referrer !== null;

            if (! $isNonDirect && $stored !== null) {
                return false;
            }

            $fresh = array_fill_keys(self::STORED_KEYS, null);
            $fresh = [...$fresh, ...$click];
            $fresh['referrer'] = $referrer;
            $fresh['landing_page'] = $this->landingPage();

            if ($stored !== null && $this->sameClick($stored, $fresh)) {
                return false;
            }

            $session->put($this->sessionKey(), $fresh);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * The stored click (every key of STORED_KEYS present), or null when nothing was captured.
     *
     * @return array<string, string|null>|null
     */
    public function stored(): ?array
    {
        try {
            $value = $this->session()?->get($this->sessionKey());
        } catch (Throwable) {
            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        $stored = [];

        foreach (self::STORED_KEYS as $key) {
            $stored[$key] = self::clean($value[$key] ?? null);
        }

        return $stored;
    }

    /**
     * The attribution columns of orders, quote_requests and leads
     * (App\Models\Concerns\HasAttribution::ATTRIBUTION_COLUMNS), always complete.
     *
     * @return array{source: string, utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_content: ?string, utm_term: ?string, gclid: ?string, fbclid: ?string, referrer: ?string, landing_page: ?string, ip: ?string, user_agent: ?string}
     */
    public function toArray(): array
    {
        $stored = $this->stored() ?? array_fill_keys(self::STORED_KEYS, null);

        return [
            'source' => self::SOURCE,
            'utm_source' => $stored['utm_source'],
            'utm_medium' => $stored['utm_medium'],
            'utm_campaign' => $stored['utm_campaign'],
            'utm_content' => $stored['utm_content'],
            'utm_term' => $stored['utm_term'],
            'gclid' => $stored['gclid'],
            'fbclid' => $stored['fbclid'],
            'referrer' => $stored['referrer'],
            'landing_page' => $stored['landing_page'],
            'ip' => self::clean($this->safely(fn () => $this->request->ip()), 45),
            'user_agent' => self::clean($this->safely(fn () => $this->request->userAgent()), 500),
        ];
    }

    public function forget(): void
    {
        try {
            $this->session()?->forget($this->sessionKey());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Make an untrusted value storable: scalars only (arrays and objects from
     * `?utm_source[]=x` become null), valid UTF-8, no control characters, trimmed,
     * at most $max characters; empty becomes null.
     */
    public static function clean(mixed $value, int $max = self::MAX_LENGTH): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        // Bound the work on absurdly long input before the multibyte functions run.
        $value = substr($value, 0, max(1, $max) * 8);
        $value = mb_scrub($value, 'UTF-8');
        $value = preg_replace('/[\p{Cc}\p{Cf}\x{FFFD}]+/u', '', $value) ?? '';
        $value = mb_substr(trim($value), 0, max(1, $max));
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array<string, string>
     */
    private function clickFromRequest(): array
    {
        $click = [];

        foreach (self::CLICK_KEYS as $key) {
            $value = self::clean($this->safely(fn () => $this->request->query->all()[$key] ?? null));

            if ($value !== null) {
                $click[$key] = $value;
            }
        }

        return $click;
    }

    /**
     * The Referer header when it points to another site.
     */
    private function externalReferrer(): ?string
    {
        $referrer = self::clean($this->safely(fn () => $this->request->headers->get('referer')), 2000);

        if ($referrer === null || preg_match('#^https?://#i', $referrer) !== 1) {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = self::bareHost($host);

        foreach ($this->ownHosts() as $own) {
            if ($host === $own) {
                return null;
            }
        }

        return self::clean($referrer);
    }

    /**
     * @return list<string>
     */
    private function ownHosts(): array
    {
        $hosts = [];

        $current = $this->safely(fn () => $this->request->getHost());

        if (is_string($current) && $current !== '') {
            $hosts[] = self::bareHost($current);
        }

        $configured = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (is_string($configured) && $configured !== '') {
            $hosts[] = self::bareHost($configured);
        }

        return array_values(array_unique($hosts));
    }

    private static function bareHost(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /**
     * Path and query string of the current request ("/ghe-massage?utm_source=zalo").
     */
    private function landingPage(): ?string
    {
        return self::clean($this->safely(fn () => $this->request->getRequestUri()));
    }

    /**
     * @param  array<string, string|null>  $stored
     * @param  array<string, string|null>  $fresh
     */
    private function sameClick(array $stored, array $fresh): bool
    {
        foreach ([...self::CLICK_KEYS, 'referrer'] as $key) {
            if (($stored[$key] ?? null) !== ($fresh[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function session(): ?Session
    {
        return $this->request->hasSession() ? $this->request->session() : null;
    }

    private function sessionKey(): string
    {
        $key = config('kernel.attribution.session_key');

        return is_string($key) && $key !== '' ? $key : 'attribution';
    }

    private function safely(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return null;
        }
    }
}
